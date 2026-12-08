<?php

declare(strict_types=1);

namespace Gemvc\Documentation;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Sanitization-driven Auto-Documentation generator for GEMVC API services.
 *
 * Input schemas are extracted directly from runtime sanitization/validation calls
 * (`definePostSchema`, `defineGetSchema`, `definePutSchema`, `definePatchSchema`,
 * `validateOrFail`, `validatePosts`, `validateStringPosts`, `validateStringOrFail`,
 * `filterable`, `findable`, `sortable`).
 *
 * Output formats are resolved dynamically via {@see DocumentableResponseInterface}
 * on each service method's declared return type (JSON, TOON, CSV, XML, HTML, File,
 * AI SSE/NDJSON Streaming, GraphQL, gRPC).
 *
 * @phpstan-type ParamRule array{type: string, required: bool}
 * @phpstan-type EndpointDoc array{
 *     method: string,
 *     url: string,
 *     description: string,
 *     example: string,
 *     parameters?: array<string, ParamRule>,
 *     get_parameters?: array<string, ParamRule>,
 *     urlparams?: array<string, ParamRule>,
 *     query_parameters?: array{filters: array<string, ParamRule>, sort: array<string, ParamRule>, search: array<string, ParamRule>},
 *     response?: string,
 *     response_media_type?: string,
 *     response_syntax?: string,
 *     response_status_code?: int,
 *     response_is_streaming?: bool,
 *     response_is_binary?: bool,
 *     response_headers?: array<string, string>
 * }
 * @phpstan-type ServiceDoc array{description: string, endpoints: array<string, EndpointDoc>}
 */
final class ApiDocGenerator
{
    /**
     * Framework base service classes whose own public helper methods are never HTTP endpoints.
     *
     * @var list<string>
     */
    private const FRAMEWORK_SERVICE_CLASSES = [
        'Gemvc\\Core\\ApiService',
        'Gemvc\\Core\\ProtectedApiService',
        'Gemvc\\Core\\SwooleApiService',
        'Gemvc\\Core\\ProtectedSwooleApiService',
    ];

    /** @var array<string, ServiceDoc> */
    private array $docs = [];
    private string $apiPath;
    private string $urlPrefix;
    private string $mockResponsePath;

    public function __construct(string $apiPath = 'app/api', string $urlPrefix = '', ?string $mockResponsePath = null)
    {
        if (!is_dir($apiPath)) {
            throw new \RuntimeException(sprintf('API directory "%s" does not exist', $apiPath));
        }

        $this->apiPath = $apiPath;
        $this->urlPrefix = rtrim($urlPrefix, '/');
        $this->mockResponsePath = $mockResponsePath ?? (dirname($apiPath) . DIRECTORY_SEPARATOR . 'mockResponse');
    }

    /**
     * @return array<string, ServiceDoc>
     */
    public function generate(): array
    {
        $this->docs = [];
        foreach ($this->scanApiDirectory() as $file) {
            $this->processApiClass($file);
        }

        return $this->docs;
    }

