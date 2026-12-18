# Silverstripe Contacts Module

A central, flexible contact management system for Silverstripe 6. Manage companies, persons, and employees in a unified type hierarchy — complete with addresses, tags, payment accounts, avatars, and vCard export.

## Features

- **Contact type hierarchy** — abstract base class `Contact` with concrete subclasses `Company`, `Person`, and `Employee`
- **Company** — stores company name and optional suffix
- **Person** — stores gender, title, first/last name, nickname, birthday, marital status, and more
- **Employee** — links a `Person` to a `Company`, representing a working relationship
- **One address per contact** — each contact type has a single `has_one Address` relation; the semantic address type (home, business, work) is implied by the contact type
- **Tag system** — assign contacts to one or more groups via `ContactTag`
- **Payment accounts** — link bank accounts, credit cards, and online accounts via `ContactPaymentAccountsExtension` (requires `clesson-de/silverstripe-payment-accounts`)
- **Avatar upload** — local image picker with manual crop/zoom, circular preview and immediate saving
- **vCard download** — export any contact as a `.vcf` file (requires `DOWNLOAD_CONTACTS` permission)
- **CMS member linking** — optionally link a contact to a Silverstripe `Member` account
- **Website owner** — designate one contact as the site owner, accessible globally in templates
- **Permissions** — fine-grained CMS permissions (`USE_CONTACTS`, `DOWNLOAD_CONTACTS`)
- **Extensible CMS layout** — sidebar + main tabs layout with extension hooks
- **Delete protection** — `Company` and `Person` records linked to an `Employee` cannot be deleted

---

## Requirements

| Dependency | Version |
|---|---|
| PHP | `^8.3` |
| silverstripe/framework | `^6` |
| silverstripe/assets | `^3` |
| silverstripe/asset-admin | `^3` |
| clesson-de/silverstripe-geocoding | `^1` |
| clesson-de/silverstripe-payment-accounts | `^1` |
| sabre/vobject | `^5.0` |
| giggsey/libphonenumber-for-php | `^8.13` |
| lekoala/silverstripe-cms-actions | `^2` |
| symbiote/silverstripe-gridfieldextensions | `^5` |
| clesson-de/silverstripe-gridfield-pro | `^1` |

---

## Installation

```bash
composer require clesson-de/silverstripe-contacts
```

```bash
composer vendor-expose
```

Then run `/dev/build?flush=all`.

---

## vCard API compatibility

`Contact::getVCard()` returns a `Sabre\VObject\Component\VCard` (vCard 3.0).
Call `serialize()` to obtain its content; the former JeroenDesloovere vCard API,
including `download()`, is no longer available. Downloads use `.vcf` for all
clients; the legacy `.ics` workaround for iOS versions before 8 is not supported.

## Data Model

### Contact hierarchy

```
Contact (base class)
├── Company        — Name1, Name2, Address (business)
├── Person         — Gender, Title, FirstName, LastName, …, Address (home)
└── Employee       — has_one Person, has_one Company, Address (work)
```

`Contact` is not declared with PHP's `abstract` keyword because Silverstripe's ORM requires concrete instantiation for `has_one` stubs. An Injector mapping in `_config/config.yml` maps `Contact` → `Person` as a fallback.

The CMS uses `GridFieldAddNewDropdown` to offer `Company`, `Person`, and `Employee` as creation options.

### Contact manager toolbar

`GridFieldConfig_ContactsInContactManager` uses GridField Pro's responsive
`GridFieldToolbar`. Contact-type and tag filters occupy named slots on the left;
the **Downloads** menu and separate creation dropdown remain on the right. The
toolbar is subtly shaded, without visible section headings. Compact filter
toggles and action buttons form joined groups with rounded outer corners;
creation/download buttons share a neutral background and retain icons and text. The alphabet filter
occupies its own full-width row: a single-line strip on desktop/tablet (scrolling
locally if necessary), and a character dropdown with an **All** reset on mobile.
Touch devices retain larger hit targets. Existing filter defaults and export handlers
are unchanged. The menu groups the phone-list Excel, birthday Excel and birthday
PDF downloads, preserving the current filter state in their links. Download
visibility and endpoints require the contact records' view permission
(`ACCESS_CONTACTS`). The export components retain standalone buttons elsewhere
when created without the menu-only constructor flag.
The creation menu uses each model's optional `class_icon` configuration:
company (`font-icon-home`), person (`font-icon-torso`) and employee
(`font-icon-sitemap`). Override these through Silverstripe configuration;
an empty value hides a model's icon without changing its label.

