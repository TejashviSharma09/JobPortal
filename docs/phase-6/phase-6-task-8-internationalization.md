# Phase 6 Task 8 — Internationalization

## Design

English (`en`) remains the default and framework fallback; Hindi (`hi`) is the second supported language. UI text is in the matching Laravel JSON catalogs, with PHP language files for validation, pagination, authentication and pluralized recruitment counts. No translation service or new package is required. An additional language needs a reviewed catalog, PHP translation files, and an entry in `config/localization.php`.

The shared Blade layout exposes a CSRF-protected language and display-timezone form. The successful form redirects to the public jobs page rather than trusting an arbitrary redirect target. Unsupported locale codes or non-IANA timezones are rejected. Locale middleware runs after session startup and before application controllers. It chooses the authenticated user's valid stored preference first, a valid session preference second, then the configured supported default (English/UTC if invalid). Only the authenticated user's locale/timezone can be written; both are outside general user mass assignment. Guests use session preferences; new registration inherits valid guest preferences. Existing authenticated users can save their own preference on any layout page, including before email verification. A saved account preference overrides a different browser-session choice on sign-in. Logout invalidates the session as before.

The locale is restored after the request. The app's storage timezone and all scheduling inputs stay unchanged. UTC remains canonical; display timestamps use the selected timezone, explicit offset and IANA identifier. Interview display timestamps use the appointment's timezone, not the viewer's preference. Calendar-only dates (education/work) are not timezone-shifted. Hindi uses Indian digit grouping with ASCII digits; English retains Western grouping. Currency remains its original ISO code and precision, with translated pay-period labels; there is no currency conversion, new financial calculation, or localized input parsing.

Status, role, filter and enum values, JSON field names, audit event identifiers, database notification payloads, job titles/descriptions, user-entered data, skills, categories and CSV export metric codes stay stable. New application confirmation/invitation email rendering uses the recipient's saved language at send time; unknown recipients use the default. Built-in auth email notifications use User::preferredLocale(). Existing stored notifications and historical user content are not rewritten. Framework/developer/operational messages not explicitly localized may fall back to English.

## Deployment

```sh
php artisan migrate
php artisan optimize:clear
npm install
npm run build
php artisan queue:restart
php artisan test --filter=LocalizationTest
php artisan test
```

Run `php artisan horizon:terminate` instead of relying on a worker restart alone if deploying Horizon under a process supervisor. Use the existing Reverb and scheduler configuration. No new queue or billing infrastructure is introduced.

## Verification

- Guest language switch, Hindi navigation and session persistence.
- Authenticated account preference precedence, hostile form fields, invalid locale/timezone fallback.
- Hindi validation, translated labels, singular/plural counts and stable enum codes.
- Currency, grouping, timezone offsets and source UTC timestamp preservation.
- Recipient-localized mail and catalog key parity.
- Verify the existing critical business workflows using the full test suite, including Reverb authorization and queued reminders/alerts.

The new preference migration adds nullable columns for backward compatibility; its down method removes those preferences. In production prefer a reviewed forward repair if rollback would lose user preferences.
