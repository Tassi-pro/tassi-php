<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\Exception\InvalidParametersException;
use Tassi\WebhookEndpointStatus;

final class WebhookEndpoints extends AbstractService
{
    /** Subscribes an endpoint to every event type. */
    public const ALL_EVENTS = ['*'];

    /** @return array<mixed> {webhook_endpoints: [...]} */
    public function list(): array
    {
        return $this->transport->request('GET', '/webhook_endpoints');
    }

    /**
     * @param list<string> $enabledEvents Event types, or ['*'] for all.
     *
     * @return array<mixed> {webhook_endpoint: {..., secret}}
     */
    public function create(string $url, array $enabledEvents = self::ALL_EVENTS, ?string $description = null, ?string $idempotencyKey = null): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new InvalidParametersException(['A webhook URL must start with https://']);
        }

        $body = ['url' => $url, 'enabled_events' => array_values($enabledEvents)];
        if ($description !== null) {
            $body['description'] = $description;
        }

        return $this->transport->request('POST', '/webhook_endpoints', body: $body, idempotencyKey: $this->key($idempotencyKey));
    }

    /** @return array<mixed> {webhook_endpoint: {...}} */
    public function get(int $id): array
    {
        return $this->transport->request('GET', '/webhook_endpoints/' . self::id($id));
    }

    /**
     * @param array{url?: string, description?: string, enabled_events?: list<string>, status?: 'enabled'|'disabled'} $changes
     *
     * @return array<mixed>
     */
    public function update(int $id, array $changes): array
    {
        return $this->transport->request('PATCH', '/webhook_endpoints/' . self::id($id), body: $changes, retryable: true);
    }

    /** Re-enables an endpoint disabled after 3 days of failures. */
    public function enable(int $id): array
    {
        return $this->update($id, ['status' => WebhookEndpointStatus::ENABLED]);
    }

    public function delete(int $id): void
    {
        $this->transport->request('DELETE', '/webhook_endpoints/' . self::id($id), retryable: true);
    }

    /**
     * New secret, active immediately: pass both the old and the new one to
     * Webhook::constructEvent() during the switchover.
     *
     * @return array<mixed> {webhook_endpoint: {..., secret}}
     */
    public function rollSecret(int $id, ?string $idempotencyKey = null): array
    {
        return $this->transport->request('POST', '/webhook_endpoints/' . self::id($id) . '/roll_secret', idempotencyKey: $this->key($idempotencyKey));
    }

    /** Sends a signed `ping` event right away, without retries. */
    public function test(int $id): array
    {
        return $this->transport->request('POST', '/webhook_endpoints/' . self::id($id) . '/test', retryable: false);
    }
}