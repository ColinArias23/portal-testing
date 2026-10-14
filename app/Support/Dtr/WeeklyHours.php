<?php

namespace App\Support\Dtr;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class WeeklyHours
{
    private const MINUTES_PER_DAY = 1440;

    public static function shiftMinutes(
        string $start,
        string $end,
        int $lunchMinutes,
        int $lunchThresholdMinutes,
    ): int {
        $from = self::toMinutes($start);
        $to   = self::toMinutes($end);

        $gross = $to > $from ? $to - $from : $to + self::MINUTES_PER_DAY - $from;

        return $gross > $lunchThresholdMinutes ? max(0, $gross - $lunchMinutes) : $gross;
    }

    public static function weekStart(string $ymd): string
    {
        $date   = self::parse($ymd);
        $offset = ((int) $date->format('N')) - 1;

        return $date->modify("-{$offset} days")->format('Y-m-d');
    }

    public static function weekEnd(string $ymd): string
    {
        return self::parse(self::weekStart($ymd))->modify('+6 days')->format('Y-m-d');
    }

    public static function formatHours(int $minutes): string
    {
        return rtrim(rtrim(number_format($minutes / 60, 2, '.', ''), '0'), '.');
    }

    private static function toMinutes(string $time): int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', $time, $m)) {
            throw new InvalidArgumentException("Invalid time: {$time}");
        }

        return ((int) $m[1]) * 60 + (int) $m[2];
    }

    private static function parse(string $ymd): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $ymd) {
            throw new InvalidArgumentException("Invalid date: {$ymd}");
        }

        return $date;
    }
}