<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Auth\DemoPasswordHasher;
use App\Domain\Category;
use App\Domain\Customer;
use App\Domain\CustomerProfile;
use App\Domain\Order;
use App\Domain\OrderLine;
use App\Domain\OrderStatus;
use App\Domain\Product;
use App\Domain\ProductStatus;
use App\Domain\Tag;
use App\Domain\User;
use App\Tests\Vector\Fixtures\Level;
use App\Vector\TagResource;
use Kinetis\Orm\Attributes\BelongsTo as OrmBelongsTo;
use Kinetis\Orm\Attributes\Column;
use Kinetis\Orm\Attributes\Embeddable;
use Kinetis\Orm\Attributes\Embedded;
use Kinetis\Orm\Attributes\Entity;
use Kinetis\Orm\Attributes\HasMany as OrmHasMany;
use Kinetis\Orm\Attributes\Id as EntityId;
use Kinetis\Orm\Attributes\Transient;
use Kinetis\Orm\Converter;
use Kinetis\Orm\Date as Day;
use Kinetis\Orm\Metadata\MetadataRegistry;
use Kinetis\Vector\Actions\ActionRequest;
use Kinetis\Vector\Actions\ActionResponse;
use Kinetis\Vector\Actions\VectorAction;
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\Auth\PasswordHasherInterface;
use Kinetis\Vector\Badge;
use Kinetis\Vector\Exception\ResourceCompileException;
use Kinetis\Vector\Fields\BelongsTo;
use Kinetis\Vector\Fields\Boolean;
use Kinetis\Vector\Fields\BooleanGroup;
use Kinetis\Vector\Fields\Color;
use Kinetis\Vector\Fields\Computed;
use Kinetis\Vector\Fields\Country;
use Kinetis\Vector\Fields\Currency;
use Kinetis\Vector\Fields\Date;
use Kinetis\Vector\Fields\DateRange;
use Kinetis\Vector\Fields\DateTime;
use Kinetis\Vector\Fields\Email;
use Kinetis\Vector\Fields\HasMany;
use Kinetis\Vector\Fields\Id;
use Kinetis\Vector\Fields\Image;
use Kinetis\Vector\Fields\Json;
use Kinetis\Vector\Fields\KeyValue;
use Kinetis\Vector\Fields\ManyToMany;
use Kinetis\Vector\Fields\Money;
use Kinetis\Vector\Fields\Number;
use Kinetis\Vector\Fields\Password;
use Kinetis\Vector\Fields\Repeater;
use Kinetis\Vector\Fields\RichText;
use Kinetis\Vector\Fields\Select;
use Kinetis\Vector\Fields\Tag as TagField;
use Kinetis\Vector\Fields\Text;
use Kinetis\Vector\Fields\Textarea;
use Kinetis\Vector\FullText;
use Kinetis\Vector\Registry\ResourceCompiler;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\Validation\DateBounds;
use Kinetis\Vector\VectorResource;
use Kinetis\Vector\Write\EntityWriter;
use PHPUnit\Framework\TestCase;

/**
 * The resource compiler on its own, with no database: small resources
 * over the demo's entities, compiled together with the fixtures at the
 * end of this file, and the exact descriptor or refusal they produce.
 */
final class ResourceCompilerTest extends TestCase
{
    /** Compiled with every resource under test: the relation targets the fixtures name. */
    private const array FIXTURES = [CompilerCustomers::class, CompilerOrders::class, CompilerOrderLines::class, CompilerProducts::class, CompilerCategories::class];

    /** The shop's entities, every relationship target among them, and the board fixtures at the end of this file. */
    private const array ENTITIES = [Category::class, Customer::class, CustomerProfile::class, Order::class, OrderLine::class, Product::class, Tag::class, User::class, CompilerBoard::class, CompilerCard::class, CompilerNote::class, CompilerCoupon::class, MappingVoucher::class, MappingLedger::class, MappingShelf::class, MappingBook::class, MappingParcel::class, MappingReceipt::class, MappingToggle::class, MappingBooking::class];

    public function testEachFieldTypeFiltersWithTheOperatorsOfItsShape(): void
    {
        $shapes = [];

        foreach (['id', 'number', 'money', 'boolean', 'date', 'datetime', 'select', 'country', 'currency', 'booleanGroup', 'tag', 'belongsTo', 'richtext', 'hasOne', 'hasMany', 'manyToMany', 'repeater', 'string', 'email'] as $type) {
            $shapes[$type] = ResourceCompiler::operatorShape($type);
        }

        self::assertSame([
            'id' => 'id',
            'number' => 'number',
            'money' => 'number',
            'boolean' => 'boolean',
            'date' => 'datetime',
            'datetime' => 'datetime',
            'select' => 'enum',
            'country' => 'enum',
            'currency' => 'enum',
            'booleanGroup' => 'list',
            'tag' => 'list',
            'belongsTo' => 'belongsTo',
            'richtext' => 'presence',
            'hasOne' => null,
            'hasMany' => null,
            'manyToMany' => null,
            'repeater' => null,
            'string' => 'string',
            'email' => 'string',
        ], $shapes);

        self::assertSame(['eq', 'ne', 'like', 'nlike', 'in', 'nin'], ResourceCompiler::operatorsFor(['type' => 'string', 'filterable' => true]), 'a field that states no nullability takes no null operators');
        self::assertSame(['eq', 'null', 'nnull'], ResourceCompiler::operatorsFor(['type' => 'boolean', 'filterable' => true, 'nullable' => true]));
        self::assertSame([], ResourceCompiler::operatorsFor(['type' => 'string', 'filterable' => false, 'nullable' => true]), 'a field that is not filterable takes no operator');
        self::assertSame([], ResourceCompiler::operatorsFor(['type' => 'hasMany', 'filterable' => true]));
    }

    public function testADependentChoiceListNamesAnotherFieldAndCarriesItsLabel(): void
    {
        $fields = [
            'team' => ['type' => 'belongsTo', 'label' => 'Support team'],
            'assignee' => ['type' => 'belongsTo', 'label' => 'Assignee', 'relation' => ['dependsOn' => ['field' => 'team', 'on' => 'team']]],
        ];

        $checked = ResourceCompiler::checkDependencies($fields, 'Owner');
        self::assertSame(['field' => 'team', 'on' => 'team', 'label' => 'Support team'], $checked['assignee']['relation']['dependsOn']);

        $this->expectException(ResourceCompileException::class);
        $this->expectExceptionMessage('Resource Owner, field "team": depends on team, which is not another field of the form');
        ResourceCompiler::checkDependencies(['team' => ['type' => 'belongsTo', 'label' => 'Team', 'relation' => ['dependsOn' => ['field' => 'team', 'on' => 'team']]]], 'Owner');
    }

    public function testALooseFieldTakesTheValueTypeOfItsFieldType(): void
    {
        $valueTypes = [];

        foreach ([
            Number::make('count'),
            Number::make('whole')->decimals(0),
            Number::make('ratio')->decimals(2),
            Money::make('amount'),
            Boolean::make('notify'),
            Date::make('day'),
            DateTime::make('at'),
            Text::make('note'),
        ] as $field) {
            $valueTypes[$field->name()] = ResourceCompiler::compileLoose($field, [], 'Owner')['valueType'];
        }

        self::assertSame(['count' => 'int', 'whole' => 'int', 'ratio' => 'float', 'amount' => 'int', 'notify' => 'bool', 'day' => 'timestamp', 'at' => 'timestamp', 'note' => 'string'], $valueTypes);
        self::assertFalse(ResourceCompiler::compileLoose(Text::make('note')->required(), [], 'Owner')['nullable']);

        $this->expectException(ResourceCompileException::class);
        $this->expectExceptionMessage('Resource Owner, field "kind": is a select with no options; call options()');
        ResourceCompiler::compileLoose(Select::make('kind'), [], 'Owner');
    }

    public function testALooseRelationLinksToARegisteredResource(): void
    {
        $slugs = [CompilerCustomers::class => 'compiler-customers'];
        $customer = ResourceCompiler::compileLoose(BelongsTo::to('customer', CompilerCustomers::class), $slugs, 'Owner');
        self::assertSame(['compiler-customers', 'int'], [$customer['relation']['resource'], $customer['valueType']]);

        self::assertSame('Resource Owner, field "customer": names no target resource', self::refusal(static fn () => ResourceCompiler::compileLoose(BelongsTo::make('customer'), $slugs, 'Owner')));
        self::assertSame('Resource Owner, field "order": ' . CompilerOrders::class . ' is not a registered resource', self::refusal(static fn () => ResourceCompiler::compileLoose(BelongsTo::to('order', CompilerOrders::class), $slugs, 'Owner')));
    }

    public function testTheFieldPredicatesReadTheCompiledType(): void
    {
        self::assertTrue(ResourceCompiler::isSelect(['type' => 'country']));
        self::assertFalse(ResourceCompiler::isSelect(['type' => 'currency']));
        self::assertFalse(ResourceCompiler::isMultiple(['type' => 'select']), 'a select that states no mode holds one value');
        self::assertTrue(ResourceCompiler::isMultiple(['type' => 'country', 'multiple' => true]));
        self::assertTrue(ResourceCompiler::isList(['type' => 'tag']));
        self::assertTrue(ResourceCompiler::isList(['type' => 'select', 'multiple' => true]));
        self::assertFalse(ResourceCompiler::isList(['type' => 'select', 'multiple' => false]));
        self::assertTrue(ResourceCompiler::isFlagColumns(['type' => 'booleanGroup', 'flags' => ['vip' => 'is_vip']]));
        self::assertFalse(ResourceCompiler::isFlagColumns(['type' => 'booleanGroup']), 'a JSON-mode group maps no flag columns');
        self::assertFalse(ResourceCompiler::isFlagColumns(['type' => 'select', 'flags' => ['vip' => 'is_vip']]));
        self::assertTrue(ResourceCompiler::isCollection(['type' => 'repeater']));
        self::assertFalse(ResourceCompiler::isCollection(['type' => 'tag']));
        self::assertSame(['any', 'all'], ResourceCompiler::operatorsFor(['type' => 'tag', 'filterable' => true]));
    }

    public function testADependentChoiceListNeverMatchesAFlagGroupOrAList(): void
    {
        $others = [
            'booleanGroup' => ['type' => 'booleanGroup', 'label' => 'Flags'],
            'tag' => ['type' => 'tag', 'label' => 'Keywords'],
            'select' => ['type' => 'select', 'multiple' => true, 'label' => 'Platforms'],
        ];

        foreach ($others as $type => $other) {
            $fields = ['other' => $other, 'assignee' => ['type' => 'belongsTo', 'label' => 'Assignee', 'relation' => ['dependsOn' => ['field' => 'other', 'on' => 'team']]]];
            self::assertSame("Resource Owner, field \"assignee\": depends on other, a {$type} field, which holds no single value to match", self::refusal(static fn () => ResourceCompiler::checkDependencies($fields, 'Owner')));
        }
    }

    public function testALooseSelectTakesTheValueTypeOfItsOptions(): void
    {
        $int = ResourceCompiler::compileLoose(Select::make('code')->options([404 => 'Not found', 500 => 'Error']), [], 'Owner');
        self::assertSame(['int', [404, 500]], [$int['valueType'], array_column($int['options'], 'value')], 'a select of integers holds an int');

        $text = ResourceCompiler::compileLoose(Select::make('code')->options([404 => 'Not found', 'gone' => 'Gone']), [], 'Owner');
        self::assertSame(['string', ['404', 'gone']], [$text['valueType'], array_column($text['options'], 'value')], 'one text value makes every value text');

        $many = ResourceCompiler::compileLoose(Select::make('codes')->options(['a' => 'A', 'b' => 'B'])->multiple()->default(['b']), [], 'Owner');
        self::assertSame(['json', null, ['b']], [$many['valueType'], $many['enum'], $many['default']], 'a multiple select holds a list');
        self::assertNull(ResourceCompiler::compileLoose(Select::make('code')->options(['a' => 'A'])->default(null), [], 'Owner')['default'], 'a null default is no default to check');
        self::assertNull(ResourceCompiler::compileLoose(Select::make('codes')->options(['a' => 'A'])->multiple()->default(null), [], 'Owner')['default']);

        $country = ResourceCompiler::compileLoose(Country::make('country')->only(['FR', 'DE']), [], 'Owner');
        self::assertSame(['string', ['FR', 'DE']], [$country['valueType'], array_column($country['options'], 'value')]);
        self::assertSame(
            'Resource Owner, field "country": offers "XX", which is not an assigned ISO 3166-1 alpha-2 country code',
            self::refusal(static fn () => ResourceCompiler::compileLoose(Country::make('country')->only(['FR', 'XX']), [], 'Owner')),
        );
    }

