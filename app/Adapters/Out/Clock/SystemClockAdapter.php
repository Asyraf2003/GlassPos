<?php

declare(strict_types=1);

namespace App\Adapters\Out\Clock;

use App\Ports\Out\ClockPort;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class SystemClockAdapter implements ClockPort
{
    public function now(): DateTimeImmutable
    {
        $configured = trim((string) config('app.timezone', 'Asia/Makassar'));
        $timezone = $configured !== '' ? $configured : 'Asia/Makassar';

        return CarbonImmutable::now($timezone)->toDateTimeImmutable();
    }
}
