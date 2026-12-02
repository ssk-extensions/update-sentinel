# Update Sentinel

**A Joomla 5 / 6 scheduled-task plugin that keeps reminding you of pending updates - for Joomla core *and* every installed extension - until they are installed.**

Update Sentinel runs as a normal Joomla *Scheduled Task*. On every run it freshly queries all enabled update sites, collects every pending update (core, components, plugins, modules, templates, languages, packages, libraries, files) and e-mails a clear report with direct links to the update screens. If nothing is pending, it stays silent (unless you ask for a "sign of life" mail).

German documentation: [LIESMICH.md](LIESMICH.md)

---

## Features

- Checks **Joomla core and all extensions** in one run - no more logging in to find out that something is outdated.
- **Fresh data on every run**: every enabled update site is queried without cache. The minimum stability configured in Joomla is respected (*Joomla Update* options for the core, *Extensions: Install* options for extensions).
- **Robust**: an unreachable or broken update site does not abort the run; it is listed as a warning in the mail ("an update may be missing here").
- **Reminds until done**: the mail is sent again on every run as long as updates are pending.
- **Exclusions**
  - *Excluded extensions*: never report a given extension (or the Joomla core).
  - *Excluded versions*: skip one specific version (`element:version`); as soon as an even newer version appears, reminders start again.
  - Exclusions use a stable identifier (`type:element:folder:client`) instead of database IDs, so settings survive reinstalls and can be copied between staging and live sites.
- **HTML + plain-text mail** with a table of updates (installed → new), the identifier of each update and direct links to *System → Update → Extensions* and *System → Update → Joomla*. Administrator protection plugins can add their secret URL parameters to the links (`onBuildAdministratorLoginURL`), just like Joomla core does.
- **Mail language** selectable per task (default: site default language, fallback en-GB). Ships with **English (en-GB)** and **German (de-DE)**.
- Optional **signature**, optional **high-priority** flag, configurable **subject prefix**, multiple **recipients**.
- On first install the scheduled task is **created automatically** (daily, 07:00 site time) - nothing else on the site is changed.
- Clean uninstall: removes the plugin and **only its own** scheduled tasks.

## Requirements

