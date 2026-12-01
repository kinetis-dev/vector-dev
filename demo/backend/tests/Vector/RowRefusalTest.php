<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Domain\Support\Ticket;
use App\Vector\Support\TicketReplyResource;
use Kinetis\Cache\DiscoveryContext;
use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\DatabaseBridge\ConnectionFactory;
use Kinetis\DatabaseBridge\OrmMetadata;
use Kinetis\Orm\EntityManager;
use Kinetis\Orm\Metadata\MetadataRegistry;
use Kinetis\Orm\OrmFactoryRegistry;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\Fields\Id;
use Kinetis\Vector\Fields\Repeater;
use Kinetis\Vector\Registry\ResourceCompiler;
use Kinetis\Vector\Registry\VectorRegistry;
use Kinetis\Vector\Testing\InteractsWithVector;
use Kinetis\Vector\VectorResource;

/**
 * Which repeater row a unique violation at the flush is reported at, from
 * the database's own message: a key is a row's when its name names the
 * rows' table (MySQL's `table.index`, or a PostgreSQL constraint named
 * after its table), and the row is the one holding the column's own value
 * (PostgreSQL's) or one whole part of the key (MySQL's, joined by `-`).
 * Any other key is the record's own.
 *
 * The orders' lines are on MySQL and the tickets' replies on PostgreSQL.
 * Each test puts a unique index of its own on the rows' table, covering
 * only rows no seeded data has, and drops it after.
 */
final class RowRefusalTest extends VectorTestCase
{
    use InteractsWithVector;

    /** A unit price no seeded order line has: the lines a test's index covers. */
    private const int PRICE = 787_878;

    /** A body no seeded ticket reply has: the replies a test's index covers. */
    private const string BODY = 'row-refusal-test';

    private const string LINES_INDEX = 'order_lines_quantity_row_refusal';

    private const array REPLIES_INDEXES = ['ticket_replies_author_row_refusal', 'support_ticket_replies_author_row_refusal'];

    private ?EntityManager $supportManager = null;

