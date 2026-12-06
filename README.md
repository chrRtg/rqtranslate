# RQTranslate Discord Bot

RQTranslate is a Discord bot that translates messages with the [DeepL API](https://www.deepl.com/pro-api).
It is written in PHP on top of [DiscordPHP](https://github.com/discord-php/DiscordPHP), without a bot framework.

The code base is small on purpose. It is also meant as a readable example of a DiscordPHP bot with
slash commands, gateway events and an Eloquent database, without a full Laravel application.

## What it does

- **Translate by reaction**: react to a message with a flag emoji, and the bot replies with the translation.
- **Autotranslate**: every message in a channel is translated and posted into another channel.
- Keeps Discord Markdown (bold, italics, lists, headings) intact through the translation.
- Splits long translations at paragraph boundaries to stay under Discord's message limit.
- Only servers that registered with a secret key can use the bot, so your DeepL quota stays under control.
- Shows your DeepL character usage via slash command.

## Slash commands

### `/rq-register-server`

- `register rq-key:<key>`: registers the current server. The key must match `REGISTER_TOKEN`.
- `status`: shows whether the current server is registered.
- `usage`: shows the DeepL character usage.

### `/rq-channel-translate`

- `status`: shows the translation mode of the current channel.
- `on`: enables translation by flag reaction in the current channel.
- `off`: disables translation in the current channel.
- `auto channel:<target> language:<lang>`: translates every message of this channel into `<target>`.

Languages for `auto`: English (US), French, Spanish, Polish, Italian, Ukrainian and German.

Flags for reactions: 🇬🇧 🏴󠁧󠁢󠁥󠁮󠁧󠁿 🏴󠁧󠁢󠁳󠁣󠁴󠁿 🏴󠁧󠁢󠁷󠁬󠁳󠁿 (English, British), 🇺🇸 (English, American), 🇫🇷, 🇪🇸, 🇵🇱, 🇮🇹, 🇩🇪 and 🇺🇦.

## Setup

### 1) Requirements

- PHP 8.3 or newer with the extensions `curl`, `dom`, `mbstring`, `pdo_sqlite` and `zlib`
- [Composer](https://getcomposer.org/)
- A Discord application with a bot user ([developer portal](https://discord.com/developers/applications))
- A DeepL API key (the free plan works)

In the Discord developer portal, enable these **Privileged Gateway Intents** under *Bot*:

- **Message Content Intent**: needed to read the messages that should be translated
- **Server Members Intent**

### 2) Install

```bash
git clone https://github.com/chrRtg/rqtranslate.git
cd rqtranslate
composer install --no-dev
cp .env.example .env
```

Fill in `.env`:

| Key | Required | Purpose |
|---|---|---|
| `DISCORD_TOKEN` | yes | Bot token |
| `DEEPL_API_KEY` | yes | DeepL API key |
| `REGISTER_TOKEN` | yes | Secret that servers need to register |
| `DISCORD_APPLICATION_ID` | no | Only needed to build the invite link |
| `APP_ENV` | no | `production` keeps the database in `./database.sqlite`, otherwise `./database/database.sqlite` is used |
| `DB_DATABASE` | no | Custom path of the SQLite file |
| `LOG_LEVEL` | no | `debug`, `info` (default), `warning`, … |

### 3) Run

```bash
php rqtranslate
```

On start the bot creates the SQLite database if needed, runs pending migrations, logs in and
registers its slash commands. Stop it with `Ctrl+C`.

Other commands: `php rqtranslate migrate` (run migrations only) and `php rqtranslate help`.

### 4) Invite the bot

```
https://discord.com/api/oauth2/authorize?client_id=<DISCORD_APPLICATION_ID>&permissions=281600&scope=bot%20applications.commands
```

Then run `/rq-register-server register rq-key:<REGISTER_TOKEN>` in your server.

## Running 24/7 on a restricted server (cron)

On hosts without systemd or supervisor, the scripts in `linux-bot/` keep the bot alive:

- `linux-bot/runbot.sh`: starts the bot if it is not running and writes `bot.pid`. Output goes to `bot.log`.
- `linux-bot/checkbot.sh`: reports whether the bot is running, dead or offline.
- `linux-bot/stopbot.sh`: stops the bot and removes the pid file.

Adjust `BOT_DIR` and `PHP_BIN` at the top of the scripts, make them executable (`chmod +x linux-bot/*.sh`)
and run the watchdog every minute:

```cron
* * * * * /home/www/discordbots/rqtranslate/linux-bot/runbot.sh
```

## How it works

```
rqtranslate                      CLI entry point
app/
  Application.php                .env, logging, database, migrations, CLI commands
  Bot.php                        connects to Discord, registers commands and listeners
  Discord/
    SlashCommand.php             base class for slash commands
    EventListener.php            base class for gateway event listeners
    CommandOptions.php           reads sub commands and option values
    Messages.php                 message builders
  SlashCommands/                 /rq-register-server, /rq-channel-translate
  Events/                        MESSAGE_CREATE (autotranslate), MESSAGE_REACTION_ADD (flags)
  Services/DeeplTranslate.php    Markdown → HTML → DeepL → Markdown
  Services/DiscordTools.php      Markdown-aware message splitting
  Models/                        Eloquent models
database/migrations/             schema
tests/                           PHPUnit tests
```

Some notes on the design:

- **Translation keeps formatting.** Discord Markdown is converted to HTML, translated by DeepL with
  `tag_handling=html`, and converted back. DeepL handles HTML tags much more reliably than Markdown markers.
- **Slash commands are synchronized with one request.** On every start the bot sends its complete command list
  through Discord's *bulk overwrite* endpoint. Discord creates, updates or deletes commands to match the list,
  and commands that did not change do not count toward the daily creation limit.
- **Eloquent without Laravel.** `illuminate/database` runs standalone ("Capsule"), and Laravel's `Migrator`
  runs the migrations, so the usual migration files and the `migrations` table work as in Laravel.
- **Errors never reach the event loop.** Command and listener base classes log exceptions.
  Every message send is wrapped in `safeMessageDispatch()`, which also logs rejected promises.

### Adding a slash command

Create a class in `app/SlashCommands/` and add it to `Bot::COMMANDS`:

```php
class Ping extends SlashCommand
{
    protected string $name = 'ping';

    protected string $description = 'Check that the bot is alive.';

    public function handle(Interaction $interaction, CommandOptions $options): mixed
    {
        return $this->reply($interaction, 'Pong!', 'ping');
    }
}
```

### Adding an event listener

Create a class in `app/Events/` and add it to `Bot::LISTENERS`. `handle()` receives the arguments
DiscordPHP emits for the event:

```php
class GuildJoined extends EventListener
{
    protected string $event = Event::GUILD_CREATE;

    public function handle(Guild $guild, Discord $discord): void
    {
        $this->logger->info("Available in {$guild->name}");
    }
}
```

## Development

```bash
composer install
composer test      # PHPUnit
composer lint      # Laravel Pint, check only
composer format    # Laravel Pint, fix
```

There are no automated tests that talk to Discord. Before you open a pull request, try both translation modes on a
test server with a separate bot application. Notes on architecture, decisions and conventions for contributors
(and AI coding agents) are in [AGENTS.md](AGENTS.md).

## Upgrading from the Laracord based version

Up to early 2026 the bot was built on [Laracord](https://github.com/laracord/framework). To upgrade:

1. Make sure the server runs **PHP 8.3+**.
2. `git pull` and `composer install --no-dev`.
3. Start the bot as before. `.env` and the SQLite database are reused, and pending migrations run on start.

The Laracord commands (`app:build`, `bot:admin`, `tinker`, …) and the `laracord` binary no longer exist.

## Troubleshooting

- **Bot does not start**: check that `.env` has `DISCORD_TOKEN`, `DEEPL_API_KEY` and `REGISTER_TOKEN`, then start
  with `php rqtranslate` and read the log output.
- **Bot reacts to nothing**: enable the *Message Content* intent in the developer portal and make sure the
  server is registered (`/rq-register-server status`).
- **Bot appears offline on the cron host**: run `linux-bot/checkbot.sh`, check `BOT_DIR` and `PHP_BIN` in the
  scripts and look into `bot.log`.
- **`Permission denied` when running scripts**: `chmod +x linux-bot/*.sh`.
- **Autotranslate does not post into the target channel**: grant the bot *View Channel* and *Send Messages*
  there. `/rq-channel-translate status` tells you if permissions are missing.
- **Registration fails**: the key must match `REGISTER_TOKEN` exactly.
- **Translation fails**: verify `DEEPL_API_KEY` and check the quota with `/rq-register-server usage`.

## Feedback and contributing

Bug reports, ideas and pull requests are welcome in the [GitHub issues](https://github.com/chrRtg/rqtranslate/issues).
You can also reach the author on [Discord](https://discord.gg/qPz5JD4NWG).

(C) 2026 by [RtgQuack](https://discord.com/invite/qPz5JD4NWG). Released under the [MIT License](LICENSE.md).
