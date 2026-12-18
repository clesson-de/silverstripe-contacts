<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Tests;

use Clesson\Silverstripe\Contacts\Models\Contact;
use Clesson\Silverstripe\Contacts\Models\Person;
use SilverStripe\Control\Controller;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Security\Member;

/**
 * Saves the linked contact through the member form, as the CMS does.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Tests
 */
class ContactableMemberTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logInWithPermission('ADMIN');
    }

    public function testFormShowsTheLinkedContact(): void
    {
        $member = $this->createMember('anna');
        $contact = $this->createPerson('Anna', $member);

        $this->assertSame((int) $contact->ID, (int) $this->memberForm($member)->Fields()->dataFieldByName('ContactID')->getValue());
    }

    public function testFormStoresChangesAndRemovesTheLink(): void
    {
        $member = $this->createMember('anna');
        $first = $this->createPerson('First');
        $second = $this->createPerson('Second');

        $this->save($member, (int) $first->ID);
        $this->assertLinked($member, $first);
        $this->save($member, (int) $second->ID);
        $this->assertLinked($member, $second);
        $this->save($member, 0);
        $this->assertLinked($member, null);
    }

    public function testNewMemberIsLinkedAfterTheFirstWrite(): void
    {
        $contact = $this->createPerson('First');
        $member = Member::create(['FirstName' => 'New', 'Email' => 'new@example.test']);
        $member->saveContactID($contact->ID);
        $member->write();
        $this->assertLinked($member, $contact);
    }

    public function testRefusedMemberChangesDoNotChangeTheLink(): void
    {
        $member = $this->createMember('anna');
        $contact = $this->createPerson('First');
        $member->FirstName = str_repeat('x', 300);
        $member->saveContactID($contact->ID);
        try {
            $member->write();
            $this->fail('The name is too long and must be refused.');
        } catch (ValidationException) {
            $this->assertLinked($member, null);
        }
    }

    public function testWritingAMemberKeepsTheLink(): void
    {
        $member = $this->createMember('anna');
        $contact = $this->createPerson('Anna', $member);
        $member->FirstName = 'Changed';
        $member->write();
        $this->assertLinked($member, $contact);
    }

    public function testContactsOfOtherMembersCannotBeTakenOver(): void
    {
        $owner = $this->createMember('owner');
        $contact = $this->createPerson('Owner', $owner);
        $member = $this->createMember('anna');
        $source = Member::get()->byID($member->ID)->getCMSFields()->dataFieldByName('ContactID')->getSource();
        $this->assertArrayNotHasKey($contact->ID, $source);
        $member->saveContactID($contact->ID);
        $member->write();
        $this->assertLinked($owner, $contact);
        $this->assertLinked($member, null);
    }

    /** Access to a customer's data may depend on the link, so nobody links or unlinks themselves. */
    public function testMembersWithoutContactPermissionCannotChangeTheLink(): void
    {
        $member = $this->createMember('anna');
        $own = $this->createPerson('Own', $member);
        $other = $this->createPerson('Other');
        $this->logInAs($member);
        $this->assertNull($member->getCMSFields()->dataFieldByName('ContactID'));
        foreach ([$other->ID, 0] as $contactID) {
            $member->saveContactID($contactID);
            $member->write();
            $this->assertLinked($member, $own);
        }
    }

    private function save(Member $member, int $contactID): void
    {
        $member = Member::get()->byID($member->ID);
        $form = $this->memberForm($member);
        $form->Fields()->dataFieldByName('ContactID')->setValue($contactID ?: '');
        $form->saveInto($member);
        $member->write();
    }

    private function memberForm(Member $member): Form
    {
        $member = Member::get()->byID($member->ID);
        $field = $member->getCMSFields()->dataFieldByName('ContactID');
        $form = Form::create(Controller::create(), 'Form', FieldList::create($field), FieldList::create());

        return $form->loadDataFrom($member);
    }

    /** Exactly the expected contact carries the account. */
    private function assertLinked(Member $member, ?Contact $contact): void
    {
        $this->assertSame(
            $contact ? [$contact->ID] : [],
            Contact::get()->filter('AccountID', $member->ID)->column('ID')
        );
    }

    private function createMember(string $name): Member
    {
        $member = Member::create(['FirstName' => $name, 'Email' => $name . '@example.test']);
        $member->write();

        return $member;
    }

    private function createPerson(string $name, ?Member $account = null): Person
    {
        $person = Person::create(['LastName' => $name, 'AccountID' => $account?->ID ?? 0]);
        $person->write();

        return $person;
    }
}
