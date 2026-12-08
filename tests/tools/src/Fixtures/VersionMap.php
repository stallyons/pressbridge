<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools\Fixtures;

use InvalidArgumentException;

/**
 * The pinned WordPress versions used to build test fixtures
 * (tests/fixtures/build/versions.json): exact patch release, the PHP image
 * and WP-CLI release that run it, and the database image.
 */
final class VersionMap
{
    private const KEYS = ['branch', 'wordpress', 'php', 'wp_cli', 'db'];

    /**
     * @param  array<string, array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}>  $entries
     */
    private function __construct(private array $entries) {}

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true);

        if (! is_array($data) || ! isset($data['versions']) || ! is_array($data['versions'])) {
            throw new InvalidArgumentException('versions.json must be an object with a "versions" list: '.json_last_error_msg());
        }

        $entries = [];

        foreach (array_values($data['versions']) as $i => $raw) {
            if (! is_array($raw)) {
                throw new InvalidArgumentException("versions.json versions[{$i}] must be an object.");
            }

            foreach (self::KEYS as $key) {
                if (! isset($raw[$key]) || ! is_string($raw[$key]) || $raw[$key] === '') {
                    throw new InvalidArgumentException("versions.json versions[{$i}] is missing \"{$key}\".");
                }
            }

            $entries[$raw['branch']] = [
                'branch' => $raw['branch'],
                'wordpress' => $raw['wordpress'],
                'php' => $raw['php'],
                'wp_cli' => $raw['wp_cli'],
                'db' => $raw['db'],
            ];
        }

        return new self($entries);
    }

    /**
     * @return array{branch:string,wordpress:string,php:string,wp_cli:string,db:string}
     */
    public function get(string $branch): array
    {
        if (! isset($this->entries[$branch])) {
            throw new InvalidArgumentException(
                "Unknown WordPress branch \"{$branch}\". Known: ".implode(', ', $this->branches()).'.'
            );
        }

        return $this->entries[$branch];
    }

    /**
     * @return list<string>
     */
    public function branches(): array
    {
        return array_map('strval', array_keys($this->entries));
    }
}
