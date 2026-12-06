<?php

namespace App\SlashCommands;

use App\Discord\CommandOptions;
use App\Discord\SlashCommand;
use App\Models\ChannelTranslate;
use App\Traits\CheckBotChannelWritePermission;
use App\Traits\CheckServerPermission;
use Discord\Parts\Application\Command\Option;
use Discord\Parts\Interactions\Interaction;

/**
 * /rq-channel-translate: choose the translation mode of the current channel.
 *
 * - status: show the current mode
 * - on:     translate by flag emoji reaction
 * - off:    no translation
 * - auto:   translate every message into another channel
 */
class RqChannelTranslate extends SlashCommand
{
    use CheckBotChannelWritePermission;
    use CheckServerPermission;

    protected string $name = 'rq-channel-translate';

    protected string $description = 'Enable or disable automatic translation for the current channel.';

    protected array $options = [
        [
            'name' => 'status',
            'description' => 'View the current translation status for this channel.',
            'type' => Option::SUB_COMMAND,
        ],
        [
            'name' => 'off',
            'description' => 'Disable any translation for this channel.',
            'type' => Option::SUB_COMMAND,
        ],
        [
            'name' => 'on',
            'description' => 'Enable translation by flag emoji in this channel.',
            'type' => Option::SUB_COMMAND,
        ],
        [
            'name' => 'auto',
            'description' => 'Enable autotranslate and select the channel the translation is sent to.',
            'type' => Option::SUB_COMMAND,
            'options' => [
                [
                    'name' => 'channel',
                    'description' => 'The channel to enable autotranslate to.',
                    'type' => Option::CHANNEL,
                    'required' => true,
                ],
                [
                    'name' => 'language',
                    'description' => 'The target language.',
                    'type' => Option::STRING,
                    'required' => true,
                    'choices' => [
                        ['name' => '🇬🇧 English (English)', 'value' => 'en-us'],
                        ['name' => '🇫🇷 Français (French)', 'value' => 'fr'],
                        ['name' => '🇪🇸 Español (Spanish)', 'value' => 'es'],
                        ['name' => '🇵🇱 Polski (Polish)', 'value' => 'pl'],
                        ['name' => '🇮🇹 Italiano (Italian)', 'value' => 'it'],
                        ['name' => '🇺🇦 Українська (Ukrainian)', 'value' => 'ua'],
                        ['name' => '🇩🇪 Deutsch (German)', 'value' => 'de'],
                    ],
                ],
            ],
        ],
    ];

    /**
     * Supported target language codes for autotranslate.
     *
     * @var list<string>
     */
    protected array $supportedLanguages = ['EN-US', 'FR', 'ES', 'PL', 'IT', 'UA', 'DE'];

    public function handle(Interaction $interaction, CommandOptions $options): mixed
    {
        if (! $this->isDiscordAllowed($interaction)) {
            return null;
        }

        return match ($options->subcommand()) {
            'status' => $this->status($interaction),
            'off' => $this->disable($interaction),
            'on' => $this->enableReactionMode($interaction),
            'auto' => $this->enableAutoMode($interaction, $options),
            default => $this->reply(
                $interaction,
                'Invalid subcommand or missing channel option. Please use /rq-channel-translate with a valid subcommand and options.',
                'unknown',
                ephemeral: false,
            ),
        };
    }

    private function status(Interaction $interaction): mixed
    {
        $channelTranslate = ChannelTranslate::where('channel_id', $interaction->channel_id)
            ->where('guild_id', $interaction->guild_id)
            ->first();

        if (! $channelTranslate) {
            return $this->reply($interaction, 'Translation is currently disabled for this channel.', 'status');
        }

        if (! $channelTranslate->autotranslate) {
            return $this->reply($interaction, 'Translation by emoji flag reaction is currently enabled for this channel.', 'status');
        }

        $channel = $this->discord->getChannel($channelTranslate->target_channel_id);
        if (! $channel) {
            return $this->reply($interaction, 'Target channel not found.', 'status');
        }

        $target = "#{$channel->name} in {$channelTranslate->target_language}";

        if (! $this->botCanWriteToChannel($channelTranslate->target_channel_id)) {
            return $this->reply(
                $interaction,
                "Automatic translation to {$target} is configured, but I currently cannot write there. Please grant me \"View Channel\" and \"Send Messages\" permissions.",
                'status',
            );
        }

        return $this->reply($interaction, "Automatic translation to {$target} is currently enabled for this channel.", 'status');
    }

    private function disable(Interaction $interaction): mixed
    {
        ChannelTranslate::where('channel_id', $interaction->channel_id)
            ->where('guild_id', $interaction->guild_id)
            ->delete();

        return $this->reply($interaction, 'Automatic translation is now disabled for this channel.', 'off');
    }

    private function enableReactionMode(Interaction $interaction): mixed
    {
        // In reaction mode the target channel is the channel itself and the language is unused.
        ChannelTranslate::updateOrCreate(
            ['guild_id' => $interaction->guild_id, 'channel_id' => $interaction->channel_id],
            ['target_channel_id' => $interaction->channel_id, 'target_language' => 'DE', 'autotranslate' => false],
        );

        return $this->reply($interaction, 'Translation by emoji flag reaction is now enabled for this channel.', 'on');
    }

    private function enableAutoMode(Interaction $interaction, CommandOptions $options): mixed
    {
        $targetChannelId = (string) $options->get('auto.channel', '');
        if ($targetChannelId === '' || ! $this->ensureBotCanWriteToChannel($targetChannelId, $interaction)) {
            return null;
        }

        $targetLanguage = strtoupper((string) $options->get('auto.language', ''));
        if (! in_array($targetLanguage, $this->supportedLanguages, true)) {
            return $this->reply(
                $interaction,
                'Unsupported language. Supported languages are: '.implode(', ', $this->supportedLanguages),
                'auto',
            );
        }

        ChannelTranslate::updateOrCreate(
            ['guild_id' => $interaction->guild_id, 'channel_id' => $interaction->channel_id],
            ['target_channel_id' => $targetChannelId, 'target_language' => $targetLanguage, 'autotranslate' => true],
        );

        $targetName = $this->discord->getChannel($targetChannelId)?->name ?? $targetChannelId;

        return $this->reply(
            $interaction,
            "Automatic translation to #{$targetName} in {$targetLanguage} is now enabled for this channel.",
            'auto',
        );
    }
}
