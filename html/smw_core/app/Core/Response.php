<?php
declare(strict_types=1);

namespace SMW\Core;

final class Response
{
    /** @var array<string, string> */
    private array $headers;

    public function __construct(
        private readonly string $body,
        private readonly int $statusCode = 200,
        array $headers = []
    ) {
        $this->headers = $headers;
    }

    public static function html(string $html, int $statusCode = 200, array $headers = []): self
    {
        return new self($html, $statusCode, array_merge([
            'Content-Type' => 'text/html; charset=UTF-8',
        ], $headers));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function json(array $payload, int $statusCode = 200, array $headers = []): self
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return new self(
            is_string($json) ? $json : '{"success":false,"data":null,"error":"JSON encoding error"}',
            $statusCode,
            array_merge([
                'Content-Type' => 'application/json; charset=UTF-8',
            ], $headers)
        );
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->statusCode);
            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value);
            }
        }

        echo $this->body;
    }
}
