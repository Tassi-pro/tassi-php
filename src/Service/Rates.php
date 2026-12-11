<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\Exception\InvalidParametersException;

final class Rates extends AbstractService
{
    /**
     * @param array{pickup_point_id: int, destination: array<string, mixed>, package: array<string, mixed>} $params
     *
     * @return array<mixed> {rates: [...], weights: {...}, international: bool}
     */
    public function get(array $params): array
    {
        $problems = [];
        if (!isset($params['pickup_point_id'])) {
            $problems[] = 'The pickup point is required.';
        }
        if (empty($params['destination']['country_code'])) {
            $problems[] = 'The destination country is required.';
        }
        $weight = $params['package']['weight'] ?? null;
        if (!is_numeric($weight) || (float) $weight <= 0) {
            $problems[] = 'The package weight must be greater than 0 kg.';
        }
        if ($problems !== []) {
            throw new InvalidParametersException($problems);
        }

        // Creates nothing: safe to retry without a key.
        return $this->transport->request('POST', '/rates', body: $params, retryable: true);
    }

    /**
     * Finds the express, economy or standard option in a get() response.
     *
     * @param array<mixed> $ratesResponse
     *
     * @return array<string, mixed>|null
     */
    public static function find(array $ratesResponse, string $optionType): ?array
    {
        foreach ($ratesResponse['rates'] ?? [] as $rate) {
            if (is_array($rate) && ($rate['option_type'] ?? null) === $optionType) {
                return $rate;
            }
        }

        return null;
    }

    /**
     * Cache key: same point, same destination, weight rounded to 0.1 kg.
     *
     * @param array<mixed> $params The same parameters as get()
     */
    public static function cacheKey(array $params): string
    {
        $d = is_array($params['destination'] ?? null) ? $params['destination'] : [];
        $place = isset($d['latitude'], $d['longitude'])
            ? sprintf('%.3f,%.3f', (float) $d['latitude'], (float) $d['longitude'])
            : strtolower(trim(($d['postal_code'] ?? '') . '|' . ($d['city'] ?? '') . '|' . ($d['address'] ?? '')));

        return 'tassi_rates_' . hash('sha256', implode('#', [
            $params['pickup_point_id'] ?? '',
            strtoupper((string) ($d['country_code'] ?? '')),
            $place,
            sprintf('%.1f', round((float) ($params['package']['weight'] ?? 0), 1)),
            $params['package']['dimensions'] ?? '',
        ]));
    }
}
