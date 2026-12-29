<?php

declare(strict_types=1);

namespace Kariz;

use Kariz\Queue\V1\ListQueuesRequest;
use Kariz\Queue\V1\ListQueuesResponse;

class Kariz
{
    private Transport $transport;

    public function __construct(?string $apiKey = null, ?string $url = null, float $timeout = 10.0)
    {
        $apiKey = $apiKey !== null && $apiKey !== '' ? $apiKey : (getenv('KARIZ_API_KEY') ?: null);
        if ($apiKey === null) {
            throw new KarizException('unauthenticated', 'apiKey is missing: pass it or set KARIZ_API_KEY');
        }
        $url = $url !== null && $url !== '' ? $url : (getenv('KARIZ_URL') ?: getenv('KARIZ_QUEUE_URL') ?: 'kariz.net:443');
        $this->transport = new Transport($url, $apiKey, $timeout);
    }

    public function queue(string $name): Queue
    {
        return new Queue($this->transport, $name);
    }

    /**
     * Lists all queues of the project. Needs queue:manage.
     * @return \Generator<QueueInfo>
     */
    public function queues(int $pageSize = 0): \Generator
    {
        if ($pageSize < 0 || $pageSize > 100) {
            throw new KarizException('invalid_argument', 'pageSize must be an integer from 1 to 100');
        }
        $token = '';
        do {
            $page = $this->transport->unary(
                'ListQueues',
                new ListQueuesRequest(['page_size' => $pageSize, 'page_token' => $token]),
                ListQueuesResponse::class,
            );
            foreach ($page->getQueues() as $queue) {
                yield new QueueInfo(
                    $queue->getName(),
                    $queue->getStatus(),
                    (int) $queue->getMaxAttempts(),
                    (int) $queue->getVisibilityTimeoutSeconds(),
                    Time::fromUnixMs((int) $queue->getCreatedAtUnixMs()),
                );
            }
            $token = $page->getNextPageToken();
        } while ($token !== '');
    }

    public function close(): void
    {
        $this->transport->close();
    }
}
