<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Tests;

use DOMDocument;
use DOMXPath;
use Clesson\Silverstripe\Contacts\Forms\AvatarUploadField;
use Clesson\Silverstripe\Contacts\Helpers\AvatarCrop;
use Clesson\Silverstripe\Contacts\Models\Company;
use Clesson\Silverstripe\Contacts\Models\Contact;
use Clesson\Silverstripe\Contacts\Models\Employee;
use Clesson\Silverstripe\Contacts\Models\Person;
use SilverStripe\Assets\Dev\TestAssetStore;
use SilverStripe\Assets\Flysystem\FlysystemAssetStore;
use SilverStripe\Assets\Image;
use SilverStripe\Assets\Storage\AssetStore;
use SilverStripe\Assets\Upload_Validator;
use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse_Exception;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;

/**
 * Exercises the real CMS field actions, image variants and independent persistence.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Tests
 */
class AvatarUploadFieldTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Dedicated fixture file removed with this test's asset store. */
    private string $source;

    /** Creates a two-colour landscape image in an isolated test asset store. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->logInWithPermission('ADMIN');
        TestAssetStore::activate('ContactsAvatarFieldTest');
        Upload_Validator::config()->set('use_is_uploaded_file', false);
        $this->source = TestAssetStore::base_path() . '/source.png';
        $image = imagecreatetruecolor(40, 20);
        imagefilledrectangle($image, 0, 0, 19, 19, imagecolorallocate($image, 255, 0, 0));
        imagefilledrectangle($image, 20, 0, 39, 19, imagecolorallocate($image, 0, 0, 255));
        imagepng($image, $this->source);
    }

    /** Removes only files in this suite's named test asset store. */
    protected function tearDown(): void
    {
        TestAssetStore::reset();
        parent::tearDown();
    }

    /** All saved contact subtypes use one stable field name without an asset selector. */
    public function testContactSidebarAndMarkup(): void
    {
        foreach ([Company::class, Person::class, Employee::class] as $class) {
            $contact = $this->contact($class);
            self::assertInstanceOf(AvatarUploadField::class, $contact->getCMSFields()->dataFieldByName(Contact::AVATAR));
        }
        $field = $this->field($this->contact());
        $html = (string) $field->FieldHolder();
        self::assertFalse($field->getAttachEnabled());
        self::assertStringContainsString('contact-avatar__silhouette', $html);
        self::assertStringContainsString('<dialog', $html);
        self::assertStringNotContainsString('data-schema', $html);
        self::assertStringNotContainsString('name="Avatar[Files]', $html);
        self::assertGreaterThan(0, json_decode($field->getClientConfig(), true)['limits']['.png']);
        self::assertNull(Person::create()->getCMSFields()->dataFieldByName(Contact::AVATAR));
    }

    /** Removal stays a separately focusable icon button on the portrait, never inside upload. */
    public function testAccessibleRemoveOverlay(): void
    {
        $field = $this->field($this->contact());
        $document = new DOMDocument();
        $document->loadHTML((string) $field->Field(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $button = $xpath->query('//div[@class="contact-avatar__portrait"]/button[@class="contact-avatar__remove"]')->item(0);
        self::assertNotNull($button);
        self::assertSame($field->getEditorLabels()['remove'], $button->getAttribute('aria-label'));
        self::assertSame($field->getEditorLabels()['remove'], $button->getAttribute('title'));
        self::assertSame('', trim($button->textContent));
        self::assertTrue($button->hasAttribute('hidden'));
        self::assertSame(1, $xpath->query('.//svg[@aria-hidden="true"]', $button)->length);
        self::assertSame(0, $xpath->query('//button//button')->length);
    }

    /** Upload commits the crop, preserves the source and does not save other open-form edits. */
    public function testUploadAndStaleFormSave(): void
    {
        $stale = $this->contact();
        $slug = $stale->Slug;
        $stale->Note = 'Unsaved note';
        $field = $this->field($stale);
        $response = $field->upload($this->post($field, $this->uploadData()));
        self::assertSame(200, $response->getStatusCode());
        $saved = Contact::get()->byID($stale->ID);
        self::assertSame('', (string) $saved->Note);
        self::assertSame($slug, $saved->Slug);
        self::assertSame(0.5, (float) $saved->AvatarCropX);
        self::assertSame(file_get_contents($this->source), stream_get_contents($saved->Avatar()->getStream()));
        $field->setValue(['Files' => [999999]]);
        $field->saveInto($stale);
        $stale->write();
        self::assertSame((int) $saved->AvatarID, (int) Contact::get()->byID($stale->ID)->AvatarID);
        self::assertSame('Unsaved note', Contact::get()->byID($stale->ID)->Note);
    }

    /** Cached variants contain the selected side of the source image, never a stretched original. */
    public function testCropRenderingAndLegacyFallback(): void
    {
        $contact = $this->contact();
        $field = $this->field($contact);
        $field->upload($this->post($field, $this->uploadData()));
        $saved = Contact::get()->byID($contact->ID);
        $crop = AvatarCrop::image($saved, 12);
        $pixels = imagecreatefromstring(stream_get_contents($crop->getStream()));
        self::assertSame(12, imagesx($pixels));
        self::assertSame(12, imagesy($pixels));
        self::assertSame(255, imagecolorat($pixels, 6, 6) & 255);
        self::assertSame($crop->getURL(), AvatarCrop::image($saved, 12)->getURL());
        $saved->AvatarCropSize = 0;
        self::assertNotNull(AvatarCrop::image($saved, 12));
        self::assertStringContainsString('ContactAvatar-', (string) Contact::get()->byID($contact->ID)->getAvatarPreview());
    }

    /** Removal survives stale form saves and never deletes the original image record or bytes. */
    public function testRemoveIsImmediateAndNonDestructive(): void
    {
        $stale = $this->contact();
        $field = $this->field($stale);
        $field->upload($this->post($field, $this->uploadData()));
        $saved = Contact::get()->byID($stale->ID);
        $imageID = $saved->AvatarID;
        $field->remove($this->post($field));
        $field->saveInto($saved);
        $saved->write();
        self::assertSame(0, (int) Contact::get()->byID($stale->ID)->AvatarID);
        self::assertSame(0.0, (float) Contact::get()->byID($stale->ID)->AvatarCropSize);
        self::assertTrue((bool) Contact::get()->byID($stale->ID)->GravatarDisabled);
        self::assertTrue(Image::get()->byID($imageID)->exists());
    }

    /** Invalid coordinates cannot replace an existing avatar. */
    public function testInvalidCropDoesNotReplaceAvatar(): void
    {
        $contact = $this->contact();
        $field = $this->field($contact);
        $field->upload($this->post($field, $this->uploadData()));
        $id = Contact::get()->byID($contact->ID)->AvatarID;
        $payload = $this->uploadData();
        $payload['Crop'] = '{"x":0.9,"y":0,"size":1}';
        self::assertSame(400, $field->upload($this->post($field, $payload))->getStatusCode());
        self::assertSame((int) $id, (int) Contact::get()->byID($contact->ID)->AvatarID);
    }

    /** A forged file association without a genuine upload never succeeds. */
    public function testCannotAttachExistingFileID(): void
    {
        $field = $this->field($this->contact());
        $response = $field->upload($this->post($field, ['Files' => [123], 'Crop' => '{"x":0,"y":0,"size":1}']));
        self::assertSame(400, $response->getStatusCode());
    }

    /** Server-side limits apply even when a client bypasses the file picker checks. */
    public function testOversizedUploadRejected(): void
    {
        $contact = $this->contact();
        $field = $this->field($contact);
        $field->getValidator()->setAllowedMaxFileSize(1);
        $response = $field->upload($this->post($field, $this->uploadData()));
        self::assertSame(400, $response->getStatusCode());
        self::assertNotEmpty(json_decode($response->getBody(), true)['message']);
        self::assertSame(0, (int) Contact::get()->byID($contact->ID)->AvatarID);
    }

    /** The server rejects active/vector formats independently of the HTML accept attribute. */
    public function testUnsupportedExtensionRejected(): void
    {
        $field = $this->field($this->contact());
        $data = $this->uploadData();
        $data['Upload']['name'] = 'avatar.svg';
        self::assertSame(400, $field->upload($this->post($field, $data))->getStatusCode());
    }

    /** File contents must decode as an image, not just have an image extension. */
    public function testNonImageRejected(): void
    {
        $field = $this->field($this->contact());
        file_put_contents($this->source, 'This is not a PNG image.');
        self::assertSame(400, $field->upload($this->post($field, $this->uploadData()))->getStatusCode());
    }

    /** Crop coordinates use EXIF-oriented dimensions, matching native browser image decoding. */
    public function testExifOrientationPreservesOriginal(): void
    {
        imagejpeg(imagecreatefrompng($this->source), $this->source);
        $bytes = file_get_contents($this->source);
        $exif = "Exif\0\0II\x2a\0\x08\0\0\0" . pack('v', 1)
            . pack('vvV', 0x0112, 3, 1) . pack('v', 6) . "\0\0" . pack('V', 0);
        $bytes = substr($bytes, 0, 2) . "\xff\xe1" . pack('n', strlen($exif) + 2) . $exif . substr($bytes, 2);
        file_put_contents($this->source, $bytes);
        $field = $this->field($this->contact());
        $data = $this->uploadData();
        $data['Upload']['name'] = 'oriented.jpg';
        $data['Crop'] = '{"x":0,"y":0.5,"size":1}';
        self::assertSame(200, $field->upload($this->post($field, $data))->getStatusCode());
        self::assertSame(20, $field->getRecord()->Avatar()->getWidth());
        self::assertSame(40, $field->getRecord()->Avatar()->getHeight());
        self::assertSame($bytes, stream_get_contents($field->getRecord()->Avatar()->getStream()));
    }

    /** Verifies the configured field route as well as direct method calls. */
    public function testUploadRoute(): void
    {
        $field = $this->field($this->contact());
        $post = $this->post($field, $this->uploadData());
        $request = new HTTPRequest('POST', 'upload', [], $post->postVars());
        $request->setSession(Controller::curr()->getRequest()->getSession());
        self::assertSame(200, $field->handleRequest($request)->getStatusCode());
    }

    /** A view-authorized user receives a working session grant for protected avatar variants. */
    public function testProtectedPreviewGrantsAccess(): void
    {
        $field = $this->field($this->contact());
        $field->upload($this->post($field, $this->uploadData()));
        $file = $field->getRecord()->Avatar()->File;
        $file->protectFile();
        $file->revokeFile();
        $fileID = Injector::inst()->get(AssetStore::class)->getFileID($file->Filename, $file->Hash);
        $session = Controller::curr()->getRequest()->getSession();
        self::assertEmpty(($session->get(FlysystemAssetStore::GRANTS_SESSION) ?? [])[$fileID] ?? null);
        self::assertNotEmpty($field->getPreviewURL());
        self::assertTrue($session->get(FlysystemAssetStore::GRANTS_SESSION)[$fileID]);
    }

    /** CSRF checks also apply to unlinking an avatar. */
    public function testCsrfRequired(): void
    {
        $field = $this->field($this->contact());
        $this->expectException(HTTPResponse_Exception::class);
        $field->remove($this->post($field, [], false));
    }

    /** Readonly and disabled transformations omit controls and reject mutation. */
    public function testReadonlyAndDisabled(): void
    {
        $field = $this->field($this->contact());
        foreach ([$field->performReadonlyTransformation(), $field->performDisabledTransformation()] as $restricted) {
            self::assertFalse($restricted->getCanChange());
            self::assertStringNotContainsString('<input type="file"', (string) $restricted->Field());
            self::assertStringNotContainsString('class="contact-avatar__remove"', (string) $restricted->Field());
        }
        $field->setDisabled(true);
        $this->expectException(HTTPResponse_Exception::class);
        $field->upload($this->post($field, $this->uploadData()));
    }

    /** The endpoint checks contact edit permission independently of asset permissions. */
    public function testContactPermissionRequired(): void
    {
        $field = $this->field($this->contact());
        Security::setCurrentUser(null);
        $this->expectException(HTTPResponse_Exception::class);
        $field->remove($this->post($field));
    }

    /** Contact edit permission alone does not grant permission to upload image assets. */
    public function testAssetPermissionRequired(): void
    {
        $field = $this->field($this->contact());
        $this->logInWithPermission('ACCESS_CONTACTS');
        self::assertTrue($field->getCanChange());
        $this->expectException(HTTPResponse_Exception::class);
        $field->upload($this->post($field, $this->uploadData()));
    }

    /** An old form cannot change a record that has since been deleted. */
    public function testMissingContactRejected(): void
    {
        $contact = $this->contact();
        $field = $this->field($contact);
        Contact::get()->byID($contact->ID)->delete();
        $this->expectException(HTTPResponse_Exception::class);
        $field->remove($this->post($field));
    }

    /** Creates a valid instance of any of the three contact types. */
    private function contact(string $class = Person::class): Contact
    {
        $fields = match ($class) {
            Company::class => ['Name1' => 'Avatar company'],
            Person::class => ['LastName' => 'Avatar person'],
            default => [],
        };
        $contact = $class::create($fields);
        $contact->write();
        return $contact;
    }

    /** Builds a real form and token without depending on the contacts GridField configuration. */
    private function field(Contact $contact): AvatarUploadField
    {
        $field = AvatarUploadField::create(Contact::AVATAR, '');
        $field->setRecord($contact);
        $form = Form::create(Controller::curr(), 'AvatarTest', FieldList::create($field), FieldList::create());
        $form->setFormAction('/avatar-test');
        $form->loadDataFrom($contact);
        SecurityToken::enable();
        return $field;
    }

    /** Produces the normal multipart upload shape; the crop selects only the blue half. */
    private function uploadData(): array
    {
        return [
            'Upload' => ['name' => 'avatar.png', 'tmp_name' => $this->source, 'size' => filesize($this->source), 'error' => UPLOAD_ERR_OK],
            'Crop' => '{"x":0.5,"y":0,"size":1}',
        ];
    }

    /** Creates a request using the owning form's real session security token. */
    private function post(AvatarUploadField $field, array $data = [], bool $valid = true): HTTPRequest
    {
        $token = $field->getForm()->getSecurityToken();
        $data[$token->getName()] = $valid ? $token->getValue() : 'invalid';
        $request = new HTTPRequest('POST', '/avatar-test', [], $data);
        $request->setSession(Controller::curr()->getRequest()->getSession());
        return $request;
    }
}
