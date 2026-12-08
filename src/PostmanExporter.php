<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/**
 * Exports {@see ApiDocGenerator::generate()} metadata to a Postman Collection v2.1.0 array.
 */
final class PostmanExporter
{
    /**
     * @param array<string, array<string, mixed>> $docs
     * @return array<string, mixed>
     */
    public static function export(array $docs, string $name = 'GEMVC API Documentation'): array
    {
        $folders = [];

        foreach ($docs as $serviceName => $service) {
            $endpoints = $service['endpoints'] ?? [];
            if (!is_array($endpoints)) {
                continue;
            }

            $items = [];
            foreach ($endpoints as $methodName => $endpoint) {
                if (!is_array($endpoint)) {
                    continue;
                }

                $httpMethod = is_string($endpoint['method'] ?? null) ? $endpoint['method'] : 'POST';
                $url = is_string($endpoint['url'] ?? null) ? $endpoint['url'] : "/{$serviceName}/{$methodName}";
                $description = is_string($endpoint['description'] ?? null) ? $endpoint['description'] : '';
                $mediaType = is_string($endpoint['response_media_type'] ?? null)
                    ? $endpoint['response_media_type']
                    : 'application/json';

                $query = self::buildQueryItems($endpoint);
                $request = [
                    'method' => $httpMethod,
                    'description' => $description,
                    'header' => [
                        ['key' => 'Accept', 'value' => $mediaType],
                        ['key' => 'Content-Type', 'value' => 'application/json'],
                    ],
                    'url' => [
                        'raw' => '{{base_url}}' . $url,
                        'host' => ['{{base_url}}'],
                        'path' => array_values(array_filter(explode('/', $url), static fn (string $s): bool => $s !== '')),
                        'query' => $query,
                    ],
                ];

                if (isset($endpoint['parameters']) && is_array($endpoint['parameters']) && $endpoint['parameters'] !== []) {
                    $sample = [];
                    foreach ($endpoint['parameters'] as $paramName => $rule) {
                        if (is_string($paramName) && is_array($rule)) {
                            $sample[$paramName] = is_string($rule['type'] ?? null) ? $rule['type'] : 'string';
                        }
                    }
                    $request['body'] = [
                        'mode' => 'raw',
                        'raw' => json_encode($sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}',
                        'options' => ['raw' => ['language' => 'json']],
                    ];
                }

                $items[] = [
                    'name' => (string) $methodName,
                    'request' => $request,
                ];
            }

            $folders[] = [
                'name' => $serviceName,
                'description' => is_string($service['description'] ?? null) ? $service['description'] : '',
                'item' => $items,
            ];
        }

        return [
            'info' => [
                'name' => $name,
                'schema' => 'https://schema.getpostman.com/json/collection/v2.1.0/collection.json',
            ],
            'item' => $folders,
        ];
    }

    /**
     * @param array<string, mixed> $endpoint
     * @return list<array<string, mixed>>
     */
    private static function buildQueryItems(array $endpoint): array
    {
        $query = [];
        foreach (['urlparams', 'get_parameters'] as $bucket) {
            if (!isset($endpoint[$bucket]) || !is_array($endpoint[$bucket])) {
                continue;
            }
            foreach ($endpoint[$bucket] as $key => $rule) {
                if (!is_string($key) || !is_array($rule)) {
                    continue;
                }
                $type = is_string($rule['type'] ?? null) ? $rule['type'] : 'string';
                $req = ($rule['required'] ?? false) === true ? ' (Required)' : '';
                $query[] = [
                    'key' => $key,
                    'value' => '',
                    'description' => "Type: {$type}{$req}",
                ];
            }
        }

        if (isset($endpoint['query_parameters']) && is_array($endpoint['query_parameters'])) {
            $q = $endpoint['query_parameters'];
            foreach (['filters' => 'filter_by', 'search' => 'find_like', 'sort' => 'sort_by'] as $key => $paramName) {
                if (isset($q[$key]) && is_array($q[$key]) && $q[$key] !== []) {
                    $query[] = [
                        'key' => $paramName,
                        'value' => '',
                        'description' => 'Allowed: ' . implode(', ', array_map('strval', array_keys($q[$key]))),
                        'disabled' => true,
                    ];
                }
            }
        }

        return $query;
    }
}
