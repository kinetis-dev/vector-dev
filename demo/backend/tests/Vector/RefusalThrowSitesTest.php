<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\I18n\Locale;
use Kinetis\I18n\Translator;
use Kinetis\Vector\Auth\ActorResolverInterface;
use Kinetis\Vector\Exception\ConflictException;
use Kinetis\Vector\Exception\RecordNotFoundException;
use Kinetis\Vector\Exception\ResourceNotFoundException;
use Kinetis\Vector\Files\VectorStorage;
use Kinetis\Vector\Jobs\VectorQueue;
use Kinetis\Vector\Translation\ExceptionCatalogues;
use Kinetis\Vector\Translation\VectorErrors;
use Kinetis\VectorAi\Failure\AiFailure;
use Kinetis\VectorAi\Failure\AiFailureCategory;
use Kinetis\VectorAi\Translation\AiMessages;

/**
 * A refusal is translated only while its throw site's English equals a
 * registered pattern, so the two are tied here: a reworded throw site, or
 * a pattern removed or reworded, fails this test instead of quietly
 * falling back to English.
 *
 * The refusals built by a factory or a method are built for real and
 * read back to their key. Most refusals are thrown inline
 * (`new ForbiddenOperationException('...')`, about seventy sites in two
 * packages), with no factory to call, so those sites are read from the
 * installed source instead: each one's literal text, with its
 * interpolations as placeholders, must have the shape of exactly one
 * pattern, or be one of the refusals deliberately left in English below.
 * Every pattern must be reached by a site, a factory, or one of the
 * tests named in COVERED_ELSEWHERE.
 */
final class RefusalThrowSitesTest extends VectorTestCase
{
    /** The refusals a person reads; `new` of any other exception is not a refusal. */
    private const array REFUSALS = [
        'ForbiddenOperationException', 'ConflictException', 'RecordNotFoundException', 'ResourceNotFoundException',
        'InvalidListRequestException', 'JobFailedException', 'AiRequestException', 'AiFailure',
    ];

    /** The argument that carries the message: AiFailure's first is its category. */
    private const array MESSAGE_ARGUMENT = ['AiFailure' => 1];

    /** Thrown in a worker, whose reason is stored on the job's row: there is no request to take a language from. */
    private const array ENGLISH_CLASSES = ['JobFailedException'];

    /** Whole files of refusals a client's developer or a model reads: the list and aggregate grammars, the MCP tools. */
    private const array ENGLISH_FILES = ['vector:Query/ListRequest.php', 'vector:Query/AggregateRequest.php', 'vector:Mcp/VectorTools.php'];

    /**
     * Single refusals deliberately left in English, `{}` for what the
     * site interpolates: a request no admin screen sends (a client
     * developer's mistake), or an application developer's mistake.
     */
    private const array ENGLISH_SITES = [
        // the list grammar's filters and relation inputs, read by a client's developer
        'vector:Query/ResourceService.php' => [
            'Unknown operator {}.',
            'filter: "{}" takes a list of option values.',
            'filter: a flag group takes a list of option keys.',
            '"{}" is not a relation input of {}.',
            '"{}" is not a field this account may filter by.',
            '"{}" {}',
            '"{}" is not a relationship repeater of {}.',
            '"{}" is not a collection of {}.',
        ],
        // an action class that misdeclares itself, read by the application's developer
        'vector-ai:Actions/ProposeRewrites.php' => [
            '{} translates without a language tag: return one, such as de or pt-BR, from targetLocale().',
            '{}::instructions() is longer than {} characters.',
        ],
    ];

    /** Sites whose subject is chosen by a `match`, so their shape is no pattern's: Ai\AiRefusalsReadBackTest reads their refusals back. */
    private const array SITES_COVERED_ELSEWHERE = [
        'vector-ai:Auth/AiAvailability.php' => ['{} not available to this account.', '{} not configured: {}'],
    ];

