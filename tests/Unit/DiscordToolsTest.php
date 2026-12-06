<?php

namespace Tests\Unit;

use App\Services\DiscordTools;
use PHPUnit\Framework\TestCase;

class DiscordToolsTest extends TestCase
{
    private DiscordTools $tools;

    protected function setUp(): void
    {
        $this->tools = new DiscordTools;
    }

    public function test_short_text_is_returned_unchanged(): void
    {
        $this->assertSame(['Hello **world**'], $this->tools->splitMarkdown('Hello **world**'));
    }

    public function test_long_text_is_split_at_paragraphs_within_the_limit(): void
    {
        $paragraph = str_repeat('word ', 60); // 300 characters
        $text = implode("\n\n", array_fill(0, 10, trim($paragraph)));

        $chunks = $this->tools->splitMarkdown($text, 1000);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(1000, mb_strlen($chunk));
            $this->assertStringStartsWith('word', $chunk);
        }
    }

    public function test_a_single_block_longer_than_the_limit_is_cut(): void
    {
        $chunks = $this->tools->splitMarkdown(str_repeat('a', 2500), 1000);

        $this->assertSame(1000, mb_strlen($chunks[0]));
        $this->assertSame(2500, mb_strlen(implode('', $chunks)));
    }

    public function test_unclosed_markdown_is_repaired_in_each_chunk(): void
    {
        $text = '**'.str_repeat('bold ', 50)."\n\n".str_repeat('more ', 50).'**';

        $chunks = $this->tools->splitMarkdown($text, 300);

        $this->assertCount(2, $chunks);
        $this->assertStringEndsWith('**', $chunks[0]);
        $this->assertSame(0, substr_count($chunks[0], '**') % 2);
    }

    public function test_a_header_starts_a_new_chunk_with_its_paragraph(): void
    {
        $text = str_repeat('intro ', 100)."\n\n## Heading\n\n".str_repeat('body ', 20);

        $chunks = $this->tools->splitMarkdown($text, 650);

        $this->assertStringStartsWith('## Heading', end($chunks));
    }
}
