<?php

declare(strict_types=1);

namespace Gemvc\Response\Json;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;

/**
 * Default structured JSON HTTP response for the GEMVC ecosystem.
 *
 * Implements {@see ResponseInterface} (Apache, Nginx PHP-FPM, FrankenPHP, OpenSwoole)
 * and {@see DocumentableResponseInterface} (auto-documentation & Postman/OpenAPI examples).
 */
class JsonResponse implements ResponseInterface, DocumentableResponseInterface, \JsonSerializable
{
    public string|false $json_response = false;
    public int $response_code = 200;
    public string $message = 'OK';
    public ?int $count = null;
    public ?string $service_message = null;
    public mixed $data = null;

    /**
     * APM span reference (ignored by JSON serialization).
     *
     * @var array<string, mixed>
     */
    public array $_apm_span = [];

    /** Model name for APM (ignored by JSON serialization). */
    public ?string $_apm_model_name = null;

    /** Method name for APM (ignored by JSON serialization). */
    public ?string $_apm_method_name = null;

    /** @var array<string, string|list<string>> */
    protected array $headers = ['Content-Type' => 'application/json'];

    protected ?bool $prettyPrint = null;

    public function __construct()
    {
        $this->data = null;
    }

    /**
     * Add or replace a response header.
     *
     * @param string $name Header name
     * @param string|list<string> $value Header value or list of values (e.g. multiple Set-Cookie entries)
     */
    public function withHeader(string $name, string|array $value): static
    {
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * Merge multiple response headers.
     *
     * @param array<string, string|list<string>> $headers
     */
    public function withHeaders(array $headers): static
    {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = $value;
        }
        return $this;
    }

    /**
     * Explicitly enable or disable pretty-printed JSON output (overrides APP_ENV=dev detection).
     */
    public function withPrettyPrint(bool $pretty): static
    {
        $this->prettyPrint = $pretty;
        if ($this->json_response !== false) {
            $this->encodePayload();
        }
        return $this;
    }

    public function create(int $responseCode, mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        $this->response_code = $responseCode;
        $this->message = $this->setHttpMessage($responseCode);
        $this->count = $count;
        $this->service_message = $service_message;
        $this->data = $data;
        $this->encodePayload();

        return $this;
    }

    public function success(mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        return $this->create(200, $data, $count, $service_message);
    }

    public function created(mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        return $this->create(201, $data, $count, $service_message);
    }

    public function successButNoContentToShow(mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        return $this->create(204, $data, $count, $service_message);
    }

    /** HTTP 209 Updated (GEMVC convention). */
    public function updated(mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        return $this->create(209, $data, $count, $service_message);
    }

    /** HTTP 210 Deleted (GEMVC convention). */
    public function deleted(mixed $data, ?int $count = null, ?string $service_message = null): static
    {
        return $this->create(210, $data, $count, $service_message);
    }

    public function badRequest(?string $service_message = null): static
    {
        return $this->create(400, null, null, $service_message);
    }

    public function unauthorized(?string $service_message = null): static
    {
        return $this->create(401, null, null, $service_message);
    }

    public function forbidden(?string $service_message = null): static
    {
        return $this->create(403, null, null, $service_message);
    }

    public function notFound(?string $service_message = null): static
    {
        return $this->create(404, null, null, $service_message);
    }

    public function notAcceptable(?string $service_message = null): static
    {
        return $this->create(406, null, null, $service_message);
    }

    public function conflict(?string $service_message = null): static
    {
        return $this->create(409, null, null, $service_message);
    }

    public function unsupportedMediaType(?string $service_message = null): static
    {
        return $this->create(415, null, null, $service_message);
    }

    public function unprocessableEntity(?string $service_message = null): static
    {
        return $this->create(422, null, null, $service_message);
    }

    public function tooManyRequests(?string $service_message = null): static
    {
        return $this->create(429, null, null, $service_message);
    }

    public function internalError(?string $service_message = null): static
    {
        return $this->create(500, null, null, $service_message);
    }

    public function unknownError(mixed $data, ?string $service_message = null): static
    {
        return $this->create(0, $data, null, $service_message);
    }