    /** Patterns whose refusal no factory or literal site here produces, and the test that ties each to its code. */
    private const array COVERED_ELSEWHERE = [
        // VectorAccessMiddleware looks it up by key, not by reading a message back
        'vector:error.no_admin_access' => 'TranslatedMessagesTest::testNoAdminAccessReachesTheUserInTheirLanguage',
        // AiAvailability::provider() words the subject by feature
        'vector-ai:error.assistant_unavailable' => 'Ai\AiRefusalsReadBackTest',
        'vector-ai:error.assistant_unconfigured' => 'Ai\AiRefusalsReadBackTest',
        'vector-ai:error.filters_unavailable' => 'Ai\AiRefusalsReadBackTest',
        'vector-ai:error.filters_unconfigured' => 'Ai\AiRefusalsReadBackTest',
        'vector-ai:error.writing_unavailable' => 'Ai\AiRefusalsReadBackTest',
        'vector-ai:error.writing_unconfigured' => 'Ai\AiRefusalsReadBackTest',
    ];

    public function testEveryRefusalAFactoryBuildsIsReadBackToItsKey(): void
    {
        $reached = [];

        foreach ($this->factoryRefusals() as [$message, $domain, $key, $arguments]) {
            $this->assertReadsBack($message, $domain, $key, $arguments);
            $reached["{$domain}:{$key}"] = true;
        }

        self::assertCount(14, $reached, 'each factory case reaches a key of its own');
    }

    public function testEveryInlineRefusalHasExactlyOnePatternOrIsDeliberatelyEnglish(): void
    {
        $catalogues = $this->catalogues();
        $shapes = [];

        foreach ($catalogues->all() as $domain => $patterns) {
            foreach ($patterns as $key => $pattern) {
                $shapes[implode('{}', self::patternLiterals($pattern))][] = [$domain, $key, $pattern];
            }
        }

        $english = [];
        $unmatched = [];
        $sites = 0;

        foreach (self::sites() as [$file, $line, $class, $literals]) {
            $template = implode('{}', $literals);
            $where = "{$file}:{$line}";

            if (in_array($class, self::ENGLISH_CLASSES, true) || in_array($file, self::ENGLISH_FILES, true)) {
                continue;
            }

            if (in_array($template, [...self::ENGLISH_SITES[$file] ?? [], ...self::SITES_COVERED_ELSEWHERE[$file] ?? []], true)) {
                $english["{$file}|{$template}"] = true;
                continue;
            }

            $found = $shapes[$template] ?? [];

            if (count($found) !== 1) {
                $unmatched[] = "{$where} \"{$template}\" has " . count($found) . ' patterns of its shape';
                continue;
            }

            [$domain, $key, $pattern] = $found[0];
            $arguments = self::samples($pattern, $catalogues->choices($domain, $key));
            preg_match_all('/\{(\w+)\}/', $pattern, $names);
            $message = self::fill($literals, array_map(static fn (string $name): string => $arguments[$name], $names[1]));
            $this->assertReadsBack($message, $domain, $key, $arguments, $where);
            $sites++;
        }

        self::assertSame([], $unmatched, 'reworded, or a new refusal: give it a pattern, or list it as deliberately English');
        self::assertGreaterThan(50, $sites, 'the scan found the inline throw sites');

        foreach ([...self::ENGLISH_SITES, ...self::SITES_COVERED_ELSEWHERE] as $file => $templates) {
            foreach ($templates as $template) {
                self::assertArrayHasKey("{$file}|{$template}", $english, "{$file}: \"{$template}\" is listed but no longer thrown");
            }
        }
    }

