<?php

declare(strict_types=1);

namespace Tassi\Exception;

/** HTTP 409 on a request sent with an Idempotency-Key: the same key is still being processed. */
class IdempotencyException extends ConflictException
{
}
