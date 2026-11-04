<?php
/**
 * Active maintenance occurrences, host impact and live search.
 *
 * @var CView $this
 * @var array $data
 */

require_once __DIR__.'/../MaintenanceSchedule.php';

$timezoneName = date_default_timezone_get();
$configPath = __DIR__.'/../config.php';
if (is_file($configPath)) {
    $config = require $configPath;
    if (is_array($config) && !empty($config['schedule_timezone'])) {
        $timezoneName = $config['schedule_timezone'];
    }
}
$timezone = new DateTimeZone($timezoneName);
$now = time();

// The Active state in the Zabbix maintenance list covers the outer window.
// The actual schedule must be evaluated from timeperiods (including System).
$maintenances = API::Maintenance()->get([
    'output' => ['maintenanceid', 'name', 'description', 'active_since', 'active_till'],
    'selectTimeperiods' => 'extend',
    'selectHosts' => ['hostid', 'name'],
    'selectHostGroups' => ['groupid', 'name']
]);

$running = [];
$targetGroupIds = [];
foreach ($maintenances as $maintenance) {
    $window = HostsInMaintenanceSchedule::currentWindow($maintenance, $now, $timezone);
    if ($window === null) {
        continue;
    }

    $running[] = ['maintenance' => $maintenance, 'window' => $window];
    foreach ($maintenance['hostgroups'] ?? [] as $group) {
        $id = (string) ($group['groupid'] ?? '');
        if ($id !== '') {
            $targetGroupIds[$id] = $id;
        }
    }
}

// Expand group assignments for accurate distinct host counts and host search.
// One read-only query for all involved groups, not one query per maintenance.
$groupHosts = [];
if ($targetGroupIds !== []) {
    $hosts = API::Host()->get([
        'groupids' => array_values($targetGroupIds),
        'output' => ['hostid', 'name'],
        'selectHostGroups' => ['groupid']
    ]);
    foreach ($hosts as $host) {
        $hostId = (string) ($host['hostid'] ?? '');
        if ($hostId === '') {
            continue;
        }
        foreach ($host['hostgroups'] ?? [] as $group) {
            $groupId = (string) ($group['groupid'] ?? '');
            if (isset($targetGroupIds[$groupId])) {
                $groupHosts[$groupId][$hostId] = (string) ($host['name'] ?? '');
            }
        }
    }
}

$rows = [];
$allMaintenanceIds = [];
$allHostIds = [];

foreach ($running as $run) {
    $maintenance = $run['maintenance'];
    $window = $run['window'];
    $id = (string) $maintenance['maintenanceid'];
    $name = (string) $maintenance['name'];
    $description = (string) ($maintenance['description'] ?? '');
    $author = trim((string) preg_replace('/\s*-\s*.*/u', '', $name));

    // Key by display label so the existing host/group deduplication survives.
    $targets = [];
    foreach ($maintenance['hosts'] ?? [] as $host) {
        $hostId = (string) ($host['hostid'] ?? '');
        $hostName = (string) ($host['name'] ?? '');
        if ($hostName !== '' && $hostName !== 'Pusta grupa') {
            $targets[$hostName]['label'] = $hostName;
            if ($hostId !== '') {
                $targets[$hostName]['hosts'][$hostId] = $hostName;
            }
        }
    }
    foreach ($maintenance['hostgroups'] ?? [] as $group) {
        $groupName = (string) ($group['name'] ?? '');
        if ($groupName === '' || $groupName === 'Pusta grupa') {
            continue;
        }
        $groupId = (string) ($group['groupid'] ?? '');
        $targets[$groupName]['label'] = $groupName;
        foreach ($groupHosts[$groupId] ?? [] as $hostId => $hostName) {
            $targets[$groupName]['hosts'][$hostId] = $hostName;
        }
    }

    foreach ($targets as $target) {
        $relatedHosts = $target['hosts'] ?? [];
        $rows[] = [
            'maintenanceid' => $id,
            'label' => $target['label'],
            'name' => $name,
            'description' => $description,
            'author' => $author,
            'start' => $window['start'],
            'stop' => $window['stop'],
            'hosts' => $relatedHosts
        ];
        $allMaintenanceIds[$id] = true;
        foreach (array_keys($relatedHosts) as $hostId) {
            $allHostIds[$hostId] = true;
        }
    }
}

usort($rows, static fn(array $a, array $b): int =>
    ($a['stop'] <=> $b['stop']) ?: strcmp($a['label'], $b['label'])
);

