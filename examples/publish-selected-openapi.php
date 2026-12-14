<?php

declare(strict_types=1);

/**
 * Minimal consumer. It does not load gemvc/library or any Mesh package.
 * The application chooses the scope. Unlisted endpoints stay out of the JSON.
 *
 * Usage: php examples/publish-selected-openapi.php
 */

use Gemvc\Documentation\OpenApiJsonPublisher;
use Gemvc\Documentation\PublicationScope;
use Gemvc\Documentation\PublishedEndpoint;

require dirname(__DIR__) . '/vendor/autoload.php';

$metadata = [
    'catalog' => [
        'description' => 'Catalog',
        'endpoints' => [
            'list' => [
                'method' => 'GET',
                'url' => '/catalog/list',
                'description' => 'List items',
                'response' => '{"items":[]}',
            ],
            'adminReset' => [
                'method' => 'POST',
                'url' => '/catalog/adminReset',
                'description' => 'Reset the catalog',
                'response' => '{}',
            ],
        ],
    ],
];

echo OpenApiJsonPublisher::publish(
    $metadata,
    new PublicationScope(new PublishedEndpoint('catalog', 'list')),
    'Catalog API',
    '2026.1',
), PHP_EOL;
