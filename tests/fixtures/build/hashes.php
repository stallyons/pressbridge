<?php

/*
 * Records password hash vectors from the running WordPress version:
 * what wp_hash_password() writes, and what wp_check_password() (and the
 * application password checker) accepts, across every known hash format.
 * Run by build.php after seeding, before normalising:
 *   wp eval-file hashes.php <output.json> [<wp-source.json>|''] [<pressbridge-hashes.json>]
 *
 * <wp-source.json> is {"plain": ..., "hash": ...}: a $wp$ hash recorded by
 * WordPress 6.8, checked here on versions that do not write that format.
 * Pass '' for it on versions that write $wp$ themselves (build.php always
 * passes the second argument, so the third keeps its position).
 *
 * <pressbridge-hashes.json> is {"rows": [{label, format, plain, hash}]}: hashes
 * made by PressBridge itself. Each is checked with wp_check_password() and the
 * verdict is written to the "pressbridge" list. Without it that list is empty.
 *
 * PHP 7.0 syntax: it runs on every builder image. Nothing here writes to the
 * database: no check function is given a user id, so none rehashes.
 * Hashes of foreign formats (MD5, bcrypt, argon2id) are inputs made with
 * PHP's own functions; only the observed "accepts" values are evidence.
 */

global $wp_version;

if (! isset($args[0])) {
    WP_CLI::error("Usage: wp eval-file hashes.php <output.json> ['' | <wp-source.json>] [<pressbridge-hashes.json>]");
}

// '' means "no source file"; anything else must be a readable file.
$pb_source_path = isset($args[1]) && $args[1] !== '' ? $args[1] : null;
$pb_pressbridge_path = isset($args[2]) && $args[2] !== '' ? $args[2] : null;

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

// Plain bcrypt of the 100-byte plaintext: exact text, and the same first 72
// bytes with a different last byte.
$pb_bcrypt_long = password_hash($pb_long100, PASSWORD_BCRYPT);
$pb_long_tail = substr($pb_long100, 0, 99).(substr($pb_long100, 99) === 'z' ? 'y' : 'z');
$pb_checks[] = ['label' => 'bcrypt-long-100', 'plain' => $pb_long100, 'hash' => $pb_bcrypt_long, 'accepts' => $pb_check($pb_long100, $pb_bcrypt_long)];
$pb_checks[] = ['label' => 'bcrypt-long-100-tail', 'plain' => $pb_long_tail, 'hash' => $pb_bcrypt_long, 'accepts' => $pb_check($pb_long_tail, $pb_bcrypt_long)];

// The 4097-byte plaintext against real hashes of itself, where WordPress
// produces them: the bundled PasswordHash class, and (when this version writes
// $wp$ hashes) wp_hash_password().
$pb_over = $pb_plains['over-4096'];
$pb_over_phpass = $pb_phpass->HashPassword($pb_over);
if (is_string($pb_over_phpass) && strpos($pb_over_phpass, '$P$') === 0) {
    $pb_checks[] = ['label' => 'over-4096-real', 'plain' => $pb_over, 'hash' => $pb_over_phpass, 'accepts' => $pb_check($pb_over, $pb_over_phpass)];
} else {
    $pb_skipped[] = ['label' => 'over-4096-real', 'reason' => 'PasswordHash refused to hash a 4097-byte password (returned "'.$pb_over_phpass.'")'];
}

// phpass: this version's own hash when it writes phpass, else WordPress's
// bundled PasswordHash class.
$pb_pair('phpass', $pb_ascii, strpos($pb_own_ascii, '$P$') === 0 ? $pb_own_ascii : $pb_phpass->HashPassword($pb_ascii));

