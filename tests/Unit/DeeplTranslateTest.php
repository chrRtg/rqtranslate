<?php

namespace Tests\Unit;

use App\Services\DeeplTranslate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeeplTranslateTest extends TestCase
{
    public function test_ukrainian_country_code_is_mapped_to_the_deepl_language_code(): void
    {
        $this->assertSame('UK', DeeplTranslate::normalizeLanguage('ua'));
        $this->assertSame('UK', DeeplTranslate::normalizeLanguage('UA'));
        $this->assertSame('EN-US', DeeplTranslate::normalizeLanguage('en-us'));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function languagePairs(): array
    {
        return [
            'same, deepl lowercase' => ['de', 'DE', true],
            'same base, target with region' => ['en', 'EN-US', true],
            'same, ukrainian alias' => ['uk', 'UA', true],
            'different' => ['de', 'FR', false],
            'different english variants are still english' => ['en', 'EN-GB', true],
        ];
    }

    #[DataProvider('languagePairs')]
    public function test_it_compares_detected_and_target_language(string $detected, string $target, bool $expected): void
    {
        $this->assertSame($expected, DeeplTranslate::isSameLanguage($detected, $target));
    }
}
