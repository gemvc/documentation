<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;

/**
 * Self-contained HTML response returned by {@see DocumentationRenderer::renderResponse()},
 * implementing {@see ResponseInterface} for Apache, Nginx, FrankenPHP, and OpenSwoole.
 */
final class DocumentationHtmlResponse implements ResponseInterface, DocumentableResponseInterface
{
    private string $html;
    private int $statusCode;
    /** @var array<string, string> */
    private array $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $html, int $statusCode = 200, array $headers = [])
    {
        $this->html = $html;
        $this->statusCode = $statusCode;
        $this->headers = array_merge(['Content-Type' => self::mediaType()], $headers);
    }

    public function getHtml(): string
    {
        return $this->html;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getContentType(): string
    {
        return $this->headers['Content-Type'] ?? self::mediaType();
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function show(): void
    {
        http_response_code($this->statusCode);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}", true);
        }
        echo $this->html;
    }

    public function showSwoole(object $response): void
    {
        foreach ($this->headers as $name => $value) {
            // @phpstan-ignore-next-line
            $response->header($name, $value);
        }
        // @phpstan-ignore-next-line
        $response->status($this->statusCode);
        // @phpstan-ignore-next-line
        $response->end($this->html);
    }

    public static function mediaType(): string
    {
        return 'text/html; charset=utf-8';
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        return new ResponseDocSpec(
            mediaType: self::mediaType(),
            syntaxHint: ResponseDocSpec::SYNTAX_HTML,
            exampleBody: '<!DOCTYPE html><html><head><title>API Documentation</title></head><body>...</body></html>',
            statusCode: $statusCode,
        );
    }
}
