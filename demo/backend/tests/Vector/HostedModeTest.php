<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Kinetis\Config\Config;
use Kinetis\Vector\Ui\VectorUi;

/**
 * Hosted mode: the application's session cookie authenticates the admin
 * API and the shell page. The shell serves a document of the test's own;
 * one test checks the real bundle `vector:install-ui` publishes.
 */
final class HostedModeTest extends VectorTestCase
{
    use ServesATestShell;
    use SignsInThroughTheForm;

    protected function configOverrides(): array
    {
        return [...parent::configOverrides(), ...$this->testShell()];
    }

    public function testTheShellRedirectsAnAnonymousVisitorToTheApplicationLogin(): void
    {
        $this->client->get('/vector/ui')->assertStatus(302)->assertHeader('Location', '/login');
        $this->client->get('/vector/ui/r/products/5/edit')->assertStatus(302)->assertHeader('Location', '/login');
    }

    public function testASessionSignedInThroughTheFormReachesTheShellAndTheApi(): void
    {
        [$cookie, $csrf] = $this->signIn();

        // a session-authenticated write without the CSRF token is refused, bundle or no bundle
        $this->client->post('/vector/r/tags', body: ['name' => 'hosted-test', 'color' => '#123456'], headers: ['Cookie' => $cookie])
            ->assertStatus(403);

        $shell = $this->client->get('/vector/ui', headers: ['Cookie' => $cookie])->assertOk()->assertHeader('Cache-Control', 'no-store');
        $html = $shell->body();
        self::assertStringContainsString('window.__VECTOR__ = {', $html);
        self::assertStringContainsString('"authMode":"cookie"', $html);
        self::assertStringContainsString('"loginUrl":"/login"', $html);
        self::assertStringContainsString('"locale":"en"', $html, 'no preference and no choice by the administrator: English');
        self::assertStringContainsString('"csrfToken":"', $html);
        self::assertStringContainsString('"name":"Vector Admin"', $html);
        self::assertStringContainsString('"branding":{"title":"Vector"', $html, 'branding rides along for the first paint');

        // a strict CSP: the nonce is on every inline script, and on nothing else
        $nonce = preg_match('/"cspNonce":"([^"]+)"/', $html, $n) === 1 ? $n[1] : self::fail('the shell publishes its nonce');
        $csp = $shell->getHeaderLine('Content-Security-Policy');
        self::assertStringContainsString("script-src 'self' 'nonce-{$nonce}'", $csp);
        self::assertStringNotContainsString('{nonce}', $csp);
        self::assertSame(0, preg_match('/<script(?![^>]*\bnonce=)(?![^>]*\bsrc=)[^>]*>/', $html), 'every inline script carries the nonce');
        self::assertSame(0, preg_match('/<script[^>]*\bsrc=[^>]*\bnonce=/', $html), 'an external script needs none');

        $this->client->get('/vector/ui/r/products/5/edit', headers: ['Cookie' => $cookie])->assertOk();
        $this->client->get('/vector/schema', headers: ['Cookie' => $cookie])->assertOk()->assertJsonPath('resources.products.slug', 'products');
        $admin = $this->shop()->table('users')->select('id')->where('email', '=', 'admin@vector.local')->first();
        self::assertIsArray($admin);
        $this->client->get('/vector/me', headers: ['Cookie' => $cookie])->assertOk()->assertJsonPath('id', (int) $admin['id']);

        // a write with the token the shell handed out goes through; the tag's name is this run's own
        $tag = 'hosted-test-' . bin2hex(random_bytes(4));

        try {
            $created = $this->client->post('/vector/r/tags', body: ['name' => $tag, 'color' => '#123456'], headers: ['Cookie' => $cookie, 'X-CSRF-Token' => $csrf])
                ->assertCreated()
                ->json();
            self::assertIsArray($created);
            $this->client->delete('/vector/r/tags/' . $created['data']['id'], headers: ['Cookie' => $cookie, 'X-CSRF-Token' => $csrf])->assertStatus(204);
        } finally {
            $this->shop()->table('tags')->where('name', '=', $tag)->delete();
        }

        $this->client->postForm('/logout', ['_token' => $csrf], headers: ['Cookie' => $cookie])->assertStatus(303)->assertHeader('Location', '/login');
    }

    public function testTheApplicationsPolicyCoversTheSignInPageWithTheRequestsNonce(): void
    {
        $form = $this->client->get('/login')->assertOk();
        $csp = $form->getHeaderLine('Content-Security-Policy');
        $nonce = preg_match("/style-src 'self' 'nonce-([^']+)'/", $csp, $n) === 1 ? $n[1] : self::fail('SECURITY_CSP, with its {nonce} replaced');
        self::assertStringContainsString('<style nonce="' . $nonce . '">', $form->body());

        $again = $this->client->get('/login')->assertOk()->getHeaderLine('Content-Security-Policy');
        self::assertStringNotContainsString($nonce, $again, 'a fresh nonce per request');
    }

    /**
     * The one check of the real built bundle: every asset its index.html
     * loads from the hosted base URL is in the directory the shell is
     * served from. It runs once `vector:install-ui` has published it.
     */
    public function testTheBuiltBundlesAssetsAreInTheServedDirectory(): void
    {
        $dir = VectorUi::directory(new Config([]), $this->projectRoot());
        $index = "{$dir}/index.html";

        if (!is_file($index)) {
            self::markTestSkipped("THE REAL HOSTED UI BUNDLE WAS NOT BUILT: there is no {$index}, so nothing checked that the built assets are served. Run `vendor/bin/kinetis vector:install-ui` to run this test.");
        }

        preg_match_all('~\b(?:src|href)="/vector/ui/([^"]+)"~', (string) file_get_contents($index), $assets);
        self::assertNotEmpty($assets[1], 'the bundle is built for the hosted base URL');

        foreach ($assets[1] as $asset) {
            self::assertFileExists("{$dir}/{$asset}");
        }
    }

    public function testAnEditorSessionIsSignedInButNotAdmitted(): void
    {
        [$cookie] = $this->signIn('editor@vector.local');

        $this->client->get('/vector/schema', headers: ['Cookie' => $cookie])->assertStatus(403);
    }
}
