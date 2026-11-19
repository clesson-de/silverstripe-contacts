<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\Contacts\Forms;

use Clesson\Silverstripe\Contacts\Helpers\AvatarCrop;
use Clesson\Silverstripe\Contacts\Models\Contact;
use InvalidArgumentException;
use JsonException;
use SilverStripe\AssetAdmin\Forms\UploadField;
use SilverStripe\Assets\Folder;
use SilverStripe\Assets\Image;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\ORM\DataObjectInterface;
use SilverStripe\ORM\FieldType\DBHTMLText;
use SilverStripe\View\Requirements;

/**
 * Upload-only contact avatar editor with independently persisted crop coordinates.
 *
 * @package Clesson\Silverstripe\Contacts
 * @subpackage Forms
 */
class AvatarUploadField extends UploadField
{
    /** Field actions use the owning CMS form's routing and security token. */
    private static array $allowed_actions = ['upload', 'remove'];

    /** Native markup deliberately does not mount the standard React UploadField. */
    protected $schemaComponent = null;

    /** Configures a single supported raster image and the contacts-local template. */
    public function __construct(string $name, ?string $title = null)
    {
        parent::__construct($name, $title);
        $this->setTemplate('Clesson/Silverstripe/Contacts/Forms/AvatarUploadField');
        $this->setAttachEnabled(false);
        $this->setIsMultiUpload(false);
        $this->setAllowedMaxFileNumber(1);
        $this->setAllowedExtensions(['jpg', 'jpeg', 'png', 'webp']);
        $this->setFolderName('avatar');
    }

    /** Keeps the standard UploadField Entwine selector away from this field. */
    public function Type(): string
    {
        return 'contact-avatar-field';
    }

    /** Loads the bundled editor only when the field is rendered. */
    public function Field($properties = []): DBHTMLText
    {
        Requirements::javascript('clesson-de/silverstripe-contacts:client/admin/dist/bundle.js');
        Requirements::css('clesson-de/silverstripe-contacts:client/admin/dist/bundle.css');
        return parent::Field($properties);
    }

    /** Regular form submissions cannot upload or attach files through this field. */
    public function setValue($value, $record = null): static
    {
        if ($record instanceof Contact) {
            $this->setRecord($record);
        }
        $this->value = null;
        return $this;
    }

    /** Prevents an older open contact form from undoing an immediate avatar update. */
    public function saveInto(DataObjectInterface $record): void
    {
        if (!$record instanceof Contact || !$record->isInDB()) {
            return;
        }
        $current = Contact::get()->byID($record->ID);
        if (!$current) {
            $this->httpError(404);
        }
        foreach ([Contact::AVATAR . 'ID', Contact::AVATAR_CROP_X, Contact::AVATAR_CROP_Y, Contact::AVATAR_CROP_SIZE] as $field) {
            $record->setField($field, $current->getField($field));
        }
    }

    /** Whether the template may expose upload and remove controls. */
    public function getCanChange(): bool
    {
        $record = $this->getRecord();
        return !$this->isReadonly() && !$this->isDisabled()
            && $record instanceof Contact && $record->isInDB() && $record->canEdit();
    }

    /** Returns the same persisted crop used by contact list previews. */
    public function getPreviewURL(): string
    {
        $record = $this->getRecord();
        return $record instanceof Contact ? (AvatarCrop::image($record, 320)?->getURL(true) ?? '') : '';
    }

    /** Supplies escaped, translated options to the native JavaScript editor. */
    public function getClientConfig(): string
    {
        $token = $this->getForm()->getSecurityToken();
        return json_encode([
            'uploadURL' => $this->Link('upload'),
            'removeURL' => $this->Link('remove'),
            'tokenName' => $token->getName(),
            'tokenValue' => $token->getValue(),
            'accept' => implode(',', array_map(static fn (string $ext): string => '.' . $ext, $this->getAllowedExtensions())),
            'limits' => $this->getFileLimits(),
            'labels' => $this->getEditorLabels(),
        ], JSON_THROW_ON_ERROR);
    }

    /** Resolves lazy framework defaults and per-extension limits before the picker opens. */
    private function getFileLimits(): array
    {
        $limits = [];
        foreach ($this->getAllowedExtensions() as $extension) {
            $limits['.' . $extension] = $this->getValidator()->getAllowedMaxFileSize($extension) ?: null;
        }
        return $limits;
    }

    /** Accessible labels and explicit upload feedback shared by template and script. */
    public function getEditorLabels(): array
    {
        return [
            'choose' => _t(__CLASS__ . '.CHOOSE', 'Upload or replace avatar'),
            'remove' => _t(__CLASS__ . '.REMOVE', 'Remove avatar'),
            'title' => _t(__CLASS__ . '.TITLE', 'Choose avatar crop'),
            'instructions' => _t(__CLASS__ . '.INSTRUCTIONS', 'Drag the image or use the arrow keys to position it. Adjust the zoom to choose the crop.'),
            'zoom' => _t(__CLASS__ . '.ZOOM', 'Zoom'),
            'confirm' => _t(__CLASS__ . '.CONFIRM', 'Apply'),
            'cancel' => _t(__CLASS__ . '.CANCEL', 'Cancel'),
        ] + $this->getStatusLabels();
    }

