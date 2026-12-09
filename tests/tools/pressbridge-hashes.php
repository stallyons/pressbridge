<?php

declare(strict_types=1);

use Stallyons\PressBridge\Hashing\WordPressHasher;

/*
 * Writes tests/fixtures/build/pressbridge-hashes.json: hashes made by
 * WordPressHasher::make() for fixed plaintexts. The fixture builder
 * (hashes.php) checks each one with wp_check_password() on every WordPress
 * version and records whether it is accepted.
 *
 * Run: php tests/tools/pressbridge-hashes.php
 * The plaintexts match the ones in tests/fixtures/build/hashes.php.
 */

$root = dirname(__DIR__, 2);

require $root.'/vendor/autoload.php';

$plains = [
    'ascii' => 'pb-vector-ascii',
    'unicode' => "pb-vect\u{00F6}r-\u{00FC}n\u{00EF}c\u{00F8}d\u{00E9}-\u{1F600}",
    'empty' => '',
    'long-100' => substr(str_repeat('pb-long-100-', 10), 0, 100),
];

$rows = [];

foreach ([WordPressHasher::FORMAT_PHPASS, WordPressHasher::FORMAT_WP_BCRYPT] as $format) {
    $hasher = new WordPressHasher($format);

    foreach ($plains as $name => $plain) {
        $rows[] = [
            'format' => $format,
            'hash' => $hasher->make($plain),
            'label' => $format.'-'.$name,
            'plain' => $plain,
        ];
    }
}

$json = json_encode(['rows' => $rows], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
$path = $root.'/tests/fixtures/build/pressbridge-hashes.json';

if (file_put_contents($path, $json) === false) {
    fwrite(STDERR, "Could not write {$path}\n");
    exit(1);
}

echo 'Wrote '.count($rows)." rows to {$path}\n";
