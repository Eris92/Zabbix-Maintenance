# Hosts in Maintenance — Zabbix dashboard widget

Version **1.1.0**. Reconstructed from the user's server archive (the archive contained exactly `manifest.json` and `views/widget.view.php`).

## Behaviour

The widget shows only maintenances currently **effective on at least one accessible host**, retaining all original columns:

- Host/Group — one row per configured host or host group
- Link — HTTP/HTTPS URLs extracted from the description
- Description — descriptive text
- Author — prefix of maintenance name before the first hyphen

The original `System` author exclusion, `Pusta grupa` exclusion and host/group name deduplication remain. Empty dashboard: **No active maintenances.**

## Root cause and fix

The previous implementation passed `active_since` / `active_till` as top-level arguments to `maintenance.get`. Those arguments are **not supported** as range filters, so Zabbix returned all maintenance configurations.

Version 1.1.0 first calls `host.get` with `filter.maintenance_status = 1`; the Zabbix server calculates this effective status from the true schedules (including recurring periods). Only the returned `maintenanceid` values are sent to `maintenance.get`. We also validate the outer window `[active_since, active_till)` as a stale-state safeguard.

Host groups are read via `selectHostGroups` instead of direct SQL. If there are no effective maintenances, the widget does not make an unrestricted API query.

## Installation

See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for backup, installation, verification and rollback steps.

## Caveats

- Host maintenance state is updated asynchronously by the Zabbix server timer, not necessarily at the exact second a period changes.
- Each host exposes one current `maintenanceid`; with overlapping maintenances, the widget shows only IDs selected as effective by the server.
- Maintenances with no accessible host currently in maintenance do not appear.
- The Zabbix maintenance object has no independent enabled/disabled flag. Here, inactive means *not currently in effect on a visible host*.
- CLI tests use mocks. Integration on the target Zabbix frontend is not yet verified.

## Reference documentation

- [Zabbix maintenance.get](https://www.zabbix.com/documentation/7.0/en/manual/api/reference/maintenance/get)
- [Zabbix host object](https://www.zabbix.com/documentation/7.0/en/manual/api/reference/host/object)
- [Zabbix maintenance periods](https://www.zabbix.com/documentation/7.0/en/manual/maintenance)
- [Zabbix widget tutorial](https://www.zabbix.com/documentation/7.0/en/devel/modules/tutorials/widget)
