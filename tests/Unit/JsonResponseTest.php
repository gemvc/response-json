<?php

declare(strict_types=1);

namespace Gemvc\Response\Json\Tests\Unit;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;
use Gemvc\Response\Json\JsonResponse;
use PHPUnit\Framework\TestCase;

final class JsonResponseTest extends TestCase
{
    public function testImplementsContractsAndStandardEnvelope(): void
    {
        $response = (new JsonResponse())->created(['id' => 7], 1, 'User created');

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertInstanceOf(DocumentableResponseInterface::class, $response);
        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('application/json', $response->getContentType());
        $this->assertSame(['Content-Type' => 'application/json'], $response->getHeaders());
        $this->assertSame([
            'response_code' => 201,
            'message' => 'created',
            'count' => 1,
            'service_message' => 'User created',
            'data' => ['id' => 7],
        ], $response->jsonSerialize());
    }

    public function testCustomHeadersAndPrettyPrint(): void
    {
        $response = (new JsonResponse())
            ->withHeader('X-Trace-Id', 'abc')
            ->withHeaders(['Set-Cookie' => ['a=1', 'b=2']])
            ->withPrettyPrint(false)
            ->success(['ok' => true]);

        $this->assertSame('abc', $response->getHeaders()['X-Trace-Id']);
        $this->assertSame(['a=1', 'b=2'], $response->getHeaders()['Set-Cookie']);
        $this->assertIsString($response->json_response);
        $this->assertStringNotContainsString("\n", $response->json_response);

        $response->withPrettyPrint(true);
        $this->assertIsString($response->json_response);
        $this->assertStringContainsString("\n", $response->json_response);
    }

    public function testAllStatusHelpersAndCustomGemvcCodes(): void
    {
        $this->assertSame(200, (new JsonResponse())->success([])->getStatusCode());
        $this->assertSame(201, (new JsonResponse())->created([])->getStatusCode());
        $this->assertSame(204, (new JsonResponse())->successButNoContentToShow(null)->getStatusCode());
        $this->assertSame(209, (new JsonResponse())->updated([])->getStatusCode());
        $this->assertSame(210, (new JsonResponse())->deleted(null)->getStatusCode());
        $this->assertSame(400, (new JsonResponse())->badRequest('bad')->getStatusCode());
        $this->assertSame(401, (new JsonResponse())->unauthorized('no auth')->getStatusCode());
        $this->assertSame(403, (new JsonResponse())->forbidden('denied')->getStatusCode());
        $this->assertSame(404, (new JsonResponse())->notFound('missing')->getStatusCode());
        $this->assertSame(406, (new JsonResponse())->notAcceptable()->getStatusCode());
        $this->assertSame(409, (new JsonResponse())->conflict()->getStatusCode());
        $this->assertSame(415, (new JsonResponse())->unsupportedMediaType()->getStatusCode());
        $this->assertSame(422, (new JsonResponse())->unprocessableEntity()->getStatusCode());
        $this->assertSame(429, (new JsonResponse())->tooManyRequests()->getStatusCode());
        $this->assertSame(500, (new JsonResponse())->internalError()->getStatusCode());
        $this->assertSame(0, (new JsonResponse())->unknownError(null)->getStatusCode());
    }

    public function testEncodeFailureFallsBackTo500InternalError(): void
    {
        $invalidUtf8 = "\xB1\x31";
        $response = (new JsonResponse())->success(['bad' => $invalidUtf8]);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('internal error', $response->message);
        $this->assertIsString($response->json_response);
    }

    public function testShowSwooleEmitsHeadersCustomReasonAndBody(): void
    {
        $capture = new class {
            /** @var list<array{0: string, 1: string}> */
            public array $headers = [];
            public int $status = 0;
            public ?string $reason = null;
            public string|false $body = false;

            public function header(string $name, string $value): void
            {
                $this->headers[] = [$name, $value];
            }

            public function status(int $code, ?string $reason = null): void
            {
                $this->status = $code;
                $this->reason = $reason;
            }

            public function end(string|false $body): void
            {
                $this->body = $body;
            }
        };

        $response = (new JsonResponse())
            ->withHeader('Set-Cookie', ['c1=1', 'c2=2'])
            ->updated(['id' => 9], 1, 'done');

        $response->showSwoole($capture);

        $this->assertSame(209, $capture->status);
        $this->assertSame('Updated', $capture->reason);
        $this->assertContains(['Content-Type', 'application/json'], $capture->headers);
        $this->assertContains(['Set-Cookie', 'c1=1'], $capture->headers);
        $this->assertContains(['Set-Cookie', 'c2=2'], $capture->headers);
        $this->assertIsString($capture->body);
        $this->assertStringContainsString('"response_code":209', str_replace(' ', '', $capture->body));
    }

    public function testDocumentExampleReturnsValidResponseDocSpec(): void
    {
        $spec = JsonResponse::documentExample([
            'response_code' => 201,
            'message' => 'created',
            'data' => ['id' => 1],
        ]);

        $this->assertSame('application/json', $spec->mediaType);
        $this->assertSame(ResponseDocSpec::SYNTAX_JSON, $spec->syntaxHint);
        $this->assertSame(201, $spec->statusCode);
        $this->assertFalse($spec->isStreaming);
        $this->assertFalse($spec->isBinary);
        $this->assertStringContainsString('"id": 1', $spec->exampleBody);
    }
}
