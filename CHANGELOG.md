# WikiHub Changelog

All notable changes to WikiHub are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

---

## [1.1.0] - 2026-03-06

### Added
- Category auto-numbering: positions are computed from display order (no longer stored in titles)
- Licensing system: license key + token required at install, daily background validation
- Update system: owner can check for and apply updates from Settings or the dashboard banner
- `schema_migrations` table tracks applied database migrations
- `reregister.php` utility for re-binding a license after server migration
- `relay/version.php`: version check endpoint with rollout channel support
- `relay/rollout-admin.php`: admin UI for managing release channels and early access keys
- `relay/license-admin.php`: Manage Machines section — deactivate machines, send migration emails

### Changed
- Install wizard now requires Terms of Service, Privacy Policy, and EULA acceptance before setup
- Install wizard now requires a valid license key and token before setup proceeds
- Category titles no longer store number prefixes in the database

### Migration Notes
Run `v1.1.0.sql` to strip legacy number prefixes from existing category titles:
```sql
UPDATE categories
SET title = REGEXP_REPLACE(title, '^[0-9]+\\.\\s+', '')
WHERE title REGEXP '^[0-9]+\\. ';
```

---

## [1.0.0] - 2026-01-01

### Added
- Initial WikiHub release
- Document management with drag-and-drop categories and links
- Google Drive sync
- Role-based access control with custom roles
- Two-factor authentication (TOTP)
- Single-org self-hosted architecture
- Owner, Admin, and custom role support
- WikiHub integration (Google Docs sync)
- Export / Import (JSON)
- Feedback system
- Email notifications via SMTP
