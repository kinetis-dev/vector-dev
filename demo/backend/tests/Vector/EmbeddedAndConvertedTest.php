<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use App\Domain\Address;
use App\Domain\Company;
use App\Domain\Customer;
use App\Domain\VatNumber;
use Kinetis\Orm\OrmFactoryRegistry;

/**
 * A customer's company is an #[Embedded] value (a nested, nullable
 * billing address inside it) whose VAT number a converter stores as text.
 * The derived resource administers each column under its path, and every
 * write reaches the entity as the objects the ORM maps: through create,
 * update, bulk edit and inline changes, read back by list, show, filter,
 * sort and search.
 */
final class EmbeddedAndConvertedTest extends VectorTestCase
{
    private string $stamp = '';

    private int $customers = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stamp = bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->shop()->table('customers')->where('email', 'like', "%.{$this->stamp}@example.com")->delete();
        parent::tearDown();
    }

    public function testACompanyIsCreatedUpdatedAndClearedThroughItsPaths(): void
    {
        $created = $this->create([
            'company.name' => 'Acme Trading',
            'company.vatNumber' => 'nl 8512.3456-b01',
            'company.billingAddress.street' => '1 Dam Square',
            'company.billingAddress.city' => 'Amsterdam',
            'company.billingAddress.postalCode' => '1012',
            'company.billingAddress.country' => 'NL',
        ]);
        $id = $created['id'];

        // the converter normalized what was typed, and the read side shows the column
        self::assertSame('NL85123456B01', $created['company.vatNumber']);
        self::assertSame('Amsterdam', $created['company.billingAddress.city']);
        $company = $this->company($id);
        self::assertInstanceOf(Company::class, $company);
        self::assertInstanceOf(VatNumber::class, $company->vatNumber());
        self::assertSame('NL85123456B01', $company->vatNumber()->value);
        self::assertEquals(new Address('1 Dam Square', 'Amsterdam', '1012', 'NL'), $company->billingAddress());

        // an update naming one column keeps the others, the converted one included
        $updated = $this->update($id, ['company.billingAddress.city' => 'Utrecht', 'company.vatNumber' => 'de123456789']);
        self::assertSame('Utrecht', $updated['company.billingAddress.city']);
        self::assertSame('1 Dam Square', $updated['company.billingAddress.street']);
        self::assertSame('DE123456789', $updated['company.vatNumber']);
        self::assertSame('Acme Trading', $updated['company.name']);
        self::assertSame('DE123456789', $this->company($id)?->vatNumber()?->value);

        // emptying the nested address leaves the company and drops the address
        $updated = $this->update($id, [
            'company.billingAddress.street' => null, 'company.billingAddress.city' => null,
            'company.billingAddress.postalCode' => null, 'company.billingAddress.country' => null,
        ]);
        self::assertNull($updated['company.billingAddress.city']);
        self::assertNull($this->company($id)?->billingAddress());
        self::assertSame('Acme Trading', $this->company($id)?->name());

        // emptying every column of the company drops it
        $this->update($id, ['company.name' => null, 'company.vatNumber' => null]);
        self::assertNull($this->company($id));
    }

    public function testACustomerWithoutACompanyHasNone(): void
    {
        $created = $this->create([]);

        self::assertNull($created['company.name']);
        self::assertNull($this->company($created['id']));
    }

    public function testAValueTheConverterRefusesAndAMissingRequiredColumnAreValidationErrors(): void
    {
        $this->client->post('/vector/r/customers', body: [...$this->customer(), 'company.name' => 'Acme', 'company.vatNumber' => '12-345'], headers: $this->adminHeaders())
            ->assertValidationError('company.vatNumber');

        // a billing address that holds a value needs each of its columns, as does the company around it
        $response = $this->client->post('/vector/r/customers', body: [...$this->customer(), 'company.billingAddress.city' => 'Berlin'], headers: $this->adminHeaders())
            ->assertStatus(422)
            ->json();
        self::assertIsArray($response);
        $paths = array_map(static fn (array $error): string => implode('/', $error['path']), $response['errors']);
        sort($paths);
        self::assertSame(['company.billingAddress.country', 'company.billingAddress.postalCode', 'company.billingAddress.street', 'company.name'], $paths);
    }

    public function testListFilterSortSearchAndShowReadTheColumns(): void
    {
        $first = $this->create(['company.name' => 'Zeta Ltd', 'company.vatNumber' => 'IE1234567T']);
        $second = $this->create(['company.name' => 'Alpha Ltd', 'company.vatNumber' => 'IE7654321T']);

        $list = $this->client->get('/vector/r/customers', query: ['q' => $this->stamp, 'sort' => 'company.name'], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($list);
        self::assertSame([$second['id'], $first['id']], array_column($list['data'], 'id'));
        self::assertSame(['Alpha Ltd', 'Zeta Ltd'], array_column($list['data'], 'company.name'));

        $found = $this->client->get('/vector/r/customers', query: ['q' => 'IE7654321T'], headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($found);
        self::assertSame([$second['id']], array_column($found['data'], 'id'));

        $shown = $this->client->get("/vector/r/customers/{$first['id']}", headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($shown);
        self::assertSame('IE1234567T', $shown['data']['company.vatNumber']);

        // the schema groups the company in a section of the form
        $schema = $this->client->get('/vector/schema/customers', headers: $this->adminHeaders())->assertOk()->json();
        self::assertIsArray($schema);
        $sections = array_values(array_filter($schema['layout']['form'] ?? [], static fn (array $node): bool => $node['kind'] === 'section'));
        self::assertSame('Company', $sections[0]['label'] ?? null);
        self::assertContains('company.vatNumber', array_column($sections[0]['children'], 'name'));
    }

    public function testAnInlineChangeLeavingARequiredColumnEmptyIsReportedUnderItsChange(): void
    {
        $first = $this->create([]);
        $second = $this->create([]);

        $response = $this->client->post('/vector/r/customers/changes', body: ['changes' => [
            ['id' => $first['id'], 'values' => ['company.name' => 'Kept Back Ltd']],
            ['id' => $second['id'], 'values' => ['company.billingAddress.city' => 'Berlin']],
        ]], headers: $this->adminHeaders())
            ->assertStatus(422)
            ->json();
        self::assertIsArray($response);
        $paths = array_map(static fn (array $error): string => implode('/', $error['path']), $response['errors']);
        sort($paths);

        self::assertSame([
            'changes/1/company.billingAddress.country', 'changes/1/company.billingAddress.postalCode',
            'changes/1/company.billingAddress.street', 'changes/1/company.name',
        ], $paths);
        self::assertNull($this->company($first['id']), 'no change of the set is written');
    }

    public function testBulkEditAndInlineChangesWriteThePaths(): void
    {
        $first = $this->create(['company.name' => 'Bulk One', 'company.vatNumber' => 'AT12345678']);
        $second = $this->create([]);

        $this->client->post('/vector/r/customers/batch', body: ['action' => 'update', 'ids' => [$first['id'], $second['id']], 'fields' => ['company.name' => 'Shared Holding']], headers: $this->adminHeaders())
            ->assertOk();

        $bulkFirst = $this->company($first['id']);
        $bulkSecond = $this->company($second['id']);
        self::assertInstanceOf(Company::class, $bulkFirst);
        self::assertSame('Shared Holding', $bulkFirst->name());
        self::assertSame('AT12345678', $bulkFirst->vatNumber()?->value, 'a bulk edit keeps the columns it does not name');
        self::assertSame('Shared Holding', $bulkSecond?->name(), 'a company with only a name is a company');

        $this->client->post('/vector/r/customers/changes', body: ['changes' => [['id' => $second['id'], 'values' => ['company.vatNumber' => 'be0123456789']]]], headers: $this->adminHeaders())
            ->assertOk();
        self::assertSame('BE0123456789', $this->company($second['id'])?->vatNumber()?->value);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function create(array $values): array
    {
        $response = $this->client->post('/vector/r/customers', body: [...$this->customer(), ...$values], headers: $this->adminHeaders())
            ->assertCreated()
            ->json();
        self::assertIsArray($response);

        return $response['data'];
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function update(int $id, array $values): array
    {
        $response = $this->client->request('PATCH', "/vector/r/customers/{$id}", body: $values, headers: $this->adminHeaders())
            ->assertOk()
            ->json();
        self::assertIsArray($response);

        return $response['data'];
    }

    /** @return array<string, string> */
    private function customer(): array
    {
        $this->customers++;

        return ['email' => "embedded{$this->customers}.{$this->stamp}@example.com", 'name' => "Embedded {$this->stamp}"];
    }

    /** The customer's company, as the ORM loads it. */
    private function company(int $id): ?Company
    {
        $factories = $this->app->get(OrmFactoryRegistry::class);
        self::assertInstanceOf(OrmFactoryRegistry::class, $factories);
        $manager = $factories->factory('default')->open();

        try {
            $company = (new \ReflectionProperty(Customer::class, 'company'))->getValue($manager->repository(Customer::class)->findOrFail($id));
            self::assertTrue($company === null || $company instanceof Company);

            return $company;
        } finally {
            $manager->close();
        }
    }
}
