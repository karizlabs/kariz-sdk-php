<?php

declare(strict_types=1);

namespace Kariz;

/** @internal */
final class Errors
{
    private const CODES = [
        1 => 'internal',
        2 => 'internal',
        3 => 'invalid_argument',
        4 => 'timeout',
        5 => 'not_found',
        6 => 'already_exists',
        7 => 'permission_denied',
        8 => 'resource_exhausted',
        9 => 'failed_precondition',
        12 => 'internal',
        13 => 'internal',
        14 => 'unavailable',
        16 => 'unauthenticated',
    ];

    public static function fromStatus(object $status): KarizException
    {
        $code = self::CODES[$status->code ?? -1] ?? 'unknown';
        $message = (string) ($status->details ?? '');
        if ($message === '') {
            $message = (string) ($status->code ?? 'request failed');
        }

        return new KarizException($code, $message);
    }
}
