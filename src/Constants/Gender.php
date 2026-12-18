<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Constants;

/**
 * Definition of genders.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Constants
 */
class Gender
{

    /** Gender is not known (values follow ISO/IEC 5218). */
    public const NOT_KNOWN = 0;

    /** Male. */
    public const MALE = 1;

    /** Female. */
    public const FEMALE = 2;

    /** Neither male nor female applies. */
    public const NOT_APPLICABLE = 9;

    /**
     * Returns all genders mapped to their translated labels.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        return [
            self::NOT_KNOWN => _t(__CLASS__ . '.NOT_KNOWN', 'Unknown'),
            self::MALE => _t(__CLASS__ . '.MALE', 'Male'),
            self::FEMALE => _t(__CLASS__ . '.FEMALE', 'Female'),
            self::NOT_APPLICABLE => _t(__CLASS__ . '.NOT_APPLICABLE', 'Not applicable'),
        ];
    }

    /**
     * Returns the translated label of a gender, or the raw value if it is unknown.
     *
     * @param mixed $value
     * @return string
     */
    public static function label(mixed $value): string
    {
        $options = self::options();
        return isset($options[$value]) ? $options[$value] : (string)$value;
    }

    /**
     * Returns the translated salutation, or null if the gender has none.
     *
     * @param mixed $value
     * @return string|null
     */
    public static function salutation(mixed $value): ?string
    {
        if ($value === self::MALE) {
            return _t(__CLASS__ . '.SALUTATION_MALE', 'Mr.');
        } else if ($value === self::FEMALE) {
            return _t(__CLASS__ . '.SALUTATION_FEMALE', 'Ms.');
        }
        return null;
    }

    /**
     * Returns the HTML badge of a gender, or an empty string if it has none.
     *
     * @param mixed $value
     * @return string
     */
    public static function icon(mixed $value): string
    {
        $icons = [
            self::MALE => '<span class="gender-male">M</span>',
            self::FEMALE => '<span class="gender-female">F</span>',
            self::NOT_APPLICABLE => '<span class="gender-not-applicable">n/a</span>',
        ];
        return isset($icons[$value]) ? $icons[$value] : '';
    }

    /**
     * Returns the gender symbol (♂ or ♀).
     *
     * @param mixed $value
     * @return string
     */
    public static function symbol(mixed $value): string
    {
        if ($value === self::MALE) {
            return '♂';
        }

        if ($value === self::FEMALE) {
            return '♀';
        }

        return '';
    }

}
