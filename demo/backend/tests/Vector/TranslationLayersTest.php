<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\I18n\Locale;
use Kinetis\I18n\MessageCatalogues;
use Kinetis\I18n\Translator;
use Kinetis\Runtime\ProjectRoot;
use Kinetis\Vector\PackageBootstrap;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Translation\I18nTranslator;
use Kinetis\Vector\Translation\Labels;
use Kinetis\Vector\Translation\MessagesTranslator;
use Kinetis\Vector\Translation\NullTranslator;
use Kinetis\Vector\Translation\TranslatorInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * Where a label's translation comes from: kinetis/i18n's catalogues, the
 * `vector` domain, Vector's own under the package's `lang/` and the
 * application's under the project's `lang/`, which wins key by key. A
 * translator the application still binds, or the deprecated
 * VECTOR_TRANSLATIONS_DIR, is asked first.
 */
final class TranslationLayersTest extends VectorTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = UiFixtures::tempDir('translation-layers');
    }

    protected function tearDown(): void
    {
        UiFixtures::remove($this->root);
        parent::tearDown();
    }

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

    public function testTheDeprecatedDirectoryIsAskedFirst(): void
    {
        $this->translations($this->root . '/translations', ['de' => ['Branding' => 'Marke']]);

        $labels = $this->boot('translations')->get(Labels::class);
        self::assertInstanceOf(Labels::class, $labels);

        self::assertSame('Marke', $labels->text('Branding', 'de'));
        self::assertSame('Hell', $labels->text('Light', 'de'), 'the catalogues answer the rest');
    }

    public function testAMissingDeprecatedDirectoryFailsTheBoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('/translations" does not exist.');

        $this->boot('translations');
    }

    public function testTheBoundTranslatorAnswersFromTheCatalogues(): void
    {
        $translator = $this->boot('')->get(TranslatorInterface::class);

        self::assertInstanceOf(I18nTranslator::class, $translator);
        self::assertSame('Hell', $translator->translate('Light', 'de'));
        self::assertNull($translator->translate('Not translated anywhere', 'de'));
        self::assertNull($translator->translate('Light', 'not a locale'));
    }

    public function testATranslatorTheApplicationBindsIsKeptAndAskedFirst(): void
    {
        $own = new MessagesTranslator(['de' => ['Light' => 'Licht']]);
        $app = $this->boot('', $own);

        self::assertSame($own, $app->get(TranslatorInterface::class));
        $labels = $app->get(Labels::class);
        self::assertInstanceOf(Labels::class, $labels);
        self::assertSame('Licht', $labels->text('Light', 'de'));
        self::assertSame('Dunkel', $labels->text('Dark', 'de'), 'the catalogues answer what it does not');
        self::assertSame('Light', (new Labels(new NullTranslator()))->text('Light', 'de'), 'a TranslatorInterface alone still answers every lookup');
    }

    /**
     * Runs Vector's bootstrap on an application scope of its own, with an
     * empty registry and the application's kinetis/i18n translator.
     */
    private function boot(string $translationsDir, ?TranslatorInterface $bound = null): AppScope
    {
        $app = new AppScope();
        $app->instance(ProjectRoot::class, new ProjectRoot($this->root));
        $app->instance(VectorRegistry::class, VectorRegistry::fromArray(['version' => VectorRegistry::VERSION, 'resources' => [], 'settings' => [], 'dashboards' => []]));
        $app->instance(Translator::class, $this->app->get(Translator::class));

        if ($bound !== null) {
            $app->instance(TranslatorInterface::class, $bound);
        }

        (new PackageBootstrap())->register($app, new Config(['VECTOR_UI_DIR' => $this->root . '/ui', 'VECTOR_TRANSLATIONS_DIR' => $translationsDir]));

        return $app;
    }

    /**
     * @param array<string, array<string, array<string, string>>> $installed
     * @param array<string, array<string, array<string, string>>> $project
     */
    private static function translator(array $installed, array $project): Translator
    {
        return new Translator(MessageCatalogues::fromArray(['package' => [], 'installed' => $installed, 'project' => $project]), new Locale('en'), new NullLogger(), false);
    }

    /** @param array<string, array<string, string>> $messages locale => key => message */
    private function translations(string $dir, array $messages): void
    {
        @mkdir($dir, 0755, true);

        foreach ($messages as $locale => $entries) {
            file_put_contents("{$dir}/{$locale}.php", '<?php return ' . var_export($entries, true) . ';');
        }
    }
}