    /** Translates asynchronous status and failure messages. */
    private function getStatusLabels(): array
    {
        return [
            'uploading' => _t(__CLASS__ . '.UPLOADING', 'Uploading avatar...'),
            'removing' => _t(__CLASS__ . '.REMOVING', 'Removing avatar...'),
            'saved' => _t(__CLASS__ . '.SAVED', 'Avatar saved.'),
            'removed' => _t(__CLASS__ . '.REMOVED', 'Avatar removed.'),
            'error' => _t(__CLASS__ . '.ERROR', 'The avatar could not be saved. Please try again.'),
            'imageError' => _t(__CLASS__ . '.IMAGE_ERROR', 'Choose a valid JPEG, PNG or WebP image within the allowed file size.'),
        ];
    }

    /** Uploads the unchanged original and commits only this contact's avatar state. */
    public function upload(HTTPRequest $request): HTTPResponse
    {
        $contact = $this->editableContact($request);
        $this->checkUploadPermission();
        try {
            return $this->receiveAvatar($contact, $request);
        } catch (InvalidArgumentException | JsonException $exception) {
            return $this->jsonResponse(['message' => _t(__CLASS__ . '.INVALID_CROP', 'The image or selected crop is invalid. Please choose another image or crop.')], 400);
        } catch (ValidationException $exception) {
            return $this->jsonResponse(['message' => $exception->getMessage()], 400);
        }
    }

    /** Keeps image and crop changes together on the freshly loaded contact. */
    private function receiveAvatar(Contact $contact, HTTPRequest $request): HTTPResponse
    {
        $crop = $this->readCrop($request);
        $image = $this->receiveImage($request);
        AvatarCrop::pixels($crop, $image->getWidth(), $image->getHeight());
        $contact->AvatarID = $image->ID;
        $this->setCrop($contact, $crop);
        return $this->persist($contact);
    }

    /** Unlinks the avatar without deleting the original asset or any shared references. */
    public function remove(HTTPRequest $request): HTTPResponse
    {
        $contact = $this->editableContact($request);
        $contact->AvatarID = 0;
        $contact->GravatarDisabled = true;
        $this->setCrop($contact, ['x' => 0, 'y' => 0, 'size' => 0]);
        return $this->persist($contact);
    }

    /** Requires a POST, CSRF token and edit permission on a freshly loaded contact. */
    private function editableContact(HTTPRequest $request): Contact
    {
        if (!$request->isPOST() || !$this->getForm()->getSecurityToken()->checkRequest($request)) {
            $this->httpError(400);
        }
        if (!$this->getCanChange()) {
            $this->httpError(403);
        }
        $contact = Contact::get()->byID($this->getRecord()->ID);
        if (!$contact) {
            $this->httpError(404);
        }
        if (!$contact->canEdit()) {
            $this->httpError(403);
        }
        return $contact;
    }

    /** Uses the existing asset folder's permissions, including permission to create it. */
    private function checkUploadPermission(): void
    {
        if (!$this->getUploadEnabled()) {
            $this->httpError(403);
        }
        $folder = Folder::find($this->getFolderName());
        if (!$folder) {
            if (!Folder::singleton()->canCreate()) {
                $this->httpError(403);
            }
            $folder = Folder::find_or_make($this->getFolderName());
        }
        if (!Image::singleton()->canCreate(null, ['Parent' => $folder])) {
            $this->httpError(403);
        }
    }

    /** Decodes crop metadata separately from any untrusted file association IDs. */
    private function readCrop(HTTPRequest $request): array
    {
        $value = $request->postVar('Crop');
        if (!is_string($value)) {
            throw new InvalidArgumentException('Missing avatar crop.');
        }
        $crop = json_decode($value, true, 4, JSON_THROW_ON_ERROR);
        if (!is_array($crop)) {
            throw new InvalidArgumentException('Invalid avatar crop.');
        }
        return $crop;
    }

    /** Reuses Silverstripe's genuine-upload, extension and size validation. */
    private function receiveImage(HTTPRequest $request): Image
    {
        $upload = $request->postVar('Upload');
        if (!is_array($upload) || !is_string($upload['name'] ?? null)
            || !is_string($upload['tmp_name'] ?? null) || !is_int($upload['error'] ?? null)
            || !is_int($upload['size'] ?? null)
        ) {
            throw new InvalidArgumentException('Missing avatar upload.');
        }
        $image = $this->saveTemporaryFile($upload, $error);
        if (!$image instanceof Image || $error || !$image->getWidth() || !$image->getHeight()) {
            $message = $error ?: _t(__CLASS__ . '.IMAGE_ERROR', 'Choose a valid JPEG, PNG or WebP image within the allowed file size.');
            throw new ValidationException($message);
        }
        return $image;
    }

    /** Applies coordinates together so they cannot refer to a different avatar. */
    private function setCrop(Contact $contact, array $crop): void
    {
        $contact->setField(Contact::AVATAR_CROP_X, $crop['x']);
        $contact->setField(Contact::AVATAR_CROP_Y, $crop['y']);
        $contact->setField(Contact::AVATAR_CROP_SIZE, $crop['size']);
    }

    /** Generates the preview before committing and returns success only after persistence. */
    private function persist(Contact $contact): HTTPResponse
    {
        $preview = AvatarCrop::image($contact, 320);
        if ($contact->AvatarID && !$preview) {
            throw new ValidationException(_t(__CLASS__ . '.IMAGE_ERROR', 'Choose a valid JPEG, PNG or WebP image within the allowed file size.'));
        }
        $url = $preview?->getURL(true) ?? '';
        $contact->write();
        $this->setRecord($contact);
        return $this->jsonResponse(['url' => $url]);
    }

    /** Keeps responses private and exposes only the resulting preview URL. */
    private function jsonResponse(array $data, int $status = 200): HTTPResponse
    {
        return (new HTTPResponse(json_encode($data, JSON_THROW_ON_ERROR), $status))
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('Cache-Control', 'no-store');
    }
}
