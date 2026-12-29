<?php

declare(strict_types=1);

namespace Kariz;

/** @internal */
final class Time
{
    public static function fromUnixMs(int $unixMs): \DateTimeImmutable
    {
        $seconds = (int) floor($unixMs / 1000);
        $micros = ($unixMs - $seconds * 1000) * 1000;
        $time = \DateTimeImmutable::createFromFormat('U u', sprintf('%d %06d', $seconds, $micros), new \DateTimeZone('UTC'));
        if ($time === false) {
            return new \DateTimeImmutable('@' . $seconds);
        }

        return $time;
    }
}