    public function testEveryPatternIsReachedByARefusal(): void
    {
        $reached = [];

        foreach ($this->factoryRefusals() as [, $domain, $key]) {
            $reached["{$domain}:{$key}"] = true;
        }

        $shapes = [];

        foreach (self::sites() as [, , , $literals]) {
            $shapes[implode('{}', $literals)] = true;
        }

        foreach ($this->catalogues()->all() as $domain => $patterns) {
            foreach ($patterns as $key => $pattern) {
                if (isset($shapes[implode('{}', self::patternLiterals($pattern))])) {
                    $reached["{$domain}:{$key}"] = true;
                }
            }
        }

        foreach (array_keys(self::COVERED_ELSEWHERE) as $key) {
            self::assertArrayNotHasKey($key, $reached, "{$key} is reached here: drop it from COVERED_ELSEWHERE");
            $reached[$key] = true;
        }

        $all = [];

        foreach ($this->catalogues()->all() as $domain => $patterns) {
            foreach (array_keys($patterns) as $key) {
                $all[] = "{$domain}:{$key}";
            }
        }

        self::assertSame([], array_values(array_diff($all, array_keys($reached))), 'a pattern no refusal is worded as any more');
    }

    public function testTheScannedClassesAreEveryTranslatableRefusal(): void
    {
        foreach (self::sourceFiles() as $label => $path) {
            $source = (string) file_get_contents($path);

            if (preg_match('/^(?:abstract |final )*class (\w+)[^{]*(?:extends VectorException|implements [^{]*TranslatableExceptionInterface)/m', $source, $match) === 1) {
                self::assertContains($match[1], [...self::REFUSALS, 'VectorException'], "{$label} declares a refusal the scan does not read");
            }
        }
    }

    /**
     * The refusals built by their own factory or method, with sample
     * arguments: [message, domain, key, arguments].
     *
     * @return list<array{string, string, string, array<string, string>}>
     */
    private function factoryRefusals(): array
    {
        $resolved = new AppScope();
        $resolved->instance(ActorResolverInterface::class, $this->createStub(ActorResolverInterface::class));
        $v = VectorErrors::DOMAIN;
        $ai = AiMessages::DOMAIN;

        $refusals = [
            [RecordNotFoundException::of('products', '42')->getMessage(), $v, 'error.record_missing', ['resource' => 'products', 'id' => '42']],
            [ConflictException::stale('products')->getMessage(), $v, 'error.record_stale', ['resource' => 'products']],
            [ConflictException::changedSince('products', ['Name', 'Unit price'])->getMessage(), $v, 'error.record_changed_since', ['resource' => 'products', 'fields' => 'Name, Unit price']],
            [ResourceNotFoundException::slug('dashboards/sales')->getMessage(), $v, 'error.resource_missing', ['slug' => 'dashboards/sales']],
            [(string) VectorQueue::fromConfig(new AppScope(), new Config([]))->unavailableReason(), $v, 'error.jobs_need_actor_resolver', []],
            [(string) VectorQueue::fromConfig($resolved, new Config([]))->unavailableReason(), $v, 'error.jobs_need_queue', []],
            [
                (string) VectorQueue::fromConfig($resolved, new Config(['VECTOR_QUEUE_CONNECTION' => 'jobs']))->unavailableReason(),
                $v, 'error.queue_connection_unset', ['connection' => 'jobs', 'key' => 'QUEUE_JOBS_CONNECTION'],
            ],
            [(string) VectorStorage::fromConfig(new AppScope(), new Config([]))->unavailableReason(), $v, 'error.uploads_need_filesystem', []],
            [
                (string) VectorStorage::fromConfig(new AppScope(), new Config(['VECTOR_STORAGE_CONNECTION' => 'media']))->unavailableReason(),
                $v, 'error.storage_connection_unset', ['connection' => 'media', 'key' => 'FILESYSTEM_MEDIA_ROOT'],
            ],
        ];

        $categories = [
            AiFailureCategory::Timeout->name => 'failure.timeout',
            AiFailureCategory::TooLarge->name => 'failure.too_large',
            AiFailureCategory::Refused->name => 'failure.refused',
            AiFailureCategory::Unavailable->name => 'failure.unavailable',
            AiFailureCategory::InvalidRequest->name => 'failure.invalid_request',
        ];

        foreach (AiFailureCategory::cases() as $category) {
            self::assertArrayHasKey($category->name, $categories, "the {$category->name} failure's message has no key here");
            $refusals[] = [(new AiFailure($category))->getMessage(), $ai, $categories[$category->name], []];
        }

        return $refusals;
    }

