<?php
declare(strict_types=1);

final class PlotStatus
{
    public const LABELS = [
        'available' => 'Available',
        'recent_agreement' => 'Agreement Completed',
        'booked' => 'Booked',
        'sold' => 'Sold',
        'reserved' => 'Booking Pending',
        'blocked' => 'Blocked',
        'mortgage' => 'Mortgage',
    ];

    public const ADMIN_EDITABLE = [
        'available',
        'recent_agreement',
        'booked',
        'sold',
        'reserved',
        'blocked',
        'mortgage',
    ];

    public static function isValid(string $status): bool
    {
        return isset(self::LABELS[$status]);
    }
}
