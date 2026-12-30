<?php

declare(strict_types=1);

namespace Tests\Unit\Adapters\Out\Shared;

use App\Adapters\Out\Shared\SqlLikeEscaper;
use PHPUnit\Framework\TestCase;

final class SqlLikeEscaperTest extends TestCase
{
    public function test_it_escapes_like_wildcards_and_backslashes(): void
    {
        self::assertSame('100\\%\\_test\\\\ok', SqlLikeEscaper::escape('100%_test\\ok'));
        self::assertSame('%100\\%\\_%', SqlLikeEscaper::contains('100%_'));
        self::assertSame('100\\%\\_%', SqlLikeEscaper::prefix('100%_'));
    }
}
