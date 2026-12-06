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

## Stack

| Component | Version (constraint) | Notes |
|---|---|---|
| PHP | `^8.2` (prod: 8.4, local WSL: 8.3) | |
| laracord/framework | `^2.5.2` | Latest stable. Pins Laravel Zero / Illuminate to **11.x** |
| Laravel Zero / Illuminate | 11.x (transitive) | Cannot be raised without a new Laracord major |
| team-reflex/discord-php | 10.x (transitive via Laracord) | |
| deepl/deepl-php | `^2.0` | Was `deeplcom/deepl-php` ^1.16, which is abandoned |
| league/commonmark | `^2.10` | Discord Markdown → HTML before translation |
| league/html-to-markdown | `^5.2` | DeepL HTML → Discord Markdown after translation |
| laravel/pint (dev) | `^1.32` | Formatter. The existing code is **not** Pint-clean yet |
| SQLite | `database.sqlite` (git-ignored) | Eloquent models |

CLI entrypoint: `rqtranslate` (`laracord` is the same file, kept from the skeleton).

## Layout

```
app/
  Bot.php                         Laracord app class (HTTP routes unused)
  Events/MessageSent.php          MESSAGE_CREATE → autotranslate mode
  Events/MessageTranslateByIcon.php MESSAGE_REACTION_ADD → reaction mode, flag→language map
  Models/GuildRegistered.php      table guild_registereds (guild_id unique)
  Models/ChannelTranslate.php     table channel_translates (guild_id+channel_id unique)
  Services/DeeplTranslate.php     DeepL wrapper: Markdown→HTML→DeepL→HTML, usage
  Services/DiscordTools.php       splitMarkdown(): chunks ≤1900 chars, repairs open markers
  SlashCommands/RQRegisterServer.php  /rq-register-server (register|status|usage)
  SlashCommands/RqChannelTranslate.php /rq-channel-translate (status|on|off|auto)
  Traits/CheckServerPermission.php     isDiscordAllowed(): guild registered?
  Traits/CheckBotChannelWritePermission.php  bot has View Channel + Send Messages?
  Traits/HandlesMessageDispatchErrors.php    safeMessageDispatch() wrapper
config/discord.php                intents, admins, prefix, HTTP server
database/migrations/              schema
linux-bot/                        run/check/stop scripts for cron-based hosting
```

## Data model

- `guild_registereds`: `id`, `guild_id` (unique), timestamps. A row means the guild may use the bot.
- `channel_translates`: `id`, `guild_id`, `channel_id`, `target_channel_id`,
  `target_language` (default `DE`), `autotranslate` (bool), timestamps; unique (`guild_id`, `channel_id`).
  - `autotranslate = false` → reaction mode (`target_channel_id` = source channel, language unused).
  - `autotranslate = true` → autotranslate to `target_channel_id` / `target_language`.
  - No row → translation disabled (`off` deletes the row).

## Runtime flow

**Autotranslate** (`MessageSent`): ignore the bot's own messages (author id ==
`DISCORD_APPLICATION_ID`) → guild registered? → `channel_translates` row with
`autotranslate=true`? → skip empty content → `DeeplTranslate::translate()` →
`htmlToDiscordMarkdown()` → `splitMarkdown()` → send each chunk to the target
channel with the header "Autotranslated from #channel".

**Reaction** (`MessageTranslateByIcon`): ignore the bot's own reactions → guild
registered? → skip if the channel is in autotranslate mode → map flag emoji to a DeepL
language → fetch the message → skip empty content → translate → skip if
DeepL detected the same language as the target → reply in chunks.

Note: reaction mode does **not** check for a `channel_translates` row. Any
registered guild gets reaction translation in every channel unless that channel is
in autotranslate mode.

## Configuration (.env)

Required: `DISCORD_TOKEN`, `DISCORD_APPLICATION_ID`, `DEEPL_API_KEY`, `REGISTER_TOKEN`.
Optional: `APP_NAME`, `APP_ENV`, `DISCORD_BOT_DESCRIPTION`, `DISCORD_COMMAND_PREFIX`, `HTTP_SERVER`.
`.env` and `.env.prod` are git-ignored and contain secrets: never commit or print them.

Discord privileged intents needed: **Message Content**, **Server Members**.
Invite permissions integer: `281600`.

## Development

- Development happens in WSL Ubuntu. On Windows the repo lives on `W:` =
  `\\wsl.localhost\Ubuntu`, which is `/home/chr/rqtranslate` inside WSL. Composer
  is only installed in WSL, so run PHP and Composer commands there, e.g.
  `wsl -d Ubuntu --cd /home/chr/rqtranslate -- composer …` (from Git Bash prefix
  `MSYS_NO_PATHCONV=1`).
- Install: `composer install`, `cp .env.example .env`, `php rqtranslate migrate`.
- Run: `php rqtranslate bot:boot`. This connects to Discord with the configured
  token, so don't run it with the production token while the prod bot is running.
- Build PHAR: `php rqtranslate app:build` (config in `box.json`, output in `builds/`).
- No automated tests exist. Verify manually in both translation modes.
  Quick non-Discord check: bootstrap the app in a throwaway PHP script and call
  `App\Services\DeeplTranslate` (`getUsage()`, `translate()`).
- Commits: Conventional Commits (`feat:`, `fix:`, `chore(deps):` …).

## Contributor guardrails

- Prefer focused edits and avoid broad refactors.
- Keep slash command names and option payloads backward compatible: Discord caches registered commands.
- Wrap every Discord message send/reply in `safeMessageDispatch()`.
- Always guard against the bot reacting to itself, to avoid infinite loops.
- Never pass empty text to DeepL (see decisions).
- Validate both translation modes before merging.

## Decisions

Newest first. Add new entries at the top.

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

- `/rq-channel-translate auto` offers Ukrainian as `ua`, but DeepL's code is `UK`
  (the reaction map uses `UK` correctly). Autotranslate to Ukrainian therefore fails
  at DeepL. The fix would map `ua` → `UK` without changing the choice value, to keep
  the command backward compatible.
- `MessageSent` calls DeepL synchronously inside the event loop, and DeepL exceptions are not
  caught there (only Discord I/O is wrapped).
- The code base is not Pint-formatted (`vendor/bin/pint --test` reports style issues).
- Error message in `RqChannelTranslate` refers to `/rq-channel-autotranslate`
  (the actual name is `/rq-channel-translate`).
