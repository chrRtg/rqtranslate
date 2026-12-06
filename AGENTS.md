# AGENTS.md — rqtranslate

Guidance for AI coding agents (and humans) working on this repository.
It records what the application does, how it is built, and **why** things are
the way they are. Update the "Decisions" section whenever you make a
non-obvious choice.

## Purpose

Discord bot that translates messages with the DeepL API, in two modes per channel:

1. **Translate by reaction** (`/rq-channel-translate on`): a user reacts to a
   message with a flag emoji, and the bot replies to that message with the translation.
2. **Autotranslate** (`/rq-channel-translate auto`): every new message in the
   source channel is translated and posted to a target channel.

Only **registered guilds** may use the bot. A guild registers itself with
`/rq-register-server register rq-key:<REGISTER_TOKEN>`.

The repository is public and also serves as a readable example of a plain
DiscordPHP bot. Keep the code small, explicit and well commented.

## Stack

| Component | Constraint | Notes |
|---|---|---|
| PHP | `^8.3` (prod: 8.4, local WSL: 8.3, CI: 8.3–8.5) | Illuminate 13 requires 8.3 |
| team-reflex/discord-php | `^10.74` | Gateway + REST. Needs ≥10.60 for `bulkOverwrite()` |
| illuminate/database + filesystem | `^13.0` | Eloquent standalone (Capsule) + Laravel `Migrator` |
| deepl/deepl-php | `^2.0` | `DeepLClient`. Uses Guzzle as its PSR-18 client |
| guzzlehttp/guzzle | `^7.10` | 8.x is blocked: the DiscordPHP stack still needs `guzzlehttp/psr7` 2.x |
| league/commonmark | `^2.10` | Discord Markdown → HTML before translation |
| league/html-to-markdown | `^5.2` | DeepL HTML → Discord Markdown after translation |
| vlucas/phpdotenv | `^5.6` | `.env` loading. Read values with `env()` (illuminate/support helper) |
| monolog/monolog | `^3.9` | Logs to stdout, which the cron scripts redirect to `bot.log` |
| phpunit/phpunit (dev) | `^12.0` | Unit tests |
| laravel/pint (dev) | `^1.32` | Code style. CI fails on violations |
| SQLite | | Git-ignored database file |

`php-http/discovery` is disabled as a Composer plugin on purpose. Otherwise it
silently adds an HTTP client package to `composer.json`.

## Layout

```
rqtranslate                         CLI entry: (no arg) | bot:boot | migrate | help
app/
  Application.php                   bootstrap: .env, Monolog, Capsule, Migrator, CLI dispatch
  Bot.php                           DiscordPHP client, COMMANDS + LISTENERS lists, command sync
  Discord/SlashCommand.php          base: $name/$description/$options, definition(), handle(), reply()
  Discord/EventListener.php         base: $event, __invoke → handle(...$args), logs exceptions
  Discord/CommandOptions.php        sub command + dot-notation values from interaction options
  Discord/Messages.php              notice() = green embed with bot as author, text() = plain
  Events/MessageSent.php            MESSAGE_CREATE → autotranslate mode
  Events/MessageTranslateByIcon.php MESSAGE_REACTION_ADD → reaction mode, flag→language map
  Models/GuildRegistered.php        table guild_registereds (guild_id unique)
  Models/ChannelTranslate.php       table channel_translates (guild_id+channel_id unique)
  Services/DeeplTranslate.php       DeepL wrapper, language aliases, same-language check
  Services/DiscordTools.php         splitMarkdown(): chunks ≤1900 chars, repairs open markers
  SlashCommands/RQRegisterServer.php   /rq-register-server (register|status|usage)
  SlashCommands/RqChannelTranslate.php /rq-channel-translate (status|on|off|auto)
  Traits/HandlesMessageDispatchErrors.php safeMessageDispatch(), notify(), error logging
  Traits/CheckServerPermission.php        isDiscordAllowed(): guild registered?
  Traits/CheckBotChannelWritePermission.php bot has View Channel + Send Messages?
database/migrations/                Laravel-style migrations
tests/Unit/                         PHPUnit (no Discord/DeepL calls)
linux-bot/                          run/check/stop scripts for cron-based hosting
.github/workflows/ci.yml            Pint, PHPUnit, composer audit on PHP 8.3/8.4/8.5
.github/workflows/release.yml       on tag vX.Y.Z: test, build package, publish GitHub release
CHANGELOG.md                        Keep a Changelog; source of the release notes
```

