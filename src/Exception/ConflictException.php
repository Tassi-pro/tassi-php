<?php

declare(strict_types=1);

namespace Tassi\Exception;

/** HTTP 409: the resource is in a state that forbids the operation (e.g. a disabled webhook endpoint). */
class ConflictException extends ApiException
{
}
