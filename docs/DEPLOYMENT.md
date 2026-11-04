# Deployment — HostsInMaintenance v1.3.0

This is a **Zabbix PHP frontend widget**, not a Zabbix server module. The release adds JavaScript/CSS assets; deploy the whole module, not just widget.view.php. No DB updates or Zabbix server restart.

## PRECHECK

On the Zabbix frontend locate the installed manifest:

~~~bash
sudo find /usr/share/zabbix /var/www /opt \
  -type f -path '*/modules/HostsInMaintenance/manifest.json' -print 2>/dev/null
~~~

Confirm views/widget.view.php exists in the same module directory. Check the Zabbix server OS timezone on the actual server with:

~~~bash
timedatectl show -p Timezone --value
~~~

## BACKUP / APPLY / VERIFY

Clone/download this repository into a staging directory, set the two paths, then run on the frontend server:

~~~bash
set -euo pipefail
MODULE_DIR=/path/to/modules/HostsInMaintenance
SOURCE_DIR=/path/to/Zabbix-Maintenance/HostsInMaintenance
BACKUP_DIR="$MODULE_DIR.bak.$(date +%Y%m%d%H%M%S)"

sudo test -f "$MODULE_DIR/manifest.json"
sudo test -f "$MODULE_DIR/views/widget.view.php"
php -l "$SOURCE_DIR/MaintenanceSchedule.php"
php -l "$SOURCE_DIR/views/widget.view.php"

sudo cp -a -- "$MODULE_DIR" "$BACKUP_DIR"
for FILE in \
    manifest.json \
    MaintenanceSchedule.php \
    views/widget.view.php \
    assets/js/class.widget.js \
    assets/css/widget.css; do
    sudo install -D -m 0644 -- "$SOURCE_DIR/$FILE" "$MODULE_DIR/$FILE"
done

php -l "$MODULE_DIR/MaintenanceSchedule.php"
php -l "$MODULE_DIR/views/widget.view.php"
printf 'Backup: %s\n' "$BACKUP_DIR"
~~~

Do not overwrite an existing config.php. If frontend PHP and Zabbix server OS timezones differ, copy config.example.php to config.php and adjust schedule_timezone to the **server's** timezone.

Open **Administration > General > Modules** and scan/reload modules if needed, then **reload the entire dashboard page** to load the new JavaScript class. If PHP OPcache still uses stale code, invalidate it with the deployment-approved procedure.

## VERIFY

1. A System maintenance marked Active in configuration but outside its recurring Period is **not visible**.
2. During its actual Period it is shown, including the correct Start and Stop timestamps.
3. The search finds a host, a host inside an assigned group, and text in Description.
4. One maintenance affecting several hosts counts as Maintenance=1 and Hosty=N (unique IDs).
5. The remaining-time indicator is green at 30 minutes or longer, red below 30 minutes.
6. After reaching Stop, the row disappears and counters update; fresh entries appear on the next normal widget refresh.
7. Check webserver/PHP logs and browser console for failures.

Local tests from repo root:

~~~bash
php -l HostsInMaintenance/MaintenanceSchedule.php
php -l HostsInMaintenance/views/widget.view.php
php tests/widget_test.php
node --check HostsInMaintenance/assets/js/class.widget.js
node tests/widget_js_test.js
~~~

## ROLLBACK

Use the exact BACKUP_DIR printed during installation; replace the example below.

~~~bash
set -euo pipefail
MODULE_DIR=/path/to/modules/HostsInMaintenance
BACKUP_DIR=/path/to/modules/HostsInMaintenance.bak.YYYYMMDDHHMMSS
sudo test -f "$BACKUP_DIR/manifest.json"
sudo test -f "$BACKUP_DIR/views/widget.view.php"
sudo cp -a -- "$BACKUP_DIR/." "$MODULE_DIR/"

# Only remove new files if not present in the original backup.
for FILE in MaintenanceSchedule.php assets/js/class.widget.js assets/css/widget.css; do
    if ! sudo test -f "$BACKUP_DIR/$FILE"; then
        sudo rm -f -- "$MODULE_DIR/$FILE"
    fi
done

php -l "$MODULE_DIR/views/widget.view.php"
~~~

Reload the dashboard after restoring the module. No Zabbix database rollback.
