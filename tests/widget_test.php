<?php
/**
 * CLI regression tests for current schedules and rendered Zabbix widget.
 * Run: php tests/widget_test.php
 */
declare(strict_types=1);
date_default_timezone_set('Europe/Warsaw');
require_once __DIR__.'/../HostsInMaintenance/MaintenanceSchedule.php';

function check(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: '.$message);
    }
    echo 'OK: '.$message."\n";
}
function ts(string $when): int {
    return (new DateTimeImmutable($when, new DateTimeZone('Europe/Warsaw')))->getTimestamp();
}
function windowAt(array $maintenance, string $when): ?array {
    return HostsInMaintenanceSchedule::currentWindow($maintenance, ts($when), new DateTimeZone('Europe/Warsaw'));
}
function checkWindow(array $maintenance, string $when, ?string $start, ?string $stop = null): void {
    $window = windowAt($maintenance, $when);
    $expected = $start === null ? null : ['start'=>ts($start),'stop'=>ts($stop)];
    check($window === $expected, 'Period at '.$when);
}
$system = [
    'active_since'=>ts('2023-01-02 00:00'),
    'active_till'=>ts('2030-01-31 00:00'),
    'timeperiods'=>[[
        'timeperiod_type'=>4,'month'=>4095,'dayofweek'=>16|64,'every'=>3,
        'day'=>0,'start_time'=>3600,'period'=>4*3600+45*60
    ]]
];
checkWindow($system, '2026-11-04 13:00', null);
checkWindow($system, '2026-11-15 02:00', '2026-11-15 01:00', '2026-11-15 05:45');
checkWindow($system, '2026-11-20 02:00', '2026-11-20 01:00', '2026-11-20 05:45');
checkWindow($system, '2026-11-20 05:45', null);
$once = ['active_since'=>ts('2026-11-04 00:00'), 'active_till'=>ts('2026-11-05 00:00'),
    'timeperiods'=>[['timeperiod_type'=>0,'start_date'=>ts('2026-11-04 12:00'),'period'=>5400]]];
checkWindow($once, '2026-11-04 12:30','2026-11-04 12:00','2026-11-04 13:30');
checkWindow($once, '2026-11-04 13:30',null);
$weekly = ['active_since'=>ts('2026-11-02 00:00'), 'active_till'=>ts('2030-01-01 00:00'),
    'timeperiods'=>[['timeperiod_type'=>3,'dayofweek'=>1,'start_time'=>36000,'period'=>3600,'every'=>2]]];
checkWindow($weekly, '2026-11-02 10:30','2026-11-02 10:00','2026-11-02 11:00');
checkWindow($weekly, '2026-11-09 10:30',null);
checkWindow($weekly, '2026-11-16 10:30','2026-11-16 10:00','2026-11-16 11:00');

if (!function_exists('_')) {
    function _(string $text): string { return $text; }
}
if (!defined('DATE_TIME_FORMAT')) {
    define('DATE_TIME_FORMAT', 'Y-m-d H:i');
}
function zbx_date2str(string $format, int $stamp): string { return date($format, $stamp); }

class CTag {
    public array $items=[];
    public array $attrs=[];
    public array $classes=[];
    public function __construct(public string $tag, bool $pair=false, $value=null) {
        if ($value !== null) { $this->items[]=$value; }
    }
    public function addItem($value): self {
        foreach (is_array($value)?$value:[$value] as $item) { $this->items[]=$item; }
        return $this;
    }
    public function setAttribute(string $key,string $value): self {
        $this->attrs[$key]=$value; return $this;
    }
    public function addClass(string $name): self { $this->classes[]=$name; return $this; }
}
class CRow extends CTag {
    public function __construct(array $items) { parent::__construct('tr',true); $this->items=$items; }
}
class CCol extends CTag {
    public function __construct($value) { parent::__construct('td',true,$value); }
}
class CColHeader extends CTag {
    public function __construct($value) { parent::__construct('th',true,$value); }
}
class CLink extends CTag {
    public function __construct($label,$href) { parent::__construct('a',true,$label); }
}
class CTableInfo {
    public array $rows=[];
    public array $headers=[];
    public function setHeader(array $headers): void { $this->headers=$headers; }
    public function addRow(CRow $row): void { $this->rows[]=$row; }
}
class CWidgetView {
    public static ?self $last=null;
    public array $items=[];
    public function __construct(array $data) { self::$last=$this; }
    public function addItem($item): void { $this->items[]=$item; }
    public function show(): void {}
}
class API {
    public static array $maintenances=[];
    public static array $hosts=[];
    public static array $maintenanceOptions=[];
    public static array $hostOptions=[];
    public static function Maintenance(): object {
        return new class {
            public function get(array $options): array {
                API::$maintenanceOptions=$options;
                return API::$maintenances;
            }
        };
    }
    public static function Host(): object {
        return new class {
            public function get(array $options): array {
                API::$hostOptions=$options;
                return API::$hosts;
            }
        };
    }
}
function renderWidget(array $maintenances,array $hosts=[]): CTag {
    $data=[];
    API::$maintenances=$maintenances;
    API::$hosts=$hosts;
    API::$hostOptions=[];
    include __DIR__.'/../HostsInMaintenance/views/widget.view.php';
    return CWidgetView::$last->items[0];
}
function childWithClass(CTag $tag,string $class): ?CTag {
    if (in_array($class,$tag->classes,true)) { return $tag; }
    foreach ($tag->items as $child) {
        if ($child instanceof CTag && ($found=childWithClass($child,$class))) {
            return $found;
        }
    }
    return null;
}
function getTable(CTag $root): ?CTableInfo {
    foreach ($root->items as $item) {
        if ($item instanceof CTableInfo) { return $item; }
    }
    return null;
}