    #[\Override]
    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $registry = $app->get(VectorRegistry::class);
        self::assertInstanceOf(VectorRegistry::class, $registry);
        $data = $registry->toArray();
        $metadata = MetadataRegistry::fromArray(new DiscoveryContext($this->projectRoot())->compiled(OrmMetadata::class));
        $classes = array_values(array_unique(array_column($data['resources'], 'class')));
        $data['resources']['row-refusal-tickets'] = (new ResourceCompiler($metadata, [...$classes, RowRefusalTickets::class]))->compile()['row-refusal-tickets'];
        $app->instance(VectorRegistry::class, VectorRegistry::fromArray($data));
    }

    /**
     * MySQL names the key as `order_lines.<index>` and the duplicate as
     * the whole value: the row holding exactly that value, never one whose
     * value is part of it.
     */
    public function testAKeyOfTheRowsTableIsReportedAtTheRowHoldingItsValue(): void
    {
        $orders = $this->vector($this->realAdminHeaders())->resource('orders');
        $this->mysqlIndex('(CASE WHEN unit_price_cents = ' . self::PRICE . ' THEN quantity END)');
        $taken = null;
        $number = 'ORD-RR-' . bin2hex(random_bytes(3));

        try {
            $taken = $orders->create($this->order('ORD-RR-' . bin2hex(random_bytes(3)), [55]))->assertCreated()->id();

            $errors = $orders->create($this->order($number, [55, 5]))->assertStatus(422)->json()['errors'];
            self::assertSame([[['lines', 0, 'quantity'], 'unique', 'is already taken.']], self::violations($errors));
            self::assertSame(0, $this->shop()->table('orders')->where('number', '=', $number)->count(), 'nothing was written');
        } finally {
            $this->dropMysqlIndex();
            $this->shop()->table('orders')->where('number', '=', $number)->delete();

            if ($taken !== null) {
                $orders->batch('delete', [$taken])->assertOk();
            }
        }
    }

    /** A composite key's duplicate is `<order>-<quantity>`: the last row holding one whole part of it. */
    public function testACompositeKeyIsReportedAtTheRowHoldingAWholePart(): void
    {
        $orders = $this->vector($this->realAdminHeaders())->resource('orders');
        $this->mysqlIndex('(CASE WHEN unit_price_cents = ' . self::PRICE . ' THEN order_id END), (CASE WHEN unit_price_cents = ' . self::PRICE . ' THEN quantity END)');
        $number = 'ORD-RR-' . bin2hex(random_bytes(3));

        try {
            $errors = $orders->create($this->order($number, [77, 7, 7]))->assertStatus(422)->json()['errors'];
            self::assertSame([[['lines', 2, 'quantity'], 'unique', 'is already taken.']], self::violations($errors));
        } finally {
            $this->dropMysqlIndex();
            $this->shop()->table('orders')->where('number', '=', $number)->delete();
        }
    }

    /**
     * A key of the record's own table is the record's, even when the
     * duplicated value holds the rows' table name.
     */
    public function testTheRowsTableInTheDuplicatedValueIsNoMatch(): void
    {
        $orders = $this->vector($this->realAdminHeaders())->resource('orders');
        $number = 'order_lines-' . bin2hex(random_bytes(3));
        $taken = $orders->create($this->order($number, [1]))->assertCreated()->id();

        try {
            $errors = $orders->create($this->order($number, [1]))->assertStatus(422)->json()['errors'];
            self::assertSame([[['number'], 'unique', 'is already taken.']], self::violations($errors));
            self::assertSame(1, $this->shop()->table('orders')->where('number', '=', $number)->count());
        } finally {
            $orders->batch('delete', [$taken])->assertOk();
        }
    }

    /**
     * PostgreSQL names the constraint, here after the rows' table, and the
     * key's own value: the row holding exactly it, not one holding a part.
     */
    public function testAConstraintNamedAfterTheRowsTableIsReportedAtTheRowHoldingItsValue(): void
    {
        $ticket = $this->ticket();
        $author = 'rr-' . bin2hex(random_bytes(3));

        try {
            $this->pgsqlIndex(self::REPLIES_INDEXES[0], '(author)');
            $errors = $this->replies($ticket, ["{$author}-ab", $author, "{$author}-ab"]);
            self::assertSame([[['replies', 2, 'author'], 'unique', 'is already taken.']], self::violations($errors));
            self::assertSame(0, $this->support()->table('ticket_replies')->where('ticket_id', '=', $ticket)->count(), 'nothing was written');
        } finally {
            $this->dropPgsqlIndexes();
            $this->dropTicket($ticket);
        }
    }

    /**
     * A composite key names each column with its value: the row holding
     * the author's value, not the one whose author is the other column's
     * value, the ticket's id.
     */
    public function testACompositeConstraintIsReportedAtTheRowHoldingThatColumnsValue(): void
    {
        $ticket = $this->ticket();
        $author = 'rr-' . bin2hex(random_bytes(3));

        try {
            $this->pgsqlIndex(self::REPLIES_INDEXES[0], '(author, ticket_id)');
            $errors = $this->replies($ticket, [$author, (string) $ticket, $author]);
            self::assertSame([[['replies', 2, 'author'], 'unique', 'is already taken.']], self::violations($errors));
        } finally {
            $this->dropPgsqlIndexes();
            $this->dropTicket($ticket);
        }
    }

    /** A constraint holding the rows' table inside its name, not at its start, is not the rows'. */
    public function testAConstraintHoldingTheRowsTableInsideItsNameIsNoMatch(): void
    {
        $ticket = $this->ticket();
        $author = 'rr-' . bin2hex(random_bytes(3));

        try {
            $this->pgsqlIndex(self::REPLIES_INDEXES[1], '(author)');
            $errors = $this->replies($ticket, [$author, $author]);
            self::assertSame([[[], 'unique', 'conflicts with an existing record.']], self::violations($errors));
        } finally {
            $this->dropPgsqlIndexes();
            $this->dropTicket($ticket);
        }
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->supportManager?->close();
        $this->supportManager = null;
        parent::tearDown();
    }

    /**
     * @param list<array<string, mixed>> $errors
     * @return list<array{0: mixed, 1: mixed, 2: mixed}> each violation's path, code and message
     */
    private static function violations(array $errors): array
    {
        return array_map(static fn (array $e): array => [$e['path'], $e['code'], $e['message']], $errors);
    }

    /**
     * An order of the first seeded customer with a line per quantity, each
     * at the price the tests' indexes cover.
     *
     * @param list<int> $quantities
     * @return array<string, mixed>
     */
    private function order(string $number, array $quantities): array
    {
        $product = (int) $this->shop()->table('products')->select('id')->where('deleted_at', '=', null)->orderBy('id', 'ASC')->value('id');

        return [
            'number' => $number,
            'customer' => (int) $this->shop()->table('customers')->select('id')->orderBy('id', 'ASC')->value('id'),
            'status' => 'pending',
            'currency' => 'EUR',
            'placedAt' => '2026-09-26T09:00:00Z',
            'lines' => array_map(static fn (int $quantity): array => ['product' => $product, 'quantity' => $quantity, 'unitPriceCents' => self::PRICE], $quantities),
        ];
    }

    /** Puts LINES_INDEX on order_lines over $parts, dropping one a killed run left behind first. */
    private function mysqlIndex(string $parts): void
    {
        $this->dropMysqlIndex();
        $this->link()->execute('CREATE UNIQUE INDEX ' . self::LINES_INDEX . " ON order_lines ({$parts})");
    }

    private function dropMysqlIndex(): void
    {
        $listed = $this->link()->execute(
            'SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ? LIMIT 1',
            ['order_lines', self::LINES_INDEX],
        )->fetchRow();

        if ($listed !== null) {
            $this->link()->execute('DROP INDEX ' . self::LINES_INDEX . ' ON order_lines');
        }
    }

    /** Puts a unique index on ticket_replies over $columns, covering the replies whose body is BODY. */
    private function pgsqlIndex(string $name, string $columns): void
    {
        $this->dropPgsqlIndexes();
        $this->pgsql("CREATE UNIQUE INDEX {$name} ON ticket_replies {$columns} WHERE body = '" . self::BODY . "'");
    }

    private function dropPgsqlIndexes(): void
    {
        $this->pgsql(...array_map(static fn (string $name): string => "DROP INDEX IF EXISTS {$name}", self::REPLIES_INDEXES));
    }

    /** Runs each statement on a session of the support database of its own, closed after. */
    private function pgsql(string ...$statements): void
    {
        $config = $this->app->get(Config::class);
        self::assertInstanceOf(Config::class, $config);
        $link = ConnectionFactory::singleSession($config, 'support');

        try {
            foreach ($statements as $statement) {
                $link->execute($statement);
            }
        } finally {
            $link->close();
        }
    }

    /** A ticket of the tests' own, as a seeded one is: its id. */
    private function ticket(): int
    {
        $seeded = $this->support()->table('tickets')->select('status', 'priority', 'channel', 'team_id', 'currency')->orderBy('id', 'ASC')->first();
        self::assertIsArray($seeded);
        $number = 'RR-' . bin2hex(random_bytes(4));
        $now = gmdate('Y-m-d H:i:s');
        $this->support()->table('tickets')->insert([
            ...$seeded,
            'number' => $number,
            'subject' => 'Row refusal',
            'body' => 'Row refusal',
            'customer_email' => 'row-refusal@example.com',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->support()->table('tickets')->select('id')->where('number', '=', $number)->value('id');
    }

    private function dropTicket(int $ticket): void
    {
        $this->support()->table('ticket_replies')->where('ticket_id', '=', $ticket)->delete();
        $this->support()->table('tickets')->where('id', '=', $ticket)->delete();
    }

    /**
     * Saves the ticket with one reply per author, each with the body the
     * tests' indexes cover, and answers the refusal's errors.
     *
     * @param list<string> $authors
     * @return list<array<string, mixed>>
     */
    private function replies(int $ticket, array $authors): array
    {
        $rows = array_map(static fn (string $author): array => ['author' => $author, 'body' => self::BODY, 'isInternal' => false], $authors);
        $errors = $this->vector($this->realAdminHeaders())->resource('row-refusal-tickets')->update($ticket, ['replies' => $rows])->assertStatus(422)->json()['errors'];
        self::assertIsList($errors);

        /** @var list<array<string, mixed>> $errors */
        return $errors;
    }

    private function link(): MysqlLink
    {
        $link = $this->app->get(MysqlLink::class);
        self::assertInstanceOf(MysqlLink::class, $link);

        return $link;
    }

    private function shop(): Query
    {
        return new Query($this->link());
    }

    /** A builder on the support database, through a manager this test opens and closes. */
    private function support(): Query
    {
        if ($this->supportManager === null) {
            $factories = $this->app->get(OrmFactoryRegistry::class);
            self::assertInstanceOf(OrmFactoryRegistry::class, $factories);
            $this->supportManager = $factories->factory('support')->open();
        }

        return $this->supportManager->builder();
    }
}

/** Tickets with their replies as a repeater, the rows the PostgreSQL cases write. */
#[Resource(Ticket::class, slug: 'row-refusal-tickets', relationTarget: true)]
final class RowRefusalTickets extends VectorResource
{
    #[\Override]
    public function fields(): array
    {
        return [Id::make(), Repeater::make('replies')->relationship('replies', TicketReplyResource::class)->fields(['author', 'body', 'isInternal'])];
    }
}
