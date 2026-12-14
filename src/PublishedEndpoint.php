<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/** One service method the application has approved for an OpenAPI JSON document. */
final readonly class PublishedEndpoint
{
    public function __construct(
        public string $service,
        public string $method,
    ) {
        self::assertName($service, 'Service');
        self::assertName($method, 'Method');
    }

    private static function assertName(string $value, string $label): void
    {
        if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]{0,63}\z/', $value) !== 1) {
            throw new OpenApiPublicationException($label . ' name is not an explicit publication identifier.');
        }
    }
}