    public function testALooseFlagGroupTagOrJsonInputHoldsJson(): void
    {
        $flags = ResourceCompiler::compileLoose(BooleanGroup::make('notify')->options(['email' => 'Email', 'sms' => 'SMS'])->default(['sms' => true]), [], 'Owner');
        self::assertSame(['json', 'json', false, ['sms' => true]], [$flags['valueType'], $flags['storage'], $flags['nullable'], $flags['default']]);
        self::assertNull(ResourceCompiler::compileLoose(BooleanGroup::make('notify')->options(['email' => 'Email'])->default(null), [], 'Owner')['default'], 'a null default is no default to check');
        self::assertSame([], ResourceCompiler::compileLoose(BooleanGroup::make('notify')->options(['email' => 'Email'])->default([]), [], 'Owner')['default'], 'an empty object ticks no flag');

        foreach ([['push' => true], ['email'], ['email' => 'yes'], 'email'] as $default) {
            self::assertSame(
                'Resource Owner, field "notify": is a flag group, whose default is an object of some of its option keys to true or false',
                self::refusal(static fn () => ResourceCompiler::compileLoose(BooleanGroup::make('notify')->options(['email' => 'Email'])->default($default), [], 'Owner')),
            );
        }

        self::assertSame('json', ResourceCompiler::compileLoose(TagField::make('keywords'), [], 'Owner')['valueType']);

        $json = ResourceCompiler::compileLoose(Json::make('doc'), [], 'Owner');
        $keyValue = ResourceCompiler::compileLoose(KeyValue::make('pairs'), [], 'Owner');
        self::assertSame([['json', 'objectOrList'], ['json', 'object']], [[$json['valueType'], $json['jsonObjects']], [$keyValue['valueType'], $keyValue['jsonObjects']]]);
        self::assertArrayNotHasKey('jsonObjects', ResourceCompiler::compileLoose(Text::make('note'), [], 'Owner'), 'only a JSON or key-value input keeps its objects');
    }

    public function testTheDescriptorOfAResource(): void
    {
        $compiled = $this->compile();
        $orders = $compiled['compiler-orders'];

        self::assertSame(['compiler-categories', 'compiler-customers', 'compiler-order-lines', 'compiler-orders', 'compiler-products'], array_keys($compiled));
        self::assertSame(['Orders', 'Order'], [$orders['label'], $orders['labelSingular']], 'labels default to the table and the entity');
        self::assertSame(['Clients', 'Client'], [$compiled['compiler-customers']['label'], $compiled['compiler-customers']['labelSingular']]);
        self::assertSame('number', $orders['titleField'], 'the title defaults to the first string field');
        self::assertSame([
            'columns' => ['id', 'number', 'customer', 'status', 'totalCents', 'placedAt', 'lines', 'reference'],
            'extra' => ['currency'],
            'defaultSort' => [['field' => 'id', 'order' => 'asc']],
            'perPage' => 25,
            'perPageOptions' => [10, 25, 50, 100],
            'maxPerPage' => 200,
            'search' => ['number'],
            'groupable' => ['number', 'customer'],
            'summaries' => [],
            'exportLimit' => 10000,
            'exportQueueLimit' => 250000,
            'bulkLimit' => 1000,
        ], $orders['table_view']);
        self::assertSame(['created' => 'createdAt', 'updated' => 'updatedAt'], $orders['timestamps']);
        self::assertSame(['possible' => true, 'reason' => null], $orders['creation'], 'the total has a default, the timestamps are set and the lines are a collection');
        self::assertSame(['lines'], $orders['ownedRelations']);
        self::assertSame(['number' => 'number'], $orders['searchColumns']);
        self::assertTrue($orders['globallySearchable']);
        self::assertFalse($compiled['compiler-customers']['globallySearchable'], 'a resource with nothing to search is not globally searchable');
        self::assertSame(['fields' => ['quantity', 'unitPriceCents'], 'mode' => 'relationship', 'min' => 0, 'max' => 100, 'sortable' => false, 'orderBy' => null], self::field($orders, 'lines')['repeater'], 'a row writes every field but the parent, the hidden product and the identifier');
        self::assertSame(['currency' => 'currency'], self::field($compiled['compiler-order-lines'], 'order')['relation']['carry'], 'a price in the order\'s currency has the order carry it');
        self::assertSame(['readonly' => true, 'nullable' => true, 'valueType' => 'string'], array_intersect_key(self::field($orders, 'reference'), ['readonly' => 0, 'nullable' => 0, 'valueType' => 0]));
    }

