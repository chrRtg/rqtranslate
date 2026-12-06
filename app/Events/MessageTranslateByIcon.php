<?php

namespace App\Events;

use App\Discord\EventListener;
use App\Discord\Messages;
use App\Models\ChannelTranslate;
use App\Services\DeeplTranslate;
use App\Services\DiscordTools;
use App\Traits\CheckServerPermission;
use Discord\Discord;
use Discord\Parts\Channel\Message;
use Discord\Parts\WebSockets\MessageReaction;
use Discord\WebSockets\Event;
use Throwable;

/**
 * Reaction mode: reacting to a message with a flag emoji replies with the
 * translation into that flag's language.
 */
class MessageTranslateByIcon extends EventListener
{
    use CheckServerPermission;

    protected string $event = Event::MESSAGE_REACTION_ADD;

    /**
     * Flag emoji => DeepL target language.
     *
     * @var array<string, string>
     */
    protected array $flagMap = [
        // United Kingdom & Sub-divisions (DeepL: EN-GB)
        "\u{1F1EC}\u{1F1E7}" => 'EN-GB', // 🇬🇧 Union Jack
        "\u{1F3F4}\u{E0067}\u{E0062}\u{E0065}\u{E006E}\u{E0067}\u{E007F}" => 'EN-GB', // 🏴󠁧󠁢󠁥󠁮󠁧󠁿 England
        "\u{1F3F4}\u{E0067}\u{E0062}\u{E0073}\u{E0063}\u{E0074}\u{E007F}" => 'EN-GB', // 🏴󠁧󠁢󠁳󠁣󠁴󠁿 Scotland
        "\u{1F3F4}\u{E0067}\u{E0062}\u{E0077}\u{E006C}\u{E0073}\u{E007F}" => 'EN-GB', // 🏴󠁧󠁢󠁷󠁬󠁳󠁿 Wales

        // United States (DeepL: EN-US)
        "\u{1F1FA}\u{1F1F8}" => 'EN-US', // 🇺🇸

        // European Languages
        "\u{1F1EB}\u{1F1F7}" => 'FR',    // 🇫🇷 France
        "\u{1F1EA}\u{1F1F8}" => 'ES',    // 🇪🇸 Spain
        "\u{1F1F5}\u{1F1F1}" => 'PL',    // 🇵🇱 Poland
        "\u{1F1EE}\u{1F1F9}" => 'IT',    // 🇮🇹 Italy
        "\u{1F1E9}\u{1F1EA}" => 'DE',    // 🇩🇪 Germany

        // Ukraine (DeepL uses UK for Ukrainian)
        "\u{1F1FA}\u{1F1E6}" => 'UK',    // 🇺🇦 Ukraine
    ];


    public function handle(MessageReaction $reaction, Discord $discord): void
    {
        // Ignore the bot's own reactions, and guilds that are not registered.
        if ($reaction->user_id === $discord->id || ! $this->isDiscordAllowed($reaction, true)) {
            return;
        }

        // Channels in autotranslate mode are already translated; replying to
        // reactions there as well would duplicate the output.
        if (ChannelTranslate::isAutomaticTranslationEnabled($reaction->guild_id, $reaction->channel_id)) {
            return;
        }

        $targetLang = $this->flagMap[$reaction->emoji?->name] ?? null;
        if (! $targetLang) {
            return;
        }

        $channel = $discord->getChannel($reaction->channel_id);
        if (! $channel) {
            return;
        }

        $context = [
            'event' => $this->event,
            'guild_id' => $reaction->guild_id,
            'channel_id' => $reaction->channel_id,
            'message_id' => $reaction->message_id,
            'target_lang' => $targetLang,
        ];

        $channel->messages->fetch($reaction->message_id)->then(
            fn (Message $message) => $this->translate($message, $targetLang, $context),
        )->catch(function (Throwable $exception) use ($context) {
            $this->logger->error('Translation by reaction failed: '.$exception->getMessage(), $context);
        });
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function translate(Message $message, string $targetLang, array $context): void
    {
        // Nothing to translate (attachment or embed only message);
        // deepl-php 2.x throws an InvalidArgumentException for empty texts.
        if (trim((string) $message->content) === '') {
            return;
        }

        $deepl = new DeeplTranslate;
        $translationResult = $deepl->translate($message->content, $targetLang);

        // Do not answer with a "translation" into the language the message is already in.
        if (DeeplTranslate::isSameLanguage($translationResult->detectedSourceLang, $targetLang)) {
            return;
        }

        $translatedText = $deepl->htmlToDiscordMarkdown($translationResult->text);

        foreach ((new DiscordTools)->splitMarkdown($translatedText) as $chunk) {
            $this->safeMessageDispatch(
                fn () => $message->reply(Messages::text($chunk)),
                'reply',
                $context,
            );
        }
    }
}
