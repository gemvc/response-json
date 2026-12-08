# gemvc/response-json

Default structured JSON HTTP response package for the [GEMVC](https://gemvc.de) framework ecosystem, implementing [`gemvc/response-contracts`](https://github.com/gemvc/response-contracts).

## Features

- Implements `ResponseInterface` across Apache, Nginx PHP-FPM, FrankenPHP, and OpenSwoole (never calls `die()`/`exit()`).
- Implements `DocumentableResponseInterface` for automatic JSON documentation and Postman/OpenAPI examples.
- Canonical GEMVC JSON envelope (`response_code`, `message`, `count`, `service_message`, `data`) including `209` (`updated`) and `210` (`deleted`) conventions.
- Fluent custom headers (`withHeader()`, `withHeaders()`) including multi-value headers (e.g. `Set-Cookie`) and explicit pretty-print toggle (`withPrettyPrint()`).
- Excludes internal `_apm_*` properties from JSON serialization.

## Installation

```bash
composer require gemvc/response-json
```

## Usage

```php
use Gemvc\Response\Json\JsonResponse;

$response = (new JsonResponse())
    ->withHeader('X-Request-Id', 'req-123')
    ->created(['id' => 42], 1, 'User created');
```

## Quality

```bash
composer phpstan   # PHPStan Level 9
composer test      # PHPUnit
```

## License

MIT
