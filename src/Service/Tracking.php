<?php

declare(strict_types=1);

namespace Tassi\Service;

/** Public tracking by tracking number. No key is sent. */
final class Tracking extends AbstractService
{
    /** @return array<mixed> {shipment, segments, tracking_events, progress} */
    public function get(string $trackingNumber): array
    {
        $trackingNumber = trim($trackingNumber);
        if ($trackingNumber === '') {
            throw new \InvalidArgumentException('The tracking number is empty.');
        }

        return $this->transport->request(
            'GET',
            '/tracking/' . rawurlencode($trackingNumber),
            authenticated: false,
        );
    }
}