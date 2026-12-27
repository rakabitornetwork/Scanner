<?php

namespace App\Services\Scanner\Http;

use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Always uses cURL: Guzzle's PHP stream handler would ignore the pinned address.
 */
final class BoundedCurlHandler
{
    private CurlHandler $handler;

    public function __construct(private int $maxBodyBytes)
    {
        $this->handler = new CurlHandler;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        $options['sink'] = new BoundedStream($this->maxBodyBytes);

        return ($this->handler)($request, $options);
    }
}
