<?php

declare(strict_types=1);

namespace App\Tests\Vector;

/**
 * The demo's global CrossOriginProtectionMiddleware, in both modes. A
 * state-changing request a browser sends from another origin is refused
 * before any route runs: a hosted session's, whatever CSRF token it
 * carries, and a sign-in form's. The hosted admin's own same-origin
 * requests pass, so do the standalone UI's from VECTOR_UI_ORIGIN, the one
 * trusted origin, and so does any client that sends neither header.
 */
final class CrossOriginProtectionTest extends VectorTestCase
{
    use ServesATestShell {
        tearDown as private removeTestShell;
    }
    use SignsInThroughTheForm;

    /** The API's own origin, as the browser addresses it. */
    private const string API = 'http://localhost:8080';

    private const string ELSEWHERE = 'https://elsewhere.example';

    /** @var list<string> */
    private array $names = [];

    /** @return array<string, string> */
    protected function configOverrides(): array
    {
        // the shell page hands the signed-in session its CSRF token
        return [...parent::configOverrides(), ...$this->testShell()];
    }

    protected function tearDown(): void
    {
        if ($this->names !== []) {
            $this->shop()->table('tags')->whereIn('name', $this->names)->delete();
        }

        $this->removeTestShell();
    }

    public function testACrossSiteSessionPostIsRefusedWhateverItsCsrfToken(): void
    {
        [$cookie, $csrf] = $this->signIn();
        $session = ['Cookie' => $cookie, 'X-CSRF-Token' => $csrf];

        // the same session and token create a tag from the admin's own page
        $this->createTag([...$session, 'Sec-Fetch-Site' => 'same-origin'])->assertCreated();
        $created = $this->names;
        $this->names = [];

        $this->createTag([...$session, 'Sec-Fetch-Site' => 'cross-site', 'Origin' => self::ELSEWHERE])
            ->assertStatus(403)->assertJsonPath('error', 'Cross-origin request rejected.');
        // a browser that sends Origin alone
        $this->createTag([...$session, 'Origin' => self::ELSEWHERE])
            ->assertStatus(403)->assertJsonPath('error', 'Cross-origin request rejected.');
        // a sibling site is not trusted for being on the same site
        $this->createTag([...$session, 'Sec-Fetch-Site' => 'same-site', 'Origin' => 'http://localhost:4000'])
            ->assertStatus(403);

        self::assertSame(0, $this->shop()->table('tags')->whereIn('name', $this->names)->count());
        $this->names = [...$created, ...$this->names];
    }

    public function testACrossSiteSignInIsRefused(): void
    {
        $this->client->postForm(self::API . '/login', ['email' => 'admin@vector.local', 'password' => 'password'], headers: ['Sec-Fetch-Site' => 'cross-site', 'Origin' => self::ELSEWHERE])
            ->assertStatus(403);
    }

    public function testTheHostedAdminsSameOriginRequestsPass(): void
    {
        [$cookie, $csrf] = $this->signIn();
        $session = ['Cookie' => $cookie, 'X-CSRF-Token' => $csrf];

        $this->createTag([...$session, 'Sec-Fetch-Site' => 'same-origin', 'Origin' => self::API])->assertCreated();
        $this->createTag([...$session, 'Origin' => self::API])->assertCreated();
    }

    public function testTheStandaloneUisOriginPassesFromAnotherSite(): void
    {
        $origin = $this->application->config->required('VECTOR_UI_ORIGIN');

        foreach (['same-site', 'cross-site'] as $site) {
            $this->createTag([...$this->adminHeaders(), 'Sec-Fetch-Site' => $site, 'Origin' => $origin])->assertCreated();
        }

        $this->createTag([...$this->adminHeaders(), 'Origin' => $origin])->assertCreated();
    }

    public function testARequestWithNeitherHeaderPasses(): void
    {
        $this->createTag($this->adminHeaders())->assertCreated();
    }

    public function testAGetPassesFromAnywhere(): void
    {
        $this->client->get(self::API . '/vector/r/tags', headers: [...$this->adminHeaders(), 'Sec-Fetch-Site' => 'cross-site', 'Origin' => self::ELSEWHERE])->assertOk();
    }

    /** @param array<string, string> $headers */
    private function createTag(array $headers): \Kinetis\Testing\TestResponse
    {
        $name = 'origin-' . bin2hex(random_bytes(5));
        $this->names[] = $name;

        return $this->client->post(self::API . '/vector/r/tags', body: ['name' => $name, 'color' => '#336699'], headers: $headers);
    }
}
