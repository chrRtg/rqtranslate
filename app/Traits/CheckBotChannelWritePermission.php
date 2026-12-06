<?php

namespace App\Traits;

use Discord\Parts\Channel\Message;
use Discord\Parts\Interactions\Interaction;

/**
 * Requires `$this->discord` and HandlesMessageDispatchErrors (provided by the Discord base classes).
 */
trait CheckBotChannelWritePermission
{
    /**
     * Check whether the bot can write into the given channel.
     */
    protected function botCanWriteToChannel(string $channelId): bool
    {
        $channel = $this->discord->getChannel($channelId);

        if (! $channel || ! $channel->isTextBased()) {
            return false;
        }

        if ($channel->is_private) {
            return true;
        }

        $botPermissions = $channel->getBotPermissions();

        return (bool) ($botPermissions?->view_channel && $botPermissions?->send_messages);
    }

    /**
     * Check permissions and optionally tell the user about missing ones.
     */
    protected function ensureBotCanWriteToChannel(string $channelId, Interaction|Message|null $action = null, bool $notify = true): bool
    {
        if ($this->botCanWriteToChannel($channelId)) {
            return true;
        }

        if ($notify && $action) {
            $this->notify(
                $action,
                'I cannot write to the selected target channel. Please grant me "View Channel" and "Send Messages" permissions there.',
                'notify_missing_target_channel_permissions',
                ['guild_id' => $action->guild_id, 'target_channel_id' => $channelId],
            );
        }

        return false;
    }
}
