<?php

namespace App;

use App\Discord\EventListener;
use App\Discord\SlashCommand;
use App\Events\MessageSent;
use App\Events\MessageTranslateByIcon;
use App\SlashCommands\RqChannelTranslate;
use App\SlashCommands\RQRegisterServer;
use Discord\Discord;
use Discord\WebSockets\Intents;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Wires the bot together: connects to Discord, registers the slash commands
 * and attaches the event listeners.
 *
 * Commands and listeners are listed explicitly instead of being discovered,
 * so this file shows everything the bot reacts to.
 */
final class Bot
{
    /** @var list<class-string<SlashCommand>> */
    private const COMMANDS = [
        RQRegisterServer::class,
        RqChannelTranslate::class,
    ];

    /** @var list<class-string<EventListener>> */
    private const LISTENERS = [
        MessageSent::class,
        MessageTranslateByIcon::class,
    ];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $token,
    ) {}

    public function run(): void
    {
        $discord = new Discord([
            'token' => $this->token,
            // Message Content and Server Members are privileged intents: enable
            // them in the Discord developer portal under Bot > Privileged Gateway Intents.
            'intents' => Intents::getDefaultIntents() | Intents::MESSAGE_CONTENT | Intents::GUILD_MEMBERS,
            'loadAllMembers' => true,
            // The bot never joins voice channels.
            'disableVoiceClient' => true,
            'logger' => $this->logger,
        ]);

        $discord->on('init', function (Discord $discord) {
            $this->logger->info("Logged in as {$discord->username} ({$discord->id}).");

            $this->registerCommands($discord);
            $this->registerListeners($discord);
        });

        $discord->run();
    }

    private function registerCommands(Discord $discord): void
    {
        $commands = array_map(fn (string $class) => new $class($discord, $this->logger), self::COMMANDS);

        foreach ($commands as $command) {
            $discord->listenCommand($command->name(), $command);
        }

        // One idempotent request: Discord creates, updates and deletes commands
        // so they match this list. Unchanged commands do not count toward the
        // daily command creation limit.
        $discord->application->commands
            ->bulkOverwrite(array_map(fn (SlashCommand $command) => $command->definition(), $commands))
            ->then(
                fn () => $this->logger->info('Synchronized '.count($commands).' slash command(s).'),
                fn (Throwable $exception) => $this->logger->error('Could not synchronize slash commands: '.$exception->getMessage()),
            );
    }

    private function registerListeners(Discord $discord): void
    {
        foreach (self::LISTENERS as $class) {
            $listener = new $class($discord, $this->logger);
            $discord->on($listener->event(), $listener);
        }
    }
}
