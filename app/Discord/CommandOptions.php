<?php

namespace App\Discord;

use Discord\Parts\Application\Command\Option;

/**
 * The user input of a slash command interaction.
 *
 * Discord sends options as a tree: a sub command is an option whose own
 * options hold the values. This class finds the invoked sub command and
 * flattens the values into dot notation, e.g. "register.rq-key".
 */
final class CommandOptions
{
    /**
     * @param  array<string, mixed>  $values
     */
    private function __construct(
        private readonly ?string $subcommand,
        private readonly array $values,
    ) {}

    /**
     * @param  iterable<object|array<string, mixed>>|null  $options  e.g. `$interaction->data->options`
     */
    public static function from(?iterable $options): self
    {
        $options ??= [];

        return new self(self::findSubcommand($options), self::flatten($options));
    }

    /**
     * Name of the invoked sub command ("group.sub" for sub command groups).
     */
    public function subcommand(): ?string
    {
        return $this->subcommand;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    private static function findSubcommand(iterable $options, ?string $parent = null): ?string
    {
        foreach ($options as $option) {
            $path = self::key(self::read($option, 'name'), $parent);

            switch (self::read($option, 'type')) {
                case Option::SUB_COMMAND:
                    return $path;
                case Option::SUB_COMMAND_GROUP:
                    return self::findSubcommand(self::read($option, 'options') ?? [], $path);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function flatten(iterable $options, ?string $parent = null): array
    {
        $values = [];

        foreach ($options as $option) {
            $key = self::key(self::read($option, 'name'), $parent);

            $value = self::read($option, 'value');
            if ($value !== null) {
                $values[$key] = $value;
            }

            $children = self::read($option, 'options');
            if (is_iterable($children)) {
                $values += self::flatten($children, $key);
            }
        }

        return $values;
    }

    private static function key(string $name, ?string $parent): string
    {
        return $parent === null ? $name : "{$parent}.{$name}";
    }

    private static function read(object|array $option, string $key): mixed
    {
        return is_array($option) ? ($option[$key] ?? null) : ($option->{$key} ?? null);
    }
}
