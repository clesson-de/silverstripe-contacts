<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Helpers;

use TCPDF;

/**
 * PDF document of the birthday calendar, rendered with the fonts of this module.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Helpers
 */
class BirthdayCalendarDocument extends TCPDF
{
    use BundledPdfFonts;
}
