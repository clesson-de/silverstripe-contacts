<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Tests;

use Clesson\Silverstripe\Contacts\Controllers\ContactController;
use Clesson\Silverstripe\Contacts\Models\Company;
use Clesson\Silverstripe\Contacts\Models\Contact;
use Clesson\Silverstripe\Contacts\Models\Employee;
use Clesson\Silverstripe\Contacts\Models\Person;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Component\VCard;
use Sabre\VObject\Reader;
use SilverStripe\Control\HTTPRequest;

class VCardExportTest extends TestCase
{
    public function testPersonCardPreservesStructuredNamesAndEscaping(): void
    {
        $person = new Person();
        $person->FirstName = 'Erika';
        $person->SecondName = 'Anna';
        $person->LastName = 'Müller; Beispiel';
        $person->PersonTitle = 'Dr.';
        $person->Suffix = 'Jr.';

        $card = $person->getVCard();
        self::assertInstanceOf(VCard::class, $card);
        $parsed = Reader::read($card->serialize());
        self::assertSame('3.0', (string) $parsed->VERSION);
        self::assertSame(['Müller; Beispiel', 'Erika', 'Anna', 'Dr.', 'Jr.'], $parsed->N->getParts());
        self::assertSame('Dr. Erika Anna Müller; Beispiel Jr.', (string) $parsed->FN);
    }

    public function testCompanyCardContainsCompanyName(): void
    {
        $company = new Company();
        $company->Name1 = 'Müller & Söhne';
        $parsed = Reader::read($company->getVCard()->serialize());
        self::assertSame('3.0', (string) $parsed->VERSION);
        self::assertSame('Müller & Söhne', (string) $parsed->FN);
        self::assertSame(['Müller & Söhne'], $parsed->ORG->getParts());
    }

    public function testContactAndUnlinkedEmployeeReturnEmptyVersionThreeCards(): void
    {
        foreach ([new Contact(), new Employee()] as $contact) {
            $parsed = Reader::read($contact->getVCard()->serialize());
            self::assertSame('3.0', (string) $parsed->VERSION);
            self::assertFalse(isset($parsed->FN));
        }
    }

    public function testLinkedEmployeeUsesPersonCard(): void
    {
        $person = new Person();
        $person->FirstName = 'Ada';
        $person->LastName = 'Lovelace';
        $employee = new class extends Employee {
            public Person $linkedPerson;

            public function Person(): Person
            {
                return $this->linkedPerson;
            }
        };
        $employee->PersonID = 123;
        $employee->linkedPerson = $person;

        $parsed = Reader::read($employee->getVCard()->serialize());
        self::assertSame('Ada Lovelace', (string) $parsed->FN);
        self::assertSame(['Lovelace', 'Ada', '', '', ''], $parsed->N->getParts());
    }

    public function testDownloadResponseContainsVCard(): void
    {
        $person = new Person();
        $person->FirstName = 'Ada';
        $person->LastName = 'Lovelace';
        $controller = new class extends ContactController {
            public function export(Contact $contact): \SilverStripe\Control\HTTPResponse
            {
                return $this->vcardResponse($contact);
            }
        };

        $response = $controller->export($person);
        self::assertSame('text/x-vcard; charset=UTF-8', $response->getHeader('Content-Type'));
        self::assertSame('attachment; filename="ada-lovelace.vcf"', $response->getHeader('Content-Disposition'));
        self::assertSame('Ada Lovelace', (string) Reader::read($response->getBody())->FN);
    }

    public function testMissingSlugReturnsBadRequest(): void
    {
        $controller = new ContactController();
        $request = new HTTPRequest('GET', '/vcard');
        $controller->setRequest($request);
        self::assertSame(400, $controller->vcard($request)->getStatusCode());
    }
}
