<?php

declare(strict_types=1);

namespace Kariz;

/** @internal */
final class Codec
{
    public const MAX_PAYLOAD_BYTES = 5_000_000;

    /** @return array{0: string, 1: string} */
    public static function encode(mixed $data, ?string $contentType = null): array
    {
        if (is_string($data)) {
            $payload = $data;
            $type = $contentType ?? 'text/plain; charset=utf-8';
        } else {
            try {
                $payload = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } catch (\JsonException $error) {
                throw new KarizException('invalid_argument', 'data cannot be converted to JSON', $error);
            }
            if ($payload === null || $payload === false) {
                // json_encode returns string here with THROW_ON_ERROR, but guard anyway.
                throw new KarizException('invalid_argument', 'data cannot be converted to JSON');
            }
            $type = $contentType ?? 'application/json';
        }

        if (strlen($payload) > self::MAX_PAYLOAD_BYTES) {
            throw new KarizException('payload_too_large', 'payload is ' . strlen($payload) . ' bytes, the limit is ' . self::MAX_PAYLOAD_BYTES);
        }

        return [$payload, $type];
    }

    public static function decode(string $payload, string $contentType): mixed
    {
        $type = strtolower(trim(explode(';', $contentType, 2)[0]));
        if ($type === 'application/json' || str_ends_with($type, '+json')) {
            try {
                return json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $error) {
                throw new KarizException('invalid_argument', 'payload is not valid JSON for its content type', $error);
            }
        }
        if (str_starts_with($type, 'text/')) {
            return $payload;
        }

        return $payload;
    }

    public static function requireMessageId(string $messageId): void
    {
        $length = strlen($messageId);
        if ($length < 1 || $length > 255) {
            throw new KarizException('invalid_argument', 'messageId must be 1 to 255 characters');
        }
    }

    public static function limit(string $text, int $length): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $length, 'UTF-8');
        }
        preg_match('/^.{0,' . $length . '}/su', $text, $match);

        return $match[0] ?? '';
    }
}
