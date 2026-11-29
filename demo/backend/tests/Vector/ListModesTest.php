<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Domain\Support\Agent;
use App\Domain\Support\AgentRole;
use App\Domain\Support\Ticket;
use App\Domain\Support\TicketPriority;
use App\Domain\Support\TicketStatus;
use Kinetis\Cache\DiscoveryContext;
use Kinetis\DatabaseBridge\OrmMetadata;
use Kinetis\Orm\EntityManager;
use Kinetis\Orm\Metadata\MetadataRegistry;
use Kinetis\Orm\OrmFactoryRegistry;
use Kinetis\QueryBuilder\Query;
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\Board;
use Kinetis\Vector\Calendar;
use Kinetis\Vector\Exception\ResourceCompileException;
use Kinetis\Vector\Fields\Date;
use Kinetis\Vector\Fields\DateTime;
use Kinetis\Vector\Fields\Id;
use Kinetis\Vector\Fields\Number;
use Kinetis\Vector\Fields\Select;
use Kinetis\Vector\Fields\Text;
use Kinetis\Vector\Registry\ResourceCompiler;
use Kinetis\Vector\Registry\ResourceDescriptor;
use Kinetis\Vector\VectorResource;

/**
 * The list modes beside the table: a resource's calendar() and board()
 * are checked against its fields when it compiles, published in its
 * descriptor, dropped with the fields a user may not see, and a saved
 * view keeps the mode it opens in.
 */
final class ListModesTest extends VectorTestCase
{
    private ?EntityManager $supportManager = null;

    public function testTheTicketsPublishTheirCalendarAndBoard(): void
    {
        $tickets = $this->client->get('/vector/schema/tickets', headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($tickets);
        self::assertSame(['start' => 'dueAt', 'end' => null, 'title' => 'subject', 'color' => 'status', 'allDay' => false], $tickets['calendar']);
        self::assertSame(['field' => 'status', 'title' => 'subject', 'position' => 'position'], $tickets['board']);

        $products = $this->client->get('/vector/schema/products', headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($products);
        self::assertNull($products['calendar']);
        self::assertNull($products['board']);
    }

    public function testValidDeclarationsCompile(): void
    {
        $timed = new #[Resource(Ticket::class, slug: 'mode-tickets', title: 'subject')] class extends ListModeTickets {
            public function calendar(): Calendar
            {
                return Calendar::on('dueAt')->end('resolvedAt')->title('number')->color('status');
            }

            public function board(): Board
            {
                return Board::on('status')->title('number');
            }
        };
        $allDay = new #[Resource(Ticket::class, slug: 'mode-tickets', title: 'subject')] class extends ListModeTickets {
            public function calendar(): Calendar
            {
                return Calendar::on('dueAt')->allDay();
            }
        };
        $dates = new #[Resource(Agent::class, slug: 'mode-agents', title: 'name')] class extends VectorResource {
            public function fields(): array
            {
                return [Id::make(), Text::make('name'), Select::make('role')->of(AgentRole::class), Date::make('joinedOn')->filterable()];
            }

            public function calendar(): Calendar
            {
                return Calendar::on('joinedOn');
            }
        };

        $compiled = $this->compile($timed);
        self::assertSame(['start' => 'dueAt', 'end' => 'resolvedAt', 'title' => 'number', 'color' => 'status', 'allDay' => false], $compiled['calendar']);
        self::assertSame(['field' => 'status', 'title' => 'number', 'position' => null], $compiled['board']);
        self::assertSame(['table', 'calendar', 'board'], new ResourceDescriptor($compiled)->listModes());