$now=time();
$record=[
    'maintenanceid'=>'15','name'=>'System - Upgrade','description'=>'Upgrade https://example.org/ticket',
    'active_since'=>$now-7200,'active_till'=>$now+7200,
    'timeperiods'=>[['timeperiod_type'=>0,'start_date'=>$now-300,'period'=>600]],
    'hosts'=>[['hostid'=>'1','name'=>'srv01']],
    'hostgroups'=>[['groupid'=>'2','name'=>'Servers']]
];
$hosts=[
    ['hostid'=>'1','name'=>'srv01','hostgroups'=>[['groupid'=>'2']]],
    ['hostid'=>'3','name'=>'srv03','hostgroups'=>[['groupid'=>'2']]]
];
$root=renderWidget([$record],$hosts);
$table=getTable($root);
check($table !== null && count($table->rows)===2,'System maintenance and host/group rows are displayed');
check(count($table->headers)===7,'Start Stop and remaining columns');
check(childWithClass($root,'him-maintenance-count')->items[0]==='1','Unique maintenance count');
check(childWithClass($root,'him-host-count')->items[0]==='2','Unique host count');
check(API::$maintenanceOptions['selectTimeperiods']==='extend','Actual Periods requested');
check(API::$hostOptions['groupids']===['2'],'One group membership API query');
$groupRow=null;
foreach ($table->rows as $row) {
    if ($row->items[0]->items[0]==='Servers') { $groupRow=$row; break; }
}
check($groupRow!==null && $groupRow->attrs['data-host-ids']==='1,3','Group hosts deduplicated');
check(str_contains($groupRow->attrs['data-search'],'srv03'),'Search includes hosts in group');
check(in_array('him-warning',$table->rows[0]->items[6]->items[0]->classes,true),'Under 30 minutes red');
$second=$record;
$second['maintenanceid']='16';
$second['hostgroups']=[];
$root=renderWidget([$record,$second],$hosts);
check(childWithClass($root,'him-maintenance-count')->items[0]==='2','Distinct maintenances despite multiple rows');
check(childWithClass($root,'him-host-count')->items[0]==='2','Overlapping maintenances do not duplicate hosts');

$record['timeperiods'][0]=['timeperiod_type'=>0,'start_date'=>$now-3600,'period'=>60];
$root=renderWidget([$record]);
check(getTable($root)===null,'Expired Period hidden');
check(childWithClass($root,'him-maintenance-count')->items[0]==='0','Empty maintenance counter');
check(API::$hostOptions===[],'No group API call for inactive Periods');

$record['timeperiods'][0]=['timeperiod_type'=>0,'start_date'=>$now-60,'period'=>3600];
$root=renderWidget([$record],$hosts);
check(in_array('him-ok',getTable($root)->rows[0]->items[6]->items[0]->classes,true),
    'More than 30 minutes green');

$manifest=json_decode(file_get_contents(__DIR__.'/../HostsInMaintenance/manifest.json'),true,512,JSON_THROW_ON_ERROR);
check($manifest['widget']['js_class']==='WidgetHostsInMaintenance','Widget JS class registered');
check($manifest['assets']['js']===['class.widget.js'],'JS asset registered');
check($manifest['assets']['css']===['widget.css'],'CSS asset registered');

echo "ALL PHP TESTS PASSED\n";
