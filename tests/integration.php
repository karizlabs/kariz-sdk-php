<?php

require __DIR__ . '/bootstrap.php';

use Kariz\Kariz;
use Kariz\KarizException;
use Kariz\NonRetryableException;

function check(bool $ok, string $name): void
{
    echo ($ok ? 'ok   ' : 'FAIL ') . $name . PHP_EOL;
    if (!$ok) {
        exit(1);
    }
}

$kariz = new Kariz();
$queue = $kariz->queue('php-' . bin2hex(random_bytes(4)));
$queue->create();
$quiet = ['maxSeconds' => 20, 'onError' => fn () => null];
$options = ['messageId' => 'a', 'headers' => ['source' => 'test']];

$first = $queue->send(['n' => 'سلام'], $options);
check($first->messageId === 'a' && $first->duplicate === false, 'send result');
$r = $queue->send(['n' => 'سلام'], $options);
check($r->duplicate === true, 'duplicate');

$attempts = [];
$queue->consume(function ($message) use (&$attempts) {
    $attempts[] = $message->attempt;
    if ($message->attempt === 1) {
        throw new RuntimeException('try again');
    }
    throw new NonRetryableException('broken');
}, $quiet + ['maxMessages' => 2]);
check($attempts === [1, 2], 'retry');
$dl = iterator_to_array($queue->deadLetters(), false)[0];
check($dl->lastErrorMessage === 'broken', 'dead letters');
$dlm = $queue->deadLetter('a');
check($dlm->body === '{"n":"سلام"}' && $dlm->data === ['n' => 'سلام'], 'dead letter body and data');
check($queue->redriveAll() === 1, 'redrive');

$got = null;
$queue->consume(function ($message) use (&$got) {
    $got = [$message->data, $message->headers, $message->body, $message->contentType];
}, $quiet + ['maxMessages' => 1]);
check($got === [['n' => 'سلام'], ['source' => 'test'], '{"n":"سلام"}', 'application/json'], 'data, headers, body');

$queue->send('text', ['messageId' => 'later']);
$queue->consume(fn () => null, $quiet + ['maxMessages' => 1, 'autoAck' => false]);
check($queue->ack('later') === 'acked' && $queue->ack('later') === 'already_acked', 'ack by id');

$queue->send(1);
$queue->send(2);
$count = 0;
$queue->consume(function () use (&$count) {
    $count++;
    sleep(2);
}, ['maxMessages' => 2, 'maxSeconds' => 20, 'pollSeconds' => 1]);
$info = $queue->info();
check($count === 2 && $info->inFlight == 0 && $info->ready == 0, 'stream expires during work');

$queue->update(maxAttempts: 3);
$queue->send(1, ['delaySeconds' => 3600]);
$queue->pause();
try {
    $queue->send(2);
    check(false, 'pause rejects send');
} catch (KarizException $error) {
    check($error->errorCode === 'failed_precondition', 'pause rejects send');
}
$i = $queue->info();
check($i->delayed == 1 && $i->maxAttempts === 3 && $i->createdAt instanceof \DateTimeImmutable, 'info');
$queue->resume();
check(count(iterator_to_array($kariz->queues(), false)) > 0, 'list');

$started = microtime(true);
$queue->consume(fn () => null, ['maxSeconds' => 3]);
check(microtime(true) - $started < 6, 'stops when idle');
$queue->delete();
