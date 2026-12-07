<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Container\AppScope;
use Kinetis\I18n\Locale;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Kinetis\Vector\Translation\ExceptionCatalogues;
use Kinetis\Vector\Translation\VectorErrors;
use Kinetis\Vector\Translation\VectorViolations;
use Kinetis\Vector\Translation\ViolationTranslator;
use Kinetis\VectorAi\Failure\AiFailure;
use Kinetis\VectorAi\Failure\AiFailureCategory;
use Kinetis\VectorAi\Translation\AiMessages;

/**
 * What Vector and vector-ai word themselves reaches the admin in the
 * request's language: a violation keeps its code, path and parameters
 * and changes only its message, rebuilt from the parameters in the
 * reader's language; a refusal keeps its status. The English sentence a
 * client already knows is what an English reader gets.
 */
final class TranslatedMessagesTest extends VectorTestCase
{
    public function testAViolationReachesTheUserInTheirLanguage(): void
    {
        $german = $this->client->put('/vector/preferences', body: ['locale' => 'xx'], headers: $this->headersIn('de'))->assertStatus(422)->json();
        $violation = $german['errors'][0];

        self::assertSame(['locale'], $violation['path']);
        self::assertSame('invalid_choice', $violation['code']);
        self::assertSame('ist keine angebotene Sprache.', $violation['message']);
        self::assertContains('de', $violation['parameters']['choices'], 'the parameters stay as they were');
    }

    public function testParametersAreTheMessagesArgumentsInEveryLanguage(): void
    {
        $translator = $this->app->get(ViolationTranslator::class);
        self::assertInstanceOf(ViolationTranslator::class, $translator);
        $violation = VectorViolations::of(['name'], 'vector_too_long.characters', ['max' => 80]);

        self::assertSame('may be at most 80 characters.', $violation->message);
        self::assertSame('darf höchstens 80 Zeichen lang sein.', $translator->violation($violation, new Locale('de'))->message);
        self::assertSame('最多 80 个字符。', $translator->violation($violation, new Locale('zh-Hans'))->message);
        self::assertSame('may be at most 80 characters.', $translator->violation($violation, new Locale('en'))->message);
        self::assertSame('darf höchstens 80 Zeichen lang sein.', $translator->violation($violation, new Locale('de-AT'))->message, 'a regional tag reads its language');

        $translated = $translator->violation($violation, new Locale('ja'));
        self::assertSame([['name'], 'too_long', ['max' => 80]], [$translated->path, $translated->code, $translated->parameters]);

        $ai = AiMessages::violation(['text'], 'vector_ai_too_long.characters', ['max' => 4000]);
        self::assertSame('może mieć najwyżej 4000 znaków.', $translator->violation($ai, new Locale('pl'))->message, "vector-ai's own violations too");
    }

    public function testAMessageVectorDidNotWordIsKept(): void
    {
        $translator = $this->app->get(ViolationTranslator::class);
        self::assertInstanceOf(ViolationTranslator::class, $translator);
        $own = new \Kinetis\Validation\Violation(['sku'], 'unique', 'is already on another product.');

        self::assertSame($own, $translator->violation($own, new Locale('de')));

        $exception = ValidationException::fromViolations([$own]);
        self::assertSame($exception, $translator->exception($exception, new Locale('de')), 'nothing to translate, nothing rebuilt');
    }

    public function testARefusalReachesTheUserInTheirLanguage(): void
    {
        $french = $this->client->delete('/vector/impersonate', headers: $this->headersIn('fr'))->assertStatus(403)->json();
        self::assertSame(['error' => "Personne n'est incarné."], $french);

        $english = $this->client->delete('/vector/impersonate', headers: $this->headersIn('en'))->assertStatus(403)->json();
        self::assertSame(['error' => 'Nobody is being impersonated.'], $english);
    }

    public function testNoAdminAccessReachesTheUserInTheirLanguage(): void
    {
        $german = $this->client->get('/vector/schema', headers: [...$this->editorHeaders(), 'Accept-Language' => 'de'])->assertStatus(403)->json();
        self::assertSame(['error' => 'Dieses Konto hat keinen Zugriff auf den Admin.'], $german);

        $japanese = $this->client->get('/vector/schema', headers: [...$this->editorHeaders(), 'Accept-Language' => 'ja'])->assertStatus(403)->json();
        self::assertSame(['error' => $this->translator()->translateOrNull('error.no_admin_access', [], new Locale('ja'), VectorErrors::DOMAIN)], $japanese);
        self::assertNotSame('This account has no access to the admin.', $japanese['error']);

        $english = $this->client->get('/vector/schema', headers: $this->editorHeaders())->assertStatus(403)->json();
        self::assertSame(['error' => VectorErrors::MESSAGES['error.no_admin_access']], $english);
    }

