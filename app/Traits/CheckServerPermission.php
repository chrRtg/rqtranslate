<?php

namespace App\Traits;

use App\Models\GuildRegistered;
use Discord\Parts\Channel\Message;
use Discord\Parts\Interactions\Interaction;

/**
 * Only guilds registered with /rq-register-server may use the bot.
 *
 * Requires HandlesMessageDispatchErrors (provided by the Discord base classes).
 */
trait CheckServerPermission
{
    /**
     * Whether the guild of the message, reaction or interaction is registered.
     * Unless $quiet, the user is told when it is not.
     */
    public function isDiscordAllowed(object $messageOrInteraction, bool $quiet = false): bool
    {
        if (GuildRegistered::where('guild_id', $messageOrInteraction->guild_id)->exists()) {
            return true;
        }

        if (! $quiet && ($messageOrInteraction instanceof Interaction || $messageOrInteraction instanceof Message)) {
            $this->notify(
                $messageOrInteraction,
                "⚠️ Your server is not registered to use this.",
                'unauthorized_notify',
                [
                    'guild_id' => $messageOrInteraction->guild_id,
                    'channel_id' => $messageOrInteraction->channel_id,
                ],
            );
        }

        return false;
    }
}
