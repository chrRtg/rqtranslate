<?php

namespace App\Traits;

use App\Discord\Messages;
use Discord\Parts\Channel\Message;
use Discord\Parts\Interactions\Interaction;
use React\Promise\PromiseInterface;
use Throwable;

/**
 * Requires the using class to provide `$this->discord` and `$this->logger`.
 */
trait HandlesMessageDispatchErrors
{
    /**
     * Execute a Discord message dispatch operation safely and log meaningful errors.
     *
     * Catches both exceptions thrown while building the request and rejected promises.
     *
     * @param  callable():mixed  $dispatch
     * @param  array<string, mixed>  $context
     */
    protected function safeMessageDispatch(callable $dispatch, string $operation = 'dispatch', array $context = []): mixed
    {
        try {
            $result = $dispatch();
        } catch (Throwable $exception) {
            $this->logMessageDispatchError($operation, $exception, $context);

            return null;
        }

        if ($result instanceof PromiseInterface) {
            return $result->catch(function (Throwable $exception) use ($operation, $context) {
                $this->logMessageDispatchError($operation, $exception, $context);

                return null;
            });
        }

        return $result;
    }

    /**
     * Tell the user something: interactions get an ephemeral response,
     * messages get a message in their channel.
     *
     * @param  array<string, mixed>  $context
     */
    protected function notify(Interaction|Message $target, string $text, string $operation, array $context = []): ?PromiseInterface
    {
        return $this->safeMessageDispatch(
            fn () => $target instanceof Interaction
                ? $target->respondWithMessage(Messages::notice($this->discord, $text), true)
                : $target->channel->sendMessage(Messages::notice($this->discord, $text)),
            $operation,
            $context,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     */
    protected function logMessageDispatchError(string $operation, Throwable $exception, array $context = []): void
    {
        $this->logger->error('Discord message dispatch failed', [
            'source' => static::class,
            'operation' => $operation,
            'error' => $exception->getMessage(),
            'context' => $context,
        ]);
    }
}