// $wp$: this version's own hash when it writes $wp$, else the 6.8 vector.
if (strpos($pb_own_ascii, '$wp$') === 0) {
    $pb_pair('wp-bcrypt', $pb_ascii, $pb_own_ascii);

    $pb_over_wp = wp_hash_password($pb_over);
    if (is_string($pb_over_wp) && strpos($pb_over_wp, '$wp$') === 0) {
        $pb_checks[] = ['label' => 'over-4096-real-wp', 'plain' => $pb_over, 'hash' => $pb_over_wp, 'accepts' => $pb_check($pb_over, $pb_over_wp)];
    } else {
        $pb_skipped[] = ['label' => 'over-4096-real-wp', 'reason' => 'wp_hash_password refused to hash a 4097-byte password (returned "'.$pb_over_wp.'")'];
    }

    // A $wp$ hash at a bcrypt cost other than this PHP's default, made by
    // wp_hash_password() itself under its bcrypt options filter.
    $pb_cost = (int) substr($pb_own_ascii, 7, 2) === 12 ? 10 : 12;
    $pb_cost_filter = function ($options) use ($pb_cost) {
        $options = (array) $options;
        $options['cost'] = $pb_cost;

        return $options;
    };
    add_filter('wp_hash_password_options', $pb_cost_filter);
    $pb_cost_hash = wp_hash_password($pb_ascii);
    remove_filter('wp_hash_password_options', $pb_cost_filter);
    if (strpos($pb_cost_hash, sprintf('$wp$2y$%02d$', $pb_cost)) === 0) {
        $pb_checks[] = ['label' => 'wp-bcrypt-cost-other', 'plain' => $pb_ascii, 'hash' => $pb_cost_hash, 'accepts' => $pb_check($pb_ascii, $pb_cost_hash)];
    } else {
        $pb_skipped[] = ['label' => 'wp-bcrypt-cost-other', 'reason' => 'The wp_hash_password_options filter did not change the bcrypt cost'];
    }
} else {
    if ($pb_source_path === null || ! is_readable($pb_source_path)) {
        WP_CLI::error('This version does not write $wp$ hashes: pass the 6.8 source file as the second argument.');
    }
    $pb_source = json_decode((string) file_get_contents($pb_source_path), true);
    if (! is_array($pb_source) || ! isset($pb_source['plain'], $pb_source['hash']) || $pb_source['plain'] !== $pb_ascii || strpos($pb_source['hash'], '$wp$') !== 0) {
        WP_CLI::error('The $wp$ source file must hold the 6.8 "ascii" vector.');
    }
    $pb_pair('wp-bcrypt', $pb_ascii, $pb_source['hash']);
}

// 3. Hashes made by PressBridge itself: does this version accept them?
$pb_pressbridge = [];
if ($pb_pressbridge_path === null) {
    $pb_skipped[] = ['label' => 'pressbridge', 'reason' => 'No PressBridge hashes file was given'];
} else {
    if (! is_readable($pb_pressbridge_path)) {
        WP_CLI::error('Cannot read the PressBridge hashes file '.$pb_pressbridge_path);
    }
    $pb_own = json_decode((string) file_get_contents($pb_pressbridge_path), true);
    if (! is_array($pb_own) || ! isset($pb_own['rows']) || ! is_array($pb_own['rows']) || $pb_own['rows'] === []) {
        WP_CLI::error('The PressBridge hashes file must hold a non-empty "rows" list.');
    }
    foreach ($pb_own['rows'] as $pb_row) {
        if (! is_array($pb_row)) {
            WP_CLI::error('A PressBridge hashes row is not an object.');
        }
        foreach (['label', 'format', 'plain', 'hash'] as $pb_key) {
            if (! isset($pb_row[$pb_key]) || ! is_string($pb_row[$pb_key])) {
                WP_CLI::error('A PressBridge hashes row has no string "'.$pb_key.'".');
            }
        }
        if ($pb_row['format'] !== 'phpass' && $pb_row['format'] !== 'wp-bcrypt') {
            WP_CLI::error('A PressBridge hashes row has an unknown format "'.$pb_row['format'].'".');
        }
        $pb_pressbridge[] = [
            'label' => $pb_row['label'],
            'format' => $pb_row['format'],
            'plain' => $pb_row['plain'],
            'hash' => $pb_row['hash'],
            'accepts' => $pb_check($pb_row['plain'], $pb_row['hash']),
        ];
    }
}

// 4. Application passwords (5.6+): the seeded one, checked the way this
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

    // The same password in the spaced groups-of-four form WordPress displays,
    // given to the checker as typed.
    $pb_spaced = implode(' ', str_split($pb_app_plain, 4));
    $pb_app_rows[] = ['label' => 'app-password-spaced', 'plain' => $pb_spaced, 'hash' => $pb_app_hash, 'accepts' => $pb_app_check($pb_spaced, $pb_app_hash)];

    if (method_exists('WP_Application_Passwords', 'check_password')) {
        // A pre-6.8 style (phpass) application password, checked by the new checker.
        $pb_legacy = $pb_phpass->HashPassword($pb_app_plain);
        $pb_app_rows[] = ['label' => 'legacy-phpass', 'plain' => $pb_app_plain, 'hash' => $pb_legacy, 'accepts' => $pb_app_check($pb_app_plain, $pb_legacy)];
    }
}

// Whether this version would rehash each stored value (no user id: no writes).
if (function_exists('wp_password_needs_rehash')) {
    foreach ($pb_checks as $pb_index => $pb_row) {
        $pb_checks[$pb_index]['needs_rehash'] = (bool) wp_password_needs_rehash($pb_row['hash']);
    }
}

$pb_vectors = [
    'wordpress' => $wp_version,
    'php' => $pb_php,
    'generated' => $pb_generated,
    'checks' => $pb_checks,
    'pressbridge' => $pb_pressbridge,
    'application_passwords' => $pb_app_rows,
    'skipped' => $pb_skipped,
];

$pb_json = json_encode($pb_vectors);
if ($pb_json === false || file_put_contents($args[0], $pb_json) === false) {
    WP_CLI::error('Could not write '.$args[0]);
}

WP_CLI::success('Hash vectors written.');
