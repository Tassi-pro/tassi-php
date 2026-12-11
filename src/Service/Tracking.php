<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\Exception\InvalidParametersException;

/** Public tracking by tracking number. No key is sent. */
final class Tracking extends AbstractService
{
    /** @return array<mixed> {shipment, segments, tracking_events, progress} */
    public function get(string $trackingNumber): array
    {
        $trackingNumber = trim($trackingNumber);
        if ($trackingNumber === '') {
            throw new InvalidParametersException(['The tracking number is empty.']);
        }

        return $this->transport->request(
            'GET',
            '/tracking/' . rawurlencode($trackingNumber),
            authenticated: false,
        );
    }
}
