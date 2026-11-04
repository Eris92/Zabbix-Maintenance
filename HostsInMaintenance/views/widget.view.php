<?php
/**
 * Hosts in Maintenance dashboard widget.
 *
 * Show only maintenances currently effective on at least one accessible host.
 * Preserve separate rows for configured hosts and host groups.
 *
 * @var CView $this
 * @var array $data
 */

$now = time();

// maintenance.get does not support active_since/active_till as range filters.
// The host's maintenance_status is calculated by Zabbix server using the
// actual time periods (including recurring schedules).
$activeHosts = API::Host()->get([
    'output' => ['maintenanceid'],
    'filter' => ['maintenance_status' => 1]
]);

$activeMaintenanceIds = [];
foreach ($activeHosts as $host) {
    $maintenanceId = (string) ($host['maintenanceid'] ?? '0');
    if ($maintenanceId !== '0' && $maintenanceId !== '') {
        $activeMaintenanceIds[$maintenanceId] = $maintenanceId;
    }
}

// Avoid calling maintenance.get without an ID filter: that returns all records.
$maints = $activeMaintenanceIds === [] ? [] : API::Maintenance()->get([
    'maintenanceids' => array_values($activeMaintenanceIds),
    'output' => ['maintenanceid', 'description', 'name', 'active_since', 'active_till'],
    'selectHosts' => ['hostid', 'name'],
    'selectHostGroups' => ['groupid', 'name']
]);

$w = new CWidgetView($data);
$rows = [];

foreach ($maints as $m) {
    // Guard against stale server-side maintenance state and expired windows.
    if ($now < (int) $m['active_since'] || $now >= (int) $m['active_till']) {
        continue;
    }

    $authorClean = preg_replace('/\s*-\s*.*/', '', $m['name']);
    if (strcasecmp(trim($authorClean), 'System') === 0) {
        continue;
    }

    $hostNames = array_column($m['hosts'] ?? [], 'name');
    $groupNames = array_column($m['hostgroups'] ?? [], 'name');
    $merged = array_unique(array_filter(
        array_merge($hostNames, $groupNames),
        static fn($name) => $name !== '' && $name !== 'Pusta grupa'
    ));

    foreach ($merged as $entry) {
        $rows[] = [
            'hostgroup' => $entry,
            'description' => $m['description'],
            'author' => $authorClean
        ];
    }
}

if ($rows === []) {
    $div = new CTag('div', true, 'No active maintenances.');
    $div->setAttribute('style', 'text-align: center; font-style: italic; margin-top: 1em;');
    $w->addItem($div);
}
else {
    $table = new CTableInfo();
    $table->setHeader([
        new CColHeader(_('Host\\Group')),
        (new CColHeader(_('Link')))->setAttribute('style', 'white-space: nowrap; width: 1%;'),
        new CColHeader(_('Description')),
        new CColHeader(_('Author'))
    ]);

    foreach ($rows as $r) {
        $parts = preg_split('/(https?:\/\/[^\s]+)/i', $r['description'], -1, PREG_SPLIT_DELIM_CAPTURE);
        $descSpan = new CTag('span');
        $urls = [];

        foreach ($parts as $part) {
            if (preg_match('/^https?:\/\//i', $part)) {
                $urls[] = $part;
            }
            else {
                $descSpan->addItem(htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            }
        }

        $linkSpan = new CTag('span');
        $linkSpan->setAttribute('style', 'white-space: nowrap;');
        foreach ($urls as $url) {
            $link = new CLink('Link', $url);
            $link->addClass('btn btn-default btn-xs');
            $link->setAttribute('target', '_blank');
            $link->setAttribute('rel', 'noopener noreferrer');
            $linkSpan->addItem($link);
        }

        $authorSpan = new CTag('span', true, htmlspecialchars(trim($r['author']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

        $table->addRow([
            (new CCol(htmlspecialchars($r['hostgroup'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')))
                ->setAttribute('style', 'vertical-align: middle;'),
            (new CCol($linkSpan))->setAttribute('style', 'vertical-align: middle; white-space: nowrap;'),
            (new CCol($descSpan))->setAttribute('style', 'vertical-align: middle;'),
            (new CCol($authorSpan))->setAttribute('style', 'vertical-align: middle;')
        ]);
    }

    $w->addItem($table);
}

$w->show();
