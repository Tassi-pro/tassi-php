<?php

declare(strict_types=1);

namespace Tassi\Tests\Unit;

use Tassi\Environment;
use Tassi\Exception\InvalidParametersException;
use Tassi\Exception\TassiException;
use Tassi\IdempotencyKey;
use Tassi\TassiClient;

final class ClientTest extends TestCase
{
    public function testRejectsNonSecretKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TassiClient('tassi_pub_123');
    }

    public static function badKeys(): iterable
    {
        yield 'public key' => ['tassi_pub_abc'];
        yield 'space inside' => ['tassi_sec_ab cd'];
        yield 'newline inside' => ["tassi_sec_ab\ncd"];
        yield 'symbol' => ['tassi_sec_ab$cd'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badKeys')]
    public function testRejectsMalformedKeyWithoutEchoingIt(string $key): void
    {
        try {
            new TassiClient($key);
            self::fail('Expected an exception');
        } catch (\InvalidArgumentException $e) {
            self::assertStringNotContainsString($key, $e->getMessage());
        }
    }

    public function testRejectsPrefixOnlyKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new TassiClient('tassi_sec_');
    }

    public function testAcceptsTrimmedKey(): void
    {
        $this->http->respond(200, ['wallet' => []]);
        $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
        $client = new TassiClient("  tassi_sec_Ab-9_z  \n", [
            'http_client' => $this->http, 'request_factory' => $factory, 'stream_factory' => $factory,
        ]);

        $client->wallet->get();

        self::assertSame('Bearer tassi_sec_Ab-9_z', $this->http->last()->getHeaderLine('Authorization'));
    }

    public function testEnvironmentConstants(): void
    {
        self::assertSame('sandbox', Environment::SANDBOX);
        self::assertSame('production', Environment::PRODUCTION);
        self::assertSame([Environment::SANDBOX, Environment::PRODUCTION], Environment::ALL);
        self::assertSame(Environment::SANDBOX, TassiClient::ENV_SANDBOX);
        self::assertSame(Environment::PRODUCTION, TassiClient::ENV_PRODUCTION);
    }

    public function testApiUrlsAreNotPublic(): void
    {
        $constants = (new \ReflectionClass(TassiClient::class))->getReflectionConstants();
        $private = [];
        foreach ($constants as $constant) {
            if ($constant->isPrivate()) {
                $private[] = $constant->getName();
            }
        }

        foreach (['SANDBOX_URL', 'PRODUCTION_URL', 'ENVIRONMENTS'] as $name) {
            self::assertContains($name, $private);
        }
    }

    public function testRequestSendsAnIdempotencyKey(): void
    {
        $this->http->respond(200, ['ok' => true]);

        $this->client()->request('post', '/things', body: ['a' => 1], idempotencyKey: 'order-1-create');

        self::assertSame('order-1-create', $this->http->last()->getHeaderLine('Idempotency-Key'));
    }

    public function testRequestWithKeyIsRetried(): void
    {
        $this->http->respond(503)->respond(200, ['ok' => true]);

        $result = $this->client()->request('POST', '/things', body: ['a' => 1], idempotencyKey: 'k1');

        self::assertSame(['ok' => true], $result);
        self::assertCount(2, $this->http->requests);
    }

    public function testRequestWithoutKeyIsNotRetriedOnPost(): void
    {
        $this->http->respond(503);

        try {
            $this->client()->request('POST', '/things', body: ['a' => 1]);
            self::fail('Expected an exception');
        } catch (TassiException) {
            self::assertCount(1, $this->http->requests);
            self::assertFalse($this->http->last()->hasHeader('Idempotency-Key'));
        }
    }

    public function testRequestRejectsInvalidKey(): void
    {
        $this->expectException(InvalidParametersException::class);
        $this->client()->request('POST', '/things', idempotencyKey: '');
    }

    public function testIdempotencyKeyCheck(): void
    {
        self::assertSame(str_repeat('a', 255), IdempotencyKey::check(str_repeat('a', 255)));

        $this->expectException(InvalidParametersException::class);
        IdempotencyKey::check(str_repeat('a', 256));
    }

    public function testRejectsHttpUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(['base_url' => 'http://sandbox-api.tassi.pro']);
    }

    public function testRejectsUnknownOption(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(['timout' => 5]); // deliberate typo
    }

    public function testUserAgent(): void
    {
        $this->http->respond(200, ['wallet' => []]);

        $this->client(['user_agent_suffix' => 'tassi-woocommerce/1.0.0'])->wallet->get();

        $ua = $this->http->last()->getHeaderLine('User-Agent');
        self::assertStringStartsWith('tassi-php/' . TassiClient::VERSION, $ua);
        self::assertStringEndsWith(' tassi-woocommerce/1.0.0', $ua);
    }

    public function testTwoClientsShareNothing(): void
    {
        $other = new MockHttpClient();
        $other->respond(200, ['wallet' => []]);
        $this->http->respond(200, ['wallet' => []]);

        $this->client()->wallet->get();
        $this->client(['http_client' => $other])->wallet->get();

        self::assertCount(1, $this->http->requests);
        self::assertCount(1, $other->requests);
    }

    public function testSandboxIsTheDefault(): void
    {
        $this->http->respond(200, ['wallet' => []]);

        $this->client()->wallet->get();

        self::assertSame('sandbox-api.tassi.pro', $this->http->last()->getUri()->getHost());
    }

    public function testProductionEnvironment(): void
    {
        $this->http->respond(200, ['wallet' => []]);

        $this->client(['environment' => 'production'])->wallet->get();

        self::assertSame('https://api.tassi.pro/marketplace_module/wallet', (string) $this->http->last()->getUri());
    }

    public function testRejectsUnknownEnvironment(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(['environment' => 'live']);
    }
}
