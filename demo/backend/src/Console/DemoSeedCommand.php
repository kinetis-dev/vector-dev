<?php

declare(strict_types=1);

namespace App\Console;

use App\Domain\Address;
use App\Domain\Category;
use App\Domain\Company;
use App\Domain\Customer;
use App\Domain\CustomerProfile;
use App\Domain\Order;
use App\Domain\Product;
use App\Domain\Tag;
use App\Domain\TaxRate;
use App\Domain\User;
use App\Domain\VatNumber;
use App\Vector\ProductResource;
use DateTimeImmutable;
use DateTimeZone;
use Kinetis\Console\Attributes\Command;
use Kinetis\Console\CommandArguments;
use Kinetis\Orm\Date;
use Kinetis\Orm\EntityManager;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Vector\Database\VectorDatabase;
use Kinetis\Vector\Files\VectorStorage;

/**
 * Fills the demo domain with a deterministic data set. `--fresh` empties
 * the tables first; `--scale=N` (1 to 100) multiplies the row counts.
 * Rows are written BATCH at a time and let go of, so memory stays flat
 * whatever the scale.
 *
 * Product images are real files in Vector's storage, under the key shape
 * an upload gets, so they show and download like uploaded ones. Run it as
 * the user the application runs as (`--user www-data`), or the files it
 * stores are not the application's to read.
 */
