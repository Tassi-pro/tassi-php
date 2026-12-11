<?php

declare(strict_types=1);

namespace Tassi\Service;

use Tassi\Exception\InvalidParametersException;
use Tassi\Http\HttpTransport;

/**
 * Services return the API JSON as is, as an associative array.
 *
 * @internal
 */
abstract class AbstractService
{
    public function __construct(protected readonly HttpTransport $transport)
    {
    }

    protected static function id(int $id): string
    {
        if ($id <= 0) {
            throw new InvalidParametersException(['An id must be a positive integer.']);
        }

        return (string) $id;
    }

    protected function key(?string $idempotencyKey): string
    {
        return $idempotencyKey !== null
            ? \Tassi\IdempotencyKey::check($idempotencyKey)
            : \Tassi\IdempotencyKey::random();
    }
}
