<?php

declare(strict_types=1);

namespace App\Adapters\Out\Shared;

final class SqlLikeEscaper
{
    public static function escape(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public static function contains(string $value): string
    {
        return '%'.self::escape($value).'%';
    }

    public static function prefix(string $value): string
    {
        return self::escape($value).'%';
    }
}
