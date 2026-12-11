<?php

declare(strict_types=1);

namespace Tassi\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tassi\Exception\ApiException;
use Tassi\Exception\AuthenticationException;
use Tassi\Exception\ConflictException;
use Tassi\Exception\IdempotencyException;
use Tassi\Exception\InvalidRequestException;
use Tassi\Exception\NotFoundException;
use Tassi\Exception\RateLimitException;
use Tassi\Exception\ServerException;
use Tassi\Exception\TassiException;
use Tassi\Exception\UnprocessableEntityException;

final class ApiExceptionTest extends TestCase
{
    public function testStringMessage(): void
    {
        $e = ApiException::fromResponse(404, '{"message":"Shipment not found","errors":{},"model":null}');

        self::assertInstanceOf(NotFoundException::class, $e);
        self::assertSame(404, $e->getStatusCode());
        self::assertSame('Shipment not found', $e->getMessage());
        self::assertSame(['Shipment not found'], $e->getMessages());
    }

    public function testListMessage(): void
    {
        $e = ApiException::fromResponse(422, '{"message":["Name must not be blank","City must not be blank"],"errors":{},"model":null}');

        self::assertInstanceOf(UnprocessableEntityException::class, $e);
        self::assertSame(['Name must not be blank', 'City must not be blank'], $e->getMessages());
        self::assertSame('Name must not be blank; City must not be blank', $e->getMessage());
    }

    public function testFieldErrorsAndModel(): void
    {
        $e = ApiException::fromResponse(400, '{"message":"Package invalid","errors":{"base":["A package must contain at least one item."]},"model":"Package"}');

        self::assertInstanceOf(InvalidRequestException::class, $e);
        self::assertSame(['base' => ['A package must contain at least one item.']], $e->getErrors());
        self::assertSame('Package', $e->getModel());
        self::assertSame('Package invalid: A package must contain at least one item.', $e->getMessage());
        self::assertSame(['Package invalid'], $e->getMessages());
    }

    public function testFieldDetailsArePrefixedExceptBase(): void
    {
        $e = ApiException::fromResponse(
            422,
            '{"message":"Invalid","errors":{"base":["No route."],"weight":["must be positive","too heavy"],"city":"is blank"}}',
        );

        self::assertSame('Invalid: No route.; weight: must be positive; weight: too heavy; city: is blank', $e->getMessage());
    }

    public function testEmptyErrorsKeepTheSummary(): void
    {
        $e = ApiException::fromResponse(422, '{"message":"Invalid","errors":{"weight":[]}}');

        self::assertSame('Invalid', $e->getMessage());
    }

    public static function temporaryCases(): iterable
    {
        yield '429' => [429, false, RateLimitException::class, true];
        yield '500' => [500, false, ServerException::class, true];
        yield '503' => [503, false, ServerException::class, true];
        yield '409 with key' => [409, true, IdempotencyException::class, true];
        yield '409 without key' => [409, false, ConflictException::class, false];
        yield '400' => [400, false, InvalidRequestException::class, false];
        yield '404' => [404, false, NotFoundException::class, false];
        yield '422' => [422, false, UnprocessableEntityException::class, false];
    }

    #[DataProvider('temporaryCases')]
    public function testIsTemporary(int $status, bool $withKey, string $class, bool $temporary): void
    {
        $e = ApiException::fromResponse($status, '{"message":"x"}', $withKey);

        self::assertInstanceOf($class, $e);
        self::assertSame($temporary, $e->isTemporary());
    }

    public function testBodyThatIsNotJson(): void
    {
        $e = ApiException::fromResponse(502, '<html>Bad gateway</html>');

        self::assertInstanceOf(ServerException::class, $e);
        self::assertSame('HTTP error 502 returned by the Tassi API', $e->getMessage());
        self::assertSame([], $e->getMessages());
        self::assertSame('<html>Bad gateway</html>', $e->getResponseBody());
    }

    public static function statusCodes(): iterable
    {
        yield [401, AuthenticationException::class];
        yield [500, ServerException::class];
        yield [503, ServerException::class];
        yield [418, ApiException::class];
    }

    #[DataProvider('statusCodes')]
    public function testClassDependsOnStatus(int $status, string $class): void
    {
        $e = ApiException::fromResponse($status, '{"message":"x","errors":{}}');

        self::assertSame($class, $e::class);
        self::assertInstanceOf(TassiException::class, $e);
    }
}