    /**
     * An identifier the application assigns, with no default, is
     * required like any other property: the Id field is never on a
     * form, so nothing could supply it.
     */
    public function testAnAssignedIdentifierWithoutADefaultMakesCreationImpossible(): void
    {
        $compiled = $this->compile(new #[Resource(CompilerCoupon::class, slug: 'coupons')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make('code'), Text::make('label')];
            }
        });

        self::assertSame(['possible' => false, 'reason' => 'the entity\'s "code" property is required but not administered; declare a field for it or override create()'], $compiled['coupons']['creation']);
    }

    /** A resource whose constructor takes dependencies compiles: its definition is read without them. */
    public function testAResourceWithDependenciesCompiles(): void
    {
        $compiled = $this->compile(new #[Resource(Tag::class, slug: 'dependent-tags')] class (new \stdClass()) extends VectorResource {
            public function __construct(public readonly \stdClass $dependency) {}

            public function fields(): array
            {
                return [Id::make(), Text::make('name')];
            }
        });

        self::assertSame(['id', 'name'], array_column($compiled['dependent-tags']['fields'], 'name'));
    }

    public function testEveryPropertyOfTheEntityIsDescribedForTheWriter(): void
    {
        $compiled = $this->compile(new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {});
        $categories = $compiled['compiler-categories'];
        $customers = $compiled['compiler-customers'];

        self::assertSame([
            'id' => ['kind' => 'column', 'nullable' => true, 'hasDefault' => true, 'type' => 'int'],
            'name' => ['kind' => 'column', 'nullable' => false, 'hasDefault' => false, 'type' => 'string'],
            'slug' => ['kind' => 'column', 'nullable' => false, 'hasDefault' => false, 'type' => 'string'],
            'description' => ['kind' => 'column', 'nullable' => true, 'hasDefault' => true, 'type' => 'string'],
            'position' => ['kind' => 'column', 'nullable' => false, 'hasDefault' => false, 'type' => 'int'],
            'parent' => ['kind' => 'belongsTo', 'nullable' => true, 'hasDefault' => false, 'type' => 'int'],
            'products' => ['kind' => 'hasMany', 'nullable' => false, 'hasDefault' => false, 'type' => null, 'owned' => false],
        ], $categories['entityProperties']);
        self::assertSame(['kind' => 'manyToMany', 'nullable' => false, 'hasDefault' => false, 'type' => null], $compiled['tags']['entityProperties']['products']);
        self::assertSame(['kind' => 'hasOne', 'nullable' => true, 'hasDefault' => false, 'type' => null, 'owned' => true], $customers['entityProperties']['profile']);
        self::assertSame(['profile'], $customers['ownedRelations']);
        self::assertSame(['created' => 'createdAt', 'updated' => null], $customers['timestamps']);
        self::assertSame(['created' => null, 'updated' => null], $categories['timestamps']);
    }

    public function testCreationNeedsEveryRequiredPropertySupplied(): void
    {
        $categories = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Text::make('slug'), Number::make('position')];
            }
        };
        $bare = new #[Resource(Order::class, slug: 'bare-orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('number')];
            }
        };
        $readonly = new #[Resource(Tag::class, slug: 'readonly-tags')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->readonly(), Color::make('color')];
            }
        };
        $hidden = new #[Resource(Tag::class, slug: 'hidden-tags', relationTarget: true)] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->hideFromForms(), Color::make('color')];
            }
        };
        $compiled = $this->compile($categories, $bare, $readonly, $hidden);
        $required = static fn (string $name): array => ['possible' => false, 'reason' => "the entity's \"{$name}\" property is required but not administered; declare a field for it or override create()"];

        self::assertSame(['possible' => true, 'reason' => null], $compiled['compiler-customers']['creation'], 'the timestamp is set and the orders are a collection');
        self::assertSame(['possible' => true, 'reason' => null], $compiled['categories']['creation'], 'a nullable parent may stay empty');
        self::assertSame($required('customer'), $compiled['bare-orders']['creation'], 'the first property nothing supplies is named');
        self::assertSame($required('name'), $compiled['readonly-tags']['creation']);
        self::assertSame($required('name'), $compiled['hidden-tags']['creation']);
    }

    public function testAComputedValueTravelsWithItsSourcesAndAPriceWithItsCurrency(): void
    {
        $orders = new #[Resource(Order::class, slug: 'priced-orders')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    Text::make('number'),
                    Text::make('currency')->hideFromIndex(),
                    Money::make('totalCents')->currencyField('currency'),
                    Computed::make('doubled')->as('money')->currencyField('currency')->from(['totalCents', 'notes'])->method('doubled'),
                    Textarea::make('notes')->hideFromIndex(),
                    Computed::make('summary')->from(['notes', 'number'])->method('summary'),
                ];
            }

            /** @param array<string, mixed> $order */
            public function doubled(array $order): int
            {
                return is_int($order['totalCents'] ?? null) ? 2 * $order['totalCents'] : 0;
            }

            /** @param array<string, mixed> $order */
            public function summary(array $order): string
            {
                return is_string($order['number'] ?? null) ? $order['number'] : '';
            }
        };
        $compiled = $this->compile($orders)['priced-orders'];

        self::assertSame(['id', 'number', 'totalCents', 'doubled', 'summary'], $compiled['table_view']['columns']);
        self::assertSame(['currency', 'notes'], $compiled['table_view']['extra'], 'each hidden dependency once, none already shown');
        self::assertSame([], $compiled['show_view']['extra']);
    }

    public function testARelationLinksToTheMarkedResourceOfItsEntity(): void
    {
        $orders = new #[Resource(Order::class, slug: 'derived-orders')] class extends VectorResource {};
        $lines = new #[Resource(OrderLine::class, slug: 'derived-lines')] class extends VectorResource {};
        $compiled = $this->compile($orders, $lines)['derived-lines'];

        self::assertSame('compiler-orders', self::field($compiled, 'order')['relation']['resource'], 'compiler-orders is marked though discovered second');
        self::assertSame('compiler-products', self::field($compiled, 'product')['relation']['resource']);
    }

    public function testDerivationMapsEachPropertyTypeToItsField(): void
    {
        $products = new #[Resource(Product::class, slug: 'derived-products')] class extends VectorResource {};
        $tags = new #[Resource(Tag::class, slug: 'derived-tags')] class extends VectorResource {};
        $compiled = $this->compile($products, $tags)['derived-products'];

        self::assertSame(['number', ['decimals' => 2]], [self::field($compiled, 'weightKg')['type'], self::field($compiled, 'weightKg')['props']]);
        self::assertSame('boolean', self::field($compiled, 'isFeatured')['type']);
        self::assertSame(['manyToMany', false, 'derived-tags'], [self::field($compiled, 'tags')['type'], self::field($compiled, 'tags')['nullable'], self::field($compiled, 'tags')['relation']['resource']]);
        self::assertSame('sku', $compiled['titleField']);
    }

    public function testTheTitleSkipsSelectAndLongTextFields(): void
    {
        $orders = new #[Resource(Order::class, slug: 'titled-orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Select::make('status')->of(OrderStatus::class), Textarea::make('notes'), Text::make('number')];
            }
        };

        self::assertSame('number', $this->compile($orders)['titled-orders']['titleField']);
    }

    public function testTimestampsMayBeDeclaredAndMustBeTimestamps(): void
    {
        $none = new #[Resource(Customer::class, slug: 'unstamped-customers')] class extends VectorResource {
            public function timestamps(): array
            {
                return ['created' => null, 'updated' => null];
            }
        };
        self::assertSame(['created' => null, 'updated' => null], $this->compile($none)['unstamped-customers']['timestamps']);

        $wrong = new #[Resource(Customer::class, slug: 'misstamped-customers')] class extends VectorResource {
            public function timestamps(): array
            {
                return ['created' => 'name', 'updated' => null];
            }
        };
        $this->assertRefused('Resource ' . $wrong::class . ': timestamp property "name" is not a DateTimeImmutable property of App\Domain\Customer', $wrong);
    }

    public function testSoftDeletionNamesANullableTimestamp(): void
    {
        $unmapped = new #[Resource(Customer::class, slug: 'soft-customers')] class extends VectorResource {
            public function softDeletes(): string
            {
                return 'deletedAt';
            }
        };
        $this->assertRefused('Resource ' . $unmapped::class . ': softDeletes() names "deletedAt", which is not a mapped property of App\Domain\Customer', $unmapped);

        $required = new #[Resource(Customer::class, slug: 'soft-customers')] class extends VectorResource {
            public function softDeletes(): string
            {
                return 'createdAt';
            }
        };
        $this->assertRefused('Resource ' . $required::class . ': softDeletes() names "createdAt", which is not a nullable DateTimeImmutable property', $required);
    }

    public function testASlugBelongsToOneResource(): void
    {
        $first = new #[Resource(Tag::class, slug: 'labels')] class extends VectorResource {};
        $second = new #[Resource(Tag::class, slug: 'labels')] class extends VectorResource {};

        $this->expectException(ResourceCompileException::class);
        $this->expectExceptionMessage('Resource ' . $second::class . ': slug "labels" is already used by ' . $first::class);
        new ResourceCompiler(MetadataRegistry::fromClasses(self::ENTITIES), [$first::class, $second::class]);
    }

    public function testAFieldMustBeSortableSearchableOrSummarizedOnlyWhereItsColumnAllows(): void
    {
        $sort = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function defaultSort(): array
            {
                return ['-shade'];
            }
        };
        $this->assertRefused('Resource ' . $sort::class . ': default sort names "shade", which is not a sortable field', $sort);

        $search = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Number::make('position')->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($search, 'position', 'is not a string column and cannot be searchable'), $search);

        $summary = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->summarize('sum')];
            }
        };
        $this->assertRefused(self::fieldRefusal($summary, 'name', 'is not a numeric column and cannot carry a summary'), $summary);
    }

    public function testAConditionNamesAnotherFieldAndACollectionOnlyByPresence(): void
    {
        $valid = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    Text::make('name'),
                    Textarea::make('description'),
                    Text::make('slug')->visibleWhen('products', 'nnull')->disabledWhen('description', 'null'),
                    HasMany::to('products', CompilerProducts::class),
                ];
            }
        };
        self::assertSame(
            ['visible' => [['field' => 'products', 'op' => 'nnull', 'value' => null]], 'required' => [], 'disabled' => [['field' => 'description', 'op' => 'null', 'value' => null]]],
            self::field($this->compile($valid)['categories'], 'slug')['conditions'],
        );

        $missing = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->visibleWhen('missing', 'eq', 'x')];
            }
        };
        $this->assertRefused(self::fieldRefusal($missing, 'name', 'has a visible condition on "missing", which is not a field of the same form'), $missing);

        $collection = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->requiredWhen('products', 'eq', 'x'), HasMany::to('products', CompilerProducts::class)];
            }
        };
        $this->assertRefused(self::fieldRefusal($collection, 'name', 'has a required condition on the collection "products"; only null and nnull apply'), $collection);
    }

    public function testAComputedFieldIsAPublicMethodShownAndNeverWritten(): void
    {
        $valid = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->as('select')->options(['top' => 'Top'])->from(['name'])->method('tier'), Computed::make('trashed')->method('tier')];
            }

            /** @param array<string, mixed> $category */
            public function tier(array $category): string
            {
                return 'top';
            }
        };
        $tier = self::field($this->compile($valid)['categories'], 'tier');
        self::assertSame([true, true, 'string'], [$tier['readonly'], $tier['nullable'], $tier['valueType']]);

        $noMethod = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')];
            }
        };
        $this->assertRefused(self::fieldRefusal($noMethod, 'tier', 'is computed but names no method; call method()'), $noMethod);

        $protected = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->method('tier')];
            }

            protected function tier(): string
            {
                return 'top';
            }
        };
        $this->assertRefused(self::fieldRefusal($protected, 'tier', 'is computed by tier(), which is not a public instance method of the resource'), $protected);

        $static = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->method('tier')];
            }

            public static function tier(): string
            {
                return 'top';
            }
        };
        $this->assertRefused(self::fieldRefusal($static, 'tier', 'is computed by tier(), which is not a public instance method of the resource'), $static);

        $sortable = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->method('fields')->sortable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($sortable, 'tier', 'is computed per record in PHP, so it cannot be sortable'), $sortable);

        $searchable = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->method('fields')->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($searchable, 'tier', 'is computed per record in PHP, so it cannot be searchable'), $searchable);

        $select = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Computed::make('tier')->as('select')->method('fields')];
            }
        };
        $this->assertRefused(self::fieldRefusal($select, 'tier', 'is computed as a select but lists no options; call options()'), $select);

        $collection = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), HasMany::to('products', CompilerProducts::class), Computed::make('tier')->from(['products'])->method('fields')];
            }
        };
        $this->assertRefused(self::fieldRefusal($collection, 'tier', 'is computed from "products", which is not a field of the resource holding a value of its own'), $collection);
    }

    public function testAMenuBadgeFiltersOnFilterableFieldsWithTheirOperators(): void
    {
        $valid = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->filterable(), Number::make('position')->filterable()];
            }

            public function badge(): Badge
            {
                return Badge::count(['trashed' => 'only', 'name' => ['like' => 'a'], 'or' => [['position' => ['gt' => 1]], ['name' => 'b']]], 'warning', 'busy');
            }
        };
        self::assertSame([
            'filter' => ['trashed' => ['eq' => 'only'], 'name' => ['like' => 'a'], 'or' => [['position' => ['gt' => '1']], ['name' => ['eq' => 'b']]]],
            'color' => 'warning',
            'label' => 'busy',
        ], $this->compile($valid)['categories']['badge']);

        $blank = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function badge(): Badge
            {
                return Badge::count([], ' ');
            }
        };
        $this->assertRefused($blank::class . '::badge() has no color.', $blank);

        $unfilterable = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')];
            }

            public function badge(): Badge
            {
                return Badge::count(['trashed' => 'only', 'name' => 'a']);
            }
        };
        $this->assertRefused($unfilterable::class . '::badge() filters on "name", which is not a filterable field of the resource.', $unfilterable);

        $operator = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->filterable()];
            }

            public function badge(): Badge
            {
                return Badge::count(['or' => [['name' => 'b']], 'name' => ['gt' => 'a']]);
            }
        };
        $this->assertRefused($operator::class . '::badge() filters "name" with "gt", which that field does not take.', $operator);

        $nested = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->filterable(), Text::make('slug')];
            }

            public function badge(): Badge
            {
                return Badge::count(['and' => [['name' => 'a'], ['slug' => 'b']]]);
            }
        };
        $this->assertRefused($nested::class . '::badge() filters on "slug", which is not a filterable field of the resource.', $nested);
    }

    public function testASearchResultShowsATextSubtitleAndAnImage(): void
    {
        $subtitle = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function searchSubtitle(): string
            {
                return 'id';
            }
        };
        $this->assertRefused($subtitle::class . '::searchSubtitle() names "id", which is not a text, number or single select field of the resource.', $subtitle);

        $image = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function searchImage(): string
            {
                return 'name';
            }
        };
        $this->assertRefused($image::class . '::searchImage() names "name", which is not an image field of the resource.', $image);
    }

    public function testARichTextFieldNamesItsImagesMentionsAndPlainText(): void
    {
        $valid = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    Text::make('name'),
                    Image::make('imageKey'),
                    BelongsTo::to('category', CompilerCategories::class),
                    RichText::make('description')->imageField('imageKey')->mentions('category')->textField('slug')->searchable(),
                ];
            }
        };
        $compiled = $this->compile($valid)['products'];
        self::assertSame(['slug', 'slug'], [self::field($compiled, 'description')['textColumn'], self::field($compiled, 'description')['searchColumn']]);
        self::assertSame(['description' => 'slug'], $compiled['searchColumns'], 'a rich-text field is searched through its plain-text column');

        $mentions = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), RichText::make('description')->mentions('name')];
            }
        };
        $this->assertRefused(self::fieldRefusal($mentions, 'description', 'allows mentions, which need mentions() naming a belongsTo or manyToMany field of the resource'), $mentions);

        $images = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), RichText::make('description')->imageField('name')];
            }
        };
        $this->assertRefused(self::fieldRefusal($images, 'description', 'allows images, which need imageField() naming a file or image field of the resource'), $images);

        $textField = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), RichText::make('description')->textField('stock')];
            }
        };
        $this->assertRefused(self::fieldRefusal($textField, 'description', 'names textField "stock", which is not a string property of the entity'), $textField);

        $searchable = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), RichText::make('description')->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($searchable, 'description', 'is a rich-text field; searching it needs textField() naming a string property the writer fills with its plain text'), $searchable);

        $sortable = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), RichText::make('description')->sortable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($sortable, 'description', 'is a rich-text field, which cannot be sorted or summarized'), $sortable);
    }

    /** A feature is built in or an extension name: a letter, then letters and digits, and nothing after them, not even a newline. */
    public function testARichTextFeatureIsBuiltInOrAnExtensionName(): void
    {
        $extension = new #[Resource(Product::class, slug: 'products')] class extends FeatureProducts {};
        self::assertSame(['bold', 'callout2'], self::field($this->compile($extension)['products'], 'description')['richtext']['features']);

        $refused = [
            'strike-through' => new #[Resource(Product::class, slug: 'products')] class extends FeatureProducts { public const array FEATURES = ['bold', 'strike-through']; },
            '2callout' => new #[Resource(Product::class, slug: 'products')] class extends FeatureProducts { public const array FEATURES = ['bold', '2callout']; },
            "callout\n" => new #[Resource(Product::class, slug: 'products')] class extends FeatureProducts { public const array FEATURES = ['bold', "callout\n"]; },
        ];

        foreach ($refused as $feature => $resource) {
            $this->assertRefused(self::fieldRefusal($resource, 'description', "allows \"{$feature}\", which is no rich-text feature and no extension name"), $resource);
        }
    }

    public function testASearchableRelationMatchesItsTargetsTitleAndFullTextCoversSearchableTextFields(): void
    {
        $products = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('sku')->searchable(), Text::make('name')->searchable(), Textarea::make('description')->searchable(), BelongsTo::to('category', CompilerCategories::class)->searchable()];
            }

            public function fullText(): FullText
            {
                return FullText::on('description', 'name')->config('english');
            }
        };
        $compiled = $this->compile($products)['products'];

        self::assertSame(['sku', 'name', 'description', 'category'], $compiled['table_view']['search'], 'in the order of the fields');
        self::assertSame(['sku' => 'sku'], $compiled['searchColumns'], 'LIKE leaves the indexed columns to the index');
        self::assertSame(['category' => ['column' => 'category_id', 'resource' => 'compiler-categories']], $compiled['searchRelations']);
        self::assertSame(['columns' => ['description' => 'description', 'name' => 'name'], 'config' => 'english'], $compiled['fullText'], 'in the order the index lists them');
        self::assertTrue(self::field($compiled, 'category')['searchable']);

        // a searchable relation, or a full-text index, is enough to search on its own
        $lines = new #[Resource(OrderLine::class, slug: 'lines')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BelongsTo::to('order', CompilerOrders::class)->searchable(), Number::make('quantity')];
            }
        };
        $compiled = $this->compile($lines)['lines'];
        self::assertSame([[], ['order'], true], [$compiled['searchColumns'], $compiled['table_view']['search'], $compiled['globallySearchable']]);
        self::assertArrayNotHasKey('fullText', $compiled);

        $indexed = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->searchable()];
            }

            public function fullText(): FullText
            {
                return FullText::on('name');
            }
        };
        $compiled = $this->compile($indexed)['categories'];
        self::assertSame([[], ['name'], true, 'simple'], [$compiled['searchColumns'], $compiled['table_view']['search'], $compiled['globallySearchable'], $compiled['fullText']['config']]);
        self::assertArrayNotHasKey('searchRelations', $compiled);
    }

    public function testASearchableRelationNeedsATextTitle(): void
    {
        $lines = new #[Resource(OrderLine::class, slug: 'lines')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BelongsTo::to('order', UntitledOrders::class)->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($lines, 'order', 'is searchable, but the title field "id" of untitled-orders is not a string column'), new UntitledOrders(), $lines);

        // a computed title has no column to match: the target's own compile refuses it first
        $computed = new #[Resource(OrderLine::class, slug: 'lines')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BelongsTo::to('order', ComputedTitleOrders::class)->searchable()];
            }
        };
        $this->assertRefused('Resource ' . ComputedTitleOrders::class . ': title field "label" maps no column', new ComputedTitleOrders(), $computed);

        // only a belongsTo matches through its target
        $orders = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('number'), HasMany::to('lines', CompilerOrderLines::class)->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($orders, 'lines', 'is not a string column and cannot be searchable'), $orders);
    }

    public function testFullTextNamesSearchableTextFieldsAndAConfigurationName(): void
    {
        $refusals = [
            'fullText() names no field' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = []; },
            'fullText() names "nope", which is not a text field of the resource' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = ['name', 'nope']; },
            'fullText() names "position", which is not a text field of the resource' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = ['position']; },
            'fullText() names "label", which is not a text field of the resource' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = ['label']; },
            'fullText() names "slug", which is not searchable' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = ['name', 'slug']; },
            'fullText() names "name" twice' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const array FIELDS = ['name', 'description', 'name']; },
        ];

        foreach ($refusals as $reason => $resource) {
            $this->assertRefused('Resource ' . $resource::class . ": {$reason}", $resource);
        }

        $configs = [
            'english' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'english'; },
            'x' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'x'; },
            'pg_simple2' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'pg_simple2'; },
            str_repeat('x', 63) => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'; },
        ];

        foreach ($configs as $config => $resource) {
            self::assertSame((string) $config, $this->compile($resource)['categories']['fullText']['config']);
        }

        // a name PostgreSQL could read as something else, or a literal it could break out of
        $names = [
            '' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = ''; },
            'English' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'English'; },
            'pg_catalog.english' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'pg_catalog.english'; },
            "english'" => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = "english'"; },
            ' english' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = ' english'; },
            'english ' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'english '; },
            '2english' => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = '2english'; },
            str_repeat('x', 64) => new #[Resource(Category::class, slug: 'categories')] class extends FullTextCategories { public const string CONFIG = 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx'; },
        ];

        foreach ($names as $config => $resource) {
            self::assertSame($config, $resource::CONFIG);
            $this->assertRefused('Resource ' . $resource::class . ": fullText() configures \"{$config}\", which is not a PostgreSQL text search configuration name", $resource);
        }
    }

    public function testAKeyValueFieldCannotBeSortedFilteredOrSearched(): void
    {
        $refusal = 'is a key-value field, which cannot be sorted, filtered, searched or summarized';

        $sortable = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), KeyValue::make('attributes')->sortable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($sortable, 'attributes', $refusal), $sortable);

        $filterable = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), KeyValue::make('attributes')->filterable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($filterable, 'attributes', $refusal), $filterable);

        $searchable = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), KeyValue::make('attributes')->searchable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($searchable, 'attributes', $refusal), $searchable);
    }

    public function testAHashedPasswordNamesAPasswordHasher(): void
    {
        $plain = new #[Resource(User::class, slug: 'users')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Password::make('passwordHash')];
            }
        };
        self::assertSame([], self::field($this->compile($plain)['users'], 'passwordHash')['props']);

        $hashed = new #[Resource(User::class, slug: 'users')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)];
            }
        };
        self::assertSame(['hasher' => DemoPasswordHasher::class], self::field($this->compile($hashed)['users'], 'passwordHash')['props']);

        $notAHasher = new #[Resource(User::class, slug: 'users')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Password::make('passwordHash')->props(['hasher' => \stdClass::class])];
            }
        };
        $this->assertRefused(self::fieldRefusal($notAHasher, 'passwordHash', 'is hashed by stdClass, which does not implement ' . PasswordHasherInterface::class), $notAHasher);

        $notAClass = new #[Resource(User::class, slug: 'users')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Password::make('passwordHash')->props(['hasher' => 42])];
            }
        };
        $this->assertRefused(self::fieldRefusal($notAClass, 'passwordHash', 'is hashed by int, which does not implement ' . PasswordHasherInterface::class), $notAClass);
    }

    /** A password field never reads its column back: not sorted, filtered, searched, edited in the list or shown. */
    public function testAPasswordIsNeverReadBack(): void
    {
        $refused = [
            'is a password and cannot be sortable' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->sortable()];
                }
            },
            'is a password and cannot be filterable' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->filterable()];
                }
            },
            'is a password and cannot be searchable' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->searchable()];
                }
            },
            'is a password and cannot be inline' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->inlineEditable()];
                }
            },
            'is a password and cannot be shown on index' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->onlyOnIndex()];
                }
            },
            'is a password and cannot be shown on show' => new #[Resource(User::class, slug: 'users')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)->onlyOnShow()];
                }
            },
            'is a password and cannot be the title' => new #[Resource(User::class, slug: 'users', title: 'passwordHash')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), Password::make('passwordHash')->hashed(DemoPasswordHasher::class)];
                }
            },
        ];

        foreach ($refused as $reason => $resource) {
            $this->assertRefused(self::fieldRefusal($resource, 'passwordHash', $reason), $resource);
        }
    }

    public function testARuleNamesAFrameworkConstraint(): void
    {
        $resource = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->rule(\stdClass::class)];
            }
        };
        $this->assertRefused(self::fieldRefusal($resource, 'name', 'has the rule stdClass, which is not a Kinetis\Validation\Constraint'), $resource);

        // an action's input is compiled loose, through the same check
        $action = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function actions(): array
            {
                return [CompilerRuleAction::class];
            }
        };
        $this->assertRefused('Resource ' . CompilerRuleAction::class . ', field "note": has the rule stdClass, which is not a Kinetis\Validation\Constraint', $action);
    }

    public function testACurrencyFieldDefaultsToAnAllowedCode(): void
    {
        $valid = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('number'), Currency::make('currency')->allowed(['EUR', 'USD'])->default('EUR')];
            }
        };
        self::assertSame('EUR', self::field($this->compile($valid)['orders'], 'currency')['default']);

        $outside = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('number'), Currency::make('currency')->allowed(['EUR', 'USD'])->default('JPY')];
            }
        };
        $this->assertRefused(self::fieldRefusal($outside, 'currency', 'defaults to a currency it does not allow'), $outside);
    }

    public function testAnInlineFieldIsASimpleValueEditableOnUpdate(): void
    {
        $text = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Textarea::make('description')->inlineEditable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($text, 'description', 'is a text field, which cannot be edited inline'), $text);

        $hidden = new #[Resource(Category::class, slug: 'categories')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name')->inlineEditable()->hideFromForms()];
            }
        };
        $this->assertRefused(self::fieldRefusal($hidden, 'name', 'is inline-editable but not editable on update'), $hidden);
    }

    public function testAPriceInARelatedCurrencyNamesATextColumnOfTheRelation(): void
    {
        $nested = new #[Resource(OrderLine::class, slug: 'lines')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BelongsTo::to('order', CompilerOrders::class), Money::make('unitPriceCents')->currencyField('order.currency.code')];
            }
        };
        $this->assertRefused(self::fieldRefusal($nested, 'unitPriceCents', 'currencyField "order.currency.code" names no text column of compiler-orders'), $nested);

        $computed = new #[Resource(OrderLine::class, slug: 'lines')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BelongsTo::to('order', CompilerOrders::class), Money::make('unitPriceCents')->currencyField('order.reference')];
            }
        };
        $this->assertRefused(self::fieldRefusal($computed, 'unitPriceCents', 'currencyField "order.reference" names no text column of compiler-orders'), $computed);
    }

    public function testAMoneyFieldsCurrencyIsAColumnOrStartsWithABelongsTo(): void
    {
        $dotted = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('notes'), Money::make('totalCents')->currencyField('notes.code')];
            }
        };
        $this->assertRefused(self::fieldRefusal($dotted, 'totalCents', 'currencyField "notes.code" does not start with a belongsTo field'), $dotted);

        $unknown = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Money::make('totalCents')->currencyField('ghost')];
            }
        };
        $this->assertRefused(self::fieldRefusal($unknown, 'totalCents', 'currencyField "ghost" is not a column-mapped field'), $unknown);

        // on a form only, too: no list or record view reads the currency, so the field type check is the one that refuses
        $formOnly = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Money::make('totalCents')->currencyField('ghost.code')->onlyOnForms()];
            }
        };
        $this->assertRefused(self::fieldRefusal($formOnly, 'totalCents', 'currencyField "ghost.code" does not start with a belongsTo field'), $formOnly);
    }

    public function testARepeaterRowWritesTheFieldsItNamesAndEveryRequiredOne(): void
    {
        $ordered = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Repeater::make('lines')->relationship('lines', CompilerOrderLines::class)->fields(['unitPriceCents', 'quantity'])->min(1)->max(5)];
            }
        };
        self::assertSame(['fields' => ['unitPriceCents', 'quantity'], 'mode' => 'relationship', 'min' => 1, 'max' => 5, 'sortable' => false, 'orderBy' => null], self::field($this->compile($ordered)['orders'], 'lines')['repeater']);

        $parent = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Repeater::make('lines')->relationship('lines', CompilerOrderLines::class)->fields(['order', 'quantity', 'unitPriceCents'])];
            }
        };
        $this->assertRefused(self::fieldRefusal($parent, 'lines', 'names "order", which is not a writable field of Order line'), $parent);

        $partial = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Repeater::make('lines')->relationship('lines', CompilerOrderLines::class)->fields(['quantity'])];
            }
        };
        $this->assertRefused(self::fieldRefusal($partial, 'lines', 'leaves out "unitPriceCents", which a new Order line row requires'), $partial);
    }

    public function testARelationNamesARegisteredResourceOverItsMappedRelationship(): void
    {
        $refusals = [
            ['category', 'names no target resource', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), BelongsTo::make('category')];
                }
            }],
            ['category', TagResource::class . ' is not a registered resource', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), BelongsTo::to('category', TagResource::class)];
                }
            }],
            ['maker', 'is not a #[BelongsTo] property', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), BelongsTo::to('maker', CompilerCategories::class)];
                }
            }],
            ['category', 'is not a #[HasOne]/#[HasMany] property', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), HasMany::to('category', CompilerCategories::class)];
                }
            }],
            ['category', 'is not a #[ManyToMany] property', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), ManyToMany::to('category', CompilerCategories::class)];
                }
            }],
            ['category', 'depends on nope, which App\Domain\Category does not map', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('name'), BelongsTo::to('category', CompilerCategories::class)->dependsOn('name', 'nope')];
                }
            }],
        ];

        foreach ($refusals as [$field, $reason, $resource]) {
            $this->assertRefused(self::fieldRefusal($resource, $field, $reason), $resource);
        }
    }

    public function testAnActionIsCompiledWithItsFields(): void
    {
        $valid = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function actions(): array
            {
                return [CompilerAssignAction::class];
            }
        };
        $actions = $this->compile($valid)['tags']['actions'];

        self::assertSame(['compiler-assign'], array_column($actions, 'name'));
        self::assertArrayHasKey(0, $actions, 'the actions are a list');
        self::assertSame(1, $actions[0]['chunkSize'], 'a chunk holds at least one record');
        self::assertSame(['compiler-customers', 'int'], [$actions[0]['fields'][0]['relation']['resource'], $actions[0]['fields'][0]['valueType']]);

        $badName = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function actions(): array
            {
                return [CompilerBadNameAction::class];
            }
        };
        $this->assertRefused('Resource ' . $badName::class . ': action ' . CompilerBadNameAction::class . ' has the name "not_kebab"; an action name is lower-case kebab-case', $badName);

        $condition = new #[Resource(Tag::class, slug: 'tags')] class extends VectorResource {
            public function actions(): array
            {
                return [CompilerConditionAction::class];
            }
        };
        $this->assertRefused('Resource ' . CompilerConditionAction::class . ', field "note": has a visible condition on "missing", which is not a field of the same form', $condition);
    }

    public function testAFlagGroupInColumnsModeWritesEachFlagsBoolColumn(): void
    {
        $board = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    Text::make('title'),
                    // a flag with a default, one without, then one with again: the group starts with no value
                    BooleanGroup::make('state')->options(['isMuted' => 'Muted', 'isActive' => 'Active', 'isPinned' => 'Pinned'])->sortable()->filterable(),
                    // every flag with a default: so has the group
                    BooleanGroup::make('lock')->options(['isLocked' => 'Locked']),
                    // a default of its own wins over the properties'
                    BooleanGroup::make('star')->options(['isStarred' => 'Starred'])->default(['isStarred' => true]),
                ];
            }

            public function defaultSort(): array
            {
                return ['-state.isActive', 'id'];
            }
        };
        $compiled = $this->compile($board)['boards'];
        $state = self::field($compiled, 'state');

        self::assertSame(['isMuted' => 'is_muted', 'isActive' => 'is_active', 'isPinned' => 'is_pinned'], $state['flags']);
        self::assertSame([false, 'json', false, true], [$state['nullable'], $state['valueType'], $state['sortable'], $state['flagsSortable']], 'the group sorts by each flag, never as a whole');
        self::assertSame([false, null], [$state['hasDefault'], $state['default']]);
        self::assertSame([true, ['isLocked' => true]], [self::field($compiled, 'lock')['hasDefault'], self::field($compiled, 'lock')['default']]);
        self::assertSame(['isStarred' => true], self::field($compiled, 'star')['default']);
        self::assertSame('is_active', $compiled['columns']['state.isActive']);
        self::assertSame([
            'name' => 'state.isActive',
            'type' => 'boolean',
            'label' => 'State: Active',
            'column' => 'is_active',
            'valueType' => 'bool',
            'nullable' => false,
            'filterable' => true,
            'sortable' => true,
            'operators' => ['eq'],
            'views' => [],
            'rules' => [],
        ], ResourceCompiler::flagField($state, 'isActive'), 'one flag reads as the boolean field of its column');
        $locked = ResourceCompiler::flagField(self::field($compiled, 'lock'), 'isLocked');
        self::assertNotNull($locked);
        self::assertSame([false, false, []], [$locked['filterable'], $locked['sortable'], $locked['operators']], 'a flag of a group neither filterable nor sortable');
        self::assertNull(ResourceCompiler::flagField($state, 'nope'));
        self::assertSame([['field' => 'state.isActive', 'order' => 'desc'], ['field' => 'id', 'order' => 'asc']], $compiled['table_view']['defaultSort']);
        self::assertSame(['possible' => true, 'reason' => null], $compiled['creation'], 'the group writes the required isActive');
        self::assertSame(['notes'], $compiled['ownedRelations'], 'the owned relations are a list');

        $deeper = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BooleanGroup::make('state')->options(['isActive' => 'Active'])->sortable()];
            }

            public function defaultSort(): array
            {
                return ['state.isActive.x'];
            }
        };
        $this->assertRefused('Resource ' . $deeper::class . ': default sort names "state.isActive.x", which is not a sortable field', $deeper);
    }

    public function testAFlagIsABoolPropertyWrittenByOneGroupAlone(): void
    {
        $notBool = [
            'nope' => new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), BooleanGroup::make('state')->options(['nope' => 'Unmapped'])];
                }
            },
            'title' => new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), BooleanGroup::make('state')->options(['title' => 'A string'])];
                }
            },
            'isArchived' => new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), BooleanGroup::make('state')->options(['isArchived' => 'A nullable bool'])];
                }
            },
        ];

        foreach ($notBool as $flag => $resource) {
            $this->assertRefused(self::fieldRefusal($resource, 'state', "names the flag \"{$flag}\", which is not a bool property of " . CompilerBoard::class . '; in columns mode every option key is one, or call json()'), $resource);
        }

        $field = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Boolean::make('isPinned'), BooleanGroup::make('state')->options(['isActive' => 'Active', 'isPinned' => 'Pinned'])];
            }
        };
        $this->assertRefused(self::fieldRefusal($field, 'state', 'names the flag "isPinned", which is also a field of the resource; a flag is written by its group alone'), $field);

        $twice = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BooleanGroup::make('state')->options(['isActive' => 'Active']), BooleanGroup::make('quiet')->options(['isMuted' => 'Muted', 'isActive' => 'Active'])];
            }
        };
        $this->assertRefused(self::fieldRefusal($twice, 'state', 'names the flag "isActive", which the flag group "quiet" names too; a flag is written by one group alone'), $twice);
    }

    public function testCreationCountsTheFlagsOfEveryGroupOnTheForm(): void
    {
        // isActive, which a new board requires, is neither the first flag of its group nor in the last group
        $board = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BooleanGroup::make('state')->options(['isMuted' => 'Muted', 'isActive' => 'Active']), BooleanGroup::make('lock')->options(['isLocked' => 'Locked'])];
            }
        };
        self::assertSame(['possible' => true, 'reason' => null], $this->compile($board)['boards']['creation']);

        $hidden = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), BooleanGroup::make('state')->options(['isActive' => 'Active'])->hideFromForms()];
            }
        };
        self::assertFalse($this->compile($hidden)['boards']['creation']['possible'], 'a group off the form writes nothing');
    }

    public function testAFieldWithNoColumnCannotBeSortable(): void
    {
        $orders = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), HasMany::to('lines', CompilerOrderLines::class)->sortable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($orders, 'lines', 'maps no column and cannot be sortable'), $orders);
    }

    public function testASelectTypesItsOptionsAndDefaultAsItsPropertyStoresThem(): void
    {
        $products = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    // a string property: 404 reads and writes as "404"
                    Select::make('currency')->options([404 => 'Not found', 'EUR' => 'Euro'])->default(404),
                    Select::make('stock')->options([1 => 'One', 2 => 'Two']),
                    Select::make('channels')->options(['web' => 'Web', 'retail' => 'Retail'])->multiple()->filterable()->default(['retail']),
                    // an enum property and no options: the enum's cases
                    Select::make('status'),
                ];
            }
        };
        $compiled = $this->compile($products)['products'];
        $currency = self::field($compiled, 'currency');
        $channels = self::field($compiled, 'channels');

        self::assertSame([['404', 'EUR'], '404'], [array_column($currency['options'], 'value'), $currency['default']]);
        self::assertSame([1, 2], array_column(self::field($compiled, 'stock')['options'], 'value'));
        self::assertSame([null, ['retail'], ['any', 'all', 'null', 'nnull']], [$channels['enum'], $channels['default'], $channels['operators']]);
        self::assertSame(['draft', 'active', 'archived'], array_column(self::field($compiled, 'status')['options'], 'value'));

        $orders = new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    // options of its own on an enum property are kept
                    Select::make('status')->options(['pending' => 'Waiting', 'paid' => 'Paid']),
                    // an enum's cases offered over a string property
                    Select::make('currency')->of(OrderStatus::class),
                ];
            }
        };
        $compiled = $this->compile($orders)['orders'];
        self::assertSame(['Waiting', 'Paid'], array_column(self::field($compiled, 'status')['options'], 'label'));
        self::assertSame([null, ['pending', 'paid', 'shipped', 'cancelled']], [self::field($compiled, 'currency')['enum'], array_column(self::field($compiled, 'currency')['options'], 'value')]);

        $boards = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Select::make('level')->of(Level::class)];
            }
        };
        self::assertSame([Level::class, [1, 2]], [self::field($this->compile($boards)['boards'], 'level')['enum'], array_column(self::field($this->compile($boards)['boards'], 'level')['options'], 'value')], 'an int-backed enum');
    }

    public function testASelectIsRefusedOptionsOrADefaultItsPropertyCannotHold(): void
    {
        $refusals = [
            ['stock', 'stores an int, but not every option value is an integer', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('stock')->options(['a' => 'A'])];
                }
            }],
            ['status', 'offers "bogus", which is not a case of ' . OrderStatus::class, new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('status')->options(['pending' => 'Pending', 'bogus' => 'Bogus'])];
                }
            }],
            ['status', 'takes its options from ' . ProductStatus::class . ', but the property holds ' . OrderStatus::class, new #[Resource(Order::class, slug: 'orders')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('status')->of(ProductStatus::class)];
                }
            }],
            ['currency', 'defaults to "USD", which is not one of its options', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('currency')->options(['EUR' => 'Euro'])->default('USD')];
                }
            }],
            ['channels', 'is a multiple select, which cannot be sorted, grouped, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('channels')->options(['web' => 'Web'])->multiple()->sortable()];
                }
            }],
            ['channels', 'is a multiple select, which cannot be sorted, grouped, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('channels')->options(['web' => 'Web'])->multiple()->inlineEditable()];
                }
            }],
            ['channels', 'is a multiple select, whose default is a list of option values', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Select::make('channels')->options(['web' => 'Web'])->multiple()->default(['first' => 'web'])];
                }
            }],
            ['country', 'offers "XX", which is not an assigned ISO 3166-1 alpha-2 country code', new #[Resource(CustomerProfile::class, slug: 'profiles')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Country::make('country')->only(['FR', 'XX'])];
                }
            }],
        ];

        foreach ($refusals as [$field, $reason, $resource]) {
            $this->assertRefused(self::fieldRefusal($resource, $field, $reason), $resource);
        }
    }

    public function testTagsJsonAndRowsLiveInAJsonColumn(): void
    {
        $products = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [
                    Id::make(),
                    TagField::make('keywords')->filterable()->default([]),
                    KeyValue::make('attributes'),
                    Repeater::make('specs')->fields([Text::make('label')->required(), Number::make('value')])->min(2)->max(2),
                ];
            }
        };
        $compiled = $this->compile($products)['products'];
        $keywords = self::field($compiled, 'keywords');
        $specs = self::field($compiled, 'specs');

        self::assertSame([[], ['any', 'all', 'null', 'nnull']], [$keywords['default'], $keywords['operators']], 'an empty list is a list of strings');
        self::assertSame(['json', 'object'], [self::field($compiled, 'attributes')['valueType'], self::field($compiled, 'attributes')['jsonObjects']], 'a ?stdClass property holds one object');
        self::assertSame([['label', 'value'], ['string', 'int'], 2, 2], [array_column($specs['repeater']['rowFields'], 'name'), array_column($specs['repeater']['rowFields'], 'valueType'), $specs['repeater']['min'], $specs['repeater']['max']], 'as few rows as it allows at most');

        $tagged = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), TagField::make('keywords')->default(['sale', 'new'])];
            }
        };
        self::assertSame(['sale', 'new'], self::field($this->compile($tagged)['products'], 'keywords')['default'], 'a list of strings is a tag default');

        $json = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Json::make('attributes')];
            }
        };
        self::assertSame('object', self::field($this->compile($json)['products'], 'attributes')['jsonObjects']);
    }

    public function testATagFieldIsAListOfStringsNeitherSortedNorEditedInline(): void
    {
        $refusals = [
            ['name', 'is a tag field, which stores a JSON list of strings: declare the property array or ?array, not string', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('name')];
                }
            }],
            ['keywords', 'is a tag field, which cannot be sorted, grouped, searched, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('keywords')->sortable()];
                }
            }],
            ['keywords', 'is a tag field, which cannot be sorted, grouped, searched, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('keywords')->inlineEditable()];
                }
            }],
            ['keywords', 'is a tag field, whose default is a list of strings', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('keywords')->default('sale')];
                }
            }],
            ['keywords', 'is a tag field, whose default is a list of strings', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('keywords')->default(['first' => 'sale'])];
                }
            }],
            ['keywords', 'is a tag field, whose default is a list of strings', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), TagField::make('keywords')->default(['sale', 1])];
                }
            }],
        ];

        foreach ($refusals as [$field, $reason, $resource]) {
            $this->assertRefused(self::fieldRefusal($resource, $field, $reason), $resource);
        }
    }

    public function testAJsonColumnNeedsAnObjectPropertyAndAJsonRepeaterAnArrayOne(): void
    {
        $refusals = [
            ['specs', 'is a JSON field on the array property "specs", which would store {} as []: declare the property stdClass, ?stdClass, array|stdClass or array|stdClass|null', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Json::make('specs')];
                }
            }],
            ['name', 'is a JSON repeater, which stores its rows in a JSON column: declare the property array or ?array, not string', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('name')->fields([Text::make('label')])];
                }
            }],
            ['specs', 'is a repeater, which cannot be sorted, grouped, filtered, searched, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('specs')->fields([Text::make('label')])->sortable()];
                }
            }],
            ['specs', 'is a repeater, which cannot be sorted, grouped, filtered, searched, summarized or edited inline', new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('specs')->fields([Text::make('label')])->inlineEditable()];
                }
            }],
            ['nope', 'is not a mapped property of ' . Product::class, new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Text::make('nope')];
                }
            }],
        ];

        foreach ($refusals as [$field, $reason, $resource]) {
            $this->assertRefused(self::fieldRefusal($resource, $field, $reason), $resource);
        }
    }

    public function testDerivationLeavesOutAnArrayPropertyAndMapsAnObjectOneToJson(): void
    {
        $derived = new #[Resource(Product::class, slug: 'products')] class extends VectorResource {
        };
        $fields = array_column($this->compile($derived)['products']['fields'], null, 'name');

        self::assertSame([false, false, false], [isset($fields['channels']), isset($fields['specs']), isset($fields['keywords'])], 'a Json field cannot map an array property');
        self::assertSame(['json', 'object'], [$fields['attributes']['type'], $fields['attributes']['jsonObjects']]);
    }

    public function testAChildRepeaterEditsTheOwnedRowsOfARegisteredResource(): void
    {
        $board = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Repeater::make('notes')->relationship('notes', CompilerNotes::class)->fields(['text'])->orderBy('position')];
            }
        };
        $notes = self::field($this->compile($board, new CompilerNotes())['boards'], 'notes');

        self::assertSame(['text'], $notes['repeater']['fields']);
        self::assertSame('position', $notes['repeater']['orderColumn']);
        self::assertSame(['compiler-notes', 'board', true], [$notes['relation']['resource'], $notes['relation']['inverse'], $notes['relation']['owned']]);

        $orphan = new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Repeater::make('notes')->relationship('notes')];
            }
        };
        $this->assertRefused(self::fieldRefusal($orphan, 'notes', 'edits ' . CompilerNote::class . ', which no resource administers'), $orphan);
    }

    public function testAChildRepeaterNamesWritableFieldsOfItsChild(): void
    {
        $refusals = [
            ['names "steps", a repeater of Note; rows never hold another repeater', new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('notes', CompilerNotes::class)->fields(['text', 'steps'])];
                }
            }],
            ['names "nope", which is not a writable field of Note', new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('notes', CompilerNotes::class)->fields(['text', 'nope'])];
                }
            }],
            ['orders its rows by "board", which is not an int property of ' . CompilerNote::class, new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('notes', CompilerNotes::class)->orderBy('board')];
                }
            }],
            ['names the relation "nope", which is not a #[HasMany] property of ' . CompilerBoard::class, new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('nope', CompilerNotes::class)];
                }
            }],
            [TagResource::class . ' is not a registered resource', new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('notes', TagResource::class)];
                }
            }],
            ['declares the row field "text"; in relationship mode fields() names fields of the child resource', new #[Resource(CompilerBoard::class, slug: 'boards')] class extends VectorResource {
                public function fields(): array
                {
                    return [Id::make(), Repeater::make('notes')->relationship('notes', CompilerNotes::class)->fields([Text::make('text')])];
                }
            }],
        ];

        foreach ($refusals as [$reason, $resource]) {
            $this->assertRefused(self::fieldRefusal($resource, 'notes', $reason), $resource, new CompilerNotes());
        }
    }

    public function testTheResourceMetaIsCheckedAndKept(): void
    {
        $kept = new #[Resource(Tag::class, slug: 'tags', meta: ['acme.pinned' => true])] class extends VectorResource {
        };
        self::assertSame(['acme.pinned' => true], $this->compile($kept)['tags']['meta']);

        $bad = new #[Resource(Tag::class, slug: 'tags', meta: ['not a key' => true])] class extends VectorResource {
        };
        $this->assertRefused('Resource ' . $bad::class . ': #[Resource]: a meta key is a dotted name such as "vendor.key".', $bad);
    }

    public function testAConvertedPropertyIsAdministeredAsTheScalarItsConverterWrites(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code')->required(), Number::make('value'), Number::make('price.amount'), Text::make('price.currency'), Number::make('size.width'), Number::make('size.height'), Text::make('series')];
            }
        };
        $compiled = $this->compile($resource)['mapping-vouchers'];

        // the identifier is a value object: its key is the column value the converter writes
        self::assertSame(['field' => 'code', 'column' => 'code', 'type' => 'string', 'converter' => MappingCodeConverter::class], $compiled['primaryKey']);
        self::assertSame(['int', MappingCentsConverter::class], [self::field($compiled, 'value')['valueType'], self::field($compiled, 'value')['converter']]);
        self::assertSame('string', self::field($compiled, 'code')['valueType']);
        self::assertArrayNotHasKey('converter', self::field($compiled, 'series'));
    }

    public function testAConverterWithoutOneScalarReturnTypeIsRefused(): void
    {
        $declared = (string) (new \ReflectionMethod(MappingWideConverter::class, 'toDatabase'))->getReturnType();
        $reason = 'maps a value ' . MappingWideConverter::class . " converts, whose toDatabase() declares {$declared}; Vector edits a converted column as the one scalar it holds: declare the return type int, float, string or bool";

        $declaredField = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code'), Text::make('legacy')];
            }
        };
        $this->assertRefused(self::fieldRefusal($declaredField, 'legacy', $reason), $declaredField);

        $derived = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
        };
        $this->assertRefused('Resource ' . $derived::class . ": derives a field for \"legacy\", which {$reason}", $derived);
    }

    public function testAConvertedFlagIsRefused(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code'), BooleanGroup::make('flags')->options(['active' => 'Active'])];
            }
        };

        $this->assertRefused(self::fieldRefusal($resource, 'flags', 'names the flag "active", a value ' . MappingFlagConverter::class . ' converts; a flag is a plain bool property'), $resource);
    }

    public function testAnEmbeddedValueIsAdministeredByItsPaths(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code')->required(), Money::make('price.amount')->currencyField('price.currency'), Text::make('price.currency'), Number::make('size.width'), Number::make('size.height')];
            }
        };
        $compiled = $this->compile($resource)['mapping-vouchers'];

        self::assertSame(['price_amount', false], [self::field($compiled, 'price.amount')['column'], self::field($compiled, 'price.amount')['nullable']]);
        self::assertSame(['size_width', true], [self::field($compiled, 'size.width')['column'], self::field($compiled, 'size.width')['nullable']], 'a column of a value that may be null may be empty');
        self::assertSame('Price amount', self::field($compiled, 'price.amount')['label']);
        self::assertSame('price.currency', self::field($compiled, 'price.amount')['props']['currencyField'], "a money field priced in its own value's currency");
        self::assertSame([
            ['name' => 'price', 'class' => MappingMoney::class, 'nullable' => false, 'readonly' => false],
            ['name' => 'size', 'class' => MappingDimensions::class, 'nullable' => true, 'readonly' => false],
        ], $compiled['embeddeds']);
        self::assertSame(['kind' => 'column', 'nullable' => false, 'hasDefault' => true, 'type' => 'string', 'embedded' => 'price'], $compiled['entityProperties']['price.currency']);
        self::assertArrayNotHasKey('scratch', $compiled['entityProperties'], 'a #[Transient] property is no column');
        // the voucher's flag is mapped and administered by no field: no create, whatever the embedded values
        self::assertFalse($compiled['creation']['possible']);
        self::assertStringContainsString('"active"', (string) $compiled['creation']['reason']);
    }

    public function testACreateFormMayLeaveOutANullableEmbeddedValueButNotPartOfIt(): void
    {
        $private = new #[Resource(Customer::class, slug: 'private-customers')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('email'), Text::make('name')];
            }
        };
        self::assertTrue($this->compile($private)['private-customers']['creation']['possible'], 'a customer created without a company has none');

        // once the form writes any column of the company, the company's name has to come from it too
        $partial = new #[Resource(Customer::class, slug: 'partial-customers')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('email'), Text::make('name'), Text::make('company.vatNumber')];
            }
        };
        self::assertSame(
            ['possible' => false, 'reason' => "the entity's \"company.name\" property is required but not administered; declare a field for it or override create()"],
            $this->compile($partial)['partial-customers']['creation'],
        );
    }

    public function testAReadonlyPropertyIsWrittenOnCreateOnly(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code'), Text::make('series')];
            }
        };
        $series = self::field($this->compile($resource)['mapping-vouchers'], 'series');
        self::assertSame([['index', 'show', 'create'], true], [$series['views'], $series['writeOnce']]);

        $inline = new #[Resource(Order::class, slug: 'inline-orders')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('number')->inlineEditable()];
            }
        };
        $this->assertRefused(self::fieldRefusal($inline, 'number', 'maps the readonly property "number", which is written once when the record is created, so it cannot be edited inline'), $inline);
    }

    public function testAnEntityOfReadonlyPropertiesHasNoUpdate(): void
    {
        $ledger = new #[Resource(MappingLedger::class, slug: 'mapping-ledgers')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('title')];
            }
        };
        $compiled = $this->compile($ledger)['mapping-ledgers'];

        // its readonly updatedAt is written once, so it is no update timestamp
        self::assertSame(['created' => null, 'updated' => null], $compiled['timestamps']);
        self::assertArrayNotHasKey('updating', $compiled, 'the title can still change');

        $declared = new #[Resource(MappingLedger::class, slug: 'mapping-ledgers')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('title')];
            }

            public function timestamps(): array
            {
                return ['created' => null, 'updated' => 'updatedAt'];
            }
        };
        $this->assertRefused('Resource ' . $declared::class . ': timestamp property "updatedAt" is readonly, and an update would write it again', $declared);

        $soft = new #[Resource(MappingLedger::class, slug: 'mapping-ledgers')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('title')];
            }

            public function softDeletes(): string
            {
                return 'deletedAt';
            }
        };
        $this->assertRefused('Resource ' . $soft::class . ': softDeletes() names "deletedAt", a readonly property, which deleting a record would write', $soft);
    }

    /**
     * A readonly class maps nothing a record could change: it has no
     * update, and a date range over two of its properties is written once,
     * on create, like a field over one.
     */
    public function testAReadonlyClassHasNoUpdateAndItsRangeIsWrittenOnce(): void
    {
        $bookings = new #[Resource(MappingBooking::class, slug: 'mapping-bookings')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code'), DateRange::between('stay', 'startsOn', 'endsOn')];
            }
        };
        $compiled = $this->compile($bookings)['mapping-bookings'];

        self::assertSame(['possible' => false, 'reason' => 'every property ' . MappingBooking::class . ' maps is readonly, written once when a record is created'], $compiled['updating']);
        $stay = self::field($compiled, 'stay');
        self::assertSame([['index', 'show', 'create'], true], [$stay['views'], $stay['writeOnce']]);
    }

    /**
     * A date range compiles to the kind its two ends share, with a bounds
     * rule only when it is bounded, and its ends are written by it alone.
     */
    public function testADateRangeIsOfItsEndsKindAndWritesThemAlone(): void
    {
        $plain = new #[Resource(Product::class, slug: 'range-products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), DateRange::between('promotion', 'promotionStartsOn', 'promotionEndsOn')];
            }
        };
        $bounded = new #[Resource(Product::class, slug: 'range-products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), DateRange::between('promotion', 'promotionStartsOn', 'promotionEndsOn')->minDate('2026-01-01')];
            }
        };

        $range = self::field($this->compile($plain)['range-products'], 'promotion');
        self::assertSame(['kind' => DateBounds::DATE, 'from' => 'promotionStartsOn', 'to' => 'promotionEndsOn'], $range['range']);
        self::assertSame(['from' => 'promotion_starts_on', 'to' => 'promotion_ends_on'], $range['rangeColumns']);
        self::assertNotContains(null, $range['rules'], 'an unbounded range has no bounds rule');
        self::assertContains(['constraint' => DateBounds::class, 'args' => [DateBounds::DATE, '2026-01-01', null]], self::field($this->compile($bounded)['range-products'], 'promotion')['rules']);

        $alsoAField = new #[Resource(Product::class, slug: 'range-products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), DateRange::between('promotion', 'promotionStartsOn', 'promotionEndsOn'), Date::make('promotionEndsOn')];
            }
        };
        $this->assertRefused(self::fieldRefusal($alsoAField, 'promotion', 'maps "promotionEndsOn", which is also a field of the resource; a range\'s ends are written by the range alone'), $alsoAField);

        $twice = new #[Resource(Product::class, slug: 'range-products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), DateRange::between('promotion', 'promotionStartsOn', 'promotionEndsOn'), DateRange::between('again', 'promotionEndsOn', 'promotionStartsOn')];
            }
        };
        $this->assertRefused(self::fieldRefusal($twice, 'promotion', 'maps "promotionStartsOn", which the field "again" writes too; a property is written by one field alone'), $twice);
    }

    public function testARepeaterRowMayNotWriteAReadonlyProperty(): void
    {
        $shelves = new #[Resource(MappingShelf::class, slug: 'mapping-shelves')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Repeater::make('books')->relationship('books')->fields(['isbn', 'title'])];
            }
        };

        $this->assertRefused(self::fieldRefusal($shelves, 'books', 'names "isbn", which maps a readonly property of Book; a row is edited in place, and a readonly property is written only when it is created'), $shelves, new MappingBooks());
    }

    public function testARepeaterIsNotOrderedByAConvertedPosition(): void
    {
        $shelves = new #[Resource(MappingShelf::class, slug: 'mapping-shelves')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Repeater::make('books')->relationship('books')->fields(['title'])->orderBy('rank')];
            }
        };

        $this->assertRefused(self::fieldRefusal($shelves, 'books', 'orders its rows by "rank", which is not an int property of ' . MappingBook::class), $shelves, new MappingBooks());
    }

    public function testAnEmbeddedCurrencyTheUserMayNotSeeIsNotAvailableToAnAggregate(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code')->required(), Money::make('price.amount')->currencyField('price.currency'), Text::make('price.currency')];
            }
        };
        $compiled = $this->compile($resource)['mapping-vouchers'];
        // as a user who may see the price but not its currency, a column of the same record
        $compiled['fields'] = array_values(array_filter($compiled['fields'], static fn (array $field): bool => $field['name'] !== 'price.currency'));

        try {
            \Kinetis\Vector\Query\AggregateRequest::fromArguments([], [['fn' => 'sum', 'field' => 'price.amount']], '', 25, new ResourceDescriptor($compiled));
            self::fail('The amounts were added without their currency.');
        } catch (\Kinetis\Vector\Exception\InvalidListRequestException $e) {
            self::assertSame('"price.amount" cannot be aggregated by this account: its currency is not available.', $e->getMessage());
        }
    }

    public function testATransientPropertyIsNoField(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code'), Text::make('scratch')];
            }
        };

        $this->assertRefused(self::fieldRefusal($resource, 'scratch', 'is not a mapped property of ' . MappingVoucher::class), $resource);
    }

    public function testANullableEmbeddedValueIsNullWhenEveryColumnUnderItIsEmptyNestedOnesIncluded(): void
    {
        $resource = new #[Resource(MappingParcel::class, slug: 'mapping-parcels')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('seal.note'), Text::make('seal.stamp.code'), Number::make('seal.stamp.year'), Text::make('wrap.label.text')];
            }
        };
        $descriptor = new ResourceDescriptor($this->compile($resource)['mapping-parcels']);
        $writer = new EntityWriter();
        $empty = ['seal.note' => null, 'seal.stamp.code' => null, 'seal.stamp.year' => null, 'wrap.label.text' => null];

        // a create form sends every column empty: both values stay null, the stamp's required columns are not asked for
        $parcel = $writer->instantiate($descriptor, $empty);
        self::assertInstanceOf(MappingParcel::class, $parcel);
        self::assertNull($parcel->seal);
        self::assertNull($parcel->wrap, 'a wrap whose only column is empty is no wrap, which the ORM would refuse to store as an object');

        // once a column holds a value, the stamp the seal holds needs each of its own
        try {
            $writer->instantiate($descriptor, [...$empty, 'seal.stamp.code' => 'A1']);
            self::fail('A stamp without its year was written.');
        } catch (\Kinetis\Validation\Exception\ValidationException $e) {
            self::assertSame([['seal.stamp.year']], array_map(static fn (\Kinetis\Validation\Violation $v): array => $v->path, $e->violations));
        }

        // emptying every column of a seal that holds one, nested ones included, removes it
        $parcel = $writer->instantiate($descriptor, [...$empty, 'seal.stamp.code' => 'A1', 'seal.stamp.year' => 2026, 'wrap.label.text' => 'Fragile']);
        self::assertInstanceOf(MappingParcel::class, $parcel);
        self::assertSame(['A1', 2026, 'Fragile'], [$parcel->seal?->stamp->code, $parcel->seal?->stamp->year, $parcel->wrap?->label->text]);
        $writer->assign($descriptor, $parcel, $empty);
        self::assertNull($parcel->seal);
        self::assertNull($parcel->wrap);
    }

    public function testAReadonlyCreatedTimestampIsWrittenOnceByTheStamp(): void
    {
        $resource = new #[Resource(MappingReceipt::class, slug: 'mapping-receipts')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('title')];
            }
        };
        $compiled = $this->compile($resource)['mapping-receipts'];
        self::assertSame(['created' => 'createdAt', 'updated' => null], $compiled['timestamps']);
        $descriptor = new ResourceDescriptor($compiled);
        $writer = new EntityWriter();

        // as a create does it: the entity, then each timestamp stamped, the readonly one written once
        $receipt = $writer->instantiate($descriptor, ['title' => 'Coffee']);
        self::assertInstanceOf(MappingReceipt::class, $receipt);
        $writer->stamp($descriptor, $receipt, 'createdAt');
        self::assertInstanceOf(\DateTimeImmutable::class, $receipt->createdAt);

        $form = new #[Resource(MappingReceipt::class, slug: 'mapping-receipts')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('title'), DateTime::make('createdAt')];
            }
        };
        $this->assertRefused(self::fieldRefusal($form, 'createdAt', 'maps the readonly property "createdAt", which Vector stamps when a record is created; leave it out of the create form'), $form);

        // a createdAt the record may write again stays in the create form
        $writable = new #[Resource(Product::class, slug: 'stamped-products')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), DateTime::make('createdAt')];
            }
        };
        $compiled = $this->compile($writable)['stamped-products'];
        self::assertSame('createdAt', $compiled['timestamps']['created']);
        self::assertContains('create', self::field($compiled, 'createdAt')['views']);
    }

    public function testAConvertedIdentifierHoldsAnIntOrAString(): void
    {
        $resource = new #[Resource(MappingToggle::class, slug: 'mapping-toggles')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('id'), Text::make('label')];
            }
        };

        $this->assertRefused('Resource ' . $resource::class . ': the identifier "id" is a value ' . MappingFlagConverter::class . ' stores as bool; an identifier\'s column holds an int or a string', $resource);
    }

    public function testTheWriterBuildsEmbeddedValuesAndReadsAConvertedKey(): void
    {
        $resource = new #[Resource(MappingVoucher::class, slug: 'mapping-vouchers')] class extends VectorResource {
            public function fields(): array
            {
                return [Text::make('code')->required(), Number::make('price.amount'), Text::make('price.currency'), Number::make('size.width'), Number::make('size.height'), Text::make('series'), Text::make('note')];
            }
        };
        $descriptor = new ResourceDescriptor($this->compile($resource)['mapping-vouchers']);
        $writer = new EntityWriter();

        $voucher = $writer->instantiate($descriptor, ['code' => new MappingCode('SPRING'), 'price.amount' => 500, 'series' => 'A']);
        self::assertInstanceOf(MappingVoucher::class, $voucher);
        self::assertSame('SPRING', $writer->key($descriptor, $voucher), 'the key is the column value');
        self::assertSame([500, 'EUR'], [$voucher->price->amount, $voucher->price->currency], 'a column the form leaves out keeps its default');
        self::assertNull($voucher->size, 'a value that may be null and is not written stays null');
        self::assertSame('kept', $voucher->scratch);

        // an update naming one column keeps the rest of the value, in a new object
        $before = $voucher->price;
        $writer->assign($descriptor, $voucher, ['price.currency' => 'USD', 'size.width' => 2.5, 'size.height' => 1.0]);
        self::assertNotSame($before, $voucher->price);
        self::assertSame([500, 'USD'], [$voucher->price->amount, $voucher->price->currency]);
        self::assertSame([2.5, 1.0], [$voucher->size?->width, $voucher->size?->height]);

        // a property only the class may set is written as the ORM writes it
        $writer->assign($descriptor, $voucher, ['note' => 'Seasonal']);
        self::assertSame('Seasonal', $voucher->note);

        // emptying every column of a value that may be null empties it; a required column of a set value is a violation
        $writer->assign($descriptor, $voucher, ['size.width' => null, 'size.height' => null]);
        self::assertNull($voucher->size);

        try {
            $writer->assign($descriptor, $voucher, ['size.width' => 3.0]);
            self::fail('A dimension without its height was written.');
        } catch (\Kinetis\Validation\Exception\ValidationException $e) {
            self::assertSame([['size.height']], array_map(static fn (\Kinetis\Validation\Violation $v): array => $v->path, $e->violations));
        }
    }

    private function assertRefused(string $message, VectorResource ...$resources): void
    {
        try {
            $this->compile(...$resources);
        } catch (ResourceCompileException $e) {
            self::assertSame($message, $e->getMessage());

            return;
        }

        self::fail("The compiler did not refuse: {$message}");
    }

    private static function refusal(callable $compile): string
    {
        try {
            $compile();
        } catch (ResourceCompileException $e) {
            return $e->getMessage();
        }

        self::fail('The compiler did not refuse.');
    }

    /** @return array<string, array<string, mixed>> slug => compiled resource */
    private function compile(VectorResource ...$resources): array
    {
        $classes = array_map(static fn (VectorResource $resource): string => $resource::class, array_values($resources));

        return (new ResourceCompiler(MetadataRegistry::fromClasses(self::ENTITIES), [...$classes, ...self::FIXTURES]))->compile();
    }

    private static function fieldRefusal(VectorResource $resource, string $field, string $reason): string
    {
        return 'Resource ' . $resource::class . ", field \"{$field}\": {$reason}";
    }

    /**
     * @param array<string, mixed> $resource
     * @return array<string, mixed>
     */
    private static function field(array $resource, string $name): array
    {
        foreach ($resource['fields'] as $field) {
            if ($field['name'] === $name) {
                return $field;
            }
        }

        self::fail("No field {$name}.");
    }
}

