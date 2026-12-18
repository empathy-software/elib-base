
# Changelog


## [4.3.1] = 2026-12-18

### Changed

- Docs: prefer bdcli quickstart over hand-run Ansible; on-site `/docs/...` links
- Docs: Prism-friendly `language-*` code fences in getting started


## [4.3.0] = 2026-11-30

### Added

- `File\StoragePath` — shared nested upload directories (`{category}/{h0}/{h1}/{h2}/…`) and `withDerivedPrefix()` so `tn_` / `mid_` apply to the basename only
- Smarty modifier helper `StoragePath::smartyUploadDerived` (register as `upload_derived`)

### Changed

- `File` / `Image` uploads default to nested paths under `uploads/{gallery|images}/…` (`fs_depth` default 3; pass `0` for flat)
- `File::spawn` / `remove` understand nested relatives; derivatives live beside the original (`dir/tn_file.jpg`)
- `File\Upload` uses the same nesting (default category `audio`); optional category / allowed extensions / depth
- `File::getFile()` encodes each path segment without turning `/` into `%2F`


## [4.2.16] = 2026-11-29

### Fixed

- Upload errors: report real PHP upload failures (e.g. file exceeds `upload_max_filesize`) instead of always saying “Empty file?”


## [4.2.15] = 2026-11-29

### Fixed

- HEIC upload detection: accept `heic-sequence` / `octet-stream` when Imagick identifies HEIC/HEIF; treat HEIF format as supported
- Clearer error when Imagick/libheif is missing (`HEIC uploads require Imagick with HEIF/libheif support.`)


## [4.2.14] = 2026-11-29

### Added

- Accept **HEIC/HEIF** uploads; convert to JPEG via Imagick (first frame) then use the normal GD derivative pipeline

### Changed

- `File::getMimeType()` falls back to `finfo` when `getimagesize` fails (needed for HEIC)


## [4.2.13] = 2026-11-29

### Added

- `File::slugifyBasename()` — sanitize upload basenames to `[A-Za-z0-9._-]`

### Changed

- `File::upload()` strips path components and slugifies the on-disk basename (extension still mime-checked)


## [4.2.12] = 2026-11-29

### Added

- Image upload accepts **PNG**, **GIF**, **WebP**, and **AVIF** as well as JPEG
- `File::derivedPrefix()` — normalize `tn` / `tn_` style derivative prefixes
- `File::allowedExtensions()` — lowercase extensions accepted by upload
- `File::getFormat()` — `jpeg` | `png` | `gif` | `webp` | `avif`

### Changed

- `File::create` / `spawn` load and write JPEG/PNG/GIF/WebP/AVIF (PNG/WebP/AVIF keep alpha; GIF animation is flattened to the first frame)
- `File::remove` deletes original + known prefixes only (no broad `glob`)
- Derivative prefix handling is consistent between construct-time upload and `resize()`
- Dropped unused upload-time `fs_depth` path scaffolding

## [4.2.11] = 2026-11-26

### Added

- `Contact::resolveRecipientAddress()` hook so apps can override the contact-form recipient (defaults to `email_recipient`)
- Admin breadcrumb for Vendors edit

### Changed

- `Contact::sendEmail()` uses `resolveRecipientAddress()` instead of requiring `EMAIL_RECIPIENT` before looking up organisation/from

## [4.2.10] = 2026-11-26

### Added

- Assign `is_super_admin` and `is_unscoped_admin` template flags from `VendorContext` in multi-vendor admin
- Admin breadcrumb for Payment providers (list / add / edit)

## [4.2.9] = 2026-11-24

### Added

- Soft multi-vendor hooks in `CurrentUser` when `VendorContext` is available (elib-store): stash vendor/authorId, assign admin template flags, enforce vendor admin module allow-list
- Admin breadcrumb segments for Orders, Promos, and promo detail/edit/upload

### Changed

- `assertAdmin` / `isAdmin`: vendor-row holders may enter admin when multi-vendor is on; `isAdmin` means unscoped/platform admin only
- Admin pagination preserves optional `vendor_id` filter query param


## [4.2.8] = 2026-11-20

### Changed

- Cache `Country::build()` for the request lifetime (cart/checkout call it repeatedly; avoid re-parsing `countries.html`)


## [4.2.7] = 2026-07-15

### Added

- `getProto()` helper and use it for registration confirmation email links (https when SmartySSL is present)

### Changed

- Require `mikejw/empathy` `^4.4.9`


## [4.2.5] = 2026-07-15

### Added

- Add generic methods from `elib-acl`


## [4.2.4] = 2026-07-14

### Fixed

- Allow ELib controllers to disable session


## [4.2.3] = 2026-07-06

### Fixed

- Add guard to prevent any shipping address derived fields from being populated


## [4.2.2] = 2026-04-12

### Fixed

- Contact name validation


## [4.2.1] = 2026-04-08

### Fixed

- Extend CustomController


## [4.2.0] = 2026-03-31

### Changed

- Migrate to Pest


## [4.1.9] = 2026-03-22

### Fixed

- Add id int type
- Add module gen types


## [4.1.8] = 2026-03-11

### Fixed

- Update country code data and add possible check for euopean country code


## [4.1.7] = 2026-02-15

### Fixed

- Get installed lib info without cache


## [4.1.6] = 2026-02-06

### Fixed

- Pagination inner element width


## [4.1.5] = 2026-02-06

### Fixed

- Pagination controls


## [4.1.4] - 2026-01-26

### Fixed

- Pagination labelling


## [4.1.3] - 2026-01-10

### Fixed

- Fix property option js


## [4.1.2] - 2025-12-17

### Fixed

- Add compatibility for ELib Store product property option edits


## [4.1.1] - 2025-12-16

### Fixed

- Typo


## [4.1.0] - 2025-11-29

### Changed

- Upgrade to Bootstrap 5

### Fixed

- Improve register user flow

### Added

- Add admin area footer


## [4.0.9] - 2025-11-14

### Fixed

- Handle user is null in `getUserID` and `assertAdmin`


## [4.0.8] - 2025-08-03

### Fixed

- Send the user user their username


## [4.0.7] - 2025-08-03

### Fixed

- Perform post register after confirmation


## [4.0.6] - 2025-08-03

### Fixed

- Lower case username


## [4.0.5] - 2025-08-03

### Fixed

- Make registration flow work without shipping address


## [4.0.4] - 2025-06-05

### Fixed

- Make caching more usable for React front-end


## [4.0.3] - 2025-06-05

### Fixed

- Make contact fields mandatory


## [4.0.2] - 2025-06-03

### Fixed

- Show list buttons in tinymce


## [4.0.1] - 2025-06-02

### Fixed

- Use user model when detecting user


## [4.0.0] - 2025-05-28

### Changed

- Bump Empathy version
- Smarty `elib` resource improvements

### Fixed

- Misc fixes


## [3.0.0] - 2025-05-23

### Changed

- Bump Empathy version
- Remove `Model.php` class


## [2.0.4] - 2025-05-23

### Fixed

- Improve `findAll` elibs algo


## [2.0.3] - 2025-05-20

### Fixed

- Always set query param for admin js include (caching)


## [2.0.2] - 2025-05-19

### Fixed

- Improve ORM code


## [2.0.1] - 2025-05-18

### Fixed

- Consistent naming for derived image size prefixes


## [2.0.0] - 2025-05-17

### Changed

- Bump `empathy` version
- Improve ORM code


## [1.0.2] - 2025-05-17

### Fixed

- Correct `empathy` dependency version


## [1.0.1] - 2025-05-15

### Fixed

- Deprecate method
