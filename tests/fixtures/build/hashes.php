<?php

/*
 * Records password hash vectors from the running WordPress version:
 * what wp_hash_password() writes, and what wp_check_password() (and the
 * application password checker) accepts, across every known hash format.
 * Run by build.php after seeding, before normalising:
 *   wp eval-file hashes.php <output.json> [<wp-source.json>]
 *
 * <wp-source.json> is {"plain": ..., "hash": ...}: a $wp$ hash recorded by
 * WordPress 6.8, checked here on versions that do not write that format.
 *
 * PHP 7.0 syntax: it runs on every builder image. Nothing here writes to the
 * database: no check function is given a user id, so none rehashes.
 * Hashes of foreign formats (MD5, bcrypt, argon2id) are inputs made with
 * PHP's own functions; only the observed "accepts" values are evidence.
 */

global $wp_version;

if (! isset($args[0])) {
    WP_CLI::error('Usage: wp eval-file hashes.php <output.json> [<wp-source.json>]');
}

require_once ABSPATH.WPINC.'/class-phpass.php';

$pb_php = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
$pb_phpass = new PasswordHash(8, true);
$pb_wrong = function ($plain) {
    return 'x'.$plain;
};
$pb_check = function ($plain, $hash) {
    return (bool) wp_check_password($plain, $hash);
};

$pb_long100 = substr(str_repeat('pb-long-100-', 10), 0, 100);
$pb_plains = [
    'ascii' => 'pb-vector-ascii',
    'spaces' => '  pb vector spaces  ',
    'quotes-backslash' => 'pb-\'"\\-vector',
    'unicode' => "pb-vect\u{00F6}r-\u{00FC}n\u{00EF}c\u{00F8}d\u{00E9}-\u{1F600}",
    'long-72' => substr(str_repeat('pb-long-72-', 10), 0, 72),
    'long-100' => $pb_long100,
    'empty' => '',
    'over-4096' => substr(str_repeat('pb-over-4096-', 400), 0, 4097),
];

if (strlen($pb_plains['long-72']) !== 72 || strlen($pb_long100) !== 100 || strlen($pb_plains['over-4096']) !== 4097) {
    WP_CLI::error('A fixed plaintext has the wrong length.');
}

$pb_generated = [];
$pb_checks = [];
$pb_skipped = [];

$pb_pair = function ($label, $plain, $hash) use (&$pb_checks, $pb_check, $pb_wrong) {
    $pb_checks[] = ['label' => $label.'-correct', 'plain' => $plain, 'hash' => $hash, 'accepts' => $pb_check($plain, $hash)];
    $pb_checks[] = ['label' => $label.'-wrong', 'plain' => $pb_wrong($plain), 'hash' => $hash, 'accepts' => $pb_check($pb_wrong($plain), $hash)];
};

// 1. What this version writes, and its verdict on each of its own hashes.
foreach ($pb_plains as $pb_label => $pb_plain) {
    $pb_hash = wp_hash_password($pb_plain);
    $pb_generated[] = ['label' => $pb_label, 'plain' => $pb_plain, 'hash' => $pb_hash];
    $pb_pair($pb_label, $pb_plain, $pb_hash);

    if ($pb_label === 'spaces') {
        // The same text without its leading and trailing spaces.
        $pb_trimmed = trim($pb_plain);
        $pb_checks[] = ['label' => 'spaces-trimmed', 'plain' => $pb_trimmed, 'hash' => $pb_hash, 'accepts' => $pb_check($pb_trimmed, $pb_hash)];
    }

    if ($pb_label === 'long-100') {
        // Same first 72 bytes, different last byte: bcrypt truncation evidence.
        $pb_tail = substr($pb_plain, 0, 99).(substr($pb_plain, 99) === 'z' ? 'y' : 'z');
        $pb_checks[] = ['label' => 'long-100-tail', 'plain' => $pb_tail, 'hash' => $pb_hash, 'accepts' => $pb_check($pb_tail, $pb_hash)];
    }
}

// 2. Foreign formats, all for the ascii plaintext.
$pb_ascii = $pb_plains['ascii'];
$pb_own_ascii = $pb_generated[0]['hash'];

$pb_pair('md5', $pb_ascii, md5($pb_ascii));
$pb_pair('bcrypt', $pb_ascii, password_hash($pb_ascii, PASSWORD_BCRYPT));

