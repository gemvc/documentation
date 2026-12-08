# gemvc/documentation

Sanitization-driven **Auto-Documentation**, **OpenAPI 3.1.0**, and **Postman v2.1.0** generator for the [GEMVC](https://gemvc.de) ecosystem.

## Key Features

- **Sanitization = Single Source of Truth**: automatically extracts input schemas from `definePostSchema`, `defineGetSchema`, `definePutSchema`, `definePatchSchema`, `validateOrFail`, `validatePosts`, `validateString*`, `filterable`, `findable`, and `sortable`.
- **Convention-Based `app/mockResponse/{Service}/{method}.{ext}`**: drop format-native example files (`create.json`, `catalog.toon`, `export.csv`, `feed.xml`, `chat.sse`, `getUser.proto`) per service folder — no `mockResponse()` boilerplate needed at the bottom of your Service classes.
- **Multi-Format Responses via `gemvc/response-contracts`**: reflects each Service method's return type (`DocumentableResponseInterface`) to automatically document **JSON**, **TOON**, **CSV**, **XML**, **HTML**, **File downloads**, **AI SSE/NDJSON Streams**, **GraphQL**, and **gRPC** with media types, streaming/binary badges, and formatted examples.
- **Built-in Exporters**:
  - `DocumentationRenderer::renderResponse()` → interactive HTML UI (`ResponseInterface`, works on Apache, Nginx, FrankenPHP, OpenSwoole)
  - `OpenApiExporter::export()` → OpenAPI 3.1.0 specification
  - `PostmanExporter::export()` → Postman Collection v2.1.0

## Installation

```bash
composer require gemvc/documentation
```

## Usage

```php
use Gemvc\Documentation\DocumentationHtmlResponse;
use Gemvc\Documentation\DocumentationRenderer;

public function document(): DocumentationHtmlResponse
{
    return (new DocumentationRenderer())->renderResponse('app/api', 'My API', '/api');
}
```

## License

MIT
