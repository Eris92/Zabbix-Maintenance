# Changelog

## 1.3.0 — 2026-11-04

- Live search by host, hosts inside assigned groups, group, maintenance name, description, and author.
- Added counters for visible unique maintenance IDs and affected host IDs. One API query expands all relevant groups.
- Added Pozostalo countdown: green >= 30 min, red < 30 min. Expired rows are hidden instantly on the client.
- Added manifest-registered JS class and scoped CSS, with tests, deployment, rollback documentation.
- Preserved actual Period Start/Stop, System support, description links and deduplication.

## 1.2.0 — 2026-11-04

- Evaluate recurring Periods rather than outer maintenance Active range.
- Show System entries only during actual scheduled occurrences.
- Add Start/Stop columns and optional Zabbix server timezone override.

## 1.1.0 — 2026-11-04

- Initial host maintenance state filtering and API group retrieval.

## 1.0.0 — Server snapshot

- Original module recovered from the uploaded archive.