- Joomla **5.x** or **6.x**
- PHP **8.1** or newer
- A working mail configuration (*System → Global Configuration → Server → Mail*)
- A trigger for the Joomla scheduler (see [Running the scheduler](#running-the-scheduler-important))

## Installation

1. Download `pkg_updatesentinel-1.0.1.zip` from https://ssk-extensions.de/extensions/update-sentinel.
2. In the administrator go to *System → Install → Extensions* and upload the package.
3. The installer
   - enables the plugin *Task - Update Sentinel*,
   - creates a scheduled task **"Update Sentinel"** (daily at 07:00 site time, stored in UTC as Joomla does; recipient = the site's sender address),
   - shows a hint on how to run the scheduler reliably.
4. Open *System → Scheduled Tasks → Update Sentinel*, check the options and run the task once with **Run Test**.

Updating the package never touches an existing task or its settings.

## Configuration

All options are found in the task: *System → Scheduled Tasks → Update Sentinel* → tab *Task parameters* (time and interval under *Execution Rule*; note that the execution time is UTC).

| Option | Default | Description |
|---|---|---|
| **E-mail recipients** | site sender address | One or more addresses, separated by commas. Invalid addresses are skipped and logged. Empty = the "From" address of the Global Configuration. |
| **Excluded extensions** | none | Multi-select of installed extensions (plus "Joomla itself (Core)"). These are never reported; excluded updates are only counted in the mail. Core extensions only appear in the list while they have an update entry. |
| **Excluded versions** | empty | One `identifier:version` per line, e.g. `com_example:2.5.1` or `joomla:6.2.1`. The identifier is printed next to each update in the mail. Lines starting with `#` are comments. A newer version than the excluded one is reported again. |
| **Also send e-mail when everything is up to date** | No | Yes = a mail on every run ("sign of life"), even when nothing is pending. |
| **Subject prefix** | `[Site name]` | Text in front of the subject, e.g. `[Production]`. |
| **Site address (for links)** | automatic | Home page URL used to build the links in the mail. Fill it in when the task runs via CLI, because Joomla does not know the site URL there. |
| **Mail language** | Site default language | Any installed administrator language. If the plugin has no translation for it, the mail is sent in English (en-GB). |
| **Mark as high priority** | No | Yes = while updates are pending the mail carries `X-Priority: 1` and `Importance: High`. "All up to date" mails are never flagged. |
| **Signature** | empty | Optional plain text appended to every mail (text part after `-- `, HTML part with line breaks). HTML is shown as text, not interpreted. |

The task's own *Notifications* (failure mails etc.) are standard Joomla scheduler features and work as usual.

## Running the scheduler (important)

Joomla only executes scheduled tasks when its scheduler is **triggered**. Update Sentinel deliberately does **not** change your scheduler settings. Pick one of these:

1. **Lazy Scheduler** (Joomla default): due tasks run during normal page visits. Fine for busy sites, unreliable on sites with little traffic.
2. **CLI cron job** (recommended), e.g. every 15 minutes:
   ```
   */15 * * * *  php /path/to/joomla/cli/joomla.php scheduler:run
   ```
   Run a single task manually: `php cli/joomla.php scheduler:run --id=<task id>`.
   When using the CLI, set the option *Site address (for links)*.
3. **Web Cron**: enable it under *System → Scheduled Tasks → Options → Web Cron*, then let your hosting control panel or an external cron service call the URL shown there (it contains a secret key).

## Example mail

```
Subject: [My Site] 2 updates waiting to be installed

Hello,

The following updates are waiting to be installed on the site My Site (https://www.example.org/):

- Joomla CMS (Joomla itself): 6.2.0 -> 6.2.1   [Identifier: joomla:6.2.1]
- Example Component (Component): 2.5.0 -> 2.5.1   [Identifier: com_example:2.5.1]

How to install them (make a backup first!):
  Update extensions (System → Update → Extensions): https://www.example.org/administrator/index.php?option=com_installer&view=update
  Update Joomla (System → Update → Joomla): https://www.example.org/administrator/index.php?option=com_joomlaupdate

This e-mail is sent again on every run until the updates are installed.

Attention - these update sites could not be reached, so an update may be missing:
- ...

An update should not be reported? Under System → Scheduled Tasks → "Update Sentinel", select the extension under "Excluded extensions" or enter just this version under "Excluded versions" (the identifier is shown next to the update above).
  https://www.example.org/administrator/index.php?option=com_scheduler&view=tasks

This e-mail was sent automatically by the site My Site (plugin "Update Sentinel").
```

The HTML part shows the same content as a table with clickable links.

## FAQ

**I don't get any mail.**
Check that (a) updates are actually pending (*System → Update → Extensions*, "Check for Updates"), (b) the task is published and the scheduler is triggered (see above), (c) mail sending is enabled in the Global Configuration. The task log (*Scheduled Tasks → Logs*, or `administrator/logs/joomla_scheduler.php`) shows lines like `Check finished: 2 pending update(s), 0 excluded, 2 reported.` Use *Run Test* to execute the task immediately.

**The links in the mail point to the wrong host / to `/`.**
Fill in *Site address (for links)*. This is required for CLI runs.

**An update site is listed as unreachable.**
That site did not answer or returned invalid XML. Other sites are still checked. Fix or disable the update site under *System → Update Sites* if it stays broken.

**I don't want to update an extension right now.**
Exclude only that version (`element:version`) - you will be reminded again when the next version arrives. Exclude the whole extension if you never want reminders for it.

**Can I run several tasks (e.g. different recipients or exclusions)?**
Yes. Create additional tasks of type *Update Sentinel: check for updates*. Uninstalling removes all of them.

**Does it install updates automatically?**
No. It only reports. Installing stays your decision (make a backup first).

**Does it send data anywhere?**
No. It only contacts the update sites that Joomla itself uses and sends mail through your site's mailer.

## Relation to Joomla core

Joomla core ships the task plugin *Update Notification* (`plg_task_updatenotification`), which informs Super Users about new **Joomla core** versions. It does not cover extensions.

Update Sentinel complements it by covering core **and** all extensions, with exclusions, repeated reminders and selectable recipients. The pull request [joomla/joomla-cms#48188 "Extensions Update Notification"](https://github.com/joomla/joomla-cms/pull/48188) discusses bringing extension update notifications into core. Update Sentinel is offered as a working reference and as inspiration for that effort; if core gains equivalent features, this plugin can simply be uninstalled. You may keep the core notification enabled or disable it (Update Sentinel already reports core updates) - just avoid exclusions that hide updates you rely on.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

### 1.0.1 - 2026-12-02
- Update server: Joomla offers new versions automatically.

### 1.0.0 - 2026-12-02
- First public community edition.

## Development

- `php ../ssk-extensions/baukasten/bauen.php .` builds the package plus the update server files (`dist/updates/`); `php ../ssk-extensions/baukasten/pruefen.php .` runs the release checks. The older `php build.php` still builds `dist/pkg_updatesentinel-<version>.zip` (package manifest, install script, LICENSE.txt and the inner plugin zip).
- `tests/run-tests.php` contains integration tests against a **local** Joomla test site with a fake update server (`tests/fake-updates/make.php`) and a sendmail replacement that stores mails as `.eml` files (`tests/mail-capture.php`). See the header of `run-tests.php` for the required setup and environment variables. Never run the tests against a live site.

## License

Copyright (C) 2026 SSK-Extensions (Schule für mittelalterlichen Schwertschaukampf UG).

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version. See [LICENSE.txt](LICENSE.txt).

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. Downloads from ssk-extensions.de are additionally subject to our [License Agreement and Disclaimer](https://ssk-extensions.de/en/license-and-liability) - see [DISCLAIMER.txt](DISCLAIMER.txt). Please back up your website before installing or updating. Security issues: https://ssk-extensions.de/en/security

## Credits

Made by **SSK-Extensions** - https://ssk-extensions.de

Joomla!® is a trademark of Open Source Matters, Inc. This project is not affiliated with or endorsed by the Joomla! Project or Open Source Matters.
