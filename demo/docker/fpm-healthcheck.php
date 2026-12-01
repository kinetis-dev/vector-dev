<?php

declare(strict_types=1);

/*
 * The app service's healthcheck: PHP-FPM speaks only FastCGI and the image
 * has no FastCGI client, so this is one. It sends the request nginx would
 * for an anonymous GET /auth/me to 127.0.0.1:9000 and exits 0 only when
 * the application answers 401: a worker ran the request through the
 * Kernel. It needs neither the hosted bundle nor a seeded database, and
 * starts no session.
 */

$socket = @stream_socket_client('tcp://127.0.0.1:9000', $errno, $error, 3);

if ($socket === false) {
    exit(1);
}

stream_set_timeout($socket, 4);

// a FastCGI record: version 1, the type, request id 1, the content, no padding
$record = static fn (int $type, string $content): string => pack('CCnnCx', 1, $type, 1, strlen($content), 0) . $content;
$pair = static fn (string $name, string $value): string => chr(strlen($name)) . chr(strlen($value)) . $name . $value;

$params = '';

foreach ([
    'SCRIPT_FILENAME' => '/workspace/demo/backend/public/index.php',
    'SCRIPT_NAME' => '/index.php',
    'REQUEST_METHOD' => 'GET',
    'REQUEST_URI' => '/auth/me',
    'QUERY_STRING' => '',
    'SERVER_PROTOCOL' => 'HTTP/1.1',
    'SERVER_NAME' => 'localhost',
    'SERVER_PORT' => '8080',
    'REMOTE_ADDR' => '127.0.0.1',
] as $name => $value) {
    $params .= $pair($name, $value);
}

// BEGIN_REQUEST as a responder, closing the connection after; PARAMS and STDIN, each ended by an empty record
fwrite($socket, $record(1, pack('nCx5', 1, 0)) . $record(4, $params) . $record(4, '') . $record(5, ''));

$response = '';

while (!feof($socket) && ($chunk = fread($socket, 8192)) !== false && $chunk !== '') {
    $response .= $chunk;
}

// STDOUT records carry the response; its headers name the status
exit(preg_match('/Status: 401\b/', $response) === 1 ? 0 : 1);
