<?php

declare(strict_types=1);

namespace App\Vector\Support;

use Kinetis\Validation\Constraints\GreaterThanOrEqual;
use Kinetis\Validation\Constraints\LessThanOrEqual;
use App\Domain\Support\Ticket;
use App\Domain\Support\TicketPriority;
use App\Domain\Support\TicketStatus;
use App\Vector\Support\Actions\EscalateTickets;
use App\Vector\Support\Widgets\TicketsByStatus;
use Kinetis\Vector\Attributes\Resource;
use Kinetis\Vector\Badge;
use Kinetis\Vector\Board;
use Kinetis\Vector\Calendar;
use Kinetis\Vector\Fields\BelongsTo;
use Kinetis\Vector\Fields\BooleanGroup;
use Kinetis\Vector\Fields\Boolean;
use Kinetis\Vector\Fields\Currency;
use Kinetis\Vector\Fields\DateTime;
use Kinetis\Vector\Fields\Email;
use Kinetis\Vector\Fields\HasMany;
use Kinetis\Vector\Fields\Id;
use Kinetis\Vector\Fields\Json;
use Kinetis\Vector\Fields\Layout\Section;
use Kinetis\Vector\Fields\Layout\Tabs;
use Kinetis\Vector\Fields\ManyToMany;
use Kinetis\Vector\Fields\Money;
use Kinetis\Vector\Fields\Number;
use Kinetis\Vector\Fields\Text;
use Kinetis\Vector\Fields\RichText;
use Kinetis\Vector\Fields\Select;
use Kinetis\Vector\Fields\Tag;
use Kinetis\Vector\FullText;
use Kinetis\Vector\VectorResource;
use Kinetis\Vector\Write\WriteContext;

/**
 * The support desk's main resource, on PostgreSQL: every field shape the
 * MySQL products exercise (selects, a multiple one in jsonb, a belongsTo, a nullable belongsTo, a
 * manyToMany, an owned hasMany, money, JSON, booleans, instants, soft
 * deletion, a version) so both dialects are covered by one feature set.
 */
#[Resource(entity: Ticket::class, group: 'Support', icon: 'mdi-lifebuoy', title: 'subject')]
final class TicketResource extends VectorResource
{
    /** Where an issue shows: the options of a multiple select stored in a jsonb column. */
    public const array PLATFORMS = ['web' => 'Web', 'ios' => 'iOS', 'android' => 'Android', 'desktop' => 'Desktop app', 'api' => 'API'];

    /** Keywords the ticket form suggests; any other text is a keyword too. */
    public const array KEYWORDS = ['login', 'billing', 'crash', 'slow', 'refund'];

