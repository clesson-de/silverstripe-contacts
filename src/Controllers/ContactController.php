<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Controllers;

use Clesson\Silverstripe\Contacts\Models\Contact;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\View\Parsers\URLSegmentFilter;

/**
 * Controller actions for the Contact models.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Controllers
 */
class ContactController extends Controller
{

    /**
     * @inheritdoc
     */
    private static $allowed_actions = [
        'vcard' => 'DOWNLOAD_CONTACTS'
    ];

    /**
     * Download contact as a vCard file.
     */
    public function vcard(HTTPRequest $request): HTTPResponse
    {
        if ($Slug = $this->getRequest()->param('Slug')) {
            if ($contact = Contact::get_by_slug($Slug)) {
                return $this->vcardResponse($contact);
            } else {
                $this->getResponse()->setStatusCode(404);
            }
        } else {
            $this->getResponse()->setStatusCode(400);
        }
        return $this->getResponse();
    }

    /**
     * Builds the file download response with the vCard of the contact.
     *
     * @param Contact $contact
     * @return HTTPResponse
     */
    protected function vcardResponse(Contact $contact): HTTPResponse
    {
        $body = $contact->getVCard()->serialize();
        $filename = URLSegmentFilter::create()->filter($contact->getFullName()) ?: 'unknown';
        return $this->getResponse()
            ->addHeader('Content-Type', 'text/x-vcard; charset=UTF-8')
            ->addHeader('Content-Disposition', 'attachment; filename="' . $filename . '.vcf"')
            ->setBody($body);
    }

}
