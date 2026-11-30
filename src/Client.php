<?php

declare(strict_types=1);

namespace Entropost;

use Entropost\Exceptions\EntropostException;
use InvalidArgumentException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use UnexpectedValueException;

/**
 * A client of the Entropost transactional API with one API key. Make one with
 * {@see Entropost::client()}, or construct it to pass the PSR-17 factories
 * yourself.
 */
final class Client
{
    /** Sending mail and reading the send log. */
    public readonly Emails $emails;

    private readonly string $baseUrl;

    public function __construct(
        private readonly string $apiKey,
        string $baseUrl,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {
        if (trim($apiKey) === '') {
            throw new InvalidArgumentException('entropost: an API key is required');
        }
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->emails = new Emails($this);
    }

    /**
     * Sends one request and decodes the 2xx answer's JSON object.
     *
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws EntropostException On an error answer.
     * @throws ClientExceptionInterface When the request could not be made.
     * @throws UnexpectedValueException When a 2xx answer is not a JSON object.
     *
     * @internal Called by the resources.
     */
    public function request(string $method, string $path, mixed $body = null, array $headers = []): array
    {
        $request = $this->requests->createRequest($method, $this->baseUrl . $path)
            ->withHeader('Accept', 'application/json')
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(
                    json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ));
        }

        $response = $this->http->sendRequest($request);
        $status = $response->getStatusCode();
        if ($status < 200 || $status > 299) {
            throw self::errorFrom($response);
        }
        try {
            $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new UnexpectedValueException(sprintf('entropost: decode the answer to %s %s', $method, $path), 0, $e);
        }
        if (!is_array($decoded)) {
            throw new UnexpectedValueException(sprintf('entropost: the answer to %s %s is not a JSON object', $method, $path));
        }

        return $decoded;
    }

    /** Reads an error answer: `{"error":{"code","message"}}`, or what is there when it is not that. */
    private static function errorFrom(ResponseInterface $response): EntropostException
    {
        $text = trim((string) $response->getBody());
        $code = 'unknown_error';
        $message = $text !== '' ? $text : sprintf('HTTP %d %s', $response->getStatusCode(), $response->getReasonPhrase());
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            // Not JSON (a proxy's page, say): the text itself is the message.
            $decoded = null;
        }
        if (is_array($decoded) && is_array($decoded['error'] ?? null)) {
            $error = $decoded['error'];
            if (is_string($error['code'] ?? null) && $error['code'] !== '') {
                $code = $error['code'];
            }
            if (is_string($error['message'] ?? null) && $error['message'] !== '') {
                $message = $error['message'];
            }
        }

        return new EntropostException(
            $message,
            $response->getStatusCode(),
            $code,
            self::retryAfter($response->getHeaderLine('Retry-After')),
        );
    }

    /** Reads `Retry-After` as seconds: delay-seconds, or an HTTP date. */
    private static function retryAfter(string $header): ?int
    {
        $header = trim($header);
        if ($header === '') {
            return null;
        }
        if (ctype_digit($header)) {
            return (int) $header;
        }
        $at = strtotime($header);

        return $at === false ? null : max(0, $at - time());
    }
}
