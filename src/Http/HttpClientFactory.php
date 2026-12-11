<?php

declare(strict_types=1);

namespace Tassi\Http;

use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;

/**
 * Finds an installed PSR-18 client and applies the timeout to it.
 * PSR-18 has no timeout setting, so we configure it ourselves for the
 * known clients. For a caller-supplied client, the caller must do it.
 *
 * @internal
 */
final class HttpClientFactory
{
    public static function createClient(float $timeout): ClientInterface
    {
        if (class_exists(\Symfony\Component\HttpClient\Psr18Client::class)) {
            return new \Symfony\Component\HttpClient\Psr18Client(
                \Symfony\Component\HttpClient\HttpClient::create([
                    'timeout' => $timeout,
                    'max_duration' => $timeout,
                ]),
            );
        }

        $guzzle = 'GuzzleHttp\\Client';
        if (class_exists($guzzle)) {
            // Guzzle 7 implements PSR-18.
            return new $guzzle([
                'timeout' => $timeout,
                'connect_timeout' => min($timeout, 5.0),
                'http_errors' => false,
            ]);
        }

        return Psr18ClientDiscovery::find();
    }
}
