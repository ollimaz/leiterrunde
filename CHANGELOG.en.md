# Changelog

What is new for the people using this app. Older versions: https://github.com/ollimaz/leiterrunde/releases

## 0.0.24 – 2027-01-02

### Added

- **Dates:** The new menu item "Dates" shows everything coming up, as a list or by month. A date can repeat, for example on the last Tuesday of every month. Single days can be moved or cancelled, with a note.
- **Invitations and answers:** Invite everybody or only some: by name, role or status. If you want, people answer with yes, maybe or no. You see who is coming, who has not answered yet, and can send a reminder. Your next dates are also on the overview.
- **Rooms and cars:** Enter your group rooms and cars once. Everybody in the team can book them, and the app refuses a double booking. Under Settings > Permissions you decide who may book and who manages the calendar.
- **Overlaps:** If two dates are at the same time, or need the same room or car, the app warns you while you enter them and names the other date. You also see it in the list, by month and on the date itself.
- **In your Nextcloud calendar:** Two calendars appear there on their own: "Leiterrunde: my dates" with what you are invited to, and "Leiterrunde: other dates" with the rest, which you tick if you want it. With both switched on, you see everything once. They also reach your phone if it is connected to your Nextcloud calendar.

### Fixed

- **Prices no longer change while scrolling:** in all Leiterrunde apps, turning the mouse wheel over a selected number field now scrolls the page instead of changing the number.

### After the update

- The dates you entered in the events app are taken over. Only the people who could see them there see them here. Update the events app to 0.0.60 as well.

## 0.0.19 – 2027-01-02

### Changed

- **Time needed as bars:** in the task list, rising bars like the reception of a phone show how much time a task takes. One bar means little, three mean a lot.
- **Short view:** without "Show details", only the tasks and the people are left, also in print.

## 0.0.18 – 2027-01-01

### Added

- **Task list:** The new menu item "Tasks" shows who does what in the team, with an explanation, the time needed and the number of people for each task. Paste your existing list from Excel, or start from last year's list. Everything can be changed: sections, order, tasks and numbers.
- **Assign in turn:** Pass one laptop around. Everybody picks their name and takes on tasks. Or allow people to choose tasks themselves with their own account.
- **Names in texts:** A task can have a placeholder such as `{vorstand}`. The privacy notice in the events app then always shows the current names (events app 0.0.54 or newer). Only people who manage the task lists can assign such a task.
- **Nextcloud group per task:** Whoever has the task in the current list is in the group, and leaves it when they give the task back. Nextcloud administrators choose the group. This needs a linked account.
- **Folder per task:** One click creates a folder in your team folder for every task. The list links to it, and next year's list keeps it.

## 0.0.17 – 2026-12-29

### Added

- **Groups follow the status:** Under Settings > Person statuses, Nextcloud administrators can choose the Nextcloud groups for each status. A person is in these groups while they have the status. When it changes, the app adds and removes groups on its own, and groups that both statuses have stay. This also works when archiving, importing from CSV or linking an account. The change log of the person shows it.

## 0.0.16 – 2026-12-25

### Changed

- **Settings in one place:** Person columns, statuses, matching accounts and the CSV import are now in the new menu item “Settings” instead of the “Actions” menu of the people.
- **Birthdays with the people:** Birthdays are now a second view under “People”.
- Old links and bookmarks keep working.

### Fixed

- Installing the app on a completely new Nextcloud 29, 30, 31 or 32 works now. Until now it stopped with an error. Existing installations were not affected.
