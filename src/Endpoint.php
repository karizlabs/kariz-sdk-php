<?php

declare(strict_types=1);

namespace Kariz;

/** @internal */
final class Endpoint
{
    /** @return array{target: string, secure: bool} */
    public static function parse(string $url): array
    {
        $rest = trim($url);
        $scheme = null;
        if (preg_match('#^(https?)://(.*)$#i', $rest, $match)) {
            $scheme = strtolower($match[1]);
            $rest = $match[2];
        }
        $rest = rtrim($rest, '/');
        if ($rest === '') {
            throw new KarizException('invalid_argument', 'url is empty');
        }
        $host = $rest;
        if (str_starts_with($rest, '[')) {
            $end = strpos($rest, ']');
            $host = $end === false ? $rest : substr($rest, 0, $end + 1);
        } elseif (preg_match('/^(.*):(\d+)$/', $rest, $match)) {
            $host = $match[1];
        }
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        $secure = $scheme !== null ? $scheme === 'https' : !$local;
        if (!preg_match('/:\d+$/', $rest)) {
            $rest .= $secure ? ':443' : ':80';
        }

        return ['target' => $rest, 'secure' => $secure];
    }
}
