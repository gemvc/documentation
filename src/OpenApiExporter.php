<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/**
 * Exports {@see ApiDocGenerator::generate()} metadata to OpenAPI 3.1.0 specification.
 *
 * Preserves per-endpoint response media types (`application/json`, `text/toon`, `text/csv`,
 * `application/xml`, `text/event-stream`, `application/octet-stream`, `application/grpc+proto`).
 */
final class OpenApiExporter
{
    /**
     * @param array<string, array<string, mixed>> $docs Output of {@see ApiDocGenerator::generate()}
     * @return array<string, mixed>
     */
    public static function export(
        array $docs,
        string $title = 'GEMVC API Documentation',
        string $version = '1.0.0',
        string $serverUrl = '/',
    ): array {
        $paths = [];

        foreach ($docs as $serviceName => $service) {
            $endpoints = $service['endpoints'] ?? [];
            if (!is_array($endpoints)) {
                continue;
            }

            foreach ($endpoints as $methodName => $endpoint) {
                if (!is_array($endpoint)) {
                    continue;
                }

                $httpMethod = strtolower(is_string($endpoint['method'] ?? null) ? $endpoint['method'] : 'post');
                $url = is_string($endpoint['url'] ?? null) ? $endpoint['url'] : "/{$serviceName}/{$methodName}";
                $mediaType = is_string($endpoint['response_media_type'] ?? null)
                    ? $endpoint['response_media_type']
                    : 'application/json';
                $statusCode = is_int($endpoint['response_status_code'] ?? null)
                    ? (string) $endpoint['response_status_code']
                    : '200';

                $operation = [
                    'tags' => [$serviceName],
                    'operationId' => "{$serviceName}_{$methodName}",
                    'summary' => is_string($endpoint['description'] ?? null) ? $endpoint['description'] : '',
                    'responses' => [
                        $statusCode => [
                            'description' => 'Response',
                            'content' => [
                                $mediaType => [
                                    'example' => $endpoint['response'] ?? '',
                                ],
                            ],
                        ],
                    ],
                ];

                $openApiParams = self::buildQueryAndUrlParams($endpoint);
                if ($openApiParams !== []) {
                    $operation['parameters'] = $openApiParams;
                }

                if (isset($endpoint['parameters']) && is_array($endpoint['parameters']) && $endpoint['parameters'] !== []) {
                    $properties = [];
                    $required = [];
                    foreach ($endpoint['parameters'] as $name => $rule) {
                        if (!is_string($name) || !is_array($rule)) {
                            continue;
                        }
                        $type = is_string($rule['type'] ?? null) ? $rule['type'] : 'string';
                        $properties[$name] = ['type' => self::mapOpenApiType($type)];
                        if (($rule['required'] ?? false) === true) {
                            $required[] = $name;
                        }
                    }

                    $schema = ['type' => 'object', 'properties' => $properties];
                    if ($required !== []) {
                        $schema['required'] = $required;
                    }

                    $operation['requestBody'] = [
                        'required' => $required !== [],
                        'content' => [
                            'application/json' => ['schema' => $schema],
                        ],
                    ];
                }

                $paths[$url][$httpMethod] = $operation;
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => $title,
                'version' => $version,
            ],
            'servers' => [['url' => $serverUrl]],
            'paths' => $paths,
        ];
    }

    /**
     * @param array<string, mixed> $endpoint
     * @return list<array<string, mixed>>
     */
    private static function buildQueryAndUrlParams(array $endpoint): array
    {
        $params = [];
        foreach (['urlparams', 'get_parameters'] as $bucket) {
            if (!isset($endpoint[$bucket]) || !is_array($endpoint[$bucket])) {
                continue;
            }
            foreach ($endpoint[$bucket] as $name => $rule) {
                if (!is_string($name) || !is_array($rule)) {
                    continue;
                }
                $type = is_string($rule['type'] ?? null) ? $rule['type'] : 'string';
                $params[] = [
                    'name' => $name,
                    'in' => 'query',
                    'required' => ($rule['required'] ?? false) === true,
                    'schema' => ['type' => self::mapOpenApiType($type)],
                ];
            }
        }

        if (isset($endpoint['query_parameters']) && is_array($endpoint['query_parameters'])) {
            $q = $endpoint['query_parameters'];
            foreach (['filters' => 'filter_by', 'search' => 'find_like', 'sort' => 'sort_by'] as $key => $paramName) {
                if (isset($q[$key]) && is_array($q[$key]) && $q[$key] !== []) {
                    $fields = implode(', ', array_map('strval', array_keys($q[$key])));
                    $params[] = [
                        'name' => $paramName,
                        'in' => 'query',
                        'required' => false,
                        'description' => "Allowed fields: {$fields}",
                        'schema' => ['type' => 'string'],
                    ];
                }
            }
        }

        return $params;
    }

    private static function mapOpenApiType(string $gemvcType): string
    {
        $base = strtolower(explode(' ', trim($gemvcType))[0]);
        return match ($base) {
            'int', 'integer', 'positive_int' => 'integer',
            'float', 'double', 'number' => 'number',
            'bool', 'boolean' => 'boolean',
            'array', 'json' => 'array',
            default => 'string',
        };
    }
}