$widget = new CWidgetView($data);
$root = (new CTag('div', true))->addClass('him-dashboard');
$toolbar = (new CTag('div', true))->addClass('him-toolbar');

$filter = (new CTag('input', false))
    ->setAttribute('type', 'search')
    ->setAttribute('placeholder', 'Szukaj: host, grupa, opis, autor...')
    ->setAttribute('aria-label', 'Filtruj maintenance')
    ->setAttribute('autocomplete', 'off')
    ->addClass('him-filter');
$toolbar->addItem($filter);

$counters = (new CTag('div', true))->addClass('him-counters');
$maintenanceCount = (new CTag('span', true))->addClass('him-count');
$maintenanceCount->addItem('Maintenance: ');
$maintenanceCount->addItem((new CTag('strong', true, (string) count($allMaintenanceIds)))
    ->addClass('him-maintenance-count'));
$hostCount = (new CTag('span', true))->addClass('him-count');
$hostCount->addItem('Hosty: ');
$hostCount->addItem((new CTag('strong', true, (string) count($allHostIds)))
    ->addClass('him-host-count'));
$counters->addItem([$maintenanceCount, $hostCount]);
$toolbar->addItem($counters);
$root->addItem($toolbar);

$emptyMessage = (new CTag('div', true, $rows === [] ? 'Brak aktywnych maintenance.' : 'Brak wynikow dla filtra.'))
    ->addClass('him-empty');
if ($rows !== []) {
    $emptyMessage->setAttribute('hidden', 'hidden');
}
$root->addItem($emptyMessage);

if ($rows !== []) {
    $table = new CTableInfo();
    $table->setHeader([
        new CColHeader(_('Host/Group')),
        (new CColHeader(_('Link')))->setAttribute('style', 'white-space: nowrap; width: 1%;'),
        new CColHeader(_('Description')),
        new CColHeader(_('Author')),
        new CColHeader(_('Start')),
        new CColHeader(_('Stop')),
        new CColHeader(_('Pozostalo'))
    ]);

    foreach ($rows as $rowData) {
        $parts = preg_split('/(https?:\/\/[^\s]+)/iu', $rowData['description'], -1, PREG_SPLIT_DELIM_CAPTURE);
        $descriptionTag = new CTag('span', true);
        $linksTag = (new CTag('span', true))->addClass('him-links');

        foreach ($parts ?: [] as $part) {
            if (preg_match('/^https?:\/\//iu', $part)) {
                $link = new CLink('Link', $part);
                $link->addClass('btn btn-default btn-xs');
                $link->setAttribute('target', '_blank');
                $link->setAttribute('rel', 'noopener noreferrer');
                $linksTag->addItem($link);
            }
            else {
                $descriptionTag->addItem(htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }
        }

        $secondsLeft = max(0, $rowData['stop'] - $now);
        $minutesLeft = (int) ceil($secondsLeft / 60);
        $timeLabel = $minutesLeft >= 60
            ? intdiv($minutesLeft, 60).'h '.($minutesLeft % 60).'min'
            : $minutesLeft.'min';
        $remaining = (new CTag('span', true, $timeLabel))
            ->addClass('him-remaining')
            ->addClass($secondsLeft < 1800 ? 'him-warning' : 'him-ok')
            ->setAttribute('data-stop', (string) $rowData['stop']);

        $rendered = new CRow([
            new CCol(htmlspecialchars($rowData['label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            new CCol($linksTag),
            new CCol($descriptionTag),
            new CCol(htmlspecialchars($rowData['author'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            new CCol(zbx_date2str(DATE_TIME_FORMAT, $rowData['start'])),
            new CCol(zbx_date2str(DATE_TIME_FORMAT, $rowData['stop'])),
            new CCol($remaining)
        ]);
        $searchText = implode(' ', [
            $rowData['label'], $rowData['name'], $rowData['description'],
            $rowData['author'], implode(' ', array_values($rowData['hosts']))
        ]);
        $rendered->addClass('him-entry');
        $rendered->setAttribute('data-maintenance-id', $rowData['maintenanceid']);
        $rendered->setAttribute('data-host-ids', implode(',', array_keys($rowData['hosts'])));
        $rendered->setAttribute('data-search', $searchText);
        $rendered->setAttribute('data-stop', (string) $rowData['stop']);
        $table->addRow($rendered);
    }
    $root->addItem($table);
}

$widget->addItem($root);
$widget->show();