#[Resource(Customer::class, slug: 'compiler-customers', label: 'Clients', labelSingular: 'Client', relationTarget: true)]
final class CompilerCustomers extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Email::make('email'), Text::make('name')];
    }
}

/** Orders written with their lines; the total keeps its default. */
#[Resource(Order::class, slug: 'compiler-orders', relationTarget: true)]
final class CompilerOrders extends VectorResource
{
    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('number')->sortable()->searchable(),
            BelongsTo::to('customer', CompilerCustomers::class)->sortable(),
            Select::make('status')->of(OrderStatus::class)->filterable(),
            Text::make('currency')->hideFromIndex(),
            Money::make('totalCents')->currencyField('currency')->readonly(),
            DateTime::make('placedAt')->sortable(),
            Repeater::make('lines')->relationship('lines', CompilerOrderLines::class),
            Computed::make('reference')->method('reference'),
        ];
    }

    /** @param array<string, mixed> $order */
    public function reference(array $order): string
    {
        return is_string($order['number'] ?? null) ? "#{$order['number']}" : '';
    }
}

/** Lines priced in their order's currency; the product is set elsewhere. */
#[Resource(OrderLine::class, slug: 'compiler-order-lines', relationTarget: true)]
final class CompilerOrderLines extends VectorResource
{
    public function fields(): array
    {
        return [
            Id::make(),
            BelongsTo::to('order', CompilerOrders::class),
            BelongsTo::to('product', CompilerProducts::class)->hideFromForms(),
            Number::make('quantity')->required(),
            Money::make('unitPriceCents')->currencyField('order.currency')->required(),
        ];
    }
}

