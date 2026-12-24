<?php

declare(strict_types=1);

namespace App\Tests\Vector;

/**
 * A published shell document of the test's own, in a directory of its
 * own that VECTOR_UI_DIR names, so a hosted-mode test runs whether or not
 * the real UI bundle was built. The document has what the shell works on:
 * an inline script and an inline style tag (which the shell gives the
 * nonce), an external script and a style tag with a nonce of its own
 * (which it leaves alone).
 *
 * @phpstan-require-extends VectorTestCase
 */
trait ServesATestShell
{
    private ?string $shellRoot = null;

    /** @return array<string, string> the configuration that serves the test's shell document */
    private function testShell(): array
    {
        $this->shellRoot = UiFixtures::tempDir('hosted-shell');
        file_put_contents($this->shellRoot . '/index.html', '<!doctype html><html><head>'
            . '<style>@layer base,components,utilities;</style>'
            . '<style nonce="own">.own{}</style>'
            . '<script type="importmap">{"imports":{}}</script>'
            . '<script type="module" src="/vector/ui/assets/entry.js"></script>'
            . '</head><body><div id="app"></div></body></html>');

        return ['VECTOR_UI_DIR' => $this->shellRoot];
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->shellRoot !== null) {
            UiFixtures::remove($this->shellRoot);
            $this->shellRoot = null;
        }
    }
}