    #[\Override]
    public function fields(): array
    {
        return [
            Id::make(),
            Tabs::make()
                ->tab('Ticket', ['number', 'subject', 'status', 'position', 'priority', 'channel', 'platforms', 'flags', 'keywords', 'body'])
                ->tab('Customer', ['customerEmail', 'customerRef', 'satisfaction'])
                ->tab('Handling', [
                    Section::make('Assignment')->fields(['team', 'assignee', 'labels']),
                    Section::make('Schedule')->fields(['dueAt', 'resolvedAt', 'isEscalated']),
                    Section::make('Compensation')->collapsed()->fields(['compensationCents', 'currency']),
                ])
                ->tab('Details', ['metadata', 'replies']),
            Text::make('number')->required()->max(20)->unique()->sortable()->searchable()->filterable(),
            Text::make('subject')->required()->max(200)->sortable()->searchable()->filterable(),
            // an existing HTML column: edited as rich text, stored as HTML rendered through the schema
            RichText::make('body')->storesHtml()->features(['bold', 'italic', 'list', 'link', 'blockquote'])->required()->hideFromIndex()->columnSpan('full'),
            Select::make('status')->of(TicketStatus::class)
                ->colors(['open' => 'info', 'pending' => 'warning', 'resolved' => 'success', 'closed' => 'grey'])
                ->sortable()->filterable(),
            // the board's order within a status, which dropping a card rewrites
            Number::make('position', 'Board position')->default(0)->sortable()->hideFromIndex(),
            Select::make('priority')->of(TicketPriority::class)
                ->colors(['low' => 'grey', 'normal' => 'primary', 'high' => 'warning', 'urgent' => 'error'])
                ->sortable()->filterable(),
            Select::make('channel')->of(\App\Domain\Support\Channel::class)->filterable()->hideFromIndex(),
            Select::make('platforms')->options(self::PLATFORMS)->multiple()->searchable()->filterable()->hideFromIndex(),
            // a flag group in one jsonb object, filtered by "any" or "all" of its keys being on
            BooleanGroup::make('flags')->options(['vip' => 'VIP customer', 'refundRequested' => 'Refund requested', 'legalHold' => 'Legal hold'])->json()->filterable(),
            // free text in a jsonb list, filtered by "any" or "all" of the keywords
            Tag::make('keywords')->suggestions(self::KEYWORDS)->filterable()->hideFromIndex(),
            Email::make('customerEmail', 'Customer')->required()->max(255)->searchable()->filterable(),
            Number::make('customerRef', 'Customer id (shop)')->hideFromIndex()->help('The shop customer on the MySQL connection, by id: a relationship never spans two databases.'),
            BelongsTo::to('team', TeamResource::class)->sortable()->filterable()->searchable(),
            BelongsTo::to('assignee', AgentResource::class)->dependsOn('team')->sortable()->filterable(),
            ManyToMany::to('labels', LabelResource::class),
            HasMany::to('replies', TicketReplyResource::class),
            Money::make('compensationCents', 'Compensation')->currencyField('currency')->sortable()->filterable()->summarize('sum'),
            Currency::make('currency')->hideFromIndex(),
            Number::make('satisfaction')->rule(GreaterThanOrEqual::class, 1)->rule(LessThanOrEqual::class, 5)->sortable()->filterable()->summarize('avg'), // the column's CHECK (1..5)
            Boolean::make('isEscalated', 'Escalated')->sortable()->filterable(),
            Json::make('metadata')->hideFromIndex()->columnSpan('full'),
            DateTime::make('dueAt', 'Due')->sortable()->filterable(),
            DateTime::make('resolvedAt')->hideFromIndex()->filterable(),
            DateTime::make('createdAt')->readonly()->sortable()->hideFromForms(),
            DateTime::make('updatedAt')->readonly()->hideFromForms()->hideFromIndex(),
        ];
    }

    /** The subject is searched by words, through the GIN index of the support migration 20261020000001. */
    #[\Override]
    public function fullText(): FullText
    {
        return FullText::on('subject');
    }

    #[\Override]
    public function badge(): Badge
    {
        return Badge::count(['status' => 'open'], 'info', 'open tickets');
    }

    /** The tickets by due date: timed events coloured by status. */
    #[\Override]
    public function calendar(): Calendar
    {
        return Calendar::on('dueAt')->color('status');
    }

    /** The tickets by status, reordered within a status through their board position. */
    #[\Override]
    public function board(): Board
    {
        return Board::on('status')->position('position');
    }

    /**
     * A new ticket left at the default position goes to the end of its
     * status on the board, after the last ticket there, so no two tickets
     * of a status share a position and a drop renumbers no more cards than
     * it has to. A position above 0 that the form was given is kept.
     *
     * Not race-safe: Vector calls beforeCreate() before its flush, on the
     * request's manager, which no transaction is bound to, so the max()
     * runs on its own and a row lock would be released as soon as it was
     * taken. Two tickets created in one status at the same moment can get
     * the same position.
     */
    #[\Override]
    public function beforeCreate(object $entity, WriteContext $context): void
    {
        if (!$entity instanceof Ticket || $entity->position() !== 0) {
            return;
        }

        $last = $context->entities->builder()
            ->table('tickets')
            ->where('status', '=', $entity->status()->value)
            ->max('position');

        $entity->place($last === null ? 0 : (int) $last + 1);
    }

    #[\Override]
    public function searchSubtitle(): string
    {
        return 'number';
    }

    #[\Override]
    public function defaultSort(): array
    {
        return ['-createdAt'];
    }

    #[\Override]
    public function softDeletes(): string
    {
        return 'deletedAt';
    }

    #[\Override]
    public function actions(): array
    {
        return [EscalateTickets::class];
    }

    #[\Override]
    public function widgets(): array
    {
        return [TicketsByStatus::class];
    }
}