## Data model

- `guild_registereds`: `id`, `guild_id` (unique), timestamps. A row means the guild may use the bot.
- `channel_translates`: `id`, `guild_id`, `channel_id`, `target_channel_id`,
  `target_language` (default `DE`), `autotranslate` (bool), timestamps; unique (`guild_id`, `channel_id`).
  - `autotranslate = false` → reaction mode (`target_channel_id` = source channel, language unused).
  - `autotranslate = true` → autotranslate to `target_channel_id` / `target_language`.
  - No row → translation disabled (`off` deletes the row).
  - `target_language` stores what the user picked (e.g. `UA`). `DeeplTranslate::normalizeLanguage()`
    maps it to DeepL's code at translation time.
- `migrations`: the standard Laravel table. Old databases still list the removed
  `users` / `personal_access_tokens` migrations, and their tables stay unused.

## Runtime flow

**Start** (`php rqtranslate`): load `.env` → check required keys → create the SQLite
file if missing → run pending migrations → connect to Discord. On `init`: register
`listenCommand` handlers, sync commands via `application->commands->bulkOverwrite()`,
attach listeners.

**Autotranslate** (`MessageSent`): ignore own messages (`author->id === $discord->id`)
→ guild registered? → `channel_translates` row with `autotranslate=true`? → skip empty
content → translate → Markdown → split → send each chunk to the target channel as
content plus an embed "Autotranslated from #channel".

**Reaction** (`MessageTranslateByIcon`): ignore own reactions → guild registered? →
skip if the channel is in autotranslate mode → map flag to a language → fetch the message →
skip empty content → translate → skip if `isSameLanguage(detected, target)` →
reply with plain text chunks.

Note: reaction mode does **not** check for a `channel_translates` row. Any
registered guild gets reaction translation in every channel unless that channel is
in autotranslate mode.

## Configuration (.env)

Required: `DISCORD_TOKEN`, `DEEPL_API_KEY`, `REGISTER_TOKEN`.
Optional: `DISCORD_APPLICATION_ID` (invite link only), `APP_ENV`, `DB_DATABASE`, `LOG_LEVEL`.
`.env` and `.env.prod` are git-ignored and contain secrets: never commit or print them.
`.env` belongs to a separate **dev bot application** (`RQTranslate-dev`), `.env.prod` to the production bot.

Discord privileged intents needed: **Message Content**, **Server Members**.
Invite permissions integer: `281600`.

## Development

- Development happens in WSL Ubuntu. On Windows the repo lives on `W:` =
  `\\wsl.localhost\Ubuntu`, which is `/home/chr/rqtranslate` inside WSL. Composer
  is only installed in WSL. From Git Bash on Windows use
  `MSYS_NO_PATHCONV=1 wsl.exe -d Ubuntu --cd /home/chr -- bash -c 'cd /home/chr/rqtranslate && …'`.
  `wsl.exe` passes the command through another shell, so `$VAR` and `$?` get expanded
  too early. For anything non-trivial, write a script file and run it with `bash`.
- Pushing needs the SSH key in WSL (it has a passphrase, so no agent means no push from tools).
  Alternative without the key: `git -c credential.helper= -c 'credential.helper=!gh auth git-credential' push https://github.com/chrRtg/rqtranslate.git <branch>`
  (`gh` is installed and logged in inside WSL).
- Git for Windows cannot see Unix exec bits on the `W:` share, so the local repo has
  `core.fileMode=false`. Change exec bits only with `git update-index --chmod=+x` or from WSL git.
- `composer test`, `composer lint`, `composer format`.
- Manual check without Discord: create `new App\Application($basePath)` in a throwaway
  script (loads `.env`), then call `App\Services\DeeplTranslate`.
- Boot check: `timeout -s INT 30 php rqtranslate` with the **dev** `.env`. Look for
  "Logged in as" and "Synchronized 2 slash command(s)".
- Commits: Conventional Commits (`feat:`, `fix:`, `chore(deps):`, `refactor!:` …).

## Releases

- Versioning: SemVer, tags `vX.Y.Z` (pre-releases `vX.Y.Z-rc.N`). The old local tags
  `V1.0`, `1.01`, `V1.2.1` … are inconsistent and were never pushed; ignore them.
