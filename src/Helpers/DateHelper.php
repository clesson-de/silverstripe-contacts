<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Helpers;

use DateTime;

/**
 * Helper class for date-related utility methods.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Helpers
 */
class DateHelper
{

    /**
     * Determines the human-readable duration between two date strings.
     * Without an end date the current time is used; missing or invalid dates return an empty string.
     *
     * @param string|null $from
     * @param string|null $to
     * @return string
     */
    public static function duration($from, $to): string
    {
        $fromTimestamp = $from ? strtotime((string)$from) : false;
        $toTimestamp = $to ? strtotime((string)$to) : time();
        if ($fromTimestamp === false || $toTimestamp === false) {
            return '';
        }

        $fromDT = (new DateTime())->setTimestamp($fromTimestamp);
        $toDT = (new DateTime())->setTimestamp($toTimestamp);

        $years = $fromDT->diff($toDT)->y;
        if ($years) {
            return _t('Duration.YEARS', '{n} years', ['n' => $years]);
        }

        $months = $fromDT->diff($toDT)->m;
        if ($months) {
            return _t('Duration.MONTHS', '{n} months', ['n' => $months]);
        }

        $days = $fromDT->diff($toDT)->d;
        if ($days) {
            return _t('Duration.DAYS', '{n} days', ['n' => $days]);
        }

        return '';
    }

}
