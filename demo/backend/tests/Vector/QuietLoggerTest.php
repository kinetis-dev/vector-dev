<?php

declare(strict_types=1);

namespace App\Tests\Vector;

use Psr\Log\LoggerInterface;

/**
 * The suite's application logs nothing: VectorTestCase binds a silent
 * logger, so the failure paths the tests take on purpose leave the
 * PHPUnit output alone.
 */
final class QuietLoggerTest extends VectorTestCase
{
    public function testTheApplicationLoggerWritesNothing(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'vector-log-');
        self::assertIsString($file);
        $previous = ini_set('error_log', $file);

        try {
            $logger = $this->app->get(LoggerInterface::class);
            self::assertInstanceOf(LoggerInterface::class, $logger);
            $logger->error('A failure the test took on purpose.');
            $written = file_get_contents($file);
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($file);
        }

        self::assertSame('', $written);
    }
}
