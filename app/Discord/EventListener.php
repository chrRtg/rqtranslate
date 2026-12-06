<?php

namespace App\Discord;

use App\Traits\HandlesMessageDispatchErrors;
use Discord\Discord;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Base class for a gateway event listener.
 *
 * A subclass sets $event to a Discord\WebSockets\Event constant and
 * implements a handle() method that receives the arguments DiscordPHP emits
 * for that event, e.g. handle(Message $message, Discord $discord).
 */
abstract class EventListener
{
    use HandlesMessageDispatchErrors;

    protected string $event;

    public function __construct(
        protected readonly Discord $discord,
        protected readonly LoggerInterface $logger,
    ) {}

    public function event(): string
    {
        return $this->event;
    }

    /**
     * Entry point called by DiscordPHP. Exceptions are logged instead of
     * bubbling into the event loop.
     */
    public function __invoke(mixed ...$arguments): void
    {
        try {
            $this->handle(...$arguments);
        } catch (Throwable $exception) {
            $this->logger->error(static::class." failed on {$this->event}: {$exception->getMessage()}", [
                'exception' => $exception,
            ]);
        }
    }
}
