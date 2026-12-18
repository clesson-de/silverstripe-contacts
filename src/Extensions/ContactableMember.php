<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Extensions;

use Clesson\Silverstripe\Contacts\Models\Contact;
use SilverStripe\Core\Extension;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataList;

/**
 * Extends the Member model to allow linking a Member to a Contact record.
 *
 * The link is stored on the contact (Contact.AccountID). Websites may derive access from it, so only
 * members who are allowed to edit the contact can change it, not the member in their own profile.
 *
 * @property-read int $ContactID
 * @method Contact Contact()
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Extensions
 */
class ContactableMember extends Extension
{

    /**
     * @inheritdoc
     */
    private static $belongs_to = [
        'Contact' => Contact::class,
    ];

    /**
     * Contact chosen in the form, stored after the member has been written. Null means unchanged.
     */
    private ?int $submittedContactID = null;

    /**
     * Adds translated labels for fields and relations contributed by this extension.
     *
     * @param array $labels
     */
    public function updateFieldLabels(&$labels): void
    {
        $labels['Contact'] = _t(__CLASS__ . '.CONTACT', 'Linked contact');
        $labels['ContactID'] = _t(__CLASS__ . '.CONTACT', 'Linked contact');
    }

    /**
     * Adds the linked Contact dropdown to the Member CMS edit form.
     *
     * Contacts that belong to another member are not offered.
     *
     * @param FieldList $fields
     */
    public function updateCMSFields(FieldList $fields): void
    {
        if (!Contact::singleton()->canEdit()) {
            return;
        }

        $contactField = DropdownField::create(
            'ContactID',
            $this->getOwner()->fieldLabel('Contact'),
            $this->getLinkableContacts()->sort('Name ASC')->map('ID', 'Name')
        );
        $contactField->setEmptyString('');
        $fields->addFieldToTab('Root.Main', $contactField);
    }

    /**
     * Returns the ID of the linked contact, 0 without a link.
     *
     * @return int
     */
    public function getContactID(): int
    {
        $memberID = (int) $this->getOwner()->ID;

        return $memberID ? (int) Contact::get()->filter('AccountID', $memberID)->first()?->ID : 0;
    }

    /**
     * Receives the value of the form field; a new member has no ID yet, so it is stored later.
     *
     * @param mixed $contactID
     * @return void
     */
    public function saveContactID(mixed $contactID): void
    {
        $this->submittedContactID = (int) $contactID;
    }

    /**
     * Stores the submitted link together with other changes to the member.
     *
     * @return void
     */
    public function onAfterWrite(): void
    {
        $this->storeSubmittedContact();
    }

    /**
     * Stores the submitted link if it is the only change, the member itself is not written then.
     *
     * The framework also calls this hook when the write was refused because of invalid data.
     *
     * @return void
     */
    public function onAfterSkippedWrite(): void
    {
        $owner = $this->getOwner();
        if ($this->submittedContactID !== null && $owner->isInDB() && $owner->validate()->isValid()) {
            $this->storeSubmittedContact();
        }
    }

    /**
     * Moves the account from the previous contact to the submitted one.
     *
     * @return void
     */
    private function storeSubmittedContact(): void
    {
        $contactID = $this->submittedContactID;
        $this->submittedContactID = null;
        if ($contactID === null || $contactID === $this->getContactID()) {
            return;
        }

        $contact = $contactID ? $this->getLinkableContacts()->byID($contactID) : null;
        if (($contactID && !$contact) || !Contact::singleton()->canEdit()) {
            return;
        }

        $memberID = (int) $this->getOwner()->ID;
        foreach (Contact::get()->filter('AccountID', $memberID)->exclude('ID', $contactID) as $previous) {
            $previous->AccountID = 0;
            $previous->write();
        }
        if ($contact) {
            $contact->AccountID = $memberID;
            $contact->write();
        }
    }

    /**
     * Returns contacts without an account and those of this member.
     *
     * @return DataList<Contact>
     */
    private function getLinkableContacts(): DataList
    {
        return Contact::get()->filter('AccountID', array_unique([0, (int) $this->getOwner()->ID]));
    }

}