final readonly class DemoSeedCommand
{
    private const array CATEGORIES = [
        'Audio' => ['Headphones', 'Speakers', 'Microphones'],
        'Computing' => ['Laptops', 'Monitors', 'Keyboards', 'Mice'],
        'Home' => ['Lighting', 'Kitchen', 'Garden'],
    ];

    private const array TAGS = [
        'new' => '#2E7D32', 'sale' => '#C62828', 'bestseller' => '#EF6C00', 'eco' => '#558B2F',
        'wireless' => '#1565C0', 'premium' => '#6A1B9A', 'refurbished' => '#455A64', 'limited' => '#AD1457',
        'bundle' => '#00838F', 'gift' => '#F9A825', 'clearance' => '#4E342E', 'pro' => '#283593',
    ];

    private const array ADJECTIVES = ['Compact', 'Wireless', 'Studio', 'Ultra', 'Classic', 'Smart', 'Portable', 'Silent', 'Rapid', 'Precision'];

    private const array FIRST_NAMES = ['Ada', 'Grace', 'Linus', 'Margaret', 'Dennis', 'Barbara', 'Ken', 'Radia', 'Tim', 'Frances', 'Alan', 'Hedy'];

    private const array LAST_NAMES = ['Lovelace', 'Hopper', 'Torvalds', 'Hamilton', 'Ritchie', 'Liskov', 'Thompson', 'Perlman', 'Berners-Lee', 'Allen', 'Turing', 'Lamarr'];

    /** A colour per top-level category, for the product images. */
    private const array PALETTE = ['Audio' => [21, 101, 192], 'Computing' => [46, 125, 50], 'Home' => [180, 83, 9]];

    /**
     * Vector's tables `--fresh` empties: the audit trail, the action log,
     * saved views, jobs and their notifications, AI approvals, rewrites
     * and usage, and the queue metrics. Settings, preferences and stored
     * AI keys are configuration, and stay.
     */
    private const array RECORDED = [
        'vector_audit', 'vector_action_events', 'vector_views', 'vector_jobs', 'vector_notifications',
        'vector_ai_approvals', 'vector_ai_rewrites', 'vector_ai_usage', 'vector_queue_metrics',
    ];

    /** The rows written at a time: after each batch the entity manager lets go of what it holds, so memory stays flat. */
    public const int BATCH = 100;

    /** The largest --scale: 15,000 products, 40,000 orders and 30,000 tickets. */
    public const int MAX_SCALE = 100;

    /** @var list<array{string, string, int}> code, name, rate in basis points */
    private const array TAX_RATES = [
        ['DE-STANDARD', 'Germany, standard', 1900],
        ['DE-REDUCED', 'Germany, reduced', 700],
        ['NL-STANDARD', 'Netherlands, standard', 2100],
        ['NL-REDUCED', 'Netherlands, reduced', 900],
    ];

    private const array CITIES = [['Amsterdam', 'NL'], ['Berlin', 'DE'], ['Lisbon', 'PT'], ['Tel Aviv', 'IL'], ['Vienna', 'AT'], ['Dublin', 'IE'], ['Prague', 'CZ'], ['Oslo', 'NO']];

    /**
     * $output and $errors are injectable (defaulting to STDOUT and STDERR)
     * for testability, typed mixed because PHP has no native resource
     * type: a #[Command] method takes zero parameters or exactly one
     * CommandArguments.
     *
     * @param resource $output
     * @param resource $errors
     */
    public function __construct(
        private EntityManager $entities,
        private SupportSeeder $support,
        private VectorStorage $storage,
        private MysqlLink $db,
        private VectorDatabase $vector,
        private mixed $output = STDOUT,
        private mixed $errors = STDERR,
    ) {}

    /**
     * The end-to-end suite's own admin: the suite resets its preferences
     * before every test and changes them during it (its language, its
     * columns), so it never signs in as the admin a person uses at the
     * same time.
     */
    public const string E2E_EMAIL = 'e2e@vector.local';

    private static function e2eAccount(): User
    {
        return new User(self::E2E_EMAIL, 'E2E Admin', 'password', true);
    }

    #[Command('demo:seed', description: 'Fills the demo domain with sample data (--fresh, --scale=1..100)')]
    public function seed(CommandArguments $arguments): int
    {
        $scale = self::scale($arguments);

        if ($scale === null) {
            fwrite($this->errors, '--scale takes a whole number from 1 to ' . self::MAX_SCALE . ".\n");

            return 1;
        }

        if ($arguments->hasOption('fresh')) {
            $this->truncate();
            $this->support->truncate();

            // what the admin recorded about records that are gone, whose ids the new ones take: cleared
            // where Vector's tables live, and in the MySQL copy the test suite also runs against
            foreach (self::RECORDED as $table) {
                $this->vector->query()->table($table)->whereRaw('1 = 1')->delete();
                (new \Kinetis\QueryBuilder\Query($this->db))->table($table)->whereRaw('1 = 1')->delete();
            }

            if ($this->storage->available()) {
                $this->storage->filesystem()->deleteDirectory('vector/products');
            }
        } elseif ($this->entities->repository(User::class)->query()->exists()) {
            if (!$this->entities->repository(User::class)->query()->where('email', '=', self::E2E_EMAIL)->exists()) {
                // a database seeded before the end-to-end suite had an account of its own: add just that
                $this->entities->persist(self::e2eAccount());
                $this->entities->flush();
                fwrite($this->output, 'Added the end-to-end suite\'s account, ' . self::E2E_EMAIL . ".\n");

                return 0;
            }

            if ($this->support->isEmpty()) {
                // the shop is seeded and the support desk (PostgreSQL) is new: seed only that
                mt_srand(20260925);

                return $this->seedSupport($scale);
            }

            fwrite($this->errors, "The demo tables already hold data. Run with --fresh to replace it.\n");

            return 1;
        }

        mt_srand(20260924);
        $utc = new DateTimeZone('UTC');

        $this->entities->persist(new User('admin@vector.local', 'Vector Admin', 'password', true));
        $this->entities->persist(new User('editor@vector.local', 'Demo Editor', 'password', false));
        $this->entities->persist(self::e2eAccount());

        $categories = [];
        $position = 0;

        $colourOf = [];

        foreach (self::CATEGORIES as $parentName => $children) {
            $parent = new Category($parentName, $this->slug($parentName), ++$position);
            $this->entities->persist($parent);

            foreach ($children as $childName) {
                $child = new Category($childName, $this->slug($childName), ++$position, $parent, "Everything about {$childName}.");
                $this->entities->persist($child);
                $categories[] = $child;
                $colourOf[$childName] = self::PALETTE[$parentName];
            }
        }

        $tags = [];

        foreach (self::TAGS as $name => $color) {
            $tag = new Tag($name, $color);
            $this->entities->persist($tag);
            $tags[] = $tag;
        }

        $this->entities->flush();

        // ids, not the entities: the manager lets go of what it holds after every batch, and what a
        // row needs it reads again by id
        $categoryIds = array_map(static fn (Category $category): int => (int) $category->id(), $categories);
        $tagIds = array_map(static fn (Tag $tag): int => (int) $tag->id(), $tags);
        $this->entities->clear();

        $productIds = [];
        $batch = [];
        $productCount = 150 * $scale;

        for ($i = 1; $i <= $productCount; $i++) {
            $category = $this->entities->repository(Category::class)->findOrFail($categoryIds[array_rand($categoryIds)]);
            $name = self::ADJECTIVES[array_rand(self::ADJECTIVES)] . ' ' . $category->name() . ' ' . $i;
            $product = new Product(
                sku: sprintf('SKU-%05d', $i),
                name: $name,
                slug: $this->slug($name),
                category: $category,
                priceCents: mt_rand(5, 900) * 100 + 99,
                currency: 'EUR',
                stock: mt_rand(0, 250),
                weightKg: mt_rand(50, 12000) / 1000,
            );
            $product->describe(
                self::descriptionDocument($name, $category->name()),
                // a key-value field: text values
                (object) ['color' => ['black', 'silver', 'white'][mt_rand(0, 2)], 'warrantyMonths' => ['12', '24', '36'][mt_rand(0, 2)]],
                mt_rand(0, 3) === 0 ? null : $this->image($i, $colourOf[$category->name()] ?? [96, 96, 96]),
            );

            // a multiple select: some of the channels, in the order the resource lists them
            $product->sellOn(self::someOf(ProductResource::CHANNELS, $i));
            // a JSON repeater's rows and a tag list, from the index alone: the random sequence stays as it was
            $product->specify(
                $i % 4 === 0 ? null : [
                    ['label' => 'Warranty', 'value' => (12 * (1 + $i % 3)) . ' months'],
                    ['label' => 'Made in', 'value' => ['Portugal', 'Germany', 'Vietnam'][$i % 3]],
                ],
                self::someOf(array_combine(ProductResource::KEYWORDS, ProductResource::KEYWORDS), $i * 3),
            );
            // a date range: every third product is on promotion, some of them past, some running, some to come
            if ($i % 3 === 0) {
                $start = (new DateTimeImmutable('today', $utc))->modify(($i % 60 - 30) . ' days');
                $product->promote(Date::fromString($start->format('Y-m-d')), Date::fromString($start->modify('+' . (7 + $i % 15) . ' days')->format('Y-m-d')));
            }

            $roll = mt_rand(1, 10);

            if ($roll <= 7) {
                $product->activate(new DateTimeImmutable('-' . mt_rand(1, 700) . ' days', $utc), mt_rand(1, 8) === 1);
            } elseif ($roll === 8) {
                $product->archive();
            }

            $tagCount = mt_rand(0, 3);
            $chosen = [];

            for ($t = 0; $t < $tagCount; $t++) {
                $tagId = $tagIds[array_rand($tagIds)];
                $chosen[$tagId] = $this->entities->repository(Tag::class)->findOrFail($tagId); // a join collection is a set: one tag at most once
            }

            $product->tag(array_values($chosen));
            $this->entities->persist($product);
            $batch[] = $product;

            if ($i % self::BATCH === 0 || $i === $productCount) {
                $productIds = [...$productIds, ...$this->write($batch)];
                $batch = [];
            }
        }

        $customerIds = [];
        $customerCount = 80 * $scale;

        for ($i = 1; $i <= $customerCount; $i++) {
            $first = self::FIRST_NAMES[array_rand(self::FIRST_NAMES)];
            $last = self::LAST_NAMES[array_rand(self::LAST_NAMES)];
            $customer = new Customer(strtolower("{$first}.{$last}.{$i}@example.com"), "{$first} {$last}");
            $customer->contact(
                mt_rand(0, 2) === 0 ? null : sprintf('+31 6 %08d', mt_rand(0, 99999999)),
                mt_rand(0, 3) === 0 ? null : 'https://' . strtolower($last) . '.example',
                Date::fromString((new DateTimeImmutable('-' . mt_rand(20, 70) . ' years', $utc))->format('Y-m-d')),
                mt_rand(0, 4) === 0 ? 'Prefers e-mail contact.' : null,
            );

            // every fourth customer buys for a company, every eighth with its billing address (from the index, as below)
            if ($i % 4 === 0) {
                [$billingCity, $billingCountry] = self::CITIES[$i % count(self::CITIES)];
                $customer->buysFor(new Company(
                    "{$last} Trading {$i}",
                    new VatNumber(sprintf('%s%09d', $billingCountry, $i * 7919)),
                    $i % 8 === 0 ? new Address(($i % 90 + 1) . ' Market Square', $billingCity, (string) (1000 + $i), $billingCountry) : null,
                ));
            }

            if (mt_rand(0, 3) !== 0) {
                [$city, $country] = self::CITIES[array_rand(self::CITIES)];
                $profile = new CustomerProfile($customer, mt_rand(1, 200) . ' Main Street', $city, (string) mt_rand(1000, 9999), $country, mt_rand(0, 1) === 1);
                // from the index, so the seeded random sequence stays as it was
                $profile->reachableBy($i % 3 === 0, $i % 5 === 0);
                $customer->profile($profile);
            }

            $this->entities->persist($customer);
            $batch[] = $customer;

            if ($i % self::BATCH === 0 || $i === $customerCount) {
                $customerIds = [...$customerIds, ...$this->write($batch)];
                $batch = [];
            }
        }

        $orderCount = 400 * $scale;

        for ($i = 1; $i <= $orderCount; $i++) {
            $placedAt = new DateTimeImmutable('-' . mt_rand(0, 365) . ' days -' . mt_rand(0, 86399) . ' seconds', $utc);
            $order = new Order(sprintf('ORD-%06d', $i), $this->entities->repository(Customer::class)->findOrFail($customerIds[array_rand($customerIds)]), 'EUR', $placedAt);
            $lineCount = mt_rand(1, 5);

            for ($l = 0; $l < $lineCount; $l++) {
                $order->add($this->entities->repository(Product::class)->findOrFail($productIds[array_rand($productIds)]), mt_rand(1, 4));
            }

            $roll = mt_rand(1, 10);

            if ($roll <= 5) {
                $order->pay();
                $order->ship($placedAt->modify('+' . mt_rand(1, 5) . ' days'));
            } elseif ($roll <= 8) {
                $order->pay();
            } elseif ($roll === 9) {
                $order->cancel('Customer changed their mind.');
            }

            $this->entities->persist($order);

            if ($i % self::BATCH === 0 || $i === $orderCount) {
                $this->write([]);
            }
        }

        foreach (self::TAX_RATES as [$code, $name, $basisPoints]) {
            $this->entities->persist(new TaxRate($code, $name, $basisPoints));
        }

        $this->write([]);

        fwrite($this->output, "Seeded 3 users, " . count($categoryIds) . " leaf categories, " . count($tagIds) . " tags, {$productCount} products, {$customerCount} customers, {$orderCount} orders and " . count(self::TAX_RATES) . " tax rates.\n");
        $this->seedSupport($scale);
        fwrite($this->output, "Log in with admin@vector.local / password.\n");

        return 0;
    }

    private function seedSupport(int $scale): int
    {
        $customers = array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'email' => (string) $row['email']],
            $this->entities->builder()->table('customers')->select('id', 'email')->orderBy('id', 'ASC')->get(),
        );
        $seeded = $this->support->seed($scale, $customers);
        fwrite($this->output, "Seeded the support desk on PostgreSQL: {$seeded['teams']} teams, {$seeded['agents']} agents, {$seeded['labels']} labels and {$seeded['tickets']} tickets.\n");

        return 0;
    }

    /** --scale's value, 1 without it, or null for one out of range. */
    private static function scale(CommandArguments $arguments): ?int
    {
        if (!$arguments->hasOption('scale')) {
            return 1;
        }

        $value = $arguments->option('scale') ?? '';

        return preg_match('/^\d{1,3}$/D', $value) === 1 && (int) $value >= 1 && (int) $value <= self::MAX_SCALE ? (int) $value : null;
    }

    /**
     * Writes what is persisted and lets go of every entity the manager
     * holds, so the seed's memory stays flat at any scale.
     *
     * @param list<Product|Customer> $written
     * @return list<int> the ids $written were given
     */
    private function write(array $written): array
    {
        $this->entities->flush();
        $ids = array_map(static fn (Product|Customer $entity): int => (int) $entity->id(), $written);
        $this->entities->clear();

        return $ids;
    }

    private function truncate(): void
    {
        $builder = fn () => $this->entities->builder();

        $builder()->table('tax_rates')->where('code', '!=', '')->delete();
        $builder()->table('order_lines')->where('id', '>', 0)->delete();
        $builder()->table('orders')->where('id', '>', 0)->delete();
        $builder()->table('product_tag')->where('product_id', '>', 0)->delete();
        $builder()->table('products')->where('id', '>', 0)->delete();
        $builder()->table('customer_profiles')->where('id', '>', 0)->delete();
        $builder()->table('customers')->where('id', '>', 0)->delete();
        $builder()->table('tags')->where('id', '>', 0)->delete();
        $builder()->table('categories')->where('parent_id', '!=', null)->delete();
        $builder()->table('categories')->where('id', '>', 0)->delete();
        $builder()->table('users')->where('id', '>', 0)->delete();

        // a fresh seed numbers its records from 1 again, so ids (the admin is user 1) do not drift
        foreach (['order_lines', 'orders', 'products', 'customer_profiles', 'customers', 'tags', 'categories', 'users'] as $table) {
            $this->db->execute("ALTER TABLE `{$table}` AUTO_INCREMENT = 1");
        }
    }

    /**
     * Stores a product image (a 96-pixel gradient in its category's
     * colour) under the key an upload of it would get, or none without
     * storage.
     *
     * @param array{int, int, int} $rgb
     */
    private function image(int $number, array $rgb): ?string
    {
        if (!$this->storage->available()) {
            return null;
        }

        $key = 'vector/products/imageKey/' . md5("demo-product-{$number}") . '.png';
        $this->storage->filesystem()->write($key, self::png(96, $rgb, $number));

        return $key;
    }

    /**
     * A truecolour PNG, top to bottom from the colour to a light tint of
     * it, the tint shifted per product so no two look alike.
     *
     * @param array{int, int, int} $rgb
     */
    private static function png(int $size, array $rgb, int $seed): string
    {
        $raw = '';
        $shift = ($seed % 7) * 0.05;

        for ($y = 0; $y < $size; $y++) {
            $mix = min(1.0, $y / $size * 0.8 + $shift);
            $pixel = pack('C3', ...array_map(static fn (int $c): int => (int) round($c + (255 - $c) * $mix), $rgb));
            $raw .= "\0" . str_repeat($pixel, $size);
        }

        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $size, $size, 8, 2, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress($raw))
            . $chunk('IEND', '');
    }

    private function slug(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    }

    /**
     * Some of the options' values (none, at times) in the order they are
     * declared: the bits of $n pick them, so the seeded random sequence
     * every other value is drawn from stays as it was.
     *
     * @param array<string, string> $options value => label
     * @return list<string>|null
     */
    public static function someOf(array $options, int $n): ?array
    {
        $some = [];

        foreach (array_keys($options) as $bit => $value) {
            if (($n >> $bit & 1) === 1) {
                $some[] = $value;
            }
        }

        return $some === [] ? null : $some;
    }

    /** A product description as the admin's rich-text editor stores it: its JSON document. */
    private static function descriptionDocument(string $name, string $category): string
    {
        $text = static fn (string $text, array $marks = []): array => ['type' => 'text', 'text' => $text, ...($marks === [] ? [] : ['marks' => $marks])];
        $item = static fn (string $line): array => ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [$text($line)]]]];

        return json_encode(['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [$text($name, [['type' => 'bold']]), $text(": a demo product in the {$category} category.")]],
            ['type' => 'bulletList', 'content' => [$item('Two-year warranty'), $item('Free returns within 30 days')]],
            ['type' => 'paragraph', 'content' => [
                $text('Read the '),
                $text('care guide', [['type' => 'link', 'attrs' => ['href' => 'https://example.com/care', 'target' => '_blank', 'rel' => 'noopener noreferrer nofollow', 'class' => null]]]),
                $text(' before first use.'),
            ]],
        ]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

}
