<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Extensions;

use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\Form;

/**
 * Extension for the GridFieldDetailForm_ItemRequest class. The only purpose of this class is to add a CSS class to the
 * DetailForm <form> element so that the globally loaded CSS can make a restricted selection.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Extensions
 */
class ContactForm extends Extension
{

    /**
     * Adds the configured class or one derived from the record class name to the form.
     *
     * @param Form $form
     */
    public function updateItemEditForm(&$form): void
    {
        $config = Config::forClass($this->owner->record->ClassName);
        $className = $config->get('extra_form_class');

        if (!$className) {
            $className = $this->owner->record->ClassName;
            $className = strtolower(str_replace('\\', '-', $className ?? ''));
            $className .= $className ? '-form' : '';
        }

        if ($className) {
            $form->addExtraClass($className);
        }

    }

}
