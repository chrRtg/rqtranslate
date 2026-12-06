<?php

namespace App\Services;

use DeepL\DeepLClient;
use DeepL\Formality;
use DeepL\SentenceSplittingMode;
use DeepL\TextResult;
use DeepL\TranslateTextOptions;
use DeepL\Usage;
use League\CommonMark\CommonMarkConverter;
use League\HTMLToMarkdown\HtmlConverter;

class DeeplTranslate
{
    protected $translator;

    protected $formalitySupported = ['DE', 'PL', 'FR', 'IT', 'ES'];

    /**
     * Codes users pick that DeepL knows under another code.
     * "UA" is the country code of Ukraine; the language code DeepL expects is "UK".
     */
    public const LANGUAGE_ALIASES = ['UA' => 'UK'];

    public function __construct()
    {
        $this->translator = new DeepLClient(env('DEEPL_API_KEY'));
    }

    /**
     * Translate the given text to the target language using DeepL API.
     *
     * While the input is Discord Markdown, we will convert it to HTML for better translation results.
     * The output from DeepL will be in HTML format, which has to be concerted back to Markdown for Discord.
     * This needs to happen in the method calling this one.
     *
     * @param string $text
     * @param string $targetLang
     * @return \DeepL\TextResult
     */
    public function translate(string $text, string $targetLang = 'EN-US'): TextResult
    {
        $options = [];
        $targetLang = self::normalizeLanguage($targetLang);

        // deepl-php 2.x rejects unknown option keys and sends values verbatim,
        // so always use the library constants here.
        $options[TranslateTextOptions::TAG_HANDLING] = 'html';
        $options[TranslateTextOptions::PRESERVE_FORMATTING] = true;
        $options[TranslateTextOptions::SPLIT_SENTENCES] = SentenceSplittingMode::NO_NEWLINES;

        if (in_array($targetLang, $this->formalitySupported)) {
            $options[TranslateTextOptions::FORMALITY] = Formality::LESS;
        }

        // Convert Discord Markdown to HTML for better translation results
        $converter = new CommonMarkConverter([
            'html_input' => 'strip', // Security: strip raw HTML
            'allow_unsafe_links' => false,
        ]);

        $html = $converter->convert($text)->getContent();

        //echo 'Sanitized Text: ' . $html . PHP_EOL;

        // Translate with DeepL, it returns a \DeepL\TextResult object;
        return $this->translator->translateText($html, null, $targetLang, $options);
    }

    /**
     * DeepL target language code for a code stored or chosen by users.
     */
    public static function normalizeLanguage(string $language): string
    {
        $language = strtoupper($language);

        return self::LANGUAGE_ALIASES[$language] ?? $language;
    }

    /**
     * Whether the detected source language already is the target language.
     *
     * DeepL reports source languages lowercase and without region ("en"),
     * while targets may carry one ("EN-US"), so only the base language counts.
     */
    public static function isSameLanguage(string $detectedSourceLang, string $targetLang): bool
    {
        $base = fn (string $code) => strtolower(explode('-', $code)[0]);

        return $base($detectedSourceLang) === $base(self::normalizeLanguage($targetLang));
    }

    /**
     * Convert translated HTML back to Markdown for Discord.
     *
     * @param string $html
     * @return string
     */
    public function htmlToDiscordMarkdown(string $html): string
    {
        // Convert the translated HTML to Markdown for Discord
        $converter = new HtmlConverter([
            'strip_tags' => true,   // Remove tags that don't have Markdown equivalents
            'hard_break' => true,   // Use GFM style line breaks
            'italic_style' => '_',  // Discord prefers _ for italics sometimes
            'bold_style' => '**',
            'header_style'=>'atx',  // Use ATX style headers (e.g., # Header)
        ]);

        return $converter->convert($html);
    }

    /**
     * Get the current usage of the DeepL API.
     *
     * @return Usage
     */
    public function getUsage(): Usage
    {
        return $this->translator->getUsage();
    }
}
