<?php

declare(strict_types=1);

namespace Entropost\Tests\Support;

use GuzzleHttp\Psr7\Response;
use LogicException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** A PSR-18 client that records requests and answers with queued responses. */
final class MockHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $responses;

    public function __construct(ResponseInterface ...$responses)
    {
        $this->responses = array_values($responses);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(int $status, mixed $body, array $headers = []): ResponseInterface
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        return array_shift($this->responses) ?? throw new LogicException('no response queued');
    }

    public function last(): RequestInterface
    {
        return $this->requests[count($this->requests) - 1] ?? throw new LogicException('no request made');
    }

    /** The last request's body, decoded. */
    public function lastBody(): mixed
    {
        return json_decode((string) $this->last()->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
