<?php

/*
 * Records how WordPress classifies, stores and reads back meta values:
 * is_serialized() (strict and not strict), maybe_serialize() and
 * maybe_unserialize(), for a fixed list of inputs. Only the observed
 * results are written; nothing of WordPress is copied.
 *
 * Runs with plain PHP against a downloaded WordPress core (no database):
 *   php serialization.php <wordpress-root> <output.json>
 *
 * PHP 7.0 syntax: it runs on every builder image.
 */

if ($argc < 3) {
    fwrite(STDERR, "Usage: php serialization.php <wordpress-root> <output.json>\n");
    exit(1);
}

define('ABSPATH', rtrim($argv[1], '/').'/');
define('WPINC', 'wp-includes');

require ABSPATH.WPINC.'/version.php';
require ABSPATH.WPINC.'/load.php';
require ABSPATH.WPINC.'/plugin.php';
require ABSPATH.WPINC.'/functions.php';

$pb_strings = [
    // Real serialized values.
    'N;', 'b:0;', 'b:1;', 'i:5;', 'i:-5;', 'd:0.5;', 'd:1.0E+25;', 's:3:"abc";', 's:0:"";',
    'a:0:{}', 'a:1:{i:0;i:1;}', 'O:8:"stdClass":0:{}', 'E:6:"Suit:H";',
    'a:1:{i:0;E:6:"Suit:H";}', 'C:8:"stdClass":0:{}',
    // Padding.
    ' a:1:{i:0;i:1;}', "a:1:{i:0;i:1;}\n", '  i:5;  ', "\ts:3:\"abc\";",
    // Lookalikes and broken values.
    's:not really', 'a:foo', 'abc', '', 'i:5', 's:3:"abc"', 'a:1:{broken',
    'a:2:x;', 'O:1:y;', 's:1:"x"}', 'E:6:"Suit:H"}', 'i:5; tail', 'b:2;', 'd:abc;',
    's:3:"abcd";', 's:1:"x";;', 'a:1:{', 'N; ', 'n;', 'x:1;', 'a:', 'i:;', 'b:;',
    's:5:"héé";', 's:3:"héé";', 's:5:"h"é";',
    // Length and position boundaries of the end check.
    'a:;', 'x:;}', 'ab;', 'a:b;', 'a:}x', 'b:1;x', 'x:y;z', 'i:1;;', 'a:1}',
    'i:;x;', 'xi:5;', 'N;x', 'a:b}', 's:"x', 's:1:"x";x', 'O:}', 'O:1}',
    // String-type and end-position probes.
    's:x:"y";', 's:"y";', 's::"y";', 's:x"y;', 's:;"}', 's:1:"x"', 's:1:x";',
    's:1:"x"z;', 'a:1;', 'a:x:{}', 'O:x:"y":0:{}', 'E:x:"y";', 'b:1;}', 'i:5;}',
    'd:;', 'd:1.5', 'x;:abc}', 'ab}', 'a:}', 'a;}', 'b:0;;', 'i:5;;x', 'a:1:{}x',
    'O:8:"stdClass":0:{}}', 's:1:"x";}', 'a:1:{i:0;i:1;};',
    // Rules the earlier rows did not settle.
    's:1:x;', 's:1:x";', 's:1:"x;', 's:12:"x" y;', 's:1:"x"; y', 's:1:"}', 'i:1.2.3;', 'i:1e5;',
    'i:+5;', 'i:5.;', 'd:1e5;', 'd:-.5;', 'd:E;', 'd:+;', 'd:1.5;x', 'b:12;', 'b:-1;', 'i:5 ;',
    'a:01:{}', 'a:1:{x', 'O:1:"x"x', 'N;;', 'N:;', 'E:1:"x"; ', 'i:5;  ;',
];

$pb_rows = [];

foreach ($pb_strings as $pb_value) {
    $pb_unserialized = maybe_unserialize($pb_value);
    $pb_rows[] = [
        'value' => $pb_value,
        'is_serialized_strict' => is_serialized($pb_value),
        'is_serialized_loose' => is_serialized($pb_value, false),
        'maybe_serialize' => maybe_serialize($pb_value),
        'maybe_unserialize_is_string' => is_string($pb_unserialized),
        'maybe_unserialize' => is_object($pb_unserialized) ? null : $pb_unserialized,
    ];
}

$pb_scalars = [
    ['label' => 'true', 'value' => true],
    ['label' => 'false', 'value' => false],
    ['label' => 'null', 'value' => null],
    ['label' => 'int', 'value' => 5],
    ['label' => 'float', 'value' => 1.5],
    ['label' => 'array', 'value' => ['size' => 'large', 'flags' => [1, 2, 3]]],
    ['label' => 'object', 'value' => (object) ['a' => 1]],
];

$pb_storage = [];

foreach ($pb_scalars as $pb_scalar) {
    $pb_stored = maybe_serialize($pb_scalar['value']);
    $pb_storage[] = [
        'label' => $pb_scalar['label'],
        'maybe_serialize' => $pb_stored,
        'maybe_serialize_type' => gettype($pb_stored),
    ];
}

$pb_json = json_encode([
    'wordpress' => $wp_version,
    'php' => PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION,
    'strings' => $pb_rows,
    'storage' => $pb_storage,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

if ($pb_json === false || file_put_contents($argv[2], $pb_json."\n") === false) {
    fwrite(STDERR, "Could not write {$argv[2]}\n");
    exit(1);
}