#[Resource(Product::class, slug: 'compiler-products', relationTarget: true)]
final class CompilerProducts extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Text::make('name')];
    }
}

#[Resource(Category::class, slug: 'compiler-categories', relationTarget: true)]
final class CompilerCategories extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Text::make('name')];
    }
}

final class CompilerAssignAction extends VectorAction
{
    public function fields(): array
    {
        return [BelongsTo::to('customer', CompilerCustomers::class)->required()];
    }

    public function chunkSize(): int
    {
        return 0;
    }

    public function handle(ActionRequest $request): ActionResponse
    {
        return ActionResponse::message('Assigned.');
    }
}

final class CompilerBadNameAction extends VectorAction
{
    public function name(): string
    {
        return 'not_kebab';
    }

    public function handle(ActionRequest $request): ActionResponse
    {
        return ActionResponse::message('Done.');
    }
}

final class CompilerConditionAction extends VectorAction
{
    public function fields(): array
    {
        return [Text::make('note')->visibleWhen('missing', 'eq', 'x')];
    }

    public function handle(ActionRequest $request): ActionResponse
    {
        return ActionResponse::message('Done.');
    }
}

/** Products whose description allows the rich-text features a subclass names in FEATURES. */
abstract class FeatureProducts extends VectorResource
{
    /** @var list<string> */
    public const array FEATURES = ['bold', 'callout2'];

