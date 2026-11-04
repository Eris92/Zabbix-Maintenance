<?php
/**
 * Resolve the currently running maintenance period (not the outer activation range).
 *
 * The recurrence calendar is interpreted in the Zabbix SERVER timezone.
 * The supplied timezone must match the server's OS timezone for exact results.
 */

final class HostsInMaintenanceSchedule {
    /**
     * @return array{start: int, stop: int}|null
     */
    public static function currentWindow(array $maintenance, int $now, DateTimeZone $timezone): ?array {
        $activeSince = (int) ($maintenance['active_since'] ?? 0);
        $activeTill = (int) ($maintenance['active_till'] ?? 0);

        if ($now < $activeSince || $now >= $activeTill || $activeTill <= $activeSince) {
            return null;
        }

        $window = null;
        foreach ($maintenance['timeperiods'] ?? [] as $period) {
            $candidate = self::periodWindow($period, $now, $activeSince, $activeTill, $timezone);
            if ($candidate === null) {
                continue;
            }

            if ($window === null) {
                $window = $candidate;
            }
            else {
                // Periods that are active at the same instant necessarily overlap.
                $window['start'] = min($window['start'], $candidate['start']);
                $window['stop'] = max($window['stop'], $candidate['stop']);
            }
        }

        return $window;
    }

    private static function periodWindow(
        array $period,
        int $now,
        int $activeSince,
        int $activeTill,
        DateTimeZone $timezone
    ): ?array {
        $duration = (int) ($period['period'] ?? 0);
        if ($duration <= 0) {
            return null;
        }

        $type = (int) ($period['timeperiod_type'] ?? -1);
        if ($type === 0) {
            $startDate = (int) ($period['start_date'] ?? 0);
            $start = max($startDate, $activeSince);
            $stop = min($startDate + $duration, $activeTill);
            return $start <= $now && $now < $stop ? ['start' => $start, 'stop' => $stop] : null;
        }

        if (!in_array($type, [2, 3, 4], true)) {
            return null;
        }

        $startTime = (int) ($period['start_time'] ?? -1);
        if ($startTime < 0 || $startTime >= 86400) {
            return null;
        }

        $today = (new DateTimeImmutable('@'.$now))->setTimezone($timezone)->setTime(0, 0, 0);
        $anchor = (new DateTimeImmutable('@'.$activeSince))->setTimezone($timezone)->setTime(0, 0, 0);
        $anchorMonday = $anchor->modify('-'.((int) $anchor->format('N') - 1).' days');

        // A period can start on an earlier day and still be running now.
        // Zabbix permits durations up to 999 days; short periods check 1-2 days.
        $lookback = min(1001, (int) ceil($duration / 86400) + 1);
        $hours = intdiv($startTime, 3600);
        $minutes = intdiv($startTime % 3600, 60);
        $seconds = $startTime % 60;
        $every = max(1, (int) ($period['every'] ?? 1));

        for ($daysAgo = 0; $daysAgo <= $lookback; $daysAgo++) {
            $day = $today->modify('-'.$daysAgo.' days');
            if ($day < $anchor) {
                break;
            }
            if (!self::matchesCalendar($type, $period, $day, $anchor, $anchorMonday, $every)) {
                continue;
            }

            $start = $day->setTime($hours, $minutes, $seconds);
            // A non-existent local time (spring DST jump) must be skipped.
            if ((int) $start->format('G') !== $hours
                || (int) $start->format('i') !== $minutes
                || (int) $start->format('s') !== $seconds) {
                continue;
            }

            $startTs = $start->getTimestamp();
            if ($startTs < $activeSince || $startTs > $now) {
                continue;
            }

            // Zabbix period length is elapsed seconds, NOT wall-clock time.
            $stopTs = min($startTs + $duration, $activeTill);
            if ($now < $stopTs) {
                return ['start' => $startTs, 'stop' => $stopTs];
            }
        }

        return null;
    }

    private static function matchesCalendar(
        int $type,
        array $period,
        DateTimeImmutable $day,
        DateTimeImmutable $anchor,
        DateTimeImmutable $anchorMonday,
        int $every
    ): bool {
        if ($type === 2) {
            $days = (int) $anchor->diff($day)->days;
            return $days % $every === 0;
        }

        $weekday = (int) $day->format('N');
        $weekdayMask = 1 << ($weekday - 1);
        if (((int) ($period['dayofweek'] ?? 0) & $weekdayMask) === 0 && $type === 3) {
            return false;
        }

        if ($type === 3) {
            $weeks = intdiv((int) $anchorMonday->diff($day)->days, 7);
            return $weeks % $every === 0;
        }

        $month = (int) $day->format('n');
        $monthMask = 1 << ($month - 1);
        if (((int) ($period['month'] ?? 0) & $monthMask) === 0) {
            return false;
        }

        $dayOfMonth = (int) $day->format('j');
        $configuredDay = (int) ($period['day'] ?? 0);
        if ($configuredDay > 0) {
            return $dayOfMonth === $configuredDay;
        }

        if (((int) ($period['dayofweek'] ?? 0) & $weekdayMask) === 0) {
            return false;
        }

        if ($every === 5) {
            return $dayOfMonth + 7 > (int) $day->format('t');
        }

        return intdiv($dayOfMonth - 1, 7) + 1 === $every;
    }
}
