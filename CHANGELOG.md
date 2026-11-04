# Changelog

## 1.1.0 — 2026-11-04

- Hide expired, future, and non-effective maintenance periods on the dashboard.
- Retrieve effective maintenance IDs from host.get (maintenance_status=1).
- Guard against stale status using the maintenance's outer date window.
- Replace direct database group lookup with selectHostGroups API.
- Keep original host/group, link, description, author output and exclusions.
- Add regression tests and deployment/rollback documentation.

## 1.0.0 — Server snapshot

- Original deployed manifest and widget view reconstructed from the provided archive.
