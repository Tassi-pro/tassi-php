<?php

declare(strict_types=1);

namespace Tassi;

/** Wallet movement types, for Wallet::history(). */
final class WalletMovementType
{
    public const CREDIT = 'credit';
    public const DEBIT = 'debit';

    public const ALL = [self::CREDIT, self::DEBIT];
}
