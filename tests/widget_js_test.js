'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

class CWidget {
    constructor(body) { this._body = body; }
    onInitialize() {}
    setContents() {}
}

global.CWidget = CWidget;
const source = fs.readFileSync(__dirname + '/../HostsInMaintenance/assets/js/class.widget.js', 'utf8');
vm.runInThisContext(source + '\nglobal.WidgetHostsInMaintenance = WidgetHostsInMaintenance;');

function counter() { return {textContent: ''}; }
function countdown() {
    const classes = new Set();
    return {
        textContent: '',
        classes,
        classList: {toggle(name, add) { add ? classes.add(name) : classes.delete(name); }}
    };
}
function row(maintenanceId, hostIds, search, stop) {
    const remaining = countdown();
    return {
        dataset: {maintenanceId, hostIds, search, stop: String(stop)},
        remaining,
        hidden: false,
        querySelector(selector) {
            return selector === '.him-remaining' ? remaining : null;
        }
    };
}

const maintenanceCount = counter();
const hostCount = counter();
const empty = {hidden: false, textContent: ''};
const stop = Math.floor(Date.now() / 1000) + 4200;
const rows = [
    row('11', '100,101', 'Servers srv-01 srv-02 Upgrade', stop),
    row('11', '100', 'srv-01 Upgrade', stop),
    row('12', '100,102', 'Backend srv-01 srv-03 Maintenance', stop)
];
const root = {
    querySelectorAll(selector) { return selector === '.him-entry' ? rows : []; },
    querySelector(selector) {
        return {
            '.him-maintenance-count': maintenanceCount,
            '.him-host-count': hostCount,
            '.him-empty': empty
        }[selector] ?? null;
    }
};
const input = {
    value: '',
    addEventListener(event, callback) { this.trigger = callback; }
};
const body = {
    querySelector(selector) {
        return {'.him-dashboard': root, '.him-filter': input}[selector] ?? null;
    }
};

const widget = new WidgetHostsInMaintenance(body);
widget.onInitialize();
widget.setContents({});
assert.equal(maintenanceCount.textContent, '2', 'distinct maintenances');
assert.equal(hostCount.textContent, '3', 'distinct host ids despite multiple groups');
assert.equal(empty.hidden, true);
assert.equal(rows[0].remaining.classes.has('him-ok'), true);

input.value = 'srv-03';
input.trigger();
assert.equal(maintenanceCount.textContent, '1', 'filter adjusts maintenance count');
assert.equal(hostCount.textContent, '2', 'filtered row displays impacted host count');
assert.deepEqual(rows.map(r => r.hidden), [true, true, false]);
widget.setContents({});
assert.equal(input.value, 'srv-03', 'filter survives dashboard refresh');

input.value = 'nonexisting';
input.trigger();
assert.equal(maintenanceCount.textContent, '0');
assert.equal(hostCount.textContent, '0');
assert.equal(empty.hidden, false);

// Test 30-minute threshold, then expiry without server refresh.
input.value = '';
input.trigger();
rows[0].dataset.stop = String(Math.floor(Date.now() / 1000) + 1790);
widget._himUpdate();
assert.equal(rows[0].remaining.classes.has('him-warning'), true, 'below 30m red');
assert.equal(rows[0].remaining.classes.has('him-ok'), false);
rows[0].dataset.stop = String(Math.floor(Date.now() / 1000) - 1);
widget._himUpdate();
assert.equal(rows[0].hidden, true, 'expired entry hidden immediately');
assert.equal(maintenanceCount.textContent, '2', 'other row still represents same maintenance');
rows[1].dataset.stop = String(Math.floor(Date.now() / 1000) - 1);
widget._himUpdate();
assert.equal(maintenanceCount.textContent, '1', 'maintenance removed once last row expires');
assert.equal(hostCount.textContent, '2');
widget.onDeactivate();
widget.onDestroy();
console.log('ALL JS TESTS PASSED');
