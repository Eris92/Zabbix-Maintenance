<?php
/**
 * Lightweight CLI regression test; no running Zabbix instance required.
 * Run: php tests/widget_test.php
 */

declare(strict_types=1);

if (!function_exists('_')) {
    function _(string $text): string { return $text; }
}

class CTag {
    public array $items = [];
    public array $attributes = [];

    public function __construct(public string $tag, bool $pair = false, $value = null) {
        if ($value !== null) {
            $this->items[] = $value;
        }
    }

    public function addItem($item): self { $this->items[] = $item; return $this; }
    public function setAttribute(string $key, string $value): self { $this->attributes[$key] = $value; return $this; }
    public function addClass(string $class): self { return $this; }
}

class CCol extends CTag {
    public function __construct($value) { parent::__construct('td', true, $value); }
}

class CColHeader extends CTag {
    public function __construct($value) { parent::__construct('th', true, $value); }
}

class CLink extends CTag {
    public function __construct($label, $url) { parent::__construct('a', true, $label); }
}

class CTableInfo {
    public array $rows = [];
    public function setHeader(array $headers): void {}
    public function addRow(array $row): void { $this->rows[] = $row; }
}

class CWidgetView {
    public static ?self $last = null;
    public array $items = [];
    public function __construct(array $data) { self::$last = $this; }
    public function addItem($item): void { $this->items[] = $item; }
    public function show(): void {}
}

class API {
    public static array $hosts = [];
    public static array $maintenances = [];
    public static array $maintenanceCalls = [];
    public static array $hostCalls = [];

    public static function Host(): object {
        return new class {
            public function get(array $options): array {
                API::$hostCalls[] = $options;
                return array_values(array_filter(API::$hosts,
                    static fn(array $host): bool => $host['maintenance_status'] == $options['filter']['maintenance_status']
                ));
            }
        };
    }

    public static function Maintenance(): object {
        return new class {
            public function get(array $options): array {
                API::$maintenanceCalls[] = $options;
                if (!isset($options['maintenanceids'])) {
                    throw new RuntimeException('Unfiltered maintenance.get is forbidden');
                }
                return array_values(array_filter(API::$maintenances,
                    static fn(array $maintenance): bool => in_array(
                        (string) $maintenance['maintenanceid'], $options['maintenanceids'], true
                    )
                ));
            }
        };
    }
}

function runWidget(array $hosts, array $maintenances): CWidgetView {
    API::$hosts = $hosts;
    API::$maintenances = $maintenances;
    API::$hostCalls = [];
    API::$maintenanceCalls = [];
    CWidgetView::$last = null;
    $data = [];
    include __DIR__.'/../HostsInMaintenance/views/widget.view.php';
    return CWidgetView::$last;
}

function maintenance(int $id, int $start, int $end, string $name = 'Alice - ticket'): array {
    return [
        'maintenanceid' => (string) $id,
        'name' => $name,
        'description' => 'Upgrade https://example.org/change/1',
        'active_since' => (string) $start,
        'active_till' => (string) $end,
        'hosts' => [['hostid' => '100', 'name' => 'server-01']],
        'hostgroups' => [['groupid' => '200', 'name' => 'Production']]
    ];
}

function activeHost(int $id, int $status = 1): array {
    return ['hostid' => '100', 'maintenanceid' => (string) $id, 'maintenance_status' => $status];
}

function rowNames(CWidgetView $view): array {
    $table = $view->items[0] ?? null;
    if (!$table instanceof CTableInfo) {
        return [];
    }
    return array_map(static fn(array $row): string => $row[0]->items[0], $table->rows);
}

function check(bool $value, string $label): void {
    if (!$value) {
        throw new RuntimeException('FAIL: '.$label);
    }
    echo 'OK: '.$label."\n";
}

$now = time();
$valid = maintenance(1, $now - 3600, $now + 3600);

$view = runWidget([activeHost(1)], [$valid]);
check(rowNames($view) === ['server-01', 'Production'], 'active maintenance displays hosts and groups');
check(count(API::$maintenanceCalls) === 1, 'maintenance.get called exactly once');
check(API::$maintenanceCalls[0]['maintenanceids'] === ['1'], 'maintenance.get restricted to active IDs');
check(isset(API::$maintenanceCalls[0]['selectHostGroups']), 'groups fetched through permission-aware API');

$view = runWidget([activeHost(1, 0)], [$valid]);
check(rowNames($view) === [], 'not effective host maintenance hidden');
check(count(API::$maintenanceCalls) === 0, 'no unfiltered maintenance query for empty host state');
check($view->items[0]->items[0] === 'No active maintenances.', 'empty state message');

$view = runWidget([activeHost(1)], [maintenance(1, $now - 7200, $now - 60)]);
check(rowNames($view) === [], 'expired maintenance hidden even if server state is stale');

$view = runWidget([activeHost(1)], [maintenance(1, $now + 60, $now + 7200)]);
check(rowNames($view) === [], 'future maintenance hidden even if server state is stale');

$view = runWidget([activeHost(1)], [maintenance(1, $now - 3600, $now + 3600, 'System - automation')]);
check(rowNames($view) === [], 'System-maintenance exception preserved');

$withoutTargets = $valid;
$withoutTargets['hosts'] = [];
$withoutTargets['hostgroups'] = [];
$view = runWidget([activeHost(1)], [$withoutTargets]);
check(rowNames($view) === [], 'maintenance without displayable targets hidden');

$duplicated = $valid;
$duplicated['hostgroups'] = [['groupid' => '200', 'name' => 'server-01']];
$view = runWidget([activeHost(1)], [$duplicated]);
check(rowNames($view) === ['server-01'], 'duplicate host and group names deduplicated');

$view = runWidget([activeHost(1), activeHost(1), activeHost(2, 0)], [$valid, maintenance(2, $now - 3600, $now + 3600)]);
check(rowNames($view) === ['server-01', 'Production'], 'duplicate active IDs and inactive other maintenances excluded');

echo "ALL TESTS PASSED\n";
