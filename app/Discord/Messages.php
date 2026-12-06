<?php

namespace App\Discord;

use Discord\Builders\MessageBuilder;
use Discord\Discord;

/**
 * Builders for the messages the bot sends.
 */
final class Messages
{
    /** Embed accent color (green), the same Laracord used before. */
    public const COLOR = 3066993;

    /**
     * A notice in an embed with the bot as author, optionally with plain
     * message content above it.
     */
    public static function notice(Discord $discord, string $text, ?string $content = null): MessageBuilder
    {
        $builder = MessageBuilder::new();

        if (filled($content)) {
            $builder->setContent($content);
        }

        return $builder->addEmbed([
            'description' => $text,
            'color' => self::COLOR,
            'author' => array_filter([
                'name' => $discord->username,
                'icon_url' => $discord->avatar,
            ]),
        ]);
    }

    /**
     * A plain text message.
     */
    public static function text(string $content): MessageBuilder
    {
        return MessageBuilder::new()->setContent($content);
    }
}
