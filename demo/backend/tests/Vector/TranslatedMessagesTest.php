<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\I18n\Locale;
use Kinetis\Validation\Exception\ValidationException;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Kinetis\Vector\Translation\ExceptionCatalogues;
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
}
