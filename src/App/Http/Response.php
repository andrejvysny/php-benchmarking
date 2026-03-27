<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Simple HTTP Response abstraction
 */
class Response
{
    private const STATUS_TEXTS = [
        200 => 'OK',
        201 => 'Created',
        400 => 'Bad Request',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        500 => 'Internal Server Error',
    ];

    public function __construct(
        private string $body = '',
        private int $statusCode = 200,
        private array $headers = []
    ) {
    }

    public static function json(array $data, int $statusCode = 200): self
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        return new self($body, $statusCode, ['Content-Type' => 'application/json']);
    }

    public static function text(string $text, int $statusCode = 200): self
    {
        return new self($text, $statusCode, ['Content-Type' => 'text/plain']);
    }

    public static function html(string $html, int $statusCode = 200): self
    {
        return new self($html, $statusCode, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function withHeader(string $name, string $value): self
    {
        $new = clone $this;
        $new->headers[$name] = $value;
        return $new;
    }

    /**
     * Send the response to the client (traditional PHP-FPM/CGI style)
     */
    public function send(): void
    {
        http_response_code($this->statusCode);

        // Set Content-Length for fair latency measurement
        if (!isset($this->headers['Content-Length'])) {
            header('Content-Length: ' . strlen($this->body));
        }

        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }

        echo $this->body;
    }

    public function getContentLength(): int
    {
        return strlen($this->body);
    }

    /**
     * Get status text for a status code
     */
    public function getStatusText(): string
    {
        return self::STATUS_TEXTS[$this->statusCode] ?? 'Unknown';
    }
}