$pb_argon = defined('PASSWORD_ARGON2ID') ? password_hash($pb_ascii, PASSWORD_ARGON2ID) : false;
if (is_string($pb_argon) && $pb_argon !== '') {
    $pb_pair('argon2id', $pb_ascii, $pb_argon);
} else {
    $pb_reason = defined('PASSWORD_ARGON2ID') ? "PHP {$pb_php} could not create an argon2id hash" : "PHP {$pb_php} has no PASSWORD_ARGON2ID";
    $pb_skipped[] = ['label' => 'argon2id-correct', 'reason' => $pb_reason];
    $pb_skipped[] = ['label' => 'argon2id-wrong', 'reason' => $pb_reason];
}

// phpass: this version's own hash when it writes phpass, else WordPress's
// bundled PasswordHash class.
$pb_pair('phpass', $pb_ascii, strpos($pb_own_ascii, '$P$') === 0 ? $pb_own_ascii : $pb_phpass->HashPassword($pb_ascii));

// $wp$: this version's own hash when it writes $wp$, else the 6.8 vector.
if (strpos($pb_own_ascii, '$wp$') === 0) {
    $pb_pair('wp-bcrypt', $pb_ascii, $pb_own_ascii);
} else {
    if (! isset($args[1]) || ! is_readable($args[1])) {
        WP_CLI::error('This version does not write $wp$ hashes: pass the 6.8 source file as the second argument.');
    }
    $pb_source = json_decode((string) file_get_contents($args[1]), true);
    if (! is_array($pb_source) || ! isset($pb_source['plain'], $pb_source['hash']) || $pb_source['plain'] !== $pb_ascii || strpos($pb_source['hash'], '$wp$') !== 0) {
        WP_CLI::error('The $wp$ source file must hold the 6.8 "ascii" vector.');
    }
    $pb_pair('wp-bcrypt', $pb_ascii, $pb_source['hash']);
}

// 3. Application passwords (5.6+): the seeded one, checked the way this
//    version checks application passwords.
$pb_app_rows = [];
if (class_exists('WP_Application_Passwords')) {
    $pb_app_plain = 'PBfixtureAppPassword0001';
    $pb_app_check = function ($plain, $hash) use ($pb_check) {
        return method_exists('WP_Application_Passwords', 'check_password')
            ? (bool) WP_Application_Passwords::check_password($plain, $hash)
            : $pb_check($plain, $hash);
    };

    $pb_user = get_user_by('login', 'editor1');
    $pb_app_hash = null;
    foreach ((array) WP_Application_Passwords::get_user_application_passwords($pb_user->ID) as $pb_item) {
        if (isset($pb_item['name']) && $pb_item['name'] === 'PressBridge fixture') {
            $pb_app_hash = $pb_item['password'];
        }
    }
    if ($pb_app_hash === null) {
        WP_CLI::error('The seeded application password is missing.');
    }

    $pb_app_rows[] = ['label' => 'app-password', 'plain' => $pb_app_plain, 'hash' => $pb_app_hash, 'accepts' => $pb_app_check($pb_app_plain, $pb_app_hash)];
    $pb_app_rows[] = ['label' => 'app-password-wrong', 'plain' => $pb_wrong($pb_app_plain), 'hash' => $pb_app_hash, 'accepts' => $pb_app_check($pb_wrong($pb_app_plain), $pb_app_hash)];

    if (method_exists('WP_Application_Passwords', 'check_password')) {
        // A pre-6.8 style (phpass) application password, checked by the new checker.
        $pb_legacy = $pb_phpass->HashPassword($pb_app_plain);
        $pb_app_rows[] = ['label' => 'legacy-phpass', 'plain' => $pb_app_plain, 'hash' => $pb_legacy, 'accepts' => $pb_app_check($pb_app_plain, $pb_legacy)];
    }
}

$pb_vectors = [
    'wordpress' => $wp_version,
    'php' => $pb_php,
    'generated' => $pb_generated,
    'checks' => $pb_checks,
    'application_passwords' => $pb_app_rows,
    'skipped' => $pb_skipped,
];

$pb_json = json_encode($pb_vectors);
if ($pb_json === false || file_put_contents($args[0], $pb_json) === false) {
    WP_CLI::error('Could not write '.$args[0]);
}

WP_CLI::success('Hash vectors written.');
