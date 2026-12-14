<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

/**
 * Publishes OpenAPI JSON for an explicit {@see PublicationScope}.
 *
 * The document is {@see OpenApiExporter} output for the selected endpoints only.
 * Paths, operation ids, schemas, and security declarations are not rewritten.
 * `servers` is copied as data. This class does not fetch it and does not resolve `$ref`.
 * `$version` is the API version written to `info.version`, not a package version.
 * The root `openapi` field must be `3.x.y` and at most 64 bytes.
 *
 * The media type is `application/vnd.oai.openapi+json`.
 */
final class OpenApiJsonPublisher
{
    public const MEDIA_TYPE = 'application/vnd.oai.openapi+json';

    /**
     * @param array<string, array<string, mixed>> $docs Output of {@see ApiDocGenerator::generate()} or the same shape
     */
    public static function publish(
        array $docs,
        PublicationScope $scope,
        string $title = 'GEMVC API Documentation',
        string $version = '1.0.0',
        string $serverUrl = '/',
    ): string {
        try {
            $json = json_encode(
                self::encodeDocument(self::document($docs, $scope, $title, $version, $serverUrl)),
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            );
        } catch (\JsonException $exception) {
            throw new OpenApiPublicationException('OpenAPI metadata could not be encoded as JSON.', 0, $exception);
        }

        return $json;
    }

    /**
     * @param array<string, array<string, mixed>> $docs
     * @return array<string, mixed>
     */
    public static function document(
        array $docs,
        PublicationScope $scope,
        string $title = 'GEMVC API Documentation',
        string $version = '1.0.0',
        string $serverUrl = '/',
    ): array {
        $document = OpenApiExporter::export(self::select($docs, $scope), $title, $version, $serverUrl);
        $openapi = $document['openapi'] ?? null;
        $info = $document['info'] ?? null;
        $paths = $document['paths'] ?? null;
        if (
            !is_string($openapi)
            || strlen($openapi) > 64
            || preg_match('/\A3\.[0-9]+\.[0-9]+\z/', $openapi) !== 1
            || !is_array($info)
            || array_is_list($info)
            || !is_array($paths)
        ) {
            throw new OpenApiPublicationException('OpenAPI JSON root must contain openapi 3.x.y, an info object, and paths.');
        }

        return $document;
    }

    /**
     * @param array<string, array<string, mixed>> $docs
     * @return array<string, array<string, mixed>>
     */
    public static function select(array $docs, PublicationScope $scope): array
    {
        $selected = [];
        foreach ($scope->endpoints as $endpoint) {
            $serviceDoc = $docs[$endpoint->service] ?? null;
            if (!is_array($serviceDoc)) {
                throw new OpenApiPublicationException('Publication scope names a service that is not in the documentation metadata: ' . $endpoint->service . '.');
            }
            $endpoints = $serviceDoc['endpoints'] ?? null;
            if (!is_array($endpoints) || !isset($endpoints[$endpoint->method]) || !is_array($endpoints[$endpoint->method])) {
                throw new OpenApiPublicationException('Publication scope names an endpoint that is not in the documentation metadata: ' . $endpoint->service . '.' . $endpoint->method . '.');
            }
            if (!isset($selected[$endpoint->service])) {
                $description = $serviceDoc['description'] ?? '';
                $selected[$endpoint->service] = [
                    'description' => is_string($description) ? $description : '',
                    'endpoints' => [],
                ];
            }
            $selected[$endpoint->service]['endpoints'][$endpoint->method] = $endpoints[$endpoint->method];
        }

        return $selected;
    }

    /**
     * An empty path map is a JSON object. `json_encode` would otherwise emit `[]`.
     *
     * @param array<string, mixed> $document
     * @return array<string, mixed>
     */
    private static function encodeDocument(array $document): array
    {
        if (($document['paths'] ?? null) === []) {
            $document['paths'] = new \stdClass();
        }

        return $document;
    }
}