    public function fields(): array
    {
        return [Id::make(), Text::make('name'), RichText::make('description')->features(static::FEATURES)];
    }
}

final class CompilerRuleAction extends VectorAction
{
    public function fields(): array
    {
        return [Text::make('note')->rule(\stdClass::class)];
    }

    public function handle(ActionRequest $request): ActionResponse
    {
        return ActionResponse::message('Done.');
    }
}

/** Categories searched through the full-text declaration a subclass names in FIELDS and CONFIG. */
abstract class FullTextCategories extends VectorResource
{
    /** @var list<string> */
    public const array FIELDS = ['name'];

    public const string CONFIG = 'simple';

    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('name')->searchable(),
            Textarea::make('description')->searchable(),
            Text::make('slug'),
            // a text field over an integer column
            Text::make('position'),
            Computed::make('label')->method('label'),
        ];
    }

    public function fullText(): FullText
    {
        return FullText::on(...static::FIELDS)->config(static::CONFIG);
    }

    /** @param array<string, mixed> $category */
    public function label(array $category): string
    {
        return '';
    }
}

/** Orders titled by a computed string: no column to match a search against. */
#[Resource(Order::class, slug: 'computed-title-orders', title: 'label')]
final class ComputedTitleOrders extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Text::make('number'), Computed::make('label')->from(['number'])->method('label')];
    }

    /** @param array<string, mixed> $order */
    public function label(array $order): string
    {
        return 'Order ' . (is_scalar($order['number'] ?? null) ? (string) $order['number'] : '');
    }
}

