# Deployment — HostsInMaintenance v1.1.0

## PRECHECK

Find the directory on the **Zabbix frontend** (not the Zabbix server daemon host if separate).

```bash
sudo find /usr/share/zabbix /var/www /opt -type f -path '*/modules/HostsInMaintenance/manifest.json' -print 2>/dev/null
```

Verify its manifest ID is `hosts_in_maintenance` and that it contains `views/widget.view.php`. The original uploaded snapshot contained precisely these two files. The existing widget must already be registered and enabled.

## BACKUP / APPLY

Download or clone this GitHub repository into a staging directory. Set the real paths in the script below. Execute on the frontend server:

```bash
MODULE_DIR=/path/to/modules/HostsInMaintenance
SOURCE_DIR=/path/to/Zabbix-Maintenance/HostsInMaintenance
BACKUP_DIR="${MODULE_DIR}.bak.$(date +%Y%m%d%H%M%S)"

sudo test -f "$MODULE_DIR/manifest.json" && sudo test -f "$MODULE_DIR/views/widget.view.php" || exit 1
test -f "$SOURCE_DIR/manifest.json" && test -f "$SOURCE_DIR/views/widget.view.php" || exit 1
php -l "$SOURCE_DIR/views/widget.view.php" || exit 1

sudo cp -a -- "$MODULE_DIR" "$BACKUP_DIR"
sudo install -m 0644 -- "$SOURCE_DIR/manifest.json" "$MODULE_DIR/manifest.json"
sudo install -m 0644 -- "$SOURCE_DIR/views/widget.view.php" "$MODULE_DIR/views/widget.view.php"
php -l "$MODULE_DIR/views/widget.view.php"
printf 'Backup: %s\n' "$BACKUP_DIR"
```

The change is read-only and modifies only the widget's manifest and view; it does not alter maintenances, hosts, the Zabbix server or the database. Normally reloading the dashboard is enough. If PHP OPcache prevents file changes from appearing, follow your service's approved cache invalidation procedure.

## VERIFY

1. With no effective maintenance, the widget must say **No active maintenances.**
2. Start a short maintenance for a test host and wait for Zabbix timer/configuration refresh; its host/group rows should appear.
3. Verify Link, Description and Author columns are preserved.
4. End the maintenance and refresh the dashboard. The rows should disappear once host status updates.
5. Review PHP/web server error logs.

Local regression test (without a Zabbix instance):

```bash
php -l HostsInMaintenance/views/widget.view.php
php tests/widget_test.php
```

## ROLLBACK

Use the exact backup directory recorded during deployment:

```bash
MODULE_DIR=/path/to/modules/HostsInMaintenance
BACKUP_DIR=/path/to/modules/HostsInMaintenance.bak.YYYYMMDDHHMMSS

sudo install -m 0644 -- "$BACKUP_DIR/manifest.json" "$MODULE_DIR/manifest.json"
sudo install -m 0644 -- "$BACKUP_DIR/views/widget.view.php" "$MODULE_DIR/views/widget.view.php"
php -l "$MODULE_DIR/views/widget.view.php"
```

Then reload the dashboard. Do not restart the Zabbix server for this frontend-only view change.
