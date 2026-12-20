<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Forms;

use Clesson\Silverstripe\Contacts\Models\Contact;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;

/**
 * GridField configuration for displaying Contact records in a ContactTag.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Forms
 */
class GridFieldConfig_ContactsInContactTag extends GridFieldConfig
{

    /**
     * Lists the assigned contacts with icon and name, without add or delete actions.
     *
     * @param int|null $itemsPerPage
     * @param bool|null $showPagination
     * @param bool|null $showAdd
     */
    public function __construct($itemsPerPage = null, $showPagination = null, $showAdd = null)
    {
        parent::__construct();

        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());

        $this->addComponent($dataColumns = GridFieldDataColumns::create());

        $dataColumns->setDisplayFields([
            'Icon' => [
                'title' => _t(Contact::class . '.ICON', 'Icon'),
                'callback' => function($record, $column, $grid) {
                    return $record->Icon;
                }
            ],
            'Name' => [
                'title' => _t(Contact::class . '.NAME', 'Display name'),
                'callback' => function($record, $column, $grid) {
                    return $record->Name;
                }
            ],
        ]);

        $this->addComponent(GridFieldPaginator::create($itemsPerPage ?? 20));
        $this->addComponent(GridFieldDetailForm::create(null, $showPagination, $showAdd));

        $this->extend('updateConfig');
    }

}