- To release: move `## [Unreleased]` entries in `CHANGELOG.md` into `## [X.Y.Z] - date`,
  merge to `main`, then `git tag vX.Y.Z && git push origin vX.Y.Z`.
- `release.yml` fails if the changelog section is missing. It tests on PHP 8.3 (lowest supported),
  builds `rqtranslate-vX.Y.Z.tar.gz`/`.zip` (top folder `rqtranslate/`) from
  `git archive` + `composer install --no-dev --optimize-autoloader`, smoke-tests
  `php rqtranslate help`, and publishes the release with `SHA256SUMS`.
- Package contents are controlled by `export-ignore` in `.gitattributes`. A new dev-only
  file (tooling config, test fixtures) must be added there. Runtime files must not be.
- The package never contains `.env`, `*.sqlite` or logs, so users can extract it over an installation.
- The build writes the version (tag without `v`) to `VERSION` in the package. `App\Version::current()`
  reads it, falls back to `git describe --tags --always --dirty` in a checkout, else `dev`. It is
  shown by `/rq-register-server status`, `php rqtranslate help` and logged on start. `/VERSION` is gitignored.

## Contributor guardrails

- Prefer focused edits and avoid broad refactors.
- Keep slash command names, option names and choice values backward compatible: they are
  stored in Discord and, for `language`, in the database.
- New commands and listeners extend the base classes and are added to `Bot::COMMANDS` /
  `Bot::LISTENERS` explicitly. Don't add auto-discovery.
- Wrap every Discord send/reply in `safeMessageDispatch()` (or use `reply()` / `notify()`).
- Answer every interaction. Interactions have no `reply()`: use `respondWithMessage()`
  (done by `reply()`/`notify()`).
- Always guard against the bot reacting to itself, to avoid infinite loops.
- Never pass empty text to DeepL (deepl-php 2 throws).
- Keep pure logic (parsing, splitting, language handling) testable without Discord,
  and add unit tests for it.
- Validate both translation modes on the dev bot before merging.
- Add user-visible changes to `## [Unreleased]` in `CHANGELOG.md` in the same PR.
- Keep `rqtranslate` and `linux-bot/*.sh` executable in git (`git update-index --chmod=+x`).

## Decisions

Newest first. Add new entries at the top.

### 2026-12 — Release packages (branch `ci/release-workflow`)
- **GitHub Releases with a ready-to-run archive incl. `vendor/`**, built by Actions on tag push.
  The production host is a restricted cron host. Users should not need Composer or Git there.
- **Not chosen:** PHAR (config, DB, migrations and cron scripts would still live outside it,
  and paths inside a PHAR are fragile), and a Docker image (useless on the cron host, can be added later).
  Packagist (`composer create-project`) is a possible addition and needs no code change.
- Release notes come from `CHANGELOG.md` rather than generated commit lists, so breaking
  changes and upgrade steps are written for operators.
- First release of the DiscordPHP version is **v2.0.0** (breaking: PHP 8.3, Laracord commands removed).
- The executable bit was missing in git for `rqtranslate` and `linux-bot/*.sh` and has been fixed.

### 2026-12 — Replace Laracord with plain DiscordPHP (branch `feat/discordphp`)
- **Why:** Laracord's latest stable release (2.5.2, Jan 2025) pins Laravel/Illuminate 11,
  which has been EOL since March 2026. Development continues only sporadically on `next`
  (unreleased). DiscordPHP itself is very active (10.74 in Dec 2026). The bot uses only a
  small part of Laracord, and the replacement is about 600 lines of glue code including comments.
- **No other framework:** alternatives were checked in Dec 2026. Fenrir is a lower-level wrapper,
  Hephaestus is an educational project, and nwilging/laravel-discord-bot only sends messages.
  None of them is a better base than DiscordPHP directly.
- **Eloquent kept** (standalone, Illuminate 13) so the models, migrations and the existing
  SQLite databases (incl. the Laravel `migrations` table) carry over unchanged. DB path defaults
  mirror Laracord: `APP_ENV=production` → `./database.sqlite`, else `./database/database.sqlite`.
- **Migrations run automatically on start**, because the cron-based production host has no
  deployment step that could run them.
