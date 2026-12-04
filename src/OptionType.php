<?php

declare(strict_types=1);

namespace Tassi;

/** Delivery option types, as in `option_type` of rates and delivery options. */
final class OptionType
{
    public const EXPRESS = 'express';
    public const STANDARD = 'standard';
    public const ECONOMY = 'economy';

    public const ALL = [self::EXPRESS, self::STANDARD, self::ECONOMY];
}