/** Orders titled by their key: nothing to match a search against. */
#[Resource(Order::class, slug: 'untitled-orders')]
final class UntitledOrders extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Number::make('totalCents')];
    }
}

/** A coupon: its code is the identifier, assigned by the application, with no default. */
#[Entity(table: 'compiler_coupons')]
final class CompilerCoupon
{
    #[EntityId]
    public string $code;

    public string $label = '';
}

/**
 * A board: bool flags with and without a default (isActive, required,
 * maps the column is_active), a nullable one, an int-backed enum, its
 * cards in a relation it does not own and its notes in one it does.
 */
#[Entity(table: 'compiler_boards')]
final class CompilerBoard
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    public string $title = '';

    public bool $isActive;

    public bool $isMuted = false;

    public bool $isPinned = true;

    public bool $isLocked = true;

    public bool $isStarred = false;

    public ?bool $isArchived = null;

    public Level $level = Level::Low;

    /** @var list<CompilerCard> */
    #[OrmHasMany(target: CompilerCard::class, mappedBy: 'board')]
    public array $cards;

    /** @var list<CompilerNote> */
    #[OrmHasMany(target: CompilerNote::class, mappedBy: 'board', owned: true)]
    public array $notes;

    public function __construct(bool $isActive)
    {
        $this->isActive = $isActive;
    }
}

