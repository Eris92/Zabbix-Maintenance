# Hosts in Maintenance — Zabbix dashboard widget

Version **1.3.0**, based on the deployed module provided by the user. No maintenance changes or database writes.

## Dashboard

- Displays only **currently running executions of maintenance Periods**, not definitions whose outer Active since / Active till date range is current. Includes System entries.
- Columns: **Host/Group**, **Link**, **Description**, **Author**, **Start**, **Stop**, **Pozostalo**.
- Start and Stop indicate the **current schedule occurrence**, not outer activation dates.
- Live search for configured hosts, hosts **inside assigned groups**, groups, maintenance names, descriptions and authors. Search is case-insensitive and retained across widget refreshes.
- Counters: **Maintenance** counts unique IDs, **Hosty** counts unique affected host IDs (including group members; no double counting between overlapping groups or maintenance entries). Counters respect the search filter. For a matching group row, Hosty counts the hosts affected by the group, not just the matched substring.
- **Pozostalo** counts down once a second in the browser. Green when 30 minutes or longer remain, red below 30 minutes. Expired rows vanish and counters adjust.
- Widget data refreshes every 60 seconds; the countdown updates independently each second while the dashboard page is active.

## Schedule engine

The widget requests maintenance definitions with selectTimeperiods, selectHosts and selectHostGroups and locally evaluates the actual time period schedule. Supported periods:

- One-time
- Daily with every-N-days recurrence and overnight windows
- Weekly with every-N-weeks recurrence and day-of-week masks
- Monthly by day-of-month or selected weekday occurrences (first/second/third/fourth/last)
- Multiple simultaneous periods; their running window is combined
- Outer active_since/active_till boundaries; duration in elapsed seconds

The widget deliberately does not filter solely on host.maintenance_status: that can expose just one selected maintenance ID per host and conceal other concurrent maintenance definitions.

For active definitions assigned to groups, a **single** read-only host.get query expands all relevant group memberships. Host IDs are deduplicated for counters and host names added to search text. Exclusion of the old placeholder group name Pusta grupa is preserved.

## Timezone

The schedule recurrence calendar is based on the **Zabbix server OS timezone**. By default the widget uses the PHP frontend timezone. If server and PHP use different timezones, copy HostsInMaintenance/config.example.php to HostsInMaintenance/config.php and set schedule_timezone (for example Europe/Warsaw) to the timezone on the Zabbix **server**, not the browser. config.php is gitignored. Start and Stop are displayed in the configured Zabbix frontend user timezone.

## Operational notes

- Period windows are calculated from configuration and may differ briefly from the Zabbix server's asynchronously updated host maintenance status at transition boundaries.
- host.get permission is required for accurate group membership/host counts. Results are limited to hosts readable by the viewer's Zabbix role.
- Searching for a host inside a group shows the group's row and its impacted host count; it does not generate per-host rows for every group member.
- Ambiguous repeated local hours during autumn DST changes should be checked on the target server if maintenance is scheduled exactly within the repeated hour.
- Automatic tests use mocked APIs; production integration needs verification after rollout.

## Files

- HostsInMaintenance/manifest.json — module and asset registration.
- HostsInMaintenance/views/widget.view.php — view, API data, table and row metadata.
- HostsInMaintenance/MaintenanceSchedule.php — scheduled window evaluation.
- HostsInMaintenance/assets/js/class.widget.js — countdown, live filter, counters.
- HostsInMaintenance/assets/css/widget.css — scoped styles.
- HostsInMaintenance/config.example.php — optional server timezone override.
- tests/widget_test.php and tests/widget_js_test.js — regression suites.

See [Deployment and rollback](docs/DEPLOYMENT.md).

## Sources

- [Zabbix maintenance.get](https://www.zabbix.com/documentation/7.0/en/manual/api/reference/maintenance/get)
- [Zabbix host.get](https://www.zabbix.com/documentation/7.0/en/manual/api/reference/host/get)
- [Custom widget JS/assets](https://www.zabbix.com/documentation/7.0/en/devel/modules/tutorials/widget)
- [Zabbix core maintenance scheduler](https://github.com/zabbix/zabbix/blob/release/7.0/src/libs/zbxcacheconfig/dbconfig_maintenance.c)
