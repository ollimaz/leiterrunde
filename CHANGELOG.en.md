# Changelog

What is new for the people using this app. Older versions: https://github.com/ollimaz/leiterrunde/releases

## 0.0.17 – 2026-12-28

### Added

- **Groups follow the status:** Under Settings > Person statuses, Nextcloud administrators can choose the Nextcloud groups for each status. A person is in these groups while they have the status. When it changes, the app adds and removes groups on its own, and groups that both statuses have stay. This also works when archiving, importing from CSV or linking an account. The change log of the person shows it.

## 0.0.16 – 2026-12-25

### Changed

- **Settings in one place:** Person columns, statuses, matching accounts and the CSV import are now in the new menu item “Settings” instead of the “Actions” menu of the people.
- **Birthdays with the people:** Birthdays are now a second view under “People”.
- Old links and bookmarks keep working.

### Fixed

- Installing the app on a completely new Nextcloud 29, 30, 31 or 32 works now. Until now it stopped with an error. Existing installations were not affected.
