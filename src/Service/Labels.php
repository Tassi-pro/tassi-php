<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\LabelStatus;

/**
 * Labels. The download_url requires no key and expires after 2 hours:
 * re-fetch it when you need to display it, do not store it.
 */
final class Labels extends AbstractService
{
    /** @return array<mixed> {shipping_labels: [...]}, most recent first */
    public function list(int $packageId): array
    {
        return $this->transport->request('GET', '/packages/' . self::id($packageId) . '/shipping_labels');
    }

    /** @return array<mixed> {shipping_label: {...}} */
    public function get(int $packageId, int $labelId): array
    {
        return $this->transport->request(
            'GET',
            '/packages/' . self::id($packageId) . '/shipping_labels/' . self::id($labelId),
        );
    }

    /**
     * Most recent label ready to print, or null.
     *
     * @return array<string, mixed>|null
     */
    public function latest(int $packageId): ?array
    {
        foreach ($this->list($packageId)['shipping_labels'] ?? [] as $label) {
            if (is_array($label) && in_array($label['status'] ?? null, LabelStatus::PRINTABLE, true)) {
                return $label;
            }
        }

        return null;
    }
}
