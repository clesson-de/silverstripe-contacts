<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Models;

use Clesson\Silverstripe\Contacts\Forms\GridFieldConfig_ContactsInContactTag;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\Forms\TextField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\ManyManyList;
use SilverStripe\Security\Member;
use SilverStripe\View\Parsers\URLSegmentFilter;
use SilverStripe\Core\Validation\ValidationResult;

/**
 * Represents a tag that can be assigned to contacts.
 *
 * @property string $Name
 * @property string $Ukey
 * @method ManyManyList|Contact[] Contacts()
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Models
 */
class ContactTag extends DataObject
{

    /**
     * @inheritdoc
     */
    private static $table_name = 'Contacts_ContactTag';

    /**
     * @inheritdoc
     */
    private static $default_sort = 'Name ASC';

    /**
     * @config
     * @var array
     */
    private static $default_tags = [];

    /**
     * @inheritdoc
     */
    private static $db = [
        'Name' => 'Varchar(255)',
        'Ukey' => 'Varchar(255)',
    ];

    /**
     * @inheritdoc
     */
    private static $belongs_many_many = [
        'Contacts' => Contact::class,
    ];

    /**
     * @inheritdoc
     */
    private static $summary_fields = [
        'Name',
        'Created',
        'LastEdited',
    ];

    /**
     * @inheritdoc
     */
    public function fieldLabels($includerelations = true): array
    {
        $labels = parent::fieldLabels($includerelations);
        $labels['Title'] = _t(__CLASS__ . '.TITLE', 'Title');
        $labels['Name'] = _t(__CLASS__ . '.NAME', 'Name');
        $labels['Ukey'] = _t(__CLASS__ . '.UKEY', 'Unique key');
        $labels['Contacts'] = _t(__CLASS__ . '.CONTACTS', 'Assigned contacts');
        $labels['Created'] = _t('Clesson\Silverstripe\Contacts\Common.CREATED', 'Created');
        $labels['LastEdited'] = _t('Clesson\Silverstripe\Contacts\Common.LAST_EDITED', 'Last edited');
        $labels['ID'] = _t('Clesson\Silverstripe\Contacts\Common.ID', 'ID');
        return $labels;
    }

    /**
     * @inheritdoc
     */
    public function getCMSFields(): FieldList
    {
        $fields = new FieldList();

        $nameField = TextField::create('Name', $this->fieldLabel('Name'));
        $fields->add($nameField);

        $ukeyField = TextField::create('Ukey', $this->fieldLabel('Ukey'));
        $fields->add($ukeyField);

        $contactsField = GridField::create('Contacts', $this->fieldLabel('Contacts'), $this->Contacts());
        $contactsField->setConfig(new GridFieldConfig_ContactsInContactTag());
        $fields->add($contactsField);

        return $fields;
    }

    /**
     * Validate that Name and Ukey are present.
     *
     * Ukey is checked with the same filter as in onBeforeWrite, so that the validated value
     * is the one that gets stored.
     *
     * @return ValidationResult
     */
    public function validate(): ValidationResult
    {
        $result = parent::validate();

        if (trim((string)$this->Name) === '') {
            $result->addError(_t(Form::class . '.FIELDISREQUIRED', '{name} is required', ['name' => $this->fieldLabel('Name')]));
        }

        $filteredUkey = static::normalize_ukey((string)$this->Ukey);
        if ($filteredUkey === '') {
            $result->addError(_t(Form::class . '.FIELDISREQUIRED', '{name} is required', ['name' => $this->fieldLabel('Ukey')]));
        } else {
            $existingTag = ContactTag::get_by_ukey($filteredUkey);
            if ($existingTag && $existingTag->ID !== $this->ID) {
                $result->addError(_t(Form::class . '.FIELDMUSTBEUNIQUE', '{name} must be unique', ['name' => $this->fieldLabel('Ukey')]));

            }
        }

        return $result;
    }

    /**
     * Only administrators may view contact tags by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canView($member = null): bool
    {
        return (bool)parent::canView($member);
    }

    /**
     * Only administrators may edit contact tags by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canEdit($member = null): bool
    {
        return (bool)parent::canEdit($member);
    }

    /**
     * Only administrators may create contact tags by default; extensions can change this.
     *
     * @param Member|null $member
     * @param array $context
     * @return bool
     */
    public function canCreate($member = null, $context = []): bool
    {
        return (bool)parent::canCreate($member, $context);
    }

    /**
     * Only administrators may delete contact tags by default; extensions can change this.
     *
     * @param Member|null $member
     * @return bool
     */
    public function canDelete($member = null): bool
    {
        return (bool)parent::canDelete($member);
    }

    /**
     * Get a ContactTag by its Ukey.
     *
     * @param string $ukey The Ukey of the ContactTag.
     * @return ContactTag|null The ContactTag if found, null otherwise.
     */
    public static function get_by_ukey(string $ukey): ?ContactTag
    {
        return ContactTag::get()->where(['Ukey' => $ukey])->first();
    }

    /**
     * @inheritdoc
     */
    public function onBeforeWrite(): void
    {
        parent::onBeforeWrite();

        $this->Ukey = static::normalize_ukey((string)$this->Ukey);
    }

    /**
     * Creates the tags configured in $default_tags that do not exist yet.
     *
     * @return void
     */
    public function requireDefaultRecords(): void
    {
        parent::requireDefaultRecords();
        if (static::class === ContactTag::class) {
            $defaultRecords = $this->config()->get('default_tags');
            foreach($defaultRecords as $ukey => $name) {
                $ukey = static::normalize_ukey((string)$ukey);
                $tag = ContactTag::get_by_ukey($ukey);
                if (!$tag) {
                    $tag = ContactTag::create();
                    $tag->Ukey = $ukey;
                    $tag->Name = $name;
                    $validationResult = $tag->validate();
                    if (!$validationResult->isValid()) {
                        DB::alteration_message('Could not create default contact tag ' . $ukey, 'error');
                        continue;
                    }
                    $tag->write();
                    DB::alteration_message('Contact tag ' . $tag->Ukey . ' created', 'created');
                }
            }
        }
    }

    /**
     * Sanitize the Ukey by filtering and formatting it.
     *
     * @param string $ukey The Ukey to sanitize.
     * @return string The sanitized Ukey.
     */
    public static function normalize_ukey(string $ukey): string
    {
        $filter = URLSegmentFilter::create();
        $sanitizedUkey = $filter->filter($ukey);
        return strtoupper(trim($sanitizedUkey, '_-'));
    }
}
