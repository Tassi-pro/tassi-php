<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\Currency;
use Tassi\Exception\InvalidParametersException;

/**
 * Shipments. create() returns the delivery options; confirm() with the
 * route.id of the chosen option holds the funds.
 *
 * Warning: in delivery_options, `cost` is the price WITHOUT the commission.
 * The amount held is the `total_price` from rates->get() for the same option.
 */
final class Shipments extends AbstractService
{
    /**
     * @param array<string, mixed> $params
     * @param bool $international True if destination and pickup are in different countries.
     *
     * @return array<mixed> {shipment: {...}, delivery_options: [...]}
     */
    public function create(array $params, ?string $idempotencyKey = null, bool $international = false): array
    {
        self::validateCreate($params, $international);

        return $this->transport->request(
            'POST',
            '/shipments',
            body: $params,
            idempotencyKey: $this->key($idempotencyKey),
        );
    }

    /**
     * Chooses an option and holds the funds.
     *
     * @return array<mixed> {message, data: {package, confirmed_route, transport_requests}}
     */
    public function confirm(int $routeId, ?string $idempotencyKey = null): array
    {
        self::id($routeId);

        return $this->transport->request(
            'POST',
            '/shipments/confirm',
            body: ['route_id' => $routeId],
            idempotencyKey: $this->key($idempotencyKey),
        );
    }

    /**
     * Cancels before the package departs. Held funds are released.
     *
     * @return array<mixed>
     */
    public function cancel(int $id, ?string $reason = null, ?string $idempotencyKey = null): array
    {
        return $this->transport->request(
            'POST',
            '/shipments/' . self::id($id) . '/cancel',
            body: $reason !== null ? ['reason' => $reason] : null,
            idempotencyKey: $this->key($idempotencyKey),
        );
    }

    /** @return array<mixed> {package: {...}} */
    public function get(int $id): array
    {
        return $this->transport->request('GET', '/packages/' . self::id($id));
    }

    /** @return array<mixed> {data: [...], pagination: {...}} */
    public function search(?string $query = null, ?int $page = null, ?int $perPage = null): array
    {
        return $this->transport->request('GET', '/shipments/search', [
            'q' => $query,
            'page' => $page,
            'per_page' => $perPage,
        ]);
    }

    /**
     * Finds a delivery option by its type in the create() response.
     *
     * @param array<mixed> $createResponse
     *
     * @return array<string, mixed>|null
     */
    public static function findOption(array $createResponse, string $optionType): ?array
    {
        foreach ($createResponse['delivery_options'] ?? [] as $option) {
            if (is_array($option) && ($option['option_type'] ?? null) === $optionType) {
                return $option;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $params */
    private static function validateCreate(array $params, bool $international): void
    {
        $problems = [];

        if (!isset($params['pickup_point_id']) && !isset($params['pickup_point'])) {
            $problems[] = 'The pickup point is required.';
        }

        // An existing customer (customer_id) or a new one (customer).
        if (!isset($params['customer_id'])) {
            $customer = $params['customer'] ?? null;
            if (!is_array($customer)) {
                $problems[] = 'The customer is required.';
            } else {
                $required = [
                    'firstname' => 'first name',
                    'lastname' => 'last name',
                    'email' => 'email',
                    'phone_number' => 'phone number',
                    'address' => 'address',
                ];
                foreach ($required as $field => $label) {
                    if (trim((string) ($customer[$field] ?? '')) === '') {
                        $suffix = $field === 'address' ? ', even with GPS coordinates' : '';
                        $problems[] = sprintf('Customer: %s is required%s.', $label, $suffix);
                    }
                }
            }
        }

        $package = $params['package'] ?? null;
        if (!is_array($package)) {
            $problems[] = 'The package is required.';
        } else {
            $weight = $package['weight'] ?? null;
            if (!is_numeric($weight) || (float) $weight <= 0) {
                $problems[] = 'The package weight must be greater than 0 kg.';
            }
            if (isset($package['currency']) && strtoupper((string) $package['currency']) !== Currency::EUR) {
                $problems[] = 'Only the euro (EUR) is accepted.';
            }

            $items = $package['items'] ?? [];
            if (!is_array($items) || $items === []) {
                $problems[] = 'The package must contain at least one item.';
            } else {
                foreach (array_values($items) as $i => $item) {
                    $n = $i + 1; // "Item 1", more natural than "Item 0"
                    if (!is_array($item)) {
                        $problems[] = sprintf('Item %d: invalid format.', $n);
                        continue;
                    }
                    if (trim((string) ($item['description'] ?? '')) === '') {
                        $problems[] = sprintf('Item %d: description is required.', $n);
                    }
                    if (!is_int($item['quantity'] ?? null) || $item['quantity'] < 1) {
                        $problems[] = sprintf('Item %d: quantity must be an integer of at least 1.', $n);
                    }
                    if (!is_numeric($item['unit_value'] ?? null)) {
                        $problems[] = sprintf('Item %d: unit value is required.', $n);
                    } elseif ((float) $item['unit_value'] < 0) {
                        $problems[] = sprintf('Item %d: unit value must be 0 or more.', $n);
                    }
                    if ($international && trim((string) ($item['hs_code'] ?? '')) === '') {
                        $problems[] = sprintf('Item %d: HS code is required for an international shipment.', $n);
                    }
                }
            }
        }

        if ($problems !== []) {
            throw new InvalidParametersException($problems);
        }
    }
}