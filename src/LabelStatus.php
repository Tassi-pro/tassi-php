<?php

declare(strict_types=1);

namespace Tassi;

/** Shipping label statuses. */
final class LabelStatus
{
    public const GENERATED = 'generated';
    public const PRINTED = 'printed';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';

    /** Statuses of a label that can be printed. */
    public const PRINTABLE = [self::GENERATED, self::PRINTED];
}
