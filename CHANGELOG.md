# Changelog

All notable changes to RQTranslate are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the
project uses [Semantic Versioning](https://semver.org/).

Each release needs a section here before its tag is pushed: the release workflow
fails without one and uses the section as release notes.

## [Unreleased]

## [2.0.1] - 2026-12-06

### Added

- `/rq-register-server status` shows the RQTranslate version. The version is also printed by
  `php rqtranslate help` and logged on start. Release packages carry it in a `VERSION` file.

## [2.0.0] - 2026-12-06

RQTranslate now runs on plain [DiscordPHP](https://github.com/discord-php/DiscordPHP)
instead of the Laracord framework. Laracord pinned Laravel 11, which no longer receives security fixes.

### Upgrading from 1.x

1. Make sure the server runs **PHP 8.3 or newer**.
2. Download `rqtranslate-v2.0.0.tar.gz` or `.zip` from the release and extract it over
   your installation (it contains `vendor/`). Alternatively run `git pull` and `composer install --no-dev`.
3. Start the bot as before. Your `.env`, the SQLite database and the cron scripts keep working.
   Pending migrations run automatically on start.

### Changed

- **Breaking:** requires PHP 8.3+.
- **Breaking:** Laracord/Laravel Zero commands (`app:build`, `bot:admin`, `tinker`, …), the
  `laracord` binary and the `!help` prefix command are removed. `php rqtranslate` starts the bot,
  `php rqtranslate migrate` runs migrations.
- Slash commands are synchronized with Discord in a single request on start.
- Database migrations run automatically when the bot starts.
- `DISCORD_APPLICATION_ID` is now optional (only needed for the invite link).
- DeepL SDK switched to `deepl/deepl-php` 2.0, since the old package name is abandoned.
- All dependencies updated (DiscordPHP 10.74, Illuminate 13).

### Fixed

- Autotranslate to Ukrainian failed: the `ua` choice is now sent to DeepL as `UK`.
- Reacting with the flag of a message's own language no longer produces a "translation".
- "Server not registered" and "missing permissions" notices are shown privately to the user
  instead of being posted in the channel. The slash command no longer ends with "The application did not respond".
- Messages without text (only images, embeds or stickers) no longer cause errors.
- DeepL errors in autotranslate mode are logged instead of interrupting the handler.
- `rqtranslate` and the `linux-bot/` scripts are executable after checkout or extraction.

### Added

- Release packages with all dependencies, built by GitHub Actions for every version tag.
- Unit tests, Laravel Pint and a CI workflow on PHP 8.3 to 8.5.
- Documentation of the architecture and how to add commands and listeners.

## 1.x (Laracord based)

- **1.2.1** (2026-02-20): translations keep Discord Markdown, long messages are split.
- **1.2** (2026-02-20): cron scripts moved to `linux-bot/`.
- **1.1.1** (2026-02-18): simplified logging.
- **1.1** (2026-02-18): error handling, checks whether target channels are writable, documentation.
- **1.0.1** (2026-02-17): small fix.
- **1.0** (2026-02-17): first production-ready version.

[Unreleased]: https://github.com/chrRtg/rqtranslate/compare/v2.0.1...HEAD
[2.0.1]: https://github.com/chrRtg/rqtranslate/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/chrRtg/rqtranslate/releases/tag/v2.0.0
