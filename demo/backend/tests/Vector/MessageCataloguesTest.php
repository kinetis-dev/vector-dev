<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Cache\DiscoveryContext;
use Kinetis\I18n\MessageCatalogues;
use Kinetis\Vector\Translation\Locales;
use Kinetis\Vector\Translation\VectorErrors;
use Kinetis\Vector\Translation\VectorViolations;
use Kinetis\VectorAi\Translation\AiMessages;
use PHPUnit\Framework\TestCase;

/**
 * Vector's and vector-ai's catalogues as kinetis/i18n compiles them, with
 * the demo's own: they build together (two packages defining one key
 * fails the build), every key the English catalogues define is in every
 * locale Vector ships, and every message is an ICU pattern taking the
 * English one's arguments, so an escaping slip or a dropped placeholder
 * fails here rather than in a request.
 */
final class MessageCataloguesTest extends TestCase
{
    /**
     * The three sources as `kinetis build` compiles them: throws on a
     * duplicate key or a pattern ICU refuses.
     *
     * @return array{package: array<string, array<string, array<string, string>>>, installed: array<string, array<string, array<string, string>>>, project: array<string, array<string, array<string, string>>>}
     */
    private static function compiled(): array
    {
        $context = new DiscoveryContext(dirname(__DIR__, 2));
        $directories = $context->packageDirectories('lang');
        self::assertArrayHasKey('kinetis/vector', $directories);
        self::assertArrayHasKey('kinetis/vector-ai', $directories);

        /** @var array{package: array<string, array<string, array<string, string>>>, installed: array<string, array<string, array<string, string>>>, project: array<string, array<string, array<string, string>>>} $compiled */
        $compiled = MessageCatalogues::compile($context);
        MessageCatalogues::fromArray($compiled);

        return $compiled;
    }

    public function testEveryEnglishKeyIsInEveryLocale(): void
    {
        $compiled = self::compiled();
        $english = [
            'validation' => [...VectorViolations::english(), ...AiMessages::englishViolations()],
            'vector' => VectorErrors::MESSAGES,
            'vector-ai' => AiMessages::ERRORS,
        ];

        foreach ($english as $domain => $messages) {
            $published = array_intersect_key($compiled['installed']['en'][$domain] ?? [], $messages);
            ksort($messages);
            ksort($published);
            self::assertSame($messages, $published, "the en {$domain} catalogue is the English patterns");
        }

        foreach (array_keys(Locales::SHIPPED) as $locale) {
            if ($locale === 'en') {
                continue;
            }

            foreach ($english as $domain => $messages) {
                $translated = $compiled['installed'][$locale][$domain] ?? [];

                self::assertSame([], array_keys(array_diff_key($messages, $translated)), "{$locale} {$domain} misses these keys");

                foreach ($messages as $key => $pattern) {
                    self::assertNotSame($pattern, $translated[$key], "{$locale} {$domain} {$key} is still English");
                    self::assertSame(self::arguments($pattern), self::arguments($translated[$key]), "{$locale} {$domain} {$key} takes the English arguments");
                    self::assertIsString(\MessageFormatter::formatMessage($locale, $translated[$key], array_fill_keys(self::arguments($pattern), 'x')), "{$locale} {$domain} {$key} formats");
                }
            }
        }
    }

    public function testVectorAndVectorAiKeepTheirOwnKeys(): void
    {
        foreach (array_keys(AiMessages::VIOLATIONS) as $key) {
            self::assertStringStartsWith('vector_ai_', $key);
        }

        foreach (array_keys(VectorViolations::MESSAGES) as $key) {
            self::assertStringStartsWith('vector_', $key);
            self::assertStringStartsNotWith('vector_ai_', $key, 'vector_ai_ is vector-ai\'s prefix');
        }
    }

    public function testTheDemosLabelsAreTranslatedInEveryLocaleAlike(): void
    {
        $compiled = self::compiled();
        $locales = array_diff(array_keys(Locales::SHIPPED), ['en']);
        $reference = array_keys($compiled['project']['de']['vector'] ?? []);
        self::assertNotSame([], $reference);

        foreach ($locales as $locale) {
            self::assertSame($reference, array_keys($compiled['project'][$locale]['vector'] ?? []), "the demo's {$locale} labels");
        }
    }

    /** @return list<string> the names of a pattern's arguments, quoted text aside */
    private static function arguments(string $pattern): array
    {
        preg_match_all('/\{(\w+)[,}]/', preg_replace("/'\\{'.*?'\\}'/", '', $pattern) ?? $pattern, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);

        return $names;
    }
}
