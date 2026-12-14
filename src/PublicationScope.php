<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/**
 * Endpoints an application has approved for publication, in caller order.
 * An empty scope publishes no operations. It does not mean "publish everything".
 */
final readonly class PublicationScope
{
    /** @var list<PublishedEndpoint> */
    public array $endpoints;

    public function __construct(PublishedEndpoint ...$endpoints)
    {
        $collected = [];
        $seen = [];
        foreach ($endpoints as $endpoint) {
            $key = $endpoint->service . "\0" . $endpoint->method;
            if (isset($seen[$key])) {
                throw new OpenApiPublicationException('Publication scope lists ' . $endpoint->service . '.' . $endpoint->method . ' more than once.');
            }
            $seen[$key] = true;
            $collected[] = $endpoint;
        }
        $this->endpoints = $collected;
    }
}
