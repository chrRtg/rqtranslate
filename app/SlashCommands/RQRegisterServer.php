<?php

namespace App\SlashCommands;

use App\Discord\CommandOptions;
use App\Discord\SlashCommand;
use App\Models\GuildRegistered;
use App\Services\DeeplTranslate;
use App\Version;
use Discord\Parts\Application\Command\Option;
use Discord\Parts\Interactions\Interaction;

/**
 * /rq-register-server: register a guild for translation, show its status and the DeepL usage.
 *
 * The key the user provides must match REGISTER_TOKEN from the .env file.
 * This keeps the DeepL quota to servers the bot owner knows.
 */
class RQRegisterServer extends SlashCommand
{
    protected string $name = 'rq-register-server';

    protected string $description = 'Register your server with RQTranslate to enable translation features.';

    protected array $options = [
        [
            'name' => 'status',
            'description' => 'View the registration status of this server and the RQTranslate version.',
            'type' => Option::SUB_COMMAND,
        ],
        [
            'name' => 'usage',
            'description' => 'View the current Deepl Usage.',
            'type' => Option::SUB_COMMAND,
        ],
        [
            'name' => 'register',
            'description' => 'Register your server with RQTranslate.',
            'type' => Option::SUB_COMMAND,
            'options' => [
                [
                    'name' => 'rq-key',
                    'description' => 'Your RQTranslate registration key.',
                    'type' => Option::STRING,
                    'required' => true,
                ],
            ],
        ],
    ];

    public function handle(Interaction $interaction, CommandOptions $options): mixed
    {
        return match ($options->subcommand()) {
            'register' => $this->register($interaction, (string) $options->get('register.rq-key', '')),
            'status' => $this->status($interaction),
            'usage' => $this->usage($interaction),
            default => $this->reply(
                $interaction,
                'Invalid subcommand. Please use either "status" to check registration status or "register" to register your server with RQTranslate.',
                'unknown',
            ),
        };
    }

    private function register(Interaction $interaction, string $token): mixed
    {
        if ($token === '' || ! hash_equals((string) env('REGISTER_TOKEN'), $token)) {
            return $this->reply(
                $interaction,
                'Invalid registration key. Please provide a valid RQTranslate registration key to register your server.',
                'register',
            );
        }

        GuildRegistered::firstOrCreate(['guild_id' => $interaction->guild_id]);

        return $this->reply(
            $interaction,
            'Your server has been successfully registered with RQTranslate! You can now use translation features in this server.',
            'register',
        );
    }

    private function status(Interaction $interaction): mixed
    {
        $registered = GuildRegistered::where('guild_id', $interaction->guild_id)->exists();

        $text = $registered
            ? 'Your server is registered with RQTranslate. You can use translation features in this server.'
            : 'Your server is not registered with RQTranslate. Please register your server to access translation features.';

        $lines = [$text, 'RQTranslate version: '.Version::current()];

        return $this->reply($interaction, implode("\n", $lines), 'status');
    }

    private function usage(Interaction $interaction): mixed
    {
        $usage = (new DeeplTranslate)->getUsage();

        $charsUsed = $usage->character->count;
        $charsLimit = $usage->character->limit;
        $charsRemaining = $charsLimit - $charsUsed;

        return $this->reply(
            $interaction,
            "Current Deepl Usage: {$charsUsed} characters used out of {$charsLimit}. You have {$charsRemaining} characters remaining.",
            'usage',
        );
    }
}
