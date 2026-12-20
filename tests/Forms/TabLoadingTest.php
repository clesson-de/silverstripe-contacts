<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Tests\Forms;

use Clesson\Silverstripe\Contacts\Models\Company;
use Clesson\Silverstripe\Contacts\Models\ContactConfig;
use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\CompositeField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\TabSet;
use SilverStripe\ORM\DataObject;

/**
 * Verifies that lists in hidden tabs load their rows only when the tab is opened.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Tests
 */
class TabLoadingTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Returns the lists of a form with the information whether their tab is visible at first. */
    private function lists(FieldList $fields, bool $visible = true): array
    {
        $lists = [];
        foreach ($fields as $position => $field) {
            if ($field instanceof GridField) {
                $lists[$field->getName()] = [$field, $visible];
            } elseif ($field instanceof CompositeField) {
                // The CMS opens the first tab of every TabSet, even if the TabSet itself is hidden.
                $inTabSet = $fields->getContainerField() instanceof TabSet;
                $lists += $this->lists($field->FieldList(), $inTabSet ? $position === 0 : $visible);
            }
        }
        return $lists;
    }

    /** Only lists that are hidden at first are loaded later. */
    private function assertLoading(DataObject $record, array $hidden, array $visible = []): void
    {
        $lists = $this->lists($record->getCMSFields());
        foreach ([[$hidden, false], [$visible, true]] as [$names, $isVisible]) {
            foreach ($names as $name) {
                self::assertArrayHasKey($name, $lists, $record::class);
                self::assertSame($isVisible, $lists[$name][1], "$name: position of the tab");
                $loader = $lists[$name][0]->getConfig()->getComponentByType(GridFieldTabLoader::class);
                self::assertSame($isVisible, $loader === null, $name);
            }
        }
    }

    /** The contact manager and a company follow the rule. */
    public function testHiddenListsAreLoadedLater(): void
    {
        $this->logInWithPermission('ADMIN');
        $config = ContactConfig::currentRecord();
        $this->assertLoading($config, ['AddressesGrid', 'AddressTypesGrid'], ['ContactsGrid', 'ContactTagsGrid']);
        $company = Company::create(['Name1' => 'Test company']);
        $company->write();
        $this->assertLoading($company, ['Employees']);
    }

    /** The addresses of all contacts are divided into pages. */
    public function testAddressesArePaged(): void
    {
        $this->logInWithPermission('ADMIN');
        $grid = ContactConfig::currentRecord()->getCMSFields()->dataFieldByName('AddressesGrid');
        self::assertSame(20, $grid->getConfig()->getComponentByType(GridFieldPaginator::class)?->getItemsPerPage());
    }
}
