<?php

declare(strict_types=1);

namespace Kinetis\Vector\Audit;

use Kinetis\Container\RequestScope;
use Kinetis\Vector\Auth\ActorResolverInterface;
use Kinetis\Vector\Http\VectorShellUserInterface;

/**
 * The name an audit entry shows for the user who made a change, and for
 * whoever impersonated them: the user the application's
 * ActorResolverInterface rebuilds from the id, by the display name it
 * answers as a VectorShellUserInterface, the way the shell greets them.
 * Null where there is no resolver, no such user or no name: the entry
 * then shows the id. Each id is looked up once per request, however many
 * entries name it. Built per request: what it remembers is this
 * request's.
 */
final readonly class ActorLabels
{
    /** @var \ArrayObject<string, string|null> id => name, once looked up */
    private \ArrayObject $known;

    public function __construct(private RequestScope $scope)
    {
        /** @var \ArrayObject<string, string|null> $known */
        $known = new \ArrayObject();
        $this->known = $known;
    }

    /**
     * $entries, each with `actorName` and `impersonatorName` beside the ids.
     *
     * @param list<array<string, mixed>> $entries each with `actorId` and `impersonatorId`
     * @return list<array<string, mixed>>
     */
    public function label(array $entries): array
    {
        return array_map(fn (array $entry): array => [
            ...$entry,
            'actorName' => $this->name(self::id($entry['actorId'] ?? null)),
            'impersonatorName' => ($entry['impersonatorId'] ?? null) === null ? null : $this->name(self::id($entry['impersonatorId'])),
        ], $entries);
    }

    private static function id(mixed $id): string
    {
        return is_string($id) || is_int($id) ? (string) $id : '';
    }

    private function name(string $id): ?string
    {
        if (!$this->known->offsetExists($id)) {
            $resolver = $this->scope->has(ActorResolverInterface::class) ? $this->scope->get(ActorResolverInterface::class) : null;
            $user = $resolver instanceof ActorResolverInterface && $id !== '' ? $resolver->resolve($id) : null;
            $name = $user instanceof VectorShellUserInterface ? $user->displayName() : null;
            $this->known[$id] = $name === null || trim($name) === '' ? null : $name;
        }

        return $this->known[$id];
    }
}
