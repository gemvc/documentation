<?php

declare(strict_types=1);

namespace Gemvc\Documentation\Tests\Unit;

use Gemvc\Documentation\OpenApiExporter;
use Gemvc\Documentation\OpenApiJsonPublisher;
use Gemvc\Documentation\OpenApiPublicationException;
use Gemvc\Documentation\PostmanExporter;
use Gemvc\Documentation\PublicationScope;
use Gemvc\Documentation\PublishedEndpoint;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OpenApiJsonPublicationTest extends TestCase
{
    public function testPublishesOnlyTheApprovedEndpoint(): void
    {
        $json = OpenApiJsonPublisher::publish(
            self::metadata(),
            new PublicationScope(new PublishedEndpoint('catalog', 'list')),
            'Catalog API',
            '2026.1',
        );
        $document = json_decode($json, true, 64, JSON_THROW_ON_ERROR);

        self::assertIsArray($document);
        self::assertSame('3.1.0', $document['openapi']);
        self::assertSame('2026.1', $document['info']['version']);
        self::assertSame(OpenApiJsonPublisher::MEDIA_TYPE, 'application/vnd.oai.openapi+json');
        self::assertArrayHasKey('/catalog/list', $document['paths']);
        self::assertArrayNotHasKey('/catalog/adminReset', $document['paths']);
        self::assertStringContainsString('P91_APPROVED_LIST_DESCRIPTION', $json);
        self::assertStringContainsString('P91_APPROVED_LIST_EXAMPLE', $json);
        self::assertStringContainsString('approvedLimit', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_DESCRIPTION', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_EXAMPLE', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_SCHEMA_secretResetToken', $json);
        self::assertStringNotContainsString('/catalog/adminReset', $json);
        self::assertSame('catalog_list', $document['paths']['/catalog/list']['get']['operationId']);
        self::assertArrayNotHasKey('security', $document);
        self::assertSame($json, OpenApiJsonPublisher::publish(
            self::metadata(),
            new PublicationScope(new PublishedEndpoint('catalog', 'list')),
            'Catalog API',
            '2026.1',
        ));
    }

    public function testScopeOrderIsDeterministicAndDoesNotRewriteTheExporter(): void
    {
        $scope = new PublicationScope(
            new PublishedEndpoint('catalog', 'adminReset'),
            new PublishedEndpoint('catalog', 'list'),
        );
        $selected = OpenApiJsonPublisher::select(self::metadata(), $scope);
        $exported = OpenApiExporter::export($selected, 'Catalog API', '2026.1');
        $published = OpenApiJsonPublisher::document(self::metadata(), $scope, 'Catalog API', '2026.1');

        self::assertSame($exported, $published);
        $paths = $published['paths'];
        self::assertIsArray($paths);
        self::assertSame(
            ['/catalog/adminReset', '/catalog/list'],
            array_keys($paths),
        );

        $reversed = OpenApiJsonPublisher::document(
            self::metadata(),
            new PublicationScope(
                new PublishedEndpoint('catalog', 'list'),
                new PublishedEndpoint('catalog', 'adminReset'),
            ),
            'Catalog API',
            '2026.1',
        );
        $reversedPaths = $reversed['paths'];
        self::assertIsArray($reversedPaths);
        self::assertSame(['/catalog/list', '/catalog/adminReset'], array_keys($reversedPaths));
        self::assertNotSame(
            OpenApiJsonPublisher::publish(self::metadata(), $scope, 'Catalog API', '2026.1'),
            OpenApiJsonPublisher::publish(
                self::metadata(),
                new PublicationScope(
                    new PublishedEndpoint('catalog', 'list'),
                    new PublishedEndpoint('catalog', 'adminReset'),
                ),
                'Catalog API',
                '2026.1',
            ),
        );
    }

    public function testEmptyScopePublishesNoOperations(): void
    {
        $json = OpenApiJsonPublisher::publish(self::metadata(), new PublicationScope(), 'Catalog API', '2026.1');

        self::assertStringContainsString('"paths":{}', $json);
        self::assertStringNotContainsString('adminReset', $json);
        self::assertStringNotContainsString('/catalog/list', $json);
        self::assertStringNotContainsString('P91_APPROVED_LIST_DESCRIPTION', $json);
        self::assertStringNotContainsString('P91_APPROVED_LIST_EXAMPLE', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_DESCRIPTION', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_EXAMPLE', $json);
        self::assertStringNotContainsString('P91_UNAPPROVED_SCHEMA_secretResetToken', $json);
    }

    public function testUnapprovedAndDuplicateScopesFail(): void
    {
        $this->expectException(OpenApiPublicationException::class);
        OpenApiJsonPublisher::publish(
            self::metadata(),
            new PublicationScope(new PublishedEndpoint('catalog', 'missing')),
            'Catalog API',
            '2026.1',
        );
    }

    public function testDuplicateScopeEntryFails(): void
    {
        $this->expectException(OpenApiPublicationException::class);
        new PublicationScope(
            new PublishedEndpoint('catalog', 'list'),
            new PublishedEndpoint('catalog', 'list'),
        );
    }

    public function testSerializationFailureDoesNotEmitPartialJson(): void
    {
        $docs = self::metadata();
        $catalog = $docs['catalog'];
        $endpoints = $catalog['endpoints'];
        self::assertIsArray($endpoints);
        $list = $endpoints['list'];
        self::assertIsArray($list);
        $list['response'] = INF;
        $endpoints['list'] = $list;
        $catalog['endpoints'] = $endpoints;
        $docs['catalog'] = $catalog;

        $this->expectException(OpenApiPublicationException::class);
        OpenApiJsonPublisher::publish(
            $docs,
            new PublicationScope(new PublishedEndpoint('catalog', 'list')),
            'Catalog API',
            '2026.1',
        );
    }

    public function testExistingExportersStillSeeTheFullMetadata(): void
    {
        $openApi = OpenApiExporter::export(self::metadata(), 'Catalog API', '1.0.0');
        $postman = PostmanExporter::export(self::metadata(), 'Catalog API');

        self::assertSame('3.1.0', $openApi['openapi']);
        $paths = $openApi['paths'];
        self::assertIsArray($paths);
        self::assertArrayHasKey('/catalog/list', $paths);
        self::assertArrayHasKey('/catalog/adminReset', $paths);
        $items = $postman['item'];
        self::assertIsArray($items);
        self::assertCount(1, $items);
    }

    #[DataProvider('controlIdentifiers')]
    public function testPublicationIdentifiersRejectControlCharacters(string $service, string $method): void
    {
        $this->expectException(OpenApiPublicationException::class);
        new PublishedEndpoint($service, $method);
    }

    /** @return array<string, array{string, string}> */
    public static function controlIdentifiers(): array
    {
        return [
            'service newline' => ["catalog\n", 'list'],
            'service carriage return' => ["catalog\r", 'list'],
            'service nul' => ["catalog\0", 'list'],
            'method newline' => ['catalog', "list\n"],
            'method carriage return' => ['catalog', "list\r"],
            'method nul' => ['catalog', "list\0"],
        ];
    }

    public function testPackageDoesNotRequireLibraryOrMesh(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/composer.json'), true);
        self::assertIsArray($composer);
        $require = $composer['require'];
        self::assertIsArray($require);
        self::assertArrayNotHasKey('gemvc/library', $require);
        self::assertArrayNotHasKey('gemvc/mesh-contracts', $require);
        self::assertArrayNotHasKey('gemvc/mesh-docs', $require);
    }

    /** @return array<string, array<string, mixed>> */
    private static function metadata(): array
    {
        return [
            'catalog' => [
                'description' => 'Catalog',
                'endpoints' => [
                    'list' => [
                        'method' => 'GET',
                        'url' => '/catalog/list',
                        'description' => 'P91_APPROVED_LIST_DESCRIPTION',
                        'response' => 'P91_APPROVED_LIST_EXAMPLE',
                        'parameters' => [
                            'approvedLimit' => ['type' => 'int', 'required' => false],
                        ],
                    ],
                    'adminReset' => [
                        'method' => 'POST',
                        'url' => '/catalog/adminReset',
                        'description' => 'P91_UNAPPROVED_DESCRIPTION',
                        'response' => 'P91_UNAPPROVED_EXAMPLE',
                        'parameters' => [
                            'P91_UNAPPROVED_SCHEMA_secretResetToken' => ['type' => 'string', 'required' => true],
                        ],
                    ],
                ],
            ],
        ];
    }
}