    /** @param array<string, string> $arguments */
    private function assertReadsBack(string $message, string $domain, string $key, array $arguments, string $where = ''): void
    {
        $catalogues = $this->catalogues();
        $label = trim("{$where} {$domain}.{$key}: \"{$message}\"");
        $pattern = $catalogues->all()[$domain][$key] ?? null;
        self::assertIsString($pattern, "{$label} has no pattern");
        self::assertSame($arguments, ExceptionCatalogues::read($pattern, $message, $catalogues->choices($domain, $key)), "{$label} reads back its arguments");

        $translator = $this->app->get(Translator::class);
        self::assertInstanceOf(Translator::class, $translator);
        $german = new Locale('de');
        $expected = $translator->translateOrNull($key, $arguments, $german, $domain);
        self::assertIsString($expected, $label);
        self::assertSame($expected, $catalogues->translate($message, $german, $translator), "{$label} is translated as its own key");
    }

    private function catalogues(): ExceptionCatalogues
    {
        $catalogues = $this->app->get(ExceptionCatalogues::class);
        self::assertInstanceOf(ExceptionCatalogues::class, $catalogues);

        return $catalogues;
    }

    /** @return array<string, string> "package:path under src" => absolute path, of both packages */
    private static function sourceFiles(): array
    {
        $files = [];

        foreach (['vector' => VectorErrors::class, 'vector-ai' => AiMessages::class] as $package => $class) {
            // the installed package's src/, wherever Composer put it
            $root = dirname((string) (new \ReflectionClass($class))->getFileName(), 2);
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                    $files[$package . ':' . substr($file->getPathname(), strlen($root) + 1)] = $file->getPathname();
                }
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * Every inline refusal of both packages: where it is thrown, the
     * class, and its message's literal text around what it interpolates,
     * once per branch of a `? :` message. A message with no literal text
     * of its own (a reason passed on) is the caller's, not a site's.
     *
     * @return list<array{string, int, string, list<string>}>
     */
    private static function sites(): array
    {
        $sites = [];

        foreach (self::sourceFiles() as $label => $path) {
            $tokens = array_values(array_filter(
                \PhpToken::tokenize((string) file_get_contents($path)),
                static fn (\PhpToken $t): bool => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
            ));

            foreach ($tokens as $i => $token) {
                // the class and the index of its call's `(`, set together
                $class = null;
                $open = 0;

                if ($token->is(T_NEW) && isset($tokens[$i + 2]) && $tokens[$i + 2]->text === '(') {
                    $class = self::shortName($tokens[$i + 1]->text);
                    $open = $i + 2;
                } elseif ($token->text === 'AiFailure' && ($tokens[$i + 1]->text ?? '') === '::' && ($tokens[$i + 2]->text ?? '') === 'unconfigured') {
                    $class = 'AiFailure::unconfigured';
                    $open = $i + 3;
                }

                if ($class === null || !in_array(explode('::', $class)[0], self::REFUSALS, true)) {
                    continue;
                }

                $index = $class === 'AiFailure' ? self::MESSAGE_ARGUMENT['AiFailure'] : 0;
                $argument = self::arguments($tokens, $open)[$index] ?? [];

                foreach (self::branches($argument) as $branch) {
                    $literals = self::literals($branch);

                    if (implode('', $literals) !== '') {
                        $sites[] = [$label, $token->line, explode('::', $class)[0], $literals];
                    }
                }
            }
        }

        return $sites;
    }

    private static function shortName(string $name): string
    {
        $parts = explode('\\', $name);

        return end($parts);
    }

    /**
     * The tokens of each argument of the call whose `(` is at $open.
     *
     * @param list<\PhpToken> $tokens
     * @return list<list<\PhpToken>>
     */
    private static function arguments(array $tokens, int $open): array
    {
        $arguments = [[]];
        $depth = 0;
        $inString = false;

        for ($i = $open + 1; isset($tokens[$i]); $i++) {
            $t = $tokens[$i];

            if ($t->text === '"') {
                $inString = !$inString;
            } elseif (in_array($t->text, ['(', '[', '{'], true) || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif (in_array($t->text, [')', ']', '}'], true)) {
                if ($depth === 0) {
                    return $arguments;
                }

                $depth--;
            } elseif ($t->text === ',' && $depth === 0 && !$inString) {
                $arguments[] = [];
                continue;
            }

            $arguments[count($arguments) - 1][] = $t;
        }

        return $arguments;
    }

    /**
     * The message's alternatives: both branches of a `cond ? a : b`
     * argument, else the argument itself.
     *
     * @param list<\PhpToken> $argument
     * @return list<list<\PhpToken>>
     */
    private static function branches(array $argument): array
    {
        $depth = 0;
        $inString = false;
        $question = null;

        foreach ($argument as $i => $t) {
            if ($t->text === '"') {
                $inString = !$inString;
            } elseif (in_array($t->text, ['(', '[', '{'], true) || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif (in_array($t->text, [')', ']', '}'], true)) {
                $depth--;
            } elseif ($depth === 0 && !$inString && $t->text === '?') {
                $question = $i;
            } elseif ($depth === 0 && !$inString && $t->text === ':' && $question !== null) {
                return [array_slice($argument, $question + 1, $i - $question - 1), array_slice($argument, $i + 1)];
            }
        }

        return [$argument];
    }

    /**
     * The message's literal text, split where it interpolates or
     * concatenates anything else: text, then a placeholder, then text.
     *
     * @param list<\PhpToken> $tokens
     * @return list<string>
     */
    private static function literals(array $tokens): array
    {
        $literals = [''];
        $placeholder = false;
        $depth = 0;
        $inString = false;
        $hole = static function () use (&$literals, &$placeholder): void {
            if (!$placeholder) {
                $literals[] = '';
                $placeholder = true;
            }
        };
        $text = static function (string $text) use (&$literals, &$placeholder): void {
            $literals[count($literals) - 1] .= $text;
            $placeholder = false;
        };

        foreach ($tokens as $t) {
            if ($t->text === '"' && $depth === 0) {
                $inString = !$inString;
            } elseif ($inString && $depth === 0 && $t->is(T_ENCAPSED_AND_WHITESPACE)) {
                $text(stripcslashes($t->text));
            } elseif (!$inString && $depth === 0 && $t->is(T_CONSTANT_ENCAPSED_STRING)) {
                $text($t->text[0] === "'"
                    ? str_replace(['\\\\', "\\'"], ['\\', "'"], substr($t->text, 1, -1))
                    : stripcslashes(substr($t->text, 1, -1)));
            } elseif (!$inString && $depth === 0 && $t->text === '.') {
                continue;
            } else {
                if (in_array($t->text, ['(', '[', '{'], true) || $t->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                    $depth++;
                } elseif (in_array($t->text, [')', ']', '}'], true)) {
                    $depth--;
                }

                $hole();
            }
        }

        return $literals;
    }

    /**
     * The pattern's literal text around its arguments, as literals()
     * gives a site's.
     *
     * @return list<string>
     */
    private static function patternLiterals(string $pattern): array
    {
        $parts = preg_split('/\{[A-Za-z0-9_]+\}/', $pattern);
        self::assertIsArray($parts);

        return array_map(static fn (string $part): string => str_replace("''", "'", $part), $parts);
    }

    /**
     * Sample arguments of several words, so a lazy argument has something
     * to swallow; a count is a number, and an argument with fixed values
     * takes its first.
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

    /**
     * The site's message with $values in its placeholders, in order: an
     * argument the pattern repeats is given once per placeholder.
     *
     * @param list<string> $literals
     * @param list<string> $values
     */
    private static function fill(array $literals, array $values): string
    {
        $message = $literals[0];

        foreach (array_slice($literals, 1) as $i => $literal) {
            $message .= ($values[$i] ?? '') . $literal;
        }

        return $message;
    }
}
