# Changelog

All notable changes to Update Sentinel are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versions follow [Semantic Versioning](https://semver.org/).

## [1.0.3] - 2026-12-05

### Changed
- Backend help texts rewritten: step-by-step instructions, complete examples to copy, every option explained with default value and range (English and German).
- New instruction box at the top of the task parameters, including the UTC trap for the execution time (summer/winter time).

## [1.0.2] - 2026-12-03

### Fixed
- Joomla 5.4: scheduled tasks stopped with a fatal error ("LanguageFactoryAwareTrait not found") as soon as Update Sentinel was installed - this trait exists only in Joomla 6. Update Sentinel now works the same on Joomla 5.4 and 6.

### Added
- DISCLAIMER.txt with a reference to the license and liability terms.

## [1.0.1] - 2026-12-02

### Added
- Update server: Joomla now offers new versions of Update Sentinel under System → Update → Extensions.
- Changelog link in the extension manager.

### Changed
- Author URL is now https://ssk-extensions.de.

## [1.0.0] - 2026-12-02

First public community edition.

### Added
- Scheduled task routine `updatesentinel.check` ("Update Sentinel: check for updates") for Joomla 5.x / 6.x.
- Fresh query of all enabled update sites on every run (core and extensions), respecting Joomla's minimum stability settings; unreachable update sites are reported as warnings instead of aborting the run.
- HTML + plain-text report mail with installed/new versions, update identifiers and direct links to the update screens (administrator login URL plugins are supported).
- Options: recipients, excluded extensions (stable identifiers), excluded versions (`element:version`), send when everything is up to date, subject prefix, site address for links.
- Option **Mail language** (site default language, any installed administrator language; falls back to en-GB when no translation exists).
- Option **Mark as high priority** (default: No).
- Option **Signature** (optional plain text appended to every mail).
- Language files en-GB and de-DE.
- Package install script: enables the plugin, creates a daily scheduled task (07:00 site time) on first install and explains how to trigger the Joomla scheduler (CLI or Web Cron). Scheduler settings are not changed.
- Uninstall removes only the plugin's own scheduled tasks.
