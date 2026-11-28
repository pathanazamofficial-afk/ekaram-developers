<?php
declare(strict_types=1);

final class SiteVisitSchedule
{
    private const START_TIMES = [
        'slot_1' => '10:00',
        'slot_2' => '12:00',
        'slot_3' => '14:00',
        'slot_4' => '16:00',
    ];

    public static function parse(string $date, string $slot, string $timezone): ?array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !isset(self::START_TIMES[$slot])) {
            return null;
        }

        $localTimezone = new DateTimeZone($timezone);
        $start = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            $date . ' ' . self::START_TIMES[$slot],
            $localTimezone
        );
        $errors = DateTimeImmutable::getLastErrors();
        if ($start === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $start <= new DateTimeImmutable('now', $localTimezone)
        ) {
            return null;
        }

        $end = $start->modify('+2 hours');

        return [
            'key' => $slot,
            'start_utc' => $start->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'end_utc' => $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ];
    }
}
