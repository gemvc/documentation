# gemvc/documentation

Sanitization-driven **Auto-Documentation**, **OpenAPI 3.1.0**, and **Postman v2.1.0** generator for the [GEMVC](https://gemvc.de) ecosystem.

This package generates runtime API documentation. It is not the human/AI framework guide set (`gemvc/library` `docs/`). Package catalog: [ecosystem.md](https://github.com/gemvc/gemvc/blob/main/docs/guides/ecosystem.md). Library repo: [github.com/gemvc/gemvc](https://github.com/gemvc/gemvc).

## Key Features

- **Sanitization = Single Source of Truth**: automatically extracts input schemas from `definePostSchema`, `defineGetSchema`, `definePutSchema`, `definePatchSchema`, `validateOrFail`, `validatePosts`, `validateString*`, `filterable`, `findable`, and `sortable`.
- **Convention-Based `app/mockResponse/{Service}/{method}.{ext}`**: drop format-native example files (`create.json`, `page.html`, `catalog.toon`, `export.csv`, `feed.xml`, `chat.sse`, `getUser.proto`) per service folder — no `mockResponse()` boilerplate needed at the bottom of your Service classes.
- **Multi-Format Responses via `gemvc/response-contracts`**: reflects each Service method's return type (`DocumentableResponseInterface`) to automatically document **JSON**, **HTML**, **TOON**, **CSV**, **XML**, **File downloads**, **AI SSE/NDJSON Streams**, **GraphQL**, and **gRPC** with media types, streaming/binary badges, and formatted examples.
- **Built-in Exporters**:
  - `DocumentationRenderer::renderResponse()` → interactive HTML UI (`DocumentationHtmlResponse`, extending `gemvc/response-html`'s `HtmlResponse` for Apache, Nginx, FrankenPHP, and OpenSwoole)
  - `OpenApiExporter::export()` → OpenAPI 3.1.0 specification
  - `OpenApiJsonPublisher::publish()` → OpenAPI JSON for an explicit endpoint scope (`application/vnd.oai.openapi+json`)
  - `PostmanExporter::export()` → Postman Collection v2.1.0

## Installation

```bash
composer require gemvc/documentation
```

## Usage

```php
use Gemvc\Documentation\DocumentationRenderer;
use Gemvc\Response\Html\HtmlResponse;

public function document(): HtmlResponse
{
    return (new DocumentationRenderer())
        ->renderResponse('app/api', 'My API', '/api')
        ->withSecurityHeaders();
}
```

JSON publication is a separate choice. Pass only the service methods that should appear. The version argument is the API version, not the version of this package. A short consumer is `examples/publish-selected-openapi.php`.

```php
use Gemvc\Documentation\ApiDocGenerator;
use Gemvc\Documentation\OpenApiJsonPublisher;
use Gemvc\Documentation\PublicationScope;
use Gemvc\Documentation\PublishedEndpoint;

$docs = (new ApiDocGenerator('app/api', '/api'))->generate();
$json = OpenApiJsonPublisher::publish(
    $docs,
    new PublicationScope(
        new PublishedEndpoint('order', 'show'),
    ),
    'Orders',
    '2026.1',
);
```

## License

MIT
