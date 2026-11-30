<?php

declare(strict_types=1);

namespace App\Tests\Vector\Ai;

use Kinetis\Config\Config;
use Kinetis\Container\AppScope;
use Kinetis\Http\CurrentUserInterface;
use Kinetis\Vector\Auth\ResourcePolicy;
use Kinetis\Vector\Registry\VectorRegistry;

/**
 * A user who may list orders but not customers asks for orders of a
 * customer named in words: the lookup is not theirs to make, so the
 * answer is refused like any other unusable one (one repair turn, then
 * the admin's 422) and never the target's 403 mid-translation. Every
 * call is still a usage row.
 */
final class FiltersLookupAccessTest extends FiltersTestCase
{
    private const string REFUSAL = '"customer" cannot be looked up; leave it out, or filter by another field.';

    #[\Override]
    protected function registerTestDoubles(AppScope $app, Config $config): void
    {
        parent::registerTestDoubles($app, $config);
        $registry = $app->get(VectorRegistry::class);
        self::assertInstanceOf(VectorRegistry::class, $registry);
        $data = $registry->toArray();
        // the orders' customer relation leads to a resource this user may not list
        $data['resources']['customers']['policy'] = UnlistablePolicy::class;
        $app->instance(VectorRegistry::class, VectorRegistry::fromArray($data));
    }

    public function testALookupOnATargetTheUserMayNotListIsRepairedNotForbidden(): void
    {
        $lookup = self::answer([
            ['field' => 'customer', 'op' => 'eq', 'value' => ['lookup' => 'Acme']],
            ['field' => 'status', 'op' => 'eq', 'value' => 'paid'],
        ]);
        $this->script([
            'paid orders of acme' => $lookup,
            self::repair(self::REFUSAL) => self::answer([['field' => 'status', 'op' => 'eq', 'value' => 'paid']], [], null, 'Paid orders.'),
        ]);

        $body = $this->ask('orders', 'paid orders of acme', actor: 4)->assertOk()->json();

        self::assertSame(['status' => ['eq' => 'paid']], $body['filter']);
        self::assertSame([], $body['unresolved']);
        self::assertCount(2, $this->calls(), 'the sentence, then one repair turn quoting the refusal');
        $messages = $this->calls()[1]->messages;
        $last = end($messages);
        self::assertNotFalse($last);
        self::assertSame(self::repair(self::REFUSAL), (string) $last->getContent(), 'the refusal names the field, never the target');
        self::assertCount(2, $this->usageRows(4));
    }

    public function testALookupRefusedTwiceIsTheAdmins422(): void
    {
        $lookup = self::answer([['field' => 'customer', 'op' => 'eq', 'value' => ['lookup' => 'Acme']]]);
        $this->script(['orders of acme' => $lookup, self::repair(self::REFUSAL) => $lookup]);

        $this->ask('orders', 'orders of acme', actor: 5)->assertStatus(422)->assertJsonPath('error', self::REFUSAL);

        self::assertCount(2, $this->calls());
        self::assertCount(2, $this->usageRows(5), 'one row per call, the refused ones too');
    }
}

/** Lets nobody list the resource it governs. */
final class UnlistablePolicy extends ResourcePolicy
{
    #[\Override]
    public function viewAny(CurrentUserInterface $user): bool
    {
        return false;
    }
}