    public function testANotFoundReachesTheUserInTheirLanguage(): void
    {
        $german = $this->headersIn('de');

        $record = $this->client->get('/vector/r/products/987654321', headers: $german)->assertStatus(404)->json();
        self::assertSame(['error' => 'Kein Datensatz (products) hat die Kennung „987654321“.'], $record);

        $resource = $this->client->get('/vector/r/no-such-thing', headers: $german)->assertStatus(404)->json();
        self::assertSame(['error' => 'Keine Ressource ist als „no-such-thing“ registriert.'], $resource);

        $english = $this->client->get('/vector/r/products/987654321', headers: $this->headersIn('en'))->assertStatus(404)->json();
        self::assertSame(['error' => 'No products record has the identifier "987654321".'], $english);
    }

    public function testARefusalIsReadBackIntoItsArguments(): void
    {
        $catalogues = $this->app->get(ExceptionCatalogues::class);
        self::assertInstanceOf(ExceptionCatalogues::class, $catalogues);
        $translator = $this->app->get(\Kinetis\I18n\Translator::class);
        self::assertInstanceOf(\Kinetis\I18n\Translator::class, $translator);

        $refusal = new ForbiddenOperationException('The action "reprice" cannot run on record 42.');
        self::assertSame('Die Aktion „reprice“ kann nicht auf Datensatz 42 ausgeführt werden.', $catalogues->translate($refusal->getMessage(), new Locale('de'), $translator));
        self::assertNull($catalogues->translate('A reason the application gave.', new Locale('de'), $translator), "the application's own words are kept");

        $translated = $refusal->withMessage('x');
        self::assertInstanceOf(ForbiddenOperationException::class, $translated);
        self::assertSame(403, $translated->httpStatus());

        $failure = new AiFailure(AiFailureCategory::Timeout, null, 504);
        self::assertSame('Le fournisseur d\'IA n\'a pas répondu à temps.', $catalogues->translate($failure->getMessage(), new Locale('fr'), $translator));
        self::assertSame([AiFailureCategory::Timeout, 504, 'y'], [$failure->withMessage('y')->category, $failure->withMessage('y')->providerStatus, $failure->withMessage('y')->getMessage()]);
    }

    public function testEveryRefusalPatternReadsBackItsOwnEnglish(): void
    {
        $catalogues = $this->app->get(ExceptionCatalogues::class);
        self::assertInstanceOf(ExceptionCatalogues::class, $catalogues);

        foreach ($catalogues->all() as $domain => $patterns) {
            foreach ($patterns as $key => $pattern) {
                preg_match_all('/\{(\w+)\}/', $pattern, $names);
                $arguments = array_combine($names[1], array_map(static fn (string $name): string => "<{$name}>", $names[1]));
                $english = \MessageFormatter::formatMessage('en', $pattern, $arguments);

                self::assertIsString($english, "{$domain}.{$key}");
                self::assertSame($arguments, ExceptionCatalogues::read($pattern, $english), "{$domain}.{$key} reads back what it wrote");
            }
        }
    }

    public function testEveryRefusalIsTranslatedAsItsOwnKeyWhicheverPackageRegistersFirst(): void
    {
        $translator = $this->translator();
        $german = new Locale('de');

        foreach (self::registrationOrders() as $order => $catalogues) {
            foreach ($catalogues->all() as $domain => $patterns) {
                foreach ($patterns as $key => $pattern) {
                    $arguments = self::samples($pattern, $catalogues->choices($domain, $key));
                    $english = \MessageFormatter::formatMessage('en', $pattern, $arguments);
                    self::assertIsString($english, "{$domain}.{$key}");
                    $expected = $translator->translateOrNull($key, $arguments, $german, $domain);
                    self::assertIsString($expected, "{$domain}.{$key} has a German message");

                    self::assertSame($expected, $catalogues->translate($english, $german, $translator), "{$order}: {$domain}.{$key}");
                }
            }
        }
    }