    /**
     * @param array<string> $items
     */
    public function payloadNeedItems(array $items): void
    {
        $string = '';
        foreach ($items as $item) {
            $string .= $item . ',';
        }
        $this->badRequest('payload need items:' . $string);
    }

    public function getStatusCode(): int
    {
        return $this->response_code;
    }

    public function getContentType(): string
    {
        $contentType = $this->headers['Content-Type'] ?? self::mediaType();
        return is_string($contentType) ? $contentType : self::mediaType();
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function show(): void
    {
        if ($this->json_response === false) {
            $this->message = 'error in creating json response in Gemvc/JsonResponse .please check data payload because it is false or not set';
            $this->response_code = 500;
            $this->json_response = json_encode('error in creating json response in Gemvc/JsonResponse .please check data payload because it is false or not set');
        }

        // Never die()/exit() — Apache/Nginx Bootstrap may terminate after show(); FrankenPHP worker must stay alive
        http_response_code($this->response_code);
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    header("{$name}: {$single}", false);
                }
            } else {
                header("{$name}: {$value}", true);
            }
        }

        $payload = is_string($this->json_response) ? $this->json_response : '';
        if ($payload === '') {
            echo json_encode('error in creating json response in Gemvc/JsonResponse .please check data payload');
            return;
        }

        echo $payload;
    }

    public function showSwoole(object $response): void
    {
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    // @phpstan-ignore-next-line
                    $response->header($name, $single);
                }
            } else {
                // @phpstan-ignore-next-line
                $response->header($name, $value);
            }
        }

        // Force custom GEMVC status codes to work with OpenSwoole by providing reason message
        if ($this->response_code === 209 || $this->response_code === 210) {
            $statusMessage = $this->response_code === 209 ? 'Updated' : 'Deleted';
            // @phpstan-ignore-next-line
            $response->status($this->response_code, $statusMessage);
        } else {
            // @phpstan-ignore-next-line
            $response->status($this->response_code);
        }

        // @phpstan-ignore-next-line
        $response->end($this->json_response);
    }

    public static function mediaType(): string
    {
        return 'application/json';
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        $resolvedStatus = $statusCode;
        if (is_array($example) && isset($example['response_code']) && is_int($example['response_code'])) {
            $resolvedStatus = $example['response_code'];
        }

        if (is_string($example)) {
            $body = $example;
        } else {
            $encoded = json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            $body = is_string($encoded) ? $encoded : '{}';
        }

        return new ResponseDocSpec(
            mediaType: self::mediaType(),
            syntaxHint: ResponseDocSpec::SYNTAX_JSON,
            exampleBody: $body,
            statusCode: $resolvedStatus,
        );
    }

    /**
     * Custom JSON serialization — excludes internal `_apm_*` properties.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'response_code' => $this->response_code,
            'message' => $this->message,
            'count' => $this->count,
            'service_message' => $this->service_message,
            'data' => $this->data,
        ];
    }

    protected function encodePayload(): void
    {
        $jsonFlags = $this->shouldPrettyPrint() ? JSON_PRETTY_PRINT : 0;
        $encoded = json_encode($this->jsonSerialize(), $jsonFlags);
        if ($encoded === false) {
            $this->response_code = 500;
            $this->message = 'internal error';
            $this->count = 0;
            $this->service_message = 'failure in creating json response in Gemvc/JsonResponse .please check data payload';
            $this->data = null;
            $this->json_response = json_encode($this->jsonSerialize(), $jsonFlags);
            return;
        }

        $this->json_response = $encoded;
    }

    protected function shouldPrettyPrint(): bool
    {
        if ($this->prettyPrint !== null) {
            return $this->prettyPrint;
        }

        $env = $_ENV['APP_ENV'] ?? getenv('APP_ENV');
        return is_string($env) && strtolower($env) === 'dev';
    }

    private function setHttpMessage(int $httpCode): string
    {
        return match ($httpCode) {
            200 => 'OK',
            201 => 'created',
            204 => 'no-content',
            209 => 'updated',
            210 => 'deleted',
            400 => 'bad request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not found',
            406 => 'not acceptable',
            409 => 'conflict',
            415 => 'unsupported media type',
            422 => 'unprocessable entity',
            429 => 'too many requests',
            500 => 'internal error',
            default => 'unknown error',
        };
    }
}