#[Entity(table: 'compiler_cards')]
final class CompilerCard
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    #[OrmBelongsTo]
    public CompilerBoard $board;

    public function __construct(CompilerBoard $board)
    {
        $this->board = $board;
    }
}

/** A board's note: a required text, a position and a JSON list of steps. */
#[Entity(table: 'compiler_notes')]
final class CompilerNote
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    #[OrmBelongsTo]
    public CompilerBoard $board;

    public string $text;

    public int $position = 0;

    /** @var list<mixed>|null */
    public ?array $steps = null;

    public function __construct(CompilerBoard $board, string $text)
    {
        $this->board = $board;
        $this->text = $text;
    }
}

/** The notes a board's repeater edits; a note's steps are a repeater of their own. */
#[Resource(CompilerNote::class, slug: 'compiler-notes', labelSingular: 'Note')]
final class CompilerNotes extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Text::make('text')->required(), Number::make('position'), Repeater::make('steps')->fields([Text::make('step')])];
    }
}


final class MappingCode
{
    public function __construct(public string $value) {}
}

/** @implements Converter<MappingCode> */
final class MappingCodeConverter implements Converter
{
    public function toDatabase(object $value): string
    {
        return $value->value;
    }

    public function fromDatabase(int|float|string|bool $value): MappingCode
    {
        return new MappingCode((string) $value);
    }
}

/**
 * A converter that declares no one scalar it writes.
 *
 * @implements Converter<MappingCode>
 */
final class MappingWideConverter implements Converter
{
    public function toDatabase(object $value): int|string
    {
        return ctype_digit($value->value) ? (int) $value->value : $value->value;
    }

    public function fromDatabase(int|float|string|bool $value): MappingCode
    {
        return new MappingCode((string) $value);
    }
}

final class MappingCents
{
    public function __construct(public int $cents) {}
}

/** @implements Converter<MappingCents> */
final class MappingCentsConverter implements Converter
{
    public function toDatabase(object $value): int
    {
        return $value->cents;
    }

    public function fromDatabase(int|float|string|bool $value): MappingCents
    {
        return new MappingCents((int) $value);
    }
}

final class MappingFlag
{
    public function __construct(public bool $on) {}
}

/** @implements Converter<MappingFlag> */
final class MappingFlagConverter implements Converter
{
    public function toDatabase(object $value): bool
    {
        return $value->on;
    }

    public function fromDatabase(int|float|string|bool $value): MappingFlag
    {
        return new MappingFlag((bool) $value);
    }
}

#[Embeddable]
final class MappingMoney
{
    public int $amount;

    public string $currency = 'EUR';
}

#[Embeddable]
final class MappingDimensions
{
    public float $width;

    public float $height;
}

/**
 * A voucher: a converted identifier, converted columns (one whose
 * converter is too wide to edit, one a bool), an embedded price and an
 * embedded size that may be null, a readonly series and a transient.
 */
#[Entity(table: 'mapping_vouchers')]
final class MappingVoucher
{
    #[EntityId]
    #[Column(converter: MappingCodeConverter::class)]
    public MappingCode $code;

    #[Column(converter: MappingCentsConverter::class)]
    public ?MappingCents $value = null;

    #[Column(converter: MappingWideConverter::class)]
    public ?MappingCode $legacy = null;

    #[Column(converter: MappingFlagConverter::class)]
    public MappingFlag $active;

    #[Embedded]
    public MappingMoney $price;

    #[Embedded]
    public ?MappingDimensions $size = null;

    public readonly string $series;

    /** Read anywhere, written only by the class: the writer reaches it as the ORM does, by reflection. */
    public private(set) string $note = '';

    #[Transient]
    public string $scratch = 'kept';
}

/** A ledger whose updatedAt and deletedAt are written once. */
#[Entity(table: 'mapping_ledgers')]
final class MappingLedger
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    public string $title = '';

    public readonly \DateTimeImmutable $updatedAt;

    public readonly ?\DateTimeImmutable $deletedAt;
}

#[Entity(table: 'mapping_shelves')]
final class MappingShelf
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    public string $name = '';

    /** @var list<MappingBook> */
    #[OrmHasMany(target: MappingBook::class, mappedBy: 'shelf', owned: true)]
    public array $books;
}

/** A book on a shelf: its ISBN is written once. */
#[Entity(table: 'mapping_books')]
final class MappingBook
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    #[OrmBelongsTo]
    public MappingShelf $shelf;

    public readonly string $isbn;

    public string $title = '';

    /** A position held as a value object: no repeater orders its rows by it. */
    #[Column(converter: MappingCentsConverter::class)]
    public ?MappingCents $rank = null;
}

#[Resource(MappingBook::class, slug: 'mapping-books', labelSingular: 'Book')]
final class MappingBooks extends VectorResource
{
    public function fields(): array
    {
        return [Id::make(), Text::make('isbn'), Text::make('title')];
    }
}

#[Embeddable]
final class MappingStamp
{
    public string $code;

    public int $year;
}

/** A seal that may be absent, holding a stamp that may not, whose columns are required. */
#[Embeddable]
final class MappingSeal
{
    public ?string $note = null;

    #[Embedded]
    public MappingStamp $stamp;
}

#[Embeddable]
final class MappingLabel
{
    public ?string $text = null;
}

/** A wrap that may be absent, holding a label that may not, whose one column may be empty. */
#[Embeddable]
final class MappingWrap
{
    #[Embedded]
    public MappingLabel $label;
}

#[Entity(table: 'mapping_parcels')]
final class MappingParcel
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    #[Embedded]
    public ?MappingSeal $seal = null;

    #[Embedded]
    public ?MappingWrap $wrap = null;
}

/** A booking that never changes once made: every property is readonly. */
#[Entity(table: 'mapping_bookings')]
final readonly class MappingBooking
{
    #[EntityId]
    public string $code;

    public Day $startsOn;

    public Day $endsOn;
}

/** A receipt whose creation time is written once, by Vector's stamp. */
#[Entity(table: 'mapping_receipts')]
final class MappingReceipt
{
    #[EntityId(generated: true)]
    public ?int $id = null;

    public string $title = '';

    public readonly ?\DateTimeImmutable $createdAt;
}

/** Keyed by a value object whose column is a bool, which the ORM maps but cannot key a record by. */
#[Entity(table: 'mapping_toggles')]
final class MappingToggle
{
    #[EntityId]
    #[Column(converter: MappingFlagConverter::class)]
    public MappingFlag $id;

    public string $label = '';
}
