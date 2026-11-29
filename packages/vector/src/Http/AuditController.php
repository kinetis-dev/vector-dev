<?php

declare(strict_types=1);

namespace Kinetis\Vector\Http;

use Kinetis\Http\Attributes\Get;
use Kinetis\Http\Attributes\Middleware;
use Kinetis\Http\Attributes\RoutePrefix;
use Kinetis\Vector\Audit\AuditBrowser;
use Kinetis\Vector\Audit\AuditFilter;
use Kinetis\Vector\Exception\ForbiddenOperationException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The audit across resources: GET /vector/audit, the filters AuditFilter
 * reads from the query string, one page AuditBrowser decides. Without
 * the application's AuditPolicyInterface letting this user view, a 403.
 */
#[RoutePrefix('/vector')]
#[Middleware('@vector')]
final readonly class AuditController
{
    public function __construct(private AuditBrowser $browser) {}

    /** @return array{data: list<array<string, mixed>>, nextCursor: int|null} */
    #[Get('/audit')]
    public function index(ServerRequestInterface $request): array
    {
        // refused before the filters are read: a 403 whatever the query string says
        if (!$this->browser->available()) {
            throw new ForbiddenOperationException('This account may not browse the audit.');
        }

        return $this->browser->page(AuditFilter::fromArray($request->getQueryParams()));
    }
}