    /**
     * @return list<string>
     */
    private function scanApiDirectory(): array
    {
        try {
            $files = [];
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->apiPath)
            );

            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }

            sort($files);
            return $files;
        } catch (\UnexpectedValueException $e) {
            throw new \RuntimeException(sprintf('Failed to scan API directory: %s', $e->getMessage()));
        }
    }

    private function processApiClass(string $filePath): void
    {
        $className = $this->getClassNameFromFile($filePath);
        if ($className === null || !class_exists($className)) {
            return;
        }

        $reflection = new ReflectionClass($className);
        if ($reflection->isAbstract() || $reflection->isInterface() || $reflection->isTrait()) {
            return;
        }

        if ($this->isHidden($reflection)) {
            return;
        }

        $endpoints = $this->getEndpoints($reflection);
        if ($endpoints === []) {
            return;
        }

        $endpointName = lcfirst($reflection->getShortName());
        $this->docs[$endpointName] = [
            'description' => $this->formatDocComment($reflection->getDocComment() ?: null),
            'endpoints' => $endpoints,
        ];
    }

    /**
     * @param ReflectionClass<object> $reflection
     */
    private function isHidden(ReflectionClass $reflection): bool
    {
        $doc = $reflection->getDocComment();
        return is_string($doc) && str_contains($doc, '@hidden');
    }

    private function getClassNameFromFile(string $filePath): ?string
    {
        $content = (string) file_get_contents($filePath);
        if (!preg_match('/namespace\s+(.+?);/s', $content, $matches)) {
            return null;
        }

        return trim($matches[1]) . '\\' . basename($filePath, '.php');
    }

    /**
     * @param ReflectionClass<object> $reflection
     * @return array<string, EndpointDoc>
     */
    private function getEndpoints(ReflectionClass $reflection): array
    {
        $endpoints = [];
        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->isStatic() || str_starts_with($method->getName(), '__')) {
                continue;
            }
            if ($method->getNumberOfRequiredParameters() > 0) {
                continue;
            }
            if (in_array($method->getDeclaringClass()->getName(), self::FRAMEWORK_SERVICE_CLASSES, true)) {
                continue;
            }
            $doc = $method->getDocComment();
            if (is_string($doc) && str_contains($doc, '@hidden')) {
                continue;
            }

            $endpoints[$method->getName()] = $this->getMethodDetails($method, $reflection);
        }

        return $endpoints;
    }

    /**
     * @param ReflectionClass<object> $class
     * @return EndpointDoc
     */
    private function getMethodDetails(ReflectionMethod $method, ReflectionClass $class): array
    {
        $baseUrl = lcfirst($class->getShortName());
        $url = $this->urlPrefix . '/' . $baseUrl . '/' . $method->getName();

        $details = [
            'method' => $this->getHttpMethodFromDoc($method),
            'url' => $url,
            'description' => $this->extractTag($method, 'description') ?: 'No description available',
            'example' => $this->extractTag($method, 'example') ?: 'No example documented by developer',
        ];

        $docComment = $method->getDocComment();
        if (is_string($docComment)) {
            $urlParams = [];
            if (preg_match('/@urlparams\s+(.+)$/m', $docComment, $matches)) {
                $urlParams = $this->parseUrlParams($matches[1]);
            }
            if (preg_match_all('/@parameter\s+(\w+)\s+(\w+)\s+(required|optional)/', $docComment, $matches)) {
                for ($i = 0; $i < count($matches[1]); $i++) {
                    $urlParams[$matches[1][$i]] = [
                        'type' => $matches[2][$i],
                        'required' => $matches[3][$i] === 'required',
                    ];
                }
            }
            if ($urlParams !== []) {
                $details['urlparams'] = $urlParams;
            }
        }

        $methodFile = $method->getFileName();
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();
        if ($methodFile !== false && $startLine !== false && $endLine !== false) {
            $lines = explode("\n", (string) file_get_contents($methodFile));
            $methodContent = implode("\n", array_slice($lines, $startLine - 1, $endLine - $startLine + 1));

            $bodyParams = $this->extractBodyParameters($methodContent);
            if ($bodyParams !== []) {
                $details['parameters'] = $bodyParams;
            }

            if (preg_match('/defineGetSchema\(\s*\[\s*(.*?)\s*\]\s*\)/s', $methodContent, $matches)) {
                $getParams = $this->parseValidationRules($matches[1]);
                if ($getParams !== []) {
                    $details['get_parameters'] = $getParams;
                }
            }

            $queryParams = $this->parseQueryParameters($methodContent);
            if ($queryParams['filters'] !== [] || $queryParams['sort'] !== [] || $queryParams['search'] !== []) {
                $details['query_parameters'] = $queryParams;
            }
        }

        $defaultSpec = $this->resolveDocumentableResponseSpec($method, []);
        $preferredSyntax = $defaultSpec?->syntaxHint;

        $mockFile = MockResponseFileLoader::load(
            $this->mockResponsePath,
            $class->getShortName(),
            $method->getName(),
            $preferredSyntax,
        );

        if ($mockFile !== null) {
            $filePayload = $mockFile['extension'] === 'json'
                ? (json_decode($mockFile['content'], true) ?? $mockFile['content'])
                : $mockFile['content'];

            $spec = $this->resolveDocumentableResponseSpec($method, $filePayload);
            if ($spec !== null) {
                $details['response'] = $spec->exampleBody;
                $details['response_media_type'] = $spec->mediaType;
                $details['response_syntax'] = $spec->syntaxHint;
                $details['response_status_code'] = $spec->statusCode;
                $details['response_is_streaming'] = $spec->isStreaming;
                $details['response_is_binary'] = $spec->isBinary;
                if ($spec->headers !== []) {
                    $details['response_headers'] = $spec->headers;
                }
            } else {
                $details['response'] = $mockFile['content'];
                $details['response_syntax'] = $mockFile['extension'];
                $details['response_media_type'] = $mockFile['extension'] === 'json' ? 'application/json' : 'text/plain';
            }

            return $details;
        }

        $mockData = $this->resolveLegacyMockData($class, $method->getName());
        $spec = ($mockData instanceof ResponseDocSpec)
            ? $mockData
            : $this->resolveDocumentableResponseSpec($method, $mockData);

        if ($spec !== null) {
            $details['response'] = $spec->exampleBody;
            $details['response_media_type'] = $spec->mediaType;
            $details['response_syntax'] = $spec->syntaxHint;
            $details['response_status_code'] = $spec->statusCode;
            $details['response_is_streaming'] = $spec->isStreaming;
            $details['response_is_binary'] = $spec->isBinary;
            if ($spec->headers !== []) {
                $details['response_headers'] = $spec->headers;
            }
        } elseif (is_array($mockData) && $mockData !== []) {
            $encoded = json_encode($mockData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $details['response'] = is_string($encoded) ? $encoded : '{}';
            $details['response_media_type'] = 'application/json';
            $details['response_syntax'] = ResponseDocSpec::SYNTAX_JSON;
        }

        return $details;
    }

    /**
     * Invoke legacy `mockResponse()` when present, emitting `E_USER_DEPRECATED` if overridden in user service class.
     *
     * @param ReflectionClass<object> $class
     */
    private function resolveLegacyMockData(ReflectionClass $class, string $methodName): mixed
    {
        if (!$class->hasMethod('mockResponse')) {
            return [];
        }

        $mockMethod = $class->getMethod('mockResponse');
        $declaring = $mockMethod->getDeclaringClass()->getName();
        if (!in_array($declaring, self::FRAMEWORK_SERVICE_CLASSES, true)) {
            @trigger_error(
                sprintf(
                    '%s::mockResponse() is deprecated since GEMVC 5.21.0 and will be removed in 6.0.0; place a mock file in app/mockResponse/%s/%s.{ext} instead.',
                    $declaring,
                    $class->getShortName(),
                    $methodName,
                ),
                E_USER_DEPRECATED,
            );
        }

        return $mockMethod->isStatic() ? $mockMethod->invoke(null, $methodName) : [];
    }

    private function resolveDocumentableResponseSpec(ReflectionMethod $method, mixed $example): ?ResponseDocSpec
    {
        if ($example instanceof ResponseDocSpec) {
            return $example;
        }

        $returnType = $method->getReturnType();
        if (!($returnType instanceof ReflectionNamedType) || $returnType->isBuiltin()) {
            return null;
        }

        $typeName = $returnType->getName();
        if (!class_exists($typeName) || !is_subclass_of($typeName, DocumentableResponseInterface::class)) {
            return null;
        }

        return $typeName::documentExample($example);
    }

    /**
     * @return array<string, ParamRule>
     */
    private function extractBodyParameters(string $methodContent): array
    {
        $parameters = [];

        if (preg_match_all('/(?:definePostSchema|definePutSchema|definePatchSchema|validateOrFail|validatePosts)\(\s*\[\s*(.*?)\s*\]\s*\)/s', $methodContent, $allMatches)) {
            foreach ($allMatches[1] as $rawRules) {
                foreach ($this->parseValidationRules($rawRules) as $name => $rule) {
                    $parameters[$name] = $rule;
                }
            }
        }

        if (preg_match_all('/(?:validateStringPosts|validateStringOrFail)\(\s*\[\s*(.*?)\s*\]\s*\)/s', $methodContent, $lengthMatches)) {
            foreach ($lengthMatches[1] as $rawLengthRules) {
                foreach ($this->parseValidationRules($rawLengthRules) as $name => $constraint) {
                    $suffix = $this->formatLengthConstraint($constraint['type']);
                    if (isset($parameters[$name])) {
                        if ($suffix !== '' && !str_contains($parameters[$name]['type'], $suffix)) {
                            $parameters[$name]['type'] .= ' ' . $suffix;
                        }
                    } else {
                        $parameters[$name] = [
                            'type' => $suffix !== '' ? 'string ' . $suffix : 'string',
                            'required' => false,
                        ];
                    }
                }
            }
        }

        return $parameters;
    }

    private function formatLengthConstraint(string $constraint): string
    {
        if (!str_contains($constraint, '|')) {
            return '';
        }

        [$min, $max] = explode('|', $constraint, 2);
        $min = trim($min);
        $max = trim($max);

        if ($min !== '' && $max !== '') {
            return "(length: {$min}..{$max})";
        }
        if ($min !== '') {
            return "(min: {$min})";
        }
        if ($max !== '') {
            return "(max: {$max})";
        }

        return '';
    }

    private function getHttpMethodFromDoc(ReflectionMethod $method): string
    {
        $doc = $method->getDocComment();
        if (is_string($doc) && preg_match('/@http\s+(GET|POST|PUT|DELETE|PATCH)/i', $doc, $matches)) {
            return strtoupper($matches[1]);
        }
        return 'POST';
    }

    private function extractTag(ReflectionMethod $method, string $tag): string
    {
        $doc = $method->getDocComment();
        if (is_string($doc) && preg_match('/@' . preg_quote($tag, '/') . '\s+([^\n@]+)/', $doc, $matches)) {
            return trim($matches[1]);
        }
        return '';
    }

    /**
     * @return array<string, ParamRule>
     */
    private function parseValidationRules(string $rules): array
    {
        $parameters = [];
        preg_match_all("/['\"]([^'\"]+)['\"]\\s*=>\\s*['\"]([^'\"]*)['\"]/", $rules, $matches);
        for ($i = 0; $i < count($matches[1]); $i++) {
            $name = $matches[1][$i];
            $required = !str_starts_with($name, '?');
            $parameters[ltrim($name, '?')] = [
                'type' => $matches[2][$i],
                'required' => $required,
            ];
        }
        return $parameters;
    }

    /**
     * @return array{filters: array<string, ParamRule>, sort: array<string, ParamRule>, search: array<string, ParamRule>}
     */
    private function parseQueryParameters(string $content): array
    {
        $params = [
            'filters' => [],
            'sort' => [],
            'search' => [],
        ];

        if (preg_match('/filterable\(\s*\[\s*(.*?)\s*\]\s*\)/s', $content, $matches)) {
            $params['filters'] = $this->parseOptionalRules($matches[1]);
        }

        if (preg_match('/sortable\(\s*\[\s*(.*?)\s*\]\s*\)/s', $content, $matches)) {
            $params['sort'] = $this->parseSortableParameters($matches[1]);
        }

        if (preg_match('/findable\(\s*\[\s*(.*?)\s*\]\s*\)/s', $content, $matches)) {
            $params['search'] = $this->parseOptionalRules($matches[1]);
        }

        return $params;
    }

    /**
     * @return array<string, ParamRule>
     */
    private function parseSortableParameters(string $rules): array
    {
        $assoc = $this->parseOptionalRules($rules);
        if ($assoc !== []) {
            return $assoc;
        }

        $parameters = [];
        preg_match_all("/['\"]([^'\"]+)['\"]/", $rules, $matches);
        foreach ($matches[1] as $field) {
            $name = ltrim(trim($field), '?');
            if ($name !== '') {
                $parameters[$name] = ['type' => 'asc|desc', 'required' => false];
            }
        }
        return $parameters;
    }

    /**
     * @return array<string, ParamRule>
     */
    private function parseOptionalRules(string $rules): array
    {
        $parameters = [];
        preg_match_all("/['\"]([^'\"]+)['\"]\\s*=>\\s*['\"]([^'\"]+)['\"]/", $rules, $matches);
        for ($i = 0; $i < count($matches[1]); $i++) {
            $parameters[ltrim($matches[1][$i], '?')] = [
                'type' => $matches[2][$i],
                'required' => false,
            ];
        }
        return $parameters;
    }

    /**
     * @return array<string, ParamRule>
     */
    private function parseUrlParams(string $params): array
    {
        $parameters = [];
        foreach (explode(',', $params) as $part) {
            if (preg_match('/(\?)?([^=]+)=(\w+)/', trim($part), $matches)) {
                $parameters[trim($matches[2])] = [
                    'type' => trim($matches[3]),
                    'required' => $matches[1] === '',
                ];
            }
        }
        return $parameters;
    }

    private function formatDocComment(?string $docComment): string
    {
        if ($docComment === null) {
            return '';
        }
        $clean = preg_replace('/^\s*\/\*+\s*|^\s*\*+\/\s*|^\s*\*\s*/m', '', $docComment);
        return trim($clean ?? '');
    }
}
