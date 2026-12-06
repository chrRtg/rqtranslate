<?php

namespace Tests\Unit;

use App\Discord\CommandOptions;
use Discord\Parts\Application\Command\Option;
use PHPUnit\Framework\TestCase;

class CommandOptionsTest extends TestCase
{
    public function test_it_finds_a_sub_command_without_values(): void
    {
        $options = CommandOptions::from([
            ['name' => 'status', 'type' => Option::SUB_COMMAND],
        ]);

        $this->assertSame('status', $options->subcommand());
        $this->assertSame([], $options->all());
    }

    public function test_it_flattens_sub_command_values_into_dot_notation(): void
    {
        $options = CommandOptions::from([
            [
                'name' => 'auto',
                'type' => Option::SUB_COMMAND,
                'options' => [
                    ['name' => 'channel', 'type' => Option::CHANNEL, 'value' => '123'],
                    ['name' => 'language', 'type' => Option::STRING, 'value' => 'fr'],
                ],
            ],
        ]);

        $this->assertSame('auto', $options->subcommand());
        $this->assertSame('123', $options->get('auto.channel'));
        $this->assertSame('fr', $options->get('auto.language'));
        $this->assertSame('fallback', $options->get('auto.missing', 'fallback'));
    }

    public function test_it_resolves_sub_command_groups(): void
    {
        $options = CommandOptions::from([
            [
                'name' => 'group',
                'type' => Option::SUB_COMMAND_GROUP,
                'options' => [
                    [
                        'name' => 'sub',
                        'type' => Option::SUB_COMMAND,
                        'options' => [['name' => 'key', 'type' => Option::STRING, 'value' => 'x']],
                    ],
                ],
            ],
        ]);

        $this->assertSame('group.sub', $options->subcommand());
        $this->assertSame('x', $options->get('group.sub.key'));
    }

    public function test_it_reads_objects_like_discordphp_parts(): void
    {
        $options = CommandOptions::from([
            (object) ['name' => 'register', 'type' => Option::SUB_COMMAND, 'options' => [
                (object) ['name' => 'rq-key', 'type' => Option::STRING, 'value' => 'secret'],
            ]],
        ]);

        $this->assertSame('register', $options->subcommand());
        $this->assertSame('secret', $options->get('register.rq-key'));
    }

    public function test_it_handles_missing_options(): void
    {
        $options = CommandOptions::from(null);

        $this->assertNull($options->subcommand());
        $this->assertSame([], $options->all());
    }
}
