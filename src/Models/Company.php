<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Models;

use Clesson\Silverstripe\Autocomplete\Forms\AutocompleteField;
use Clesson\Silverstripe\Contacts\Forms\GridFieldConfig_EmployeesInCompany;
use Sabre\VObject\Component\VCard;
use Clesson\Silverstripe\Geocoding\Forms\AddressField;
use Clesson\Silverstripe\Geocoding\Models\Address;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\Tab;
use SilverStripe\Forms\TabSet;
use SilverStripe\ORM\HasManyList;

/**
 * Represents a company or organisation.
 *
 * @property string $Name1
 * @property string $Name2
 * @property int $AddressID
 * @method Address Address()
 * @method HasManyList|Employee[] Employees()
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Models
 */
class Company extends Contact
{
    /** Optional CSS icon for class-aware creation menus. */
    private static string $class_icon = 'font-icon-home';

    /**
     * @inheritdoc
     */
    private static string $table_name = 'Contacts_Company';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Name1' => 'Varchar(150)',
        'Name2' => 'Varchar(150)',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_many = [
        'Employees' => Employee::class . '.Company',
    ];

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Name1']     = _t(__CLASS__ . '.NAME1', 'Company name');
        $labels['Name2']     = _t(__CLASS__ . '.NAME2', 'Company name suffix');
        $labels['Address']   = _t(__CLASS__ . '.ADDRESS', 'Business address');
        $labels['Employees'] = _t(__CLASS__ . '.EMPLOYEES', 'Employees');
        return $labels;
    }

    /**
     * Validates the record before writing.
     * Name1 is required.
     *
     * @return ValidationResult
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (!$this->Name1) {
            $result->addError(_t(Form::class . '.FIELDISREQUIRED', '{name} is required', ['name' => $this->fieldLabel('Name1')]));
        }
        return $result;
    }

    /**
     * Prevents deletion when this company is linked to one or more employees.
     *
     * @param \SilverStripe\Security\Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        if (Employee::get()->filter('CompanyID', (int) $this->ID)->exists()) {
            return false;
        }
        return parent::canDelete($member);
    }

    /**
     * Returns the company's primary name (Name1).
     *
     * @return string
     */
    public function getFullName(): string
    {
        return (string) $this->Name1;
    }

    /**
     * Returns a vCard for this company.
     *
     * @return VCard
     */
    public function getVCard(): VCard
    {
        return new VCard([
            'VERSION' => '3.0',
            'FN' => (string) $this->Name1,
            'ORG' => [(string) $this->Name1],
        ], false);
    }

    /**
     * @inheritdoc
     */
    protected function createDefaultName(): string
    {
        return (string) $this->Name1;
    }

    /**
     * @inheritdoc
     */
    protected function updateSortingName(): void
    {
        $this->SortingName = implode(' ', array_filter(
            [(string) $this->Name1, (string) $this->Name2],
            fn(string $s) => strlen(trim($s)) > 0
        ));
    }

    /**
     * @inheritdoc
     */
    protected function updateInitials(): void
    {
        $parts = array_filter(
            [(string) $this->Name1],
            fn(string $s) => strlen(trim($s)) > 0
        );

        $this->Initials = substr(implode('', array_map(
            fn(string $s) => substr(strtoupper(trim($s)), 0, 1),
            $parts
        )), 0, 2);
    }

    /**
     * Returns the CMS fields for the company detail tab.
     *
     * @return FieldList
     */
    protected function getMainCMSFields(): FieldList
    {
        $fields = FieldList::create();

        /** @var AutocompleteField $name1Field */
        $name1Field = AutocompleteField::create('Name1', $this->fieldLabel('Name1'))
            ->setSourceModel(self::class, 'Name1')
            ->setLimit(10)
            ->setMinChars(2);
        $name1Field->addExtraClass('raised');
        $fields->add($name1Field);

        /** @var AutocompleteField $name2Field */
        $name2Field = AutocompleteField::create('Name2', $this->fieldLabel('Name2'))
            ->setSourceModel(self::class, 'Name2')
            ->setLimit(10)
            ->setMinChars(2);
        $fields->add($name2Field);

        if ($this->exists()) {
            /** @var AddressField $addressField */
            $addressField = AddressField::create('AddressID', $this->fieldLabel('Address'));
            $fields->add($addressField);
        }

        return $fields;
    }

    /**
     * Extends the main tab set with an Employees tab for saved records.
     *
     * @return TabSet
     */
    protected function getMainTabSet(): TabSet
    {
        $tabSet = parent::getMainTabSet();

        if ($this->exists()) {
            /** @var GridField $employeesField */
            $employeesField = GridField::create(
                'Employees',
                $this->fieldLabel('Employees'),
                $this->Employees(),
                GridFieldConfig_EmployeesInCompany::create()
            );

            $employeesTab = new Tab('Employees', _t(__CLASS__ . '.EMPLOYEES', 'Employees'));
            $employeesTab->FieldList()->add($employeesField);
            $tabSet->insertAfter('ContactDetails', $employeesTab);
        }

        return $tabSet;
    }

}