`GridFieldConfig_AddressesInContactManager` uses the same toolbar appearance.
The existing city, region and country dropdown filters form a compact group on
the left, with a neutral **New** action on the right. Filter behaviour and address
columns remain unchanged. The address filter components accept an optional target
fragment in their constructor; their default remains `before` for existing uses.

Contact, address, contact-group and address-type lists use `GridFieldRecordDates` instead of separate
timestamp columns. The combined column shows creation and modification dates
using the current member's formats and sorts by `LastEdited`.

### Shared fields (on `Contact`)

| Field | Type | Description |
|---|---|---|
| `Name` | `Varchar(255)` | Computed display name |
| `SortingName` | `Varchar(255)` | Computed sorting key |
| `Slug` | `Varchar(100)` | URL-safe unique slug |
| `Initials` | `Varchar(10)` | Computed initials |
| `Note` | `Text` | Free-text note |

### Relations (on `Contact`)

| Relation | Type | Target |
|---|---|---|
| `Account` | `has_one` | `Member` |
| `Avatar` | `has_one` | `Image` |
| `Address` | `has_one` | `Address` |
| `Tags` | `many_many` | `ContactTag` |

### Extensions registered by this module

| Extension | Applied to | Adds |
|---|---|---|
| `ContactPaymentAccountsExtension` | `Contact` | `has_many PaymentAccounts` |
| `PaymentAccountContactExtension` | `PaymentAccount` | `has_one Contact` |
| `ContactableMember` | `Member` | Reverse link to `Contact`; the field **Linked contact** needs the permission `ACCESS_CONTACTS` |
| `SiteConfigOwner` | `SiteConfig` | `has_one SiteOwner → Contact` |

---

## Configuration

### Contact avatars

Saved companies, persons and employees have a square avatar control in the
upper-left sidebar. Without an avatar it shows a person silhouette. Click the
silhouette or current image to select a local JPEG, PNG or WebP image; selecting
existing assets is not offered.

The crop dialog supports dragging (or arrow keys) and zooming, with a circular
preview of the chosen square crop. **Apply** uploads the unchanged original and
immediately saves the avatar and crop on the contact. **Cancel** does not upload
or change the current avatar. The black cross on a white circular background at
the avatar's upper-right edge immediately clears the association and restores the
silhouette without deleting the original asset. It appears on hover or keyboard
focus and remains visible on touch devices. Its tooltip and accessible label are
**Remove avatar**. This also disables automatic Gravatar imports for that contact.

Successful uploads and removals display native Silverstripe CMS success toasts,
not messages below the avatar. Loading feedback and errors remain inline in the
field or crop dialog.

Avatar changes are independent of the contact form: they remain saved even if
other edits are discarded, and they do not save unrelated unsaved fields.
Existing contact edit and asset upload permissions and configured upload size
limits apply. Readonly/disabled fields do not offer upload or remove actions.

The component, template, scripts and styles live entirely in this module.
Optional `AvatarCropX`, `AvatarCropY` and `AvatarCropSize` coordinates are stored
on `Contact`; the source image is never overwritten. Contact list icons and
avatar previews use the same cached crop, with a CSS circular mask. Avatars in
contact tables are circular and limited to 40 by 40 pixels. Legacy
avatars without crop metadata use a centered square crop. Existing list initials
and empty-image fallbacks remain unchanged.

After updating, run `/dev/build?flush=all` to add the avatar fields, then
`composer vendor-expose` to expose the bundled assets.

### Website owner

The module adds a dropdown to your `SiteConfig` for selecting a contact as the website owner. The selected contact is available as a global template variable:

```html
<% if $siteOwner %>
    <% with $siteOwner %>
        <p>&copy; All rights reserved by $Name</p>
    <% end_with %>
<% end_if %>
```

Or via PHP:

```php
$owner = Contact::current_site_owner();
```

### Contact tags

Define tags that are created automatically on `/dev/build`:

```yml
Clesson\Silverstripe\Contacts\Models\ContactTag:
  default_tags:
    client: 'Clients'
    customer: 'Customers'
```

### Address types

Address types are managed by the `clesson-de/silverstripe-geocoding` module. Configure default types in your project's `_config/config.yml`:

