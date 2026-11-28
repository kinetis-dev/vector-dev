<?php

declare(strict_types=1);

namespace App\Domain\Support;

use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Orm\Attributes\BelongsTo;
use Kinetis\Orm\Attributes\Entity;
use Kinetis\Orm\Attributes\HasMany;
use Kinetis\Orm\Attributes\Id;
use Kinetis\Orm\Attributes\ManyToMany;
use Kinetis\Orm\Attributes\Version;
use stdClass;

/**
 * A support ticket, on PostgreSQL. The customer is referenced by value
 * (an e-mail and the MySQL customer's id) because a relationship never
 * spans two connections.
 */
#[Entity(table: 'tickets', connection: 'support')]
final class Ticket
{
    #[Id(generated: true)]
    private ?int $id = null;

    private string $number;

    private string $subject;

    private string $body;

    private TicketStatus $status;

    private TicketPriority $priority;

    private Channel $channel;

    private string $customerEmail;

    private ?int $customerRef = null;

    #[BelongsTo]
    private Team $team;

    #[BelongsTo]
    private ?Agent $assignee;

    /** @var list<Label> */
    #[ManyToMany(target: Label::class, table: 'ticket_label', joinColumn: 'ticket_id', inverseJoinColumn: 'label_id')]
    private array $labels;

    /** @var list<TicketReply> */
    #[HasMany(target: TicketReply::class, mappedBy: 'ticket', owned: true)]
    private array $replies;

    /** @var stdClass|list<mixed>|null a JSON document: an array|stdClass property keeps every object, {} included */
    private array|stdClass|null $metadata = null;

    /** @var list<string>|null the platforms the issue shows on, a multiple select's jsonb list */
    private ?array $platforms = null;

    /** @var array<string, bool>|null a JSON-mode flag group's object of key to bool */
    private ?array $flags = null;

    /** @var list<string>|null free-text keywords, a tag field's jsonb list */
    private ?array $keywords = null;

    private int $compensationCents;

    private string $currency;

    private ?int $satisfaction = null;

    private bool $isEscalated;

    private ?DateTimeImmutable $dueAt = null;

    private ?DateTimeImmutable $resolvedAt = null;

    private DateTimeImmutable $createdAt;

    private DateTimeImmutable $updatedAt;

    private ?DateTimeImmutable $deletedAt = null;

    /** The ticket's place among the others of its status on the board. */
    private int $position = 0;

    #[Version]
    private int $version = 1;

    public function __construct(string $number, string $subject, string $body, Team $team, Channel $channel, string $customerEmail, ?int $customerRef, DateTimeImmutable $createdAt)
    {
        $this->number = $number;
        $this->subject = $subject;
        $this->body = $body;
        $this->team = $team;
        $this->channel = $channel;
        $this->customerEmail = $customerEmail;
        $this->customerRef = $customerRef;
        $this->status = TicketStatus::Open;
        $this->priority = TicketPriority::Normal;
        $this->compensationCents = 0;
        $this->currency = 'EUR';
        $this->assignee = null;
        $this->isEscalated = false;
        $this->labels = [];
        $this->replies = [];
        $this->createdAt = $createdAt;
        $this->updatedAt = $createdAt;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function prioritize(TicketPriority $priority, ?DateTimeImmutable $dueAt): void
    {
        $this->priority = $priority;
        $this->dueAt = $dueAt;
        $this->isEscalated = $priority === TicketPriority::Urgent;
    }

    public function assign(?Agent $agent): void
    {
        $this->assignee = $agent;
    }

    /** @param list<Label> $labels */
    public function label(array $labels): void
    {
        $this->labels = $labels;
    }

    /** @param array<array-key, mixed>|stdClass|null $metadata */
    public function reply(string $author, string $body, bool $internal, DateTimeImmutable $at, array|stdClass|null $metadata = null): void
    {
        $this->replies[] = new TicketReply($this, $author, $body, $internal, $at, $metadata);

        if (!$internal && $this->status === TicketStatus::Open) {
            $this->status = TicketStatus::Pending;
        }
    }

    public function resolve(DateTimeImmutable $at, ?int $satisfaction, int $compensationCents = 0): void
    {
        $this->status = TicketStatus::Resolved;
        $this->resolvedAt = $at;
        $this->satisfaction = $satisfaction;
        $this->compensationCents = $compensationCents;
        $this->updatedAt = $at;
    }

    public function close(): void
    {
        $this->status = TicketStatus::Closed;
    }

    /** @param stdClass|list<mixed>|null $metadata */
    public function annotate(array|stdClass|null $metadata): void
    {
        $this->metadata = $metadata;
    }

    /** @param list<string>|null $keywords */
    public function keyword(?array $keywords): void
    {
        $this->keywords = $keywords;
    }

    /** @param list<string>|null $platforms */
    public function affects(?array $platforms): void
    {
        $this->platforms = $platforms;
    }

    /** @param array<string, bool>|null $flags */
    public function flag(?array $flags): void
    {
        $this->flags = $flags;
    }

    public function place(int $position): void
    {
        $this->position = $position;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function escalate(): void
    {
        $this->isEscalated = true;
        $this->priority = TicketPriority::Urgent;
    }

    public function status(): TicketStatus
    {
        return $this->status;
    }
}
