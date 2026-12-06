<?php

namespace App\Discord;

use App\Traits\HandlesMessageDispatchErrors;
use Discord\Discord;
use Discord\Parts\Application\Command\Command;
use Discord\Parts\Interactions\Interaction;
use Psr\Log\LoggerInterface;
use React\Promise\PromiseInterface;
use Throwable;

/**
 * Base class for a slash command.
 *
 * A subclass declares $name, $description and $options (the Discord option
 * payload) and implements handle(). The Bot registers the definition with
 * Discord and routes interactions for $name to this object.
 */
abstract class SlashCommand
{
    use HandlesMessageDispatchErrors;

    /** Interaction context "guild": the command is not offered in DMs. */
    private const CONTEXT_GUILD = 0;

    protected string $name;

    protected string $description;

    /** @var list<array<string, mixed>> */
    protected array $options = [];

    public function __construct(
        protected readonly Discord $discord,
        protected readonly LoggerInterface $logger,
    ) {}

    /**
     * Handle an invocation of this command.
     */
    abstract public function handle(Interaction $interaction, CommandOptions $options): mixed;

    public function name(): string
    {
        return $this->name;
    }

    /**
     * The command as Discord's API expects it.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => Command::CHAT_INPUT,
            'name' => $this->name,
            'description' => $this->description,
            'options' => $this->options,
            'contexts' => [self::CONTEXT_GUILD],
        ];
    }

    /**
     * Entry point called by DiscordPHP for every interaction of this command.
     */
    public function __invoke(Interaction $interaction): void
    {
        try {
            $this->handle($interaction, CommandOptions::from($interaction->data?->options));
        } catch (Throwable $exception) {
            $this->logger->error("Slash command /{$this->name} failed: {$exception->getMessage()}", [
                'guild_id' => $interaction->guild_id,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * Answer the interaction with a notice, by default only visible to the user.
     */
    protected function reply(Interaction $interaction, string $text, string $subcommand, bool $ephemeral = true): ?PromiseInterface
    {
        return $this->safeMessageDispatch(
            fn () => $interaction->respondWithMessage(Messages::notice($this->discord, $text), $ephemeral),
            'reply',
            ['command' => $this->name, 'subcommand' => $subcommand, 'guild_id' => $interaction->guild_id],
        );
    }
}