```yml
Clesson\Silverstripe\Geocoding\Models\AddressType:
  default_tags:
    invoice-address: 'Invoice address'
    delivery-address: 'Delivery address'
```

---

## Developer Documentation

### CodeGuard

CodeGuard is included as a development dependency. Before each commit, run the
module checks and review the results:

```bash
vendor/bin/silverstripe-codeguard check --type=module
```

### Query helpers

```php
use Clesson\Silverstripe\Contacts\Models\Contact;

// Get a single contact by its URL slug
$contact = Contact::get_by_slug('roy-orbison');

// Get all contacts with a specific tag (by unique key)
$clients = Contact::get_by_tag('client');

// Get the site owner
$owner = Contact::current_site_owner();
```

### Working with contact types

```php
use Clesson\Silverstripe\Contacts\Models\Company;
use Clesson\Silverstripe\Contacts\Models\Person;
use Clesson\Silverstripe\Contacts\Models\Employee;

// Create a company
$company = Company::create();
$company->Name1 = 'Acme Inc.';
$company->write();

// Create a person
$person = Person::create();
$person->FirstName = 'Jane';
$person->LastName  = 'Doe';
$person->write();

// Create an employee linking person and company
$employee = Employee::create();
$employee->PersonID  = $person->ID;
$employee->CompanyID = $company->ID;
$employee->write();

// Each contact type returns a formatted full name
echo $company->getFullName();  // "Acme Inc."
echo $person->getFullName();   // "Jane Doe"
echo $employee->getFullName(); // "Jane Doe (Acme Inc.)"
```

### vCard download

The module exposes a public route for vCard downloads:

```
/contact/vcard/{slug}
```

Requires the `DOWNLOAD_CONTACTS` permission. The `Contact` model provides a `getvCardLink()` method and a CMS action button.

### CMS structure

The **Contacts** CMS section is a `SingleRecordAdmin` backed by the `ContactConfig` singleton. It renders three top-level tabs:

| Tab | Content |
|---|---|
| **Contacts** | Full list of all `Contact` records (Company, Person, Employee) |
| **Addresses** | Full list of all `Address` records |
| **Administration** | Inner tabs for `ContactTag` and `AddressType` records |

### CMS extension hooks

The contact detail form can be extended via Silverstripe extension hooks:

| Hook | Description |
|---|---|
| `updateMainTabSet(TabSet $tabSet)` | Add or modify main tabs |
| `updateMarginalCMSFields(FieldList $fields)` | Add fields to the sidebar |
| `updateFixedMarginalCMSFields(FieldList $fields)` | Add fields to the fixed sidebar area |
| `updateSlug(string &$slug)` | Modify the auto-generated slug before it is saved |

### Permissions

| Permission | Description |
|---|---|
| `USE_CONTACTS` | View, create, edit, and delete contacts |
| `DOWNLOAD_CONTACTS` | Download contacts as vCard files |

---

## Frontend Assets

The module ships with compiled admin CSS and JavaScript in `client/admin/dist/`.  
If you want to modify the styles, you need to recompile them.

The source files are in `client/admin/src/`.

#### Prerequisites

The required Node.js version is specified in `.nvmrc` (currently Node 22).  
If you use [nvm](https://github.com/nvm-sh/nvm), switch to the correct version with:

```bash
nvm use
```

#### Install dependencies

```bash
npm install
```

#### Build

```bash
npm run build
```

| Script | Input | Output |
|---|---|---|
| `build:js` | `client/admin/src/index.js` | `client/admin/dist/bundle.js` |
| `build:css` | `client/admin/src/scss/ss-contacts.scss` | `client/admin/dist/bundle.css` |

The avatar field loads the bundled editor when rendered. After building, expose
the compiled files with `composer vendor-expose`. The separate
`address-region-dropdown.js` bundle continues to be loaded through the CMS
configuration.

#### Avatar regression tests

Run the frontend crop and interaction tests with Node 22:

```bash
npm test
```

From the development application's root, run the focused PHP tests with fresh
manifests (the integration tests use a temporary database and test asset store):

```bash
SS_PHPUNIT_FLUSH=1 vendor/bin/phpunit --bootstrap silverstripe-contacts/tests/bootstrap.php silverstripe-contacts/tests
```

#### Watch mode (during development)

```bash
npm run watch
```

> **Note:** The output filenames `bundle.js` and `bundle.css` are **static** and must not be renamed — they are referenced by name in PHP.
