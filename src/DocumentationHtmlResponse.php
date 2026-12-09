<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Html\HtmlResponse;

/**
 * Self-contained HTML response returned by {@see DocumentationRenderer::renderResponse()}.
 *
 * Extends {@see HtmlResponse} from `gemvc/response-html` so HTTP status, headers,
 * Apache/Nginx/FrankenPHP SAPI output, OpenSwoole output, and security headers are
 * handled in one place without duplicating response logic.
 */
final class DocumentationHtmlResponse extends HtmlResponse
{
    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(string $html, int $statusCode = 200, array $headers = [])
    {
        parent::__construct($html, $statusCode, $headers);
    }

    /**
     * Backward-compatible alias for {@see HtmlResponse::getBody()}.
     */
    public function getHtml(): string
    {
        return $this->getBody();
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        return parent::documentExample(
            is_string($example) && $example !== ''
                ? $example
                : '<!DOCTYPE html><html><head><title>API Documentation</title></head><body>...</body></html>',
            $statusCode,
        );
    }
}
