<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Orm\Metadata\MetadataRegistry;
use Kinetis\Vector\Registry\ResourceCompiler;
use PHPUnit\Framework\TestCase;

/**
 * Vector reads kinetis/orm's compiled metadata key by key. Every key and
 * every property type the ORM can write is one ResourceCompiler knows,
 * read here from the ORM's own type declarations: a kinetis/orm release
 * that adds a key or a type fails this test on the upgrade, instead of
 * reaching an application as a mapping Vector mishandles.
 */
final class OrmMappingVocabularyTest extends TestCase
{
    public function testEveryMetadataKeyTheOrmWritesIsOneVectorKnows(): void
    {
        $shapes = self::shapes();

        self::assertSame(ResourceCompiler::ENTITY_KEYS, self::keys($shapes['EntityMapping']), 'EntityMapping');
        self::assertSame(ResourceCompiler::PROPERTY_KEYS, self::keys($shapes['PropertyMapping']), 'PropertyMapping');
        self::assertSame(ResourceCompiler::EMBEDDED_KEYS, self::keys($shapes['EmbeddedMapping']), 'EmbeddedMapping');
        self::assertSame(ResourceCompiler::INVERSE_KEYS, self::keys($shapes['InverseMapping']), 'InverseMapping');
        self::assertSame(ResourceCompiler::JOIN_KEYS, self::keys($shapes['JoinMapping']), 'JoinMapping');
    }

    public function testEveryPropertyTypeTheOrmWritesIsOneVectorKnows(): void
    {
        preg_match('/\btype: ((?:\'\w+\'\|?)+)/', self::shapes()['PropertyMapping'], $type);
        preg_match_all("/'(\\w+)'/", $type[1] ?? '', $literals);

        self::assertSame(ResourceCompiler::PROPERTY_TYPES, $literals[1]);
    }

    /** The declarations parse: a shape this test cannot read fails rather than passing on nothing. */
    public function testTheShapesAreRead(): void
    {
        self::assertSame(['PropertyMapping', 'EmbeddedMapping', 'InverseMapping', 'JoinMapping', 'EntityMapping'], array_keys(self::shapes()));
        self::assertSame(['name', 'column'], array_slice(self::keys('array{name: string, column: string, x: list<array{y: int}>}'), 0, 2));
    }

    /** @return array<string, string> each `@phpstan-type` name => its array shape */
    private static function shapes(): array
    {
        $doc = (string) (new \ReflectionClass(MetadataRegistry::class))->getDocComment();
        preg_match_all('/@phpstan-type (\w+) (array\{.*\})\s*$/m', $doc, $matches, PREG_SET_ORDER);
        $shapes = [];

        foreach ($matches as [, $name, $shape]) {
            $shapes[$name] = $shape;
        }

        return $shapes;
    }

    /**
     * The top-level keys of an `array{...}` shape, in order.
     *
     * @return list<string>
     */
    private static function keys(string $shape): array
    {
        $body = substr($shape, strlen('array{'), -1);
        $keys = [];
        $depth = 0;
        $start = 0;

        foreach (str_split($body . ',') as $i => $char) {
            if ($char === '{' || $char === '<' || $char === '(') {
                $depth++;
            } elseif ($char === '}' || $char === '>' || $char === ')') {
                $depth--;
            } elseif ($char === ',' && $depth === 0) {
                $keys[] = trim(explode(':', substr($body, $start, $i - $start), 2)[0]);
                $start = $i + 1;
            }
        }

        return $keys;
    }
}
