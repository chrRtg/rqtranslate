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
use Discord\WebSockets\Event;

/**
 * Autotranslate mode: translate every new message of a source channel into
 * the configured target channel.
 */
class MessageSent extends EventListener
{
    use CheckServerPermission;

    protected string $event = Event::MESSAGE_CREATE;

    public function handle(Message $message, Discord $discord): void
    {
        // Never translate our own messages: the target channel could itself be
        // a source channel, which would loop forever.
        if ($message->author?->id === $discord->id || ! $this->isDiscordAllowed($message, true)) {
            return;
        }

        $autotranslateEntry = ChannelTranslate::query()
            ->where('guild_id', $message->guild_id)
            ->where('channel_id', $message->channel_id)
            ->where('autotranslate', true)
            ->first();
        if (! $autotranslateEntry) {
            return;
        }

        // Messages with only attachments, embeds or stickers have no text;
        // deepl-php 2.x throws an InvalidArgumentException for empty texts.
        if (trim((string) $message->content) === '') {
            return;
        }

        $deepl = new DeeplTranslate;
        $translationResult = $deepl->translate($message->content, $autotranslateEntry->target_language);
        $translatedText = $deepl->htmlToDiscordMarkdown($translationResult->text);

        $context = [
            'event' => $this->event,
            'guild_id' => $message->guild_id,
            'source_channel_id' => $message->channel_id,
            'target_channel_id' => $autotranslateEntry->target_channel_id,
        ];

        $targetChannel = $discord->getChannel($autotranslateEntry->target_channel_id);
        if (! $targetChannel) {
            $this->logger->warning('Autotranslate target channel not found.', $context);

            return;
        }

        $header = 'Autotranslated from #'.($message->channel?->name ?? $message->channel_id);

        foreach ((new DiscordTools)->splitMarkdown($translatedText) as $chunk) {
            $this->safeMessageDispatch(
                fn () => $targetChannel->sendMessage(Messages::notice($discord, $header, $chunk)),
                'send',
                $context,
            );
        }
    }
}
