<?php

declare(strict_types=1);

namespace Kinetis\Vector\Write;

use Kinetis\Http\CurrentUserInterface;
use Kinetis\Orm\EntityManager;
use Kinetis\Vector\Registry\ResourceDescriptor;

/** What a resource's write hooks receive: the request's user and manager, and the raw input. */
final readonly class WriteContext
{
    /**
     * @param array<string, mixed> $input what the write was asked, after validation, by entry point:
     *   - create, update, a changeset's change and a repeater row: the field values, `{field: value}`;
     *   - a bulk update: `{ids: [...], fields: {field: value}}`;
     *   - attach and detach: `{<relation>: [...ids], operation: 'attach'|'detach'}`;
     *   - delete, restore and force delete: `{ids: [...], operation: 'delete'|'restore'|'forceDelete'}`;
     *   - a repeater row removed with its parent's save: `[]`.
     */
    public function __construct(
        public ResourceDescriptor $resource,
        public CurrentUserInterface $user,
        public EntityManager $entities,
        public array $input,
    ) {}
}
