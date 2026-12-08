<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Fixtures;

/**
 * Splits a SQL dump into single statements.
 *
 * Understands quoted strings (with backslash and doubled-quote escapes), backtick
 * identifiers, line and block comments (dropped) and conditional comments such as
 * the version-gated ones in mysqldump output (kept as part of the statement).
 * The mysql client's DELIMITER command is not supported (plain mysqldump output does not use it).
 */
final class SqlSplitter
{
    /**
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $current = '';
        $length = strlen($sql);
        $i = 0;

        while ($i < $length) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';

            if ($char === "'" || $char === '"' || $char === '`') {
                $end = self::quotedEnd($sql, $i, $char);
                $current .= substr($sql, $i, $end - $i);
                $i = $end;

                continue;
            }

            $lineComment = $char === '#'
                || ($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2])));

            if ($lineComment) {
                $newline = strpos($sql, "\n", $i);
                $i = $newline === false ? $length : $newline;

                continue;
            }

            if ($char === '/' && $next === '*') {
                $close = strpos($sql, '*/', $i + 2);
                $end = $close === false ? $length : $close + 2;

                if (($sql[$i + 2] ?? '') === '!') {
                    $current .= substr($sql, $i, $end - $i);
                } else {
                    $current .= ' ';
                }

                $i = $end;

                continue;
            }

            if ($char === ';') {
                self::push($statements, $current);
                $current = '';
                $i++;

                continue;
            }

            $current .= $char;
            $i++;
        }

        self::push($statements, $current);

        return $statements;
    }

    private static function quotedEnd(string $sql, int $start, string $quote): int
    {
        $length = strlen($sql);
        $i = $start + 1;

        while ($i < $length) {
            if ($sql[$i] === chr(92) && $quote !== '`') {
                $i += 2;

                continue;
            }

            if ($sql[$i] === $quote) {
                if (($sql[$i + 1] ?? '') === $quote) {
                    $i += 2;

                    continue;
                }

                return $i + 1;
            }

            $i++;
        }

        return $length;
    }

    /**
     * @param  list<string>  $statements
     */
    private static function push(array &$statements, string $statement): void
    {
        $statement = trim($statement);

        if ($statement !== '') {
            $statements[] = $statement;
        }
    }
}