- **Command sync via `bulkOverwrite()`** (one idempotent PUT) instead of Laracord's
  cache + diff logic. It also removes stale commands.
- **Explicit `COMMANDS`/`LISTENERS` lists** instead of directory scanning: easier to read for
  people using the repo as an example.
- **Same look as before:** command replies are green embeds with the bot as author
  (`Messages::notice`). Reaction translations are plain replies. Autotranslations are
  content plus a header embed.
- **Bot identity via `$discord->id`** instead of `DISCORD_APPLICATION_ID`, which is now optional.
- **Voice client disabled** (`disableVoiceClient`): it is unused, and DiscordPHP otherwise
  logs a libdave error on every start.
- Removed: Laracord `User` model, `users`/`personal_access_tokens` migrations, `config/`,
  `bootstrap/`, `box.json` (PHAR build), the `laracord` binary and the `!help` prefix command.
- **Fixed along the way:** `ua` → DeepL `UK`. The same-language check compared `de` with `DE` and never matched.
  "Not registered" and "missing permission" notices to interactions were posted publicly
  and left the interaction unanswered. DeepL errors in autotranslate were uncaught.
- Added PHPUnit tests, Pint formatting and a GitHub Actions CI workflow.

### 2026-12 — Dependency update (branch `chore/update-dependencies`)
- **DeepL SDK: `deeplcom/deepl-php` 1.16 → `deepl/deepl-php` 2.0.** The old package
  name is abandoned. Consequences in code:
  - `DeepL\Translator` was removed, so the code uses `DeepL\DeepLClient`.
  - Unknown option keys now throw, and values are sent verbatim, so options use
    `TranslateTextOptions::*`, `SentenceSplittingMode::NO_NEWLINES` and `Formality::LESS`.
  - Empty texts throw `InvalidArgumentException` before any request, so both
    event handlers return early when `trim($message->content) === ''`
    (attachment-, embed- or sticker-only messages).
  - `Usage::$character` is unchanged, so `/rq-register-server usage` needed no change.
- **Laracord stays on 2.5.2 and Illuminate on 11.x.** 2.5.2 is the latest stable
  Laracord release, and it requires `illuminate/* ^11` and `laravel-zero/framework ^11`.
  Laravel 11 no longer receives security fixes (EOL March 2026). Moving to 12/13 requires a
  new Laracord major (only `dev-next` exists). Revisit when one is released and do not
  pin to dev branches.
- Constraints in `composer.json` were bumped to the installed versions (`composer bump`).
- `agent.md` was renamed to `AGENTS.md` (the common convention for agent instruction files).

### 2026-02 — Initial design
- **Laracord** (Laravel Zero + DiscordPHP) was chosen for slash command and event
  scaffolding plus Eloquent/SQLite out of the box.
- **Registration token gate** (`REGISTER_TOKEN`) instead of a public bot. This limits
  DeepL quota usage to known guilds.
- **Markdown → HTML → DeepL (`tag_handling=html`) → Markdown.** DeepL keeps
  HTML tags intact much better than raw Markdown markers. `html_input: strip` and
  `allow_unsafe_links: false` prevent HTML injection from user messages.
- **`formality = less`** for languages that support it (DE, PL, FR, IT, ES), because the
  casual chat tone fits Discord.
- **`split_sentences = nonewlines`** to keep line structure intact.
- **Chunk limit 1900** (Discord limit 2000) leaves room for headers and repaired
  closing markers. Splitting prefers paragraph boundaries and keeps headers together
  with their first paragraph.
- **Reaction mode skips when the detected source language equals the target**, so the bot doesn't post a pointless "translation".
- **Reaction translation is disabled in autotranslate channels** to avoid double output.
- **Cron watchdog scripts** (`linux-bot/`) instead of systemd/supervisor, because the
  production host is a restricted shared server. It uses PHP 8.4 at `/usr/bin/php8.4`.
- **Bot self-detection via `DISCORD_APPLICATION_ID`.** This relies on bot user id ==
  application id, which is true for bots created after 2019.


## Known issues / ideas

- `MessageSent` / `MessageTranslateByIcon` call DeepL synchronously inside the event loop.
  A slow DeepL response blocks the bot for that time. An async HTTP client would fix it.
- Ideas: more languages and flags, per-guild usage statistics, an `/rq-translate` message context menu.
