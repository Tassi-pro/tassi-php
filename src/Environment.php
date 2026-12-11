<?php

declare(strict_types=1);

namespace Tassi;

/** Environments of the Tassi API, for the `environment` client option. */
final class Environment
{
    public const SANDBOX = 'sandbox';
    public const PRODUCTION = 'production';

    public const ALL = [self::SANDBOX, self::PRODUCTION];
}
