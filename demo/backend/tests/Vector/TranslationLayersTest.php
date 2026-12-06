<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\I18n\Locale;
use Kinetis\I18n\MessageCatalogues;
use Kinetis\I18n\Translator;
use Kinetis\Vector\Translation\Labels;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * Where a label's translation comes from: kinetis/i18n's catalogues, the
 * `vector` domain, Vector's own under the package's `lang/` and the
 * application's under the project's `lang/`, which wins key by key.
 */
final class TranslationLayersTest extends VectorTestCase
{
    public function testVectorsOwnAndTheApplicationsLabelsComeFromTheCatalogues(): void
    {
        $labels = $this->app->get(Labels::class);
        self::assertInstanceOf(Labels::class, $labels);

        self::assertSame('Hell', $labels->text('Light', 'de'), "Vector's own, from the package's lang/de/vector.php");
        self::assertSame('Produkte', $labels->text('Products', 'de'), "the demo's, from the project's lang/de/vector.php");
        self::assertSame('Produkte', $labels->text('Products', 'de-AT'), 'a regional tag falls back to its language');
        self::assertSame('Not translated anywhere', $labels->text('Not translated anywhere', 'de'), 'a miss keeps the declared text');
    }

    public function testTheProjectWinsOverAPackageKeyByKey(): void
    {
        $translator = self::translator(
            installed: ['de' => ['vector' => ['Branding' => 'Branding', 'Light' => 'Hell']]],
            project: ['de' => ['vector' => ['Branding' => 'App-Branding']]],
        );
        $labels = new Labels($translator);

        self::assertSame('App-Branding', $labels->text('Branding', 'de'));
        self::assertSame('Hell', $labels->text('Light', 'de'), "the package's other keys still apply");
    }

    public function testAMissingLabelIsSilent(): void
    {
        $logger = new class () extends AbstractLogger {
            /** @var list<string> */
            public array $logged = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logged[] = (string) $message;
            }
        };
        $translator = new Translator(MessageCatalogues::fromArray(['package' => [], 'installed' => [], 'project' => []]), new Locale('en'), $logger, true);

        self::assertSame('Untranslated', (new Labels($translator))->text('Untranslated', 'de'));
        self::assertSame([], $logger->logged, 'a label without a translation is an answer, not a missing message to warn about');
        self::assertSame('Untranslated', (new Labels($translator))->text('Untranslated', 'not a locale'), 'a tag kinetis/i18n refuses keeps the label too');
    }

    /**
     * @param array<string, array<string, array<string, string>>> $installed
     * @param array<string, array<string, array<string, string>>> $project
     */
    private static function translator(array $installed, array $project): Translator
    {
        return new Translator(MessageCatalogues::fromArray(['package' => [], 'installed' => $installed, 'project' => $project]), new Locale('en'), new NullLogger(), false);
    }
}