    public function testTheMostSpecificPatternWins(): void
    {
        $translator = $this->translator();
        $german = new Locale('de');

        foreach (self::registrationOrders() as $order => $catalogues) {
            self::assertSame(
                $translator->translateOrNull('error.audit_entry_missing_for', ['entry' => '42', 'resource' => 'products'], $german, 'vector'),
                $catalogues->translate('No audit entry 42 for this products.', $german, $translator),
                "{$order}: not audit_entry_missing with entry \"42 for this products\"",
            );
            self::assertSame(
                $translator->translateOrNull('error.no_fields_to_filter', ['resource' => 'Orders'], $german, 'vector-ai'),
                $catalogues->translate('Orders has no field a filter could name.', $german, $translator),
                "{$order}: not no_field with field \"a filter could name\"",
            );
            self::assertSame(
                $translator->translateOrNull('error.create_forbidden', [], $german, 'vector'),
                $catalogues->translate('This account may not create records here.', $german, $translator),
                "{$order}: not vector-ai's view_forbidden",
            );
        }
    }

    public function testAReasonARefusalQuotesIsTranslatedOneLevelDeep(): void
    {
        $translator = $this->translator();
        $german = new Locale('de');

        foreach (self::registrationOrders() as $order => $catalogues) {
            // the resolver's own failure, quoted the way AiAvailability::provider() quotes it
            $failure = AiFailure::unconfigured('No model is chosen for assistant.');
            self::assertSame(
                'Der Assistent ist nicht konfiguriert: Für assistant ist kein Modell gewählt.',
                $catalogues->translate('The assistant is not configured: ' . $failure->getMessage(), $german, $translator),
                $order,
            );
            self::assertSame(
                'Filter in Alltagssprache sind nicht konfiguriert: The operator has not decided yet.',
                $catalogues->translate('Plain-language filters are not configured: The operator has not decided yet.', $german, $translator),
                "{$order}: a reason no pattern reads is kept",
            );
            self::assertSame(
                'Der Assistent ist nicht konfiguriert: Die Schreibhilfe ist nicht konfiguriert: No model is chosen for writing.',
                $catalogues->translate('The assistant is not configured: Writing help is not configured: No model is chosen for writing.', $german, $translator),
                "{$order}: one level only, the reason's own reason is kept",
            );
        }
    }

    public function testARefusalTheApplicationWordedIsKept(): void
    {
        $translator = $this->translator();

        foreach (self::registrationOrders() as $order => $catalogues) {
            self::assertNull($catalogues->translate('This account may not frobnicate widgets.', new Locale('de'), $translator), $order);
            self::assertNull($catalogues->translate('This account may not approve refunds over 100 EUR.', new Locale('de'), $translator), $order);
        }

        $tied = new ExceptionCatalogues(['a' => ['gone' => '{thing} is gone.'], 'b' => ['gone' => '{thing} is gone.']]);
        self::assertNull($tied->translate('The cart is gone.', new Locale('de'), $translator), 'equally specific patterns translate nothing');
    }

    private function translator(): \Kinetis\I18n\Translator
    {
        $translator = $this->app->get(\Kinetis\I18n\Translator::class);
        self::assertInstanceOf(\Kinetis\I18n\Translator::class, $translator);

        return $translator;
    }

    /** @return array<string, ExceptionCatalogues> Vector's and vector-ai's refusals, registered in each order */
    private static function registrationOrders(): array
    {
        $orders = [];

        foreach (['vector, vector-ai' => false, 'vector-ai, vector' => true] as $name => $aiFirst) {
            $app = new AppScope();
            $register = [
                static fn () => ExceptionCatalogues::register($app, VectorErrors::DOMAIN, VectorErrors::MESSAGES),
                static fn () => ExceptionCatalogues::register($app, AiMessages::DOMAIN, AiMessages::ERRORS, AiMessages::ERROR_CHOICES),
            ];

            foreach ($aiFirst ? array_reverse($register) : $register as $step) {
                $step();
            }

            $catalogues = $app->get(ExceptionCatalogues::class);
            self::assertInstanceOf(ExceptionCatalogues::class, $catalogues);
            $orders[$name] = $catalogues;
        }

        return $orders;
    }

    /**
     * Sample arguments of several words, so a lazy argument has something
     * to swallow; a count is a number, as the throw sites give it, and an
     * argument with fixed values takes its first.
     *
     * @param array<string, list<string>> $choices
     * @return array<string, string>
     */
    private static function samples(string $pattern, array $choices): array
    {
        preg_match_all('/\{(\w+)\}/', $pattern, $names);
        $samples = [];

        foreach ($names[1] as $name) {
            $samples[$name] = $choices[$name][0] ?? (in_array($name, ['max', 'limit', 'count', 'matches'], true) ? '500' : "the {$name} value");
        }

        return $samples;
    }
}
