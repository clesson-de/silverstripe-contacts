<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Models;

use Sabre\VObject\Component\VCard;
use Clesson\Silverstripe\Geocoding\Forms\AddressField;
use Clesson\Silverstripe\Geocoding\Models\Address;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\SearchableDropdownField;
use SilverStripe\Forms\TextField;

/**
 * Represents the employment relationship between a Person and a Company.
 * Both relations are optional to allow incremental data entry.
 *
 * @property int $PersonID
 * @property int $CompanyID
 * @property int $AddressID
 * @property string $Department
 * @method Person Person()
 * @method Company Company()
 * @method Address Address()
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Models
 */
class Employee extends Contact
{
    /** Optional CSS icon for class-aware creation menus. */
    private static string $class_icon = 'font-icon-sitemap';

    /**
     * @inheritdoc
     */
    private static string $table_name = 'Contacts_Employee';

    /**
     * @inheritdoc
     */
    private static array $db = [
        'Department' => 'Varchar(100)',
    ];

    /**
     * @inheritdoc
     */
    private static array $has_one = [
        'Person'  => Person::class,
        'Company' => Company::class,
    ];

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Person']    = _t(__CLASS__ . '.PERSON', 'Person');
        $labels['PersonID']  = _t(__CLASS__ . '.PERSON', 'Person');
        $labels['Company']   = _t(__CLASS__ . '.COMPANY', 'Company');
        $labels['CompanyID'] = _t(__CLASS__ . '.COMPANY', 'Company');
        $labels['Department'] = _t(__CLASS__ . '.DEPARTMENT', 'Department');
        $labels['Address']    = _t(__CLASS__ . '.ADDRESS', 'Work address');
        return $labels;
    }

    /**
     * Returns the full name of the linked person, or an empty string if none is set.
     *
     * @return string
     */
    public function getFullName(): string
    {
        return $this->PersonID ? (string) $this->Person()?->getFullName() : '';
    }

    /**
     * Returns a vCard for the linked person.
     * Falls back to an empty vCard if no person is linked.
     *
     * @return VCard
     */
    public function getVCard(): VCard
    {
        $person = $this->PersonID ? $this->Person() : null;
        return $person ? $person->getVCard() : parent::getVCard();
    }

    /**
     * @inheritdoc
     */
    protected function createDefaultName(): string
    {
        $parts = array_filter([
            $this->PersonID  ? $this->Person()?->getFullName()  : null,
            $this->CompanyID ? $this->Company()?->getFullName() : null,
        ]);

        return implode(' @ ', $parts);
    }

    /**
     * @inheritdoc
     */
    protected function updateSortingName(): void
    {
        $this->SortingName = $this->createDefaultName();
    }

    /**
     * @inheritdoc
     */
    protected function updateInitials(): void
    {
        $person = $this->PersonID ? $this->Person() : null;
        $this->Initials = $person ? (string) $person->Initials : '';
    }

    /**
     * Returns the CMS fields for the employee detail tab.
     *
     * @return FieldList
     */
    protected function getMainCMSFields(): FieldList
    {
        $fields = FieldList::create();

        /** @var SearchableDropdownField $personField */
        $personField = SearchableDropdownField::create('PersonID', $this->fieldLabel('Person'), Person::get()->Sort('Name ASC'));
        $personField->setEmptyString('');
        $fields->add($personField);

        /** @var SearchableDropdownField $companyField */
        $companyField = SearchableDropdownField::create('CompanyID', $this->fieldLabel('Company'), Company::get()->Sort('Name ASC'));
        $companyField->setEmptyString('');
        $fields->add($companyField);

        /** @var TextField $departmentField */
        $departmentField = TextField::create('Department', $this->fieldLabel('Department'));
        $fields->add($departmentField);

        if ($this->exists()) {
            /** @var AddressField $addressField */
            $addressField = AddressField::create('AddressID', $this->fieldLabel('Address'));
            $fields->add($addressField);
        }

        return $fields;
    }

}
