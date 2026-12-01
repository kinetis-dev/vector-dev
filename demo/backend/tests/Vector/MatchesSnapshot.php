<?php

declare(strict_types=1);

namespace App\Tests\Vector;

/**
 * A golden master: a whole document compared byte for byte with the
 * file it was recorded to, so any change to it shows up and is recorded
 * on purpose. With VECTOR_UPDATE_SNAPSHOTS=1 in the environment the test
 * records the document instead and marks itself incomplete; without it a
 * missing file fails the test rather than recording whatever the code
 * does now.
 */
trait MatchesSnapshot
{
    private static function assertMatchesSnapshot(string $file, string $document): void
    {
        if (getenv('VECTOR_UPDATE_SNAPSHOTS') === '1') {
            file_put_contents($file, $document);
            self::markTestIncomplete("Recorded {$file}; run again without VECTOR_UPDATE_SNAPSHOTS to compare.");
        }

        self::assertFileExists($file, 'No snapshot is recorded: run this test once with VECTOR_UPDATE_SNAPSHOTS=1.');
        self::assertSame(file_get_contents($file), $document, 'The document differs from its snapshot; if the change is meant, record it with VECTOR_UPDATE_SNAPSHOTS=1.');
    }
}
