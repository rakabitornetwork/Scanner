<?php

namespace App\Services\Scanner\Http;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * Response sink that keeps the first bytes and silently discards the rest, so large or
 * compressed bodies cannot exhaust the worker's memory.
 */
final class BoundedStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private StreamInterface $stream;

    private int $remaining;

    public function __construct(int $maxBytes)
    {
        $this->stream = Utils::streamFor('');
        $this->remaining = $maxBytes;
    }

    public function write($string): int
    {
        $kept = substr($string, 0, $this->remaining);

        if ($kept !== '') {
            $this->remaining -= $this->stream->write($kept);
        }

        return strlen($string);
    }
}