        self::assertTrue($this->compile($allDay)['calendar']['allDay'] ?? null);
        self::assertArrayNotHasKey('board', $this->compile($allDay), 'a mode not declared is not compiled');
        self::assertSame(['start' => 'joinedOn', 'end' => null, 'title' => 'name', 'color' => null, 'allDay' => true], $this->compile($dates)['calendar'], 'a date field makes all-day events, titled by the resource');
    }

    public function testEachInvalidDeclarationIsRefused(): void
    {
        $refusals = [
            'which is not a date or datetime field' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('subject');
                }
            },
            'calendar() starts at "createdAt", which is not filterable' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('createdAt');
                }
            },
            'calendar() ends at "nothing", which is not a date' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('dueAt')->end('nothing');
                }
            },
            'the field it starts at' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('dueAt')->end('dueAt');
                }
            },
            'whose options have no colours' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('dueAt')->color('priority');
                }
            },
            'calendar() is coloured by "subject", which is not a single select' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('dueAt')->color('subject');
                }
            },
            'calendar() is titled by "nothing"' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function calendar(): Calendar
                {
                    return Calendar::on('dueAt')->title('nothing');
                }
            },
            'which neither the index nor the show page shows' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('status')->position('compensationCents');
                }
            },
            'board() is on "platforms", which is not a single select' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('platforms');
                }
            },
            'board() is on "subject", which is not a single select' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('subject');
                }
            },
            'board() is on "channel", which is not editable on update' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('channel');
                }
            },
            'board() is on "priority", which is not filterable' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('priority');
                }
            },
            'board() positions by "subject", which is not an integer number field' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('status')->position('subject');
                }
            },
            'board() positions by "satisfaction", which is not editable on update' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('status')->position('satisfaction');
                }
            },
            'board() positions by "customerRef", which is not sortable' => new #[Resource(Ticket::class, slug: 'mode-tickets')] class extends ListModeTickets {
                public function board(): Board
                {
                    return Board::on('status')->position('customerRef');
                }
            },
        ];

        foreach ($refusals as $message => $resource) {
            try {
                $this->compile($resource);
                self::fail("compiled: {$message}");
            } catch (ResourceCompileException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testAHiddenFieldTakesItsModeOrItsPartAlong(): void
    {
        $resource = new #[Resource(Ticket::class, slug: 'mode-tickets', title: 'subject')] class extends ListModeTickets {
            public function calendar(): Calendar
            {
                return Calendar::on('dueAt')->end('resolvedAt')->title('number')->color('status');
            }

            public function board(): Board
            {
                return Board::on('status')->title('number')->position('position');
            }
        };
        $descriptor = new ResourceDescriptor($this->compile($resource));

        $parts = $descriptor->withoutFields(['resolvedAt', 'number', 'position'])->toArray();
        self::assertSame(['start' => 'dueAt', 'end' => null, 'title' => 'subject', 'color' => 'status', 'allDay' => false], $parts['calendar']);
        self::assertSame(['field' => 'status', 'title' => 'subject', 'position' => null], $parts['board']);

        $modes = $descriptor->withoutFields(['dueAt', 'status']);
        self::assertNull($modes->toArray()['calendar']);
        self::assertNull($modes->toArray()['board']);
        self::assertSame(['table'], $modes->listModes());
    }

    public function testASavedViewKeepsItsModeAndRefusesOneTheResourceLacks(): void
    {
        $h = $this->adminHeaders();
        $state = ['filter' => ['priority' => ['eq' => 'high']], 'mode' => 'calendar', 'calendarView' => 'week'];
        $view = $this->client->post('/vector/views/tickets', body: ['name' => 'Week ' . bin2hex(random_bytes(2)), 'state' => $state], headers: $h)->assertStatus(201)->json();
        self::assertIsArray($view);
        // A MySQL JSON column reorders an object's keys, so compare the state without its key order.
        self::assertEquals($state, $view['data']['state']);

        $listed = $this->client->get('/vector/views/tickets', headers: $h)->assertOk()->json();
        self::assertIsArray($listed);
        $stored = array_values(array_filter($listed['data'], static fn (array $v): bool => $v['id'] === $view['data']['id']))[0] ?? null;
        self::assertIsArray($stored);
        self::assertSame('calendar', $stored['state']['mode']);
        self::assertSame('week', $stored['state']['calendarView']);
        $this->client->delete("/vector/views/tickets/{$view['data']['id']}", headers: $h)->assertStatus(204);

        $board = $this->client->post('/vector/views/tickets', body: ['name' => 'Board ' . bin2hex(random_bytes(2)), 'state' => ['mode' => 'board']], headers: $h)->assertStatus(201)->json();
        self::assertIsArray($board);
        self::assertSame(['mode' => 'board'], $board['data']['state']);
        $this->client->delete("/vector/views/tickets/{$board['data']['id']}", headers: $h)->assertStatus(204);

        // products offer neither mode, and a grid is month, week or day
        $this->client->post('/vector/views/products', body: ['name' => 'No board', 'state' => ['mode' => 'board']], headers: $h)->assertStatus(422);
        $this->client->post('/vector/views/tickets', body: ['name' => 'Unknown', 'state' => ['mode' => 'timeline']], headers: $h)->assertStatus(422);
        $this->client->post('/vector/views/tickets', body: ['name' => 'Year', 'state' => ['mode' => 'calendar', 'calendarView' => 'year']], headers: $h)->assertStatus(422);
    }

    public function testANewTicketGoesToTheEndOfItsStatusUnlessGivenAPosition(): void
    {
        $h = $this->adminHeaders();
        $created = [];

        try {
            $first = $this->ticket(['status' => 'pending'], $h);
            $created[] = $first['id'];
            $second = $this->ticket(['status' => 'pending'], $h);
            $created[] = $second['id'];
            $placed = $this->ticket(['status' => 'pending', 'position' => 7], $h);
            $created[] = $placed['id'];

            $others = $this->support()->table('tickets')->where('status', '=', 'pending')->whereNotIn('id', [$first['id'], $second['id'], $placed['id']])->max('position');
            self::assertSame($others === null ? 0 : (int) $others + 1, $first['position'], 'after the last ticket of its status');
            self::assertSame($first['position'] + 1, $second['position'], 'no two new tickets share a position');
            self::assertSame(7, $placed['position'], 'a position the form was given is kept');
        } finally {
            if ($created !== []) {
                $this->support()->table('tickets')->whereIn('id', $created)->delete();
            }
        }
    }

    /**
     * The calendar of a resource with an end field asks for the records
     * starting in the range, or started before it and ending in or after
     * it: an `or` of two conditions inside the list's own `and`.
     */
    public function testTheCalendarsRangeWithAnEndFieldSelectsTheRecordsItShows(): void
    {
        $h = $this->adminHeaders();
        $tag = 'CAL-' . bin2hex(random_bytes(3));
        $created = [];

        try {
            foreach ([
                'inside' => ['dueAt' => '2031-03-10T09:00:00Z'],
                'spanning' => ['dueAt' => '2031-02-20T09:00:00Z', 'resolvedAt' => '2031-03-05T09:00:00Z'],
                'endedBefore' => ['dueAt' => '2031-02-20T09:00:00Z', 'resolvedAt' => '2031-02-25T09:00:00Z'],
                'after' => ['dueAt' => '2031-04-02T09:00:00Z'],
            ] as $name => $values) {
                $created[$name] = $this->ticket(['subject' => "{$tag} {$name}", ...$values], $h)['id'];
            }

            $from = '2031-03-01T00:00:00.000Z';
            $to = '2031-03-31T23:59:59.999Z';
            $page = $this->client->get('/vector/r/tickets', query: ['perPage' => 50, 'sort' => 'dueAt', 'filter' => [
                'subject' => ['like' => $tag],
                'and' => [['or' => [
                    ['dueAt' => ['between' => "{$from},{$to}"]],
                    ['dueAt' => ['lt' => $from], 'resolvedAt' => ['gte' => $from]],
                ]]],
            ]], headers: $h)->assertOk()->json();
            self::assertIsArray($page);

            self::assertSame([$created['spanning'], $created['inside']], array_column($page['data'], 'id'));
        } finally {
            if ($created !== []) {
                $this->support()->table('tickets')->whereIn('id', array_values($created))->delete();
            }
        }
    }

    /**
     * A ticket created through the admin.
     *
     * @param array<string, mixed> $values
     * @param array<string, string> $headers
     * @return array<string, mixed> the created record
     */
    private function ticket(array $values, array $headers): array
    {
        $teamId = (int) $this->support()->table('support_teams')->select('id')->orderBy('id', 'ASC')->value('id');
        $body = json_encode(['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Board and calendar.']]]]], JSON_THROW_ON_ERROR);
        $created = $this->client->post('/vector/r/tickets', body: [
            'number' => 'TCK-M' . substr(bin2hex(random_bytes(4)), 0, 7), 'subject' => 'List modes', 'body' => $body, 'status' => 'open', 'priority' => 'low',
            'channel' => 'web', 'customerEmail' => 'modes@example.com', 'team' => $teamId, 'compensationCents' => 0, 'currency' => 'EUR', 'isEscalated' => false,
            ...$values,
        ], headers: $headers)->assertCreated()->json();
        self::assertIsArray($created);
        self::assertIsArray($created['data']);

        return $created['data'];
    }

    private function support(): Query
    {
        if ($this->supportManager === null) {
            $factories = $this->app->get(OrmFactoryRegistry::class);
            self::assertInstanceOf(OrmFactoryRegistry::class, $factories);
            $this->supportManager = $factories->factory('support')->open();
        }

        return $this->supportManager->builder();
    }

    protected function tearDown(): void
    {
        $this->supportManager?->close();
        $this->supportManager = null;
        parent::tearDown();
    }

    /** @return array<string, mixed> the compiled resource */
    private function compile(VectorResource $resource): array
    {
        $metadata = MetadataRegistry::fromArray(new DiscoveryContext(dirname(__DIR__, 2))->compiled(OrmMetadata::class));

        return array_values((new ResourceCompiler($metadata, [$resource::class]))->compile())[0];
    }
}

/** Tickets with the fields the list modes are tried on; each case declares its own calendar or board. */
abstract class ListModeTickets extends VectorResource
{
    public function fields(): array
    {
        return [
            Id::make(),
            Text::make('number'),
            Text::make('subject'),
            Select::make('status')->of(TicketStatus::class)->colors(['open' => 'info', 'closed' => 'grey'])->sortable()->filterable(),
            Select::make('priority')->of(TicketPriority::class),
            Select::make('channel')->of(\App\Domain\Support\Channel::class)->readonly()->filterable(),
            Select::make('platforms')->options(['web' => 'Web', 'ios' => 'iOS'])->multiple()->filterable(),
            Number::make('position')->sortable(),
            Number::make('satisfaction')->readonly()->sortable(),
            Number::make('customerRef'),
            Number::make('compensationCents')->sortable()->onlyOnForms(),
            DateTime::make('dueAt')->sortable()->filterable(),
            DateTime::make('resolvedAt')->filterable(),
            DateTime::make('createdAt')->readonly(),
        ];
    }
}
