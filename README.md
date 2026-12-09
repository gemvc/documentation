# gemvc/documentation

Sanitization-driven **Auto-Documentation**, **OpenAPI 3.1.0**, and **Postman v2.1.0** generator for the [GEMVC](https://gemvc.de) ecosystem.

## Key Features

- **Sanitization = Single Source of Truth**: automatically extracts input schemas from `definePostSchema`, `defineGetSchema`, `definePutSchema`, `definePatchSchema`, `validateOrFail`, `validatePosts`, `validateString*`, `filterable`, `findable`, and `sortable`.
- **Convention-Based `app/mockResponse/{Service}/{method}.{ext}`**: drop format-native example files (`create.json`, `page.html`, `catalog.toon`, `export.csv`, `feed.xml`, `chat.sse`, `getUser.proto`) per service folder — no `mockResponse()` boilerplate needed at the bottom of your Service classes.
- **Multi-Format Responses via `gemvc/response-contracts`**: reflects each Service method's return type (`DocumentableResponseInterface`) to automatically document **JSON**, **HTML**, **TOON**, **CSV**, **XML**, **File downloads**, **AI SSE/NDJSON Streams**, **GraphQL**, and **gRPC** with media types, streaming/binary badges, and formatted examples.
- **Built-in Exporters**:
  - `DocumentationRenderer::renderResponse()` → interactive HTML UI (`DocumentationHtmlResponse`, extending `gemvc/response-html`'s `HtmlResponse` for Apache, Nginx, FrankenPHP, and OpenSwoole)
  - `OpenApiExporter::export()` → OpenAPI 3.1.0 specification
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

## GEMVC Ecosystem Packages

`gemvc/documentation` is part of the modular [GEMVC](https://github.com/gemvc) Composer ecosystem:

### Core Framework
| Package | Role |
|---------|------|
| [`gemvc/library`](https://github.com/gemvc/gemvc) | Core 4-layer REST microservice framework (`ApiService`, `Controller`, `Model`, `Table`/`ViewTable`, JWT, RateLimiter, multi-runtime bootstraps) |

### Response Contracts & Pluggable Responses
| Package | Status | Role |
|---------|--------|------|
| [`gemvc/response-contracts`](https://github.com/gemvc/response-contracts) | Core | Zero-dependency `ResponseInterface`, `DocumentableResponseInterface`, and `ResponseDocSpec` |
| [`gemvc/response-json`](https://github.com/gemvc/response-json) | Core | Default structured JSON HTTP response (`Gemvc\Response\Json\JsonResponse`) |
| [`gemvc/response-html`](https://github.com/gemvc/response-html) | Optional | HTML web page response with zero-dependency XSS-safe `TemplateEngine`, layouts (`@extends`/`@section`/`@yield`), partials, isolated `.php` views, and fluent data injection (`with()`/`withData()`/`withLayout()`) |
| [`gemvc/response-toon`](https://github.com/gemvc/response-toon) | Optional | **TOON** (Token-Oriented Object Notation) compact response format for LLM / AI agents (`text/toon`) |
| [`gemvc/response-file`](https://github.com/gemvc/response-file) | Optional | File downloads & inline streaming (chunked SAPI + OpenSwoole zero-copy `sendfile()`) |
| [`gemvc/response-csv`](https://github.com/gemvc/response-csv) | Optional | RFC 4180 CSV export response with optional Excel UTF-8 BOM |
| [`gemvc/response-xml`](https://github.com/gemvc/response-xml) | Optional | DOM-safe XML HTTP response |
| [`gemvc/response-ai`](https://github.com/gemvc/response-ai) | Optional | AI Streaming (`text/event-stream` SSE & `application/x-ndjson`) across Apache, Nginx, FrankenPHP, and OpenSwoole |
| [`gemvc/response-grpc`](https://github.com/gemvc/response-grpc) | Optional | gRPC HTTP/2 5-byte length-prefixed Protobuf response with `grpc-status` / `grpc-message` trailers |

### Auto-Documentation
| Package | Status | Role |
|---------|--------|------|
| [`gemvc/documentation`](https://github.com/gemvc/documentation) | Optional | Sanitization-driven Auto-Documentation, **OpenAPI 3.1.0**, **Postman v2.1.0**, and interactive HTML renderer (this package) |

### Database Connections
| Package | Status | Role |
|---------|--------|------|
| [`gemvc/connection-contracts`](https://github.com/gemvc/connection-contracts) | Core | Framework-agnostic database connection & manager interfaces (`ConnectionInterface`, `ConnectionManagerInterface`) |
| [`gemvc/connection-pdo`](https://github.com/gemvc/connection-pdo) | Core | PDO connection manager for Apache, Nginx PHP-FPM, FrankenPHP, and CLI (MySQL, PostgreSQL, SQLite) |
| [`gemvc/connection-openswoole`](https://github.com/gemvc/connection-openswoole) | Core | Coroutine-safe OpenSwoole connection pooling (powered internally by Hyperf pool) |

### Utilities, HTTP Client & APM
| Package | Status | Role |
|---------|--------|------|
| [`gemvc/helper`](https://github.com/gemvc/helper) | Core | `TypeChecker` schema types, `CryptHelper` (Argon2i), `ProjectHelper`, `FileHelper`, `ImageHelper` |
| [`gemvc/http-client`](https://github.com/gemvc/http-client) | Core | Sync & async outbound HTTP client powering `ApiCall`, `AsyncApiCall`, and `ServiceCall` |
| [`gemvc/apm-contracts`](https://github.com/gemvc/apm-contracts) | Core | Pluggable APM contracts (`ApmInterface`, `ApmFactory`) |
| [`gemvc/apm-tracekit`](https://github.com/gemvc/apm-tracekit) | Core | OTLP-style distributed tracing provider for GEMVC |

### CLI & Developer Tooling
| Package | Status | Role |
|---------|--------|------|
| [`gemvc/cli-base`](https://github.com/gemvc/cli-base) | Core | CLI command base, colors, filesystem helpers, and codegen abstracts |
| [`gemvc/cli-dev`](https://github.com/gemvc/cli-dev) | Dev (`--dev`) | Code generation (`create:crud|service|controller|model|table`), DB introspection, and admin CLI commands |
| [`gemvc/dev-ui`](https://github.com/gemvc/dev-ui) | Dev (`--dev`) | Optional development SPA, Assistant, and Monitoring UI |

## License

MIT
