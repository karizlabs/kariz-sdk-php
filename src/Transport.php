<?php

declare(strict_types=1);

namespace Kariz;

use Grpc\BaseStub;
use Grpc\ChannelCredentials;

/** @internal */
class Transport extends BaseStub
{
    private const SERVICE = '/kariz.queue.v1.QueueService/';

    private array $headers;

    public function __construct(string $url, string $apiKey, private readonly float $timeout)
    {
        $resolved = self::parseTarget($url);
        $this->headers = ['authorization' => ['Bearer ' . $apiKey]];
        parent::__construct($resolved['target'], [
            'credentials' => $resolved['secure'] ? ChannelCredentials::createSsl() : ChannelCredentials::createInsecure(),
            'grpc.max_send_message_length' => 6 * 1024 * 1024,
            'grpc.max_receive_message_length' => 6 * 1024 * 1024,
            'grpc.keepalive_time_ms' => 310_000,
            'grpc.keepalive_timeout_ms' => 20_000,
            'grpc.primary_user_agent' => 'kariz-sdk-php',
        ]);
    }

    /** @return array{target: string, secure: bool} */
    public static function parseTarget(string $url): array
    {
        return Endpoint::parse($url);
    }

    public function unary(string $method, object $request, string $responseClass): object
    {
        for ($attempt = 1; ; $attempt++) {
            [$response, $status] = $this->_simpleRequest(
                self::SERVICE . $method,
                $request,
                [$responseClass, 'decode'],
                $this->headers,
                ['timeout' => (int) ($this->timeout * 1_000_000)],
            )->wait();
            if ($status->code === 0) {
                return $response;
            }
            if ($attempt === 4 || !in_array($status->code, [4, 7, 14], true)) {
                throw self::failure($status);
            }
            $backoff = 200_000 * (2 ** ($attempt - 1));
            usleep((int) ($backoff * (0.75 + (mt_rand() / mt_getrandmax()) * 0.5)));
        }
    }

    public function stream(float $seconds): object
    {
        return $this->_bidiRequest(
            self::SERVICE . 'Consume',
            [\Kariz\Queue\V1\ConsumeResponse::class, 'decode'],
            $this->headers,
            ['timeout' => (int) ($seconds * 1_000_000)],
        );
    }

    public static function failure(object $status): KarizException
    {
        return Errors::fromStatus($status);
    }
}
