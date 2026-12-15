<?php

declare(strict_types=1);

namespace Tassi;

/** Package statuses, as sent in `status` and in `package.*` webhook events. */
final class PackageStatus
{
    public const CREATED = 'created';
    public const PENDING_CARRIER_CONFIRMATION = 'pending_carrier_confirmation';
    public const CONFIRMED = 'confirmed';
    public const LABEL_PRINTED = 'label_printed';
    public const AWAITING_PICKUP = 'awaiting_pickup';
    public const PICKED_UP = 'picked_up';
    public const IN_TRANSIT = 'in_transit';
    public const OUT_FOR_DELIVERY = 'out_for_delivery';
    public const DELIVERY_ATTEMPTED = 'delivery_attempted';
    /** Kept after the last failed attempt, before going back to the sender. */
    public const ON_HOLD = 'on_hold';
    /** Stopped at customs, waiting for an action. */
    public const CUSTOMS_HOLD = 'customs_hold';
    /** On its way back to the sender. */
    public const RETURNING = 'returning';
    public const DELIVERED = 'delivered';
    public const CONFIRM_DELIVERED = 'confirm_delivered';
    public const EXCEPTION = 'exception';
    public const CANCELLED = 'cancelled';
    public const ROUTE_REJECTED = 'route_rejected';
    public const RETURNED = 'returned';

    /** Statuses after which the package no longer changes. */
    public const FINAL = [self::DELIVERED, self::CONFIRM_DELIVERED, self::CANCELLED, self::ROUTE_REJECTED, self::RETURNED];
}
