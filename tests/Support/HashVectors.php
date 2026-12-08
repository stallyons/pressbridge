<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support;

use RuntimeException;

/**
 * Loads the password hash vectors recorded from real WordPress installs (tests/fixtures/hashes).
 */
final class HashVectors
{
    /**
     * @return array<string, array<string, mixed>> keyed by file name (wp44 ...)
     */
    public static function files(): array
    {
        $files = glob(dirname(__DIR__).'/fixtures/hashes/*.json');

        if ($files === false || $files === []) {
            throw new RuntimeException('No hash vector files found.');
        }

        sort($files);
        $all = [];

        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);

            if (! is_array($data)) {
                throw new RuntimeException('Invalid vector file: '.basename($file));
            }

            $all[basename($file, '.json')] = $data;
        }

        return $all;
    }

    /**
     * @return array<string, array{plain: string, hash: string, accepts: bool, wordpress: string, label: string, needsRehash: ?bool}>
     */
    public static function checks(string $prefix = ''): array
    {
        $cases = [];

        foreach (self::files() as $name => $data) {
            foreach ($data['checks'] ?? [] as $row) {
                if ($prefix !== '' && strpos($row['hash'], $prefix) !== 0) {
                    continue;
                }

                $cases[$name.'/'.$row['label']] = [
                    'plain' => $row['plain'],
                    'hash' => $row['hash'],
                    'accepts' => $row['accepts'],
                    'wordpress' => (string) $data['wordpress'],
                    'label' => $row['label'],
                    'needsRehash' => $row['needs_rehash'] ?? null,
                ];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{plain: string, hash: string, label: string, wordpress: string}>
     */
    public static function generated(string $prefix = ''): array
    {
        $cases = [];

        foreach (self::files() as $name => $data) {
            foreach ($data['generated'] ?? [] as $row) {
                if ($prefix !== '' && strpos($row['hash'], $prefix) !== 0) {
                    continue;
                }

                $cases[$name.'/'.$row['label']] = [
                    'plain' => $row['plain'],
                    'hash' => $row['hash'],
                    'label' => $row['label'],
                    'wordpress' => (string) $data['wordpress'],
                ];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{plain: string, hash: string, accepts: bool, wordpress: string, label: string}>
     */
    public static function applicationPasswords(): array
    {
        $cases = [];

        foreach (self::files() as $name => $data) {
            foreach ($data['application_passwords'] ?? [] as $row) {
                $cases[$name.'/'.$row['label']] = [
                    'plain' => $row['plain'],
                    'hash' => $row['hash'],
                    'accepts' => $row['accepts'],
                    'wordpress' => (string) $data['wordpress'],
                    'label' => $row['label'],
                ];
            }
        }

        return $cases;
    }
}
