<?php

declare(strict_types=1);

namespace Gemvc\Documentation\Tests\Unit;

use Gemvc\Documentation\ApiDocGenerator;
use Gemvc\Documentation\DocumentationHtmlResponse;
use Gemvc\Documentation\DocumentationRenderer;
use Gemvc\Documentation\OpenApiExporter;
use Gemvc\Documentation\PostmanExporter;
use Gemvc\Response\Contracts\ResponseInterface;
use PHPUnit\Framework\TestCase;

final class DocumentationPackageTest extends TestCase
{
    private string $tempDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/gemvc_doc_pkg_' . uniqid('', true);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . '/*.php') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function testGeneratesMultiFormatDocsOpenApiPostmanAndXssSafeHtml(): void
    {
        $this->writeFixture('PkgToonResp', <<<'PHP'
<?php
declare(strict_types=1);
namespace DocPkgFixture;
use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
final class PkgToonResp implements DocumentableResponseInterface {
    public static function mediaType(): string { return 'text/toon; charset=utf-8'; }
    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec {
        return new ResponseDocSpec(self::mediaType(), ResponseDocSpec::SYNTAX_TOON, "users[1]{id,name}:\n  1,Alice", 200);
    }
}
PHP);

        $this->writeFixture('PkgSseResp', <<<'PHP'
<?php
declare(strict_types=1);
namespace DocPkgFixture;
use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
final class PkgSseResp implements DocumentableResponseInterface {
    public static function mediaType(): string { return 'text/event-stream; charset=utf-8'; }
    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec {
        return new ResponseDocSpec(self::mediaType(), ResponseDocSpec::SYNTAX_SSE, "event: delta\ndata: hi\n\n", 200, ['Cache-Control' => 'no-cache'], true, false);
    }
}
PHP);

        $this->writeFixture('PkgAgentService', <<<'PHP'
<?php
declare(strict_types=1);
namespace DocPkgFixture;
/**
 * AI Agent Service
 */
class PkgAgentService {
    /**
     * @http POST
     * @description Query catalog </script><script>alert(1)</script>
     * @example /api/pkgAgentService/query
     */
    public function query(): PkgToonResp {
        $this->validateOrFail(['prompt' => 'string', '?limit' => 'int']);
        $this->validateStringOrFail(['prompt' => '2|500']);
        $this->request->sortable(['id', 'score']);
        return new PkgToonResp();
    }

    /**
     * @http GET
     * @description Stream AI tokens
     */
    public function stream(): PkgSseResp {
        $this->request->defineGetSchema(['topic' => 'string']);
        return new PkgSseResp();
    }

    private function validateOrFail(array $s): void {}
    private function validateStringOrFail(array $s): void {}
    private object $request;
}
PHP);

        $docs = (new ApiDocGenerator($this->tempDir, '/api'))->generate();

        $this->assertArrayHasKey('pkgAgentService', $docs);
        $query = $docs['pkgAgentService']['endpoints']['query'];
        $stream = $docs['pkgAgentService']['endpoints']['stream'];

        $this->assertSame('/api/pkgAgentService/query', $query['url']);
        $this->assertSame('text/toon; charset=utf-8', $query['response_media_type'] ?? null);
        $this->assertSame('toon', $query['response_syntax'] ?? null);
        $this->assertSame([
            'prompt' => ['type' => 'string (length: 2..500)', 'required' => true],
            'limit' => ['type' => 'int', 'required' => false],
        ], $query['parameters'] ?? []);
        $this->assertSame([
            'id' => ['type' => 'asc|desc', 'required' => false],
            'score' => ['type' => 'asc|desc', 'required' => false],
        ], $query['query_parameters']['sort'] ?? []);

        $this->assertSame('text/event-stream; charset=utf-8', $stream['response_media_type'] ?? null);
        $this->assertTrue($stream['response_is_streaming'] ?? false);

        // OpenAPI 3.1 export
        $openApi = OpenApiExporter::export($docs, 'Agent API', '1.0.0');
        $this->assertSame('3.1.0', $openApi['openapi']);
        $paths = $openApi['paths'];
        $this->assertIsArray($paths);
        $this->assertArrayHasKey('/api/pkgAgentService/query', $paths);
        $queryPath = $paths['/api/pkgAgentService/query'];
        $this->assertIsArray($queryPath);
        $queryPost = $queryPath['post'];
        $this->assertIsArray($queryPost);
        $queryResponses = $queryPost['responses'];
        $this->assertIsArray($queryResponses);
        $query200 = $queryResponses['200'];
        $this->assertIsArray($query200);
        $queryContent = $query200['content'];
        $this->assertIsArray($queryContent);
        $this->assertArrayHasKey('text/toon; charset=utf-8', $queryContent);

        $streamPath = $paths['/api/pkgAgentService/stream'];
        $this->assertIsArray($streamPath);
        $streamGet = $streamPath['get'];
        $this->assertIsArray($streamGet);
        $streamResponses = $streamGet['responses'];
        $this->assertIsArray($streamResponses);
        $stream200 = $streamResponses['200'];
        $this->assertIsArray($stream200);
        $streamContent = $stream200['content'];
        $this->assertIsArray($streamContent);
        $this->assertArrayHasKey('text/event-stream; charset=utf-8', $streamContent);

        // Postman 2.1 export
        $postman = PostmanExporter::export($docs, 'Agent API');
        $info = $postman['info'];
        $this->assertIsArray($info);
        $this->assertSame('Agent API', $info['name']);
        $items = $postman['item'];
        $this->assertIsArray($items);
        $this->assertCount(1, $items);

        // HTML Renderer + XSS escaping
        $htmlResp = (new DocumentationRenderer())->renderResponse($this->tempDir, 'Agent API', '/api');
        $this->assertInstanceOf(DocumentationHtmlResponse::class, $htmlResp);
        $this->assertInstanceOf(ResponseInterface::class, $htmlResp);
        $this->assertSame(200, $htmlResp->getStatusCode());
        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $htmlResp->getHtml());
        $this->assertStringContainsString('\\u003C\\/script\\u003E', $htmlResp->getHtml());
    }

    private function writeFixture(string $name, string $code): void
    {
        $path = $this->tempDir . '/' . $name . '.php';
        file_put_contents($path, $code);
        if (!class_exists('DocPkgFixture\\' . $name, false)) {
            require_once $path;
        }
    }
}
