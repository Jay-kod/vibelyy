# Pikit: Database Design (MySQL)

Last updated: 2026-12-04
Status: **Core, customer-account, and in-app notification schemas are migrated in the local development database.**

## Conventions
- Money is stored as **unsigned bigint kobo**. Never float or decimal.
- `id` is bigint auto-increment unless stated. `created_at` and `updated_at` on every table unless stated.
- Foreign keys are real constraints. Financial and job records are **never deleted**. They move through statuses instead.
- Enums are stored as strings and mirrored by PHP backed enums, so adding a value needs no migration.
- Laravel's standard tables (`personal_access_tokens`, `jobs`, `failed_jobs`, `cache`, `sessions` if needed) are assumed and not repeated here. The standard database notifications table is created by the customer notification migration.

## Entity overview
```
users 1--1 riders
users 1--* device_tokens
app_installations (one row per reported app installation)
users 1--* notifications
users 1--* personal_access_tokens (login sessions)
users 1--* job_drafts | users 1--* jobs (as customer)   users 1--* jobs (as rider)
users 1--* kyc_submissions | saved_places | refund_details_requests
users 1--* admin_webauthn_credentials (admins only)
depots 1--* jobs
jobs 1--* job_price_lines | job_status_history | job_photos | payments | disputes
jobs 1--* job_notes
payments 1--* refunds
jobs 1--1 rider_payouts
users 1--* audit_logs (as actor); audit_logs references subjects polymorphically
```

## Tables

### users
Purpose: one account table for all roles so auth is simple.
| Column | Type | Notes |
|---|---|---|
| name | string | from Google profile or email registration, editable |
| email | string | **unique**; verified through Google or the email verification link |
| google_id | string null | **unique**; Google's stable `sub` claim; null for email/password customers |
| email_changed_at | timestamp null | last successful primary-email change; six-calendar-month cooldown |
| email_contact_consented | boolean | whether the customer currently consents to essential Pikit service communications at this address |
| email_contact_consent_updated_at | timestamp null | when the current consent state was last changed |
| email_contact_consent_version | string(32) null | consent statement version; current version is `email-contact-v1` |
| avatar_url | string null | Google photo URL |
| avatar_path | string null | profile photo on private storage |
| phone | string(20) null | **unique when present**, E.164; collected at the profile step |
| email_verified_at, phone_verified_at | timestamp null | email/Google verification and phone-verification timestamps |
| password | string null | bcrypt hash for email/password customers; nullable for Google customers and admin-only accounts |
| notification_preferences | json null | delivery update preference |
| profile_completed_at | timestamp null | set when phone is provided; required before requesting a job |
| role | string | customer (default), rider, admin |
| status | string | active, suspended |
| deleted_at | timestamp null | soft delete (accounts only) |

Customers can sign in with Google or a verified email/password account. Email/password registration requires a signed verification link; password resets use Laravel's `password_reset_tokens` table. Google customers may have a null password, and the password column remains nullable for admin-only accounts. The phone number is a contact detail, not a login identifier. Fixed-code phone verification sends no SMS and is a local/testing demo; a controlled prototype can opt in exact customer emails through server configuration. Production SMS verification is not configured.
Admin panel access uses a separate session-based login restricted to active `role = admin` users.
Indexes: unique(google_id), unique(email), unique(phone), index(role, status).
Note: no OTP table or production SMS integration exists. Demo verification is stateless and disabled outside local/testing unless the prototype allowlist is explicitly enabled.

### user_google_identities
Purpose: retain the Google identities used by a Pikit account so replacing a sign-in email preserves the account and retired identities cannot register duplicate accounts.
`user_id` FK, `google_id` (unique Google `sub`), `email`, `retired_at` nullable, timestamps. Existing users are backfilled with their current Google identity. Email changes retire the previous identity and activate the verified new one; Google login rejects retired identities.

### device_tokens
Purpose: push notifications to one or more devices per user.
`user_id` FK (cascade), `token` (unique), `platform` (android, ios), `last_used_at`.

### app_installations
Purpose: count unique app installations reported by the app without collecting hardware identifiers or account details.
`installation_id` (unique UUID generated and stored by the app), `platform` (android, ios, web), `app_version`, `last_seen_at`.
The admin dashboard reports a cumulative count of unique installation IDs. The app reports on launch and when connectivity returns; reinstalling or clearing app storage generates a new ID, and uninstall events are not observable, so this is not a live count of currently installed devices.

### notifications
Purpose: persistent in-app notifications for customers, riders, and administrators with an unread state. Uses Laravel's standard polymorphic database-notification shape: UUID `id`, `type`, `notifiable_type`/`notifiable_id`, JSON `data`, nullable `read_at`, and timestamps. Notifications are scoped to the owning account through Laravel's `Notifiable` relationship. Delivery-event payloads may include the actor and a bounded reason, but never delivery PINs, bank details, credentials, or raw database records. Job arrival messages omit the delivery PIN; the authenticated job page remains the source for that secret.

### riders
Purpose: rider-specific data and vetting, kept off `users` so customers do not carry empty columns.
`user_id` FK **unique**, `status` (pending, approved, suspended), `is_available` bool, `vehicle_type` (bike, tricycle, car), `id_document_path`, `guarantor_name`, `guarantor_phone`, `approved_at null`, `approved_by` FK users null.
Index: (status, is_available).

### depots
Purpose: the pickup points. Managed by admin so customers pick from a list, which avoids typos and bad data.
`name`, `city`, `state`, `address_text`, `landmark`, `lat null`, `lng null`, `is_active`.
Index: (city, is_active).
New delivery requests and quotes require active pickup points with verified coordinates. A supported service-area boundary is not represented yet and must not be inferred from pricing bands.

### Pricing configuration
Purpose: change prices in the admin panel without a deploy.
- **distance_bands**: `min_km`, `max_km`, `fee_kobo`
- **speed_tiers**: `name` (e.g. standard, express), `fee_kobo`, `sla_minutes`, `is_active`
- **size_tiers**: `name` (small, medium, large, bulky), `fee_kobo`, `description`, nullable `max_weight_kg` (maximum package weight in kg), `is_active`. Admins configure the limit in Pricing & settings; an unset value remains null.
- **settings**: `key` (unique), `value`. Holds `base_fee_kobo`, `commission_percent`, `free_waiting_minutes`, `waiting_fee_per_10min_kobo`, `unpaid_job_expiry_minutes`, and `service_areas`.

`service_areas` stores a JSON list of named polygons. Each polygon has `name` and `coordinates`, an ordered list of `[latitude, longitude]` points. The existing admin session/API validates and audits changes; no schema migration is required. An empty or invalid configuration disables quotes and job creation with an explicit service-unavailable response.

The app-content CMS reuses this table with the `app_content_bundle` key. Its JSON value stores draft/published content, optimistic versions, publish time, and UUID-to-private-image paths; it does not add a table or column. Public clients receive only published onboarding, home, help/contact, legal copy, and the defined feature flags. Notification templates remain server-side and are validated against event-specific placeholder allowlists. `DatabaseSeeder` installs three original Pikit demo illustrations and editable sample copy as draft version 2; the existing published version 1 stays unchanged. Images are copied to private storage, and the seeder does not replace an existing CMS bundle. For an existing local database, run `php artisan db:seed --class="Database\\Seeders\\AppContentDemoSeeder"` once.

### jobs
Purpose: the core record. One pickup-and-delivery request.
| Column | Type | Notes |
|---|---|---|
| reference | string(16) | **unique**, human-friendly, e.g. PKT-8K3Q2 |
| customer_id | FK users | restrict |
| rider_id | FK users null | set on assignment |
| depot_id | FK depots | restrict |
| status | string | see state machine in ARCHITECTURE.md |
| waybill_number | string null | Nullable for historical jobs; required for new requests by the API |
| goods_description | text | |
| size_tier_id | FK | |
| speed_tier_id | FK | |
| collector_name, collector_phone | string | who the depot will release goods to |
| collector_note | string null | ID or authorization details |
| dropoff_address, dropoff_landmark | string | landmark is required |
| dropoff_lat, dropoff_lng | decimal(10,7) null | customer-confirmed map pin; required for new requests |
| dropoff_pin_confirmed_at | timestamp null | when the customer confirmed the exact drop-off pin |
| pickup_ready_confirmed_at | timestamp null | when the customer confirmed the goods were ready at pickup |
| receiver_name, receiver_phone | string | |
| distance_km | decimal(6,2) | calculated server-side |
| subtotal_kobo, total_kobo | bigint | total = sum of price lines |
| commission_kobo, rider_earning_kobo | bigint | fixed when the job is paid, so later setting changes never alter old jobs |
| delivery_pin | string (encrypted cast) | **encrypted, not hashed**, so the customer can view it again in the app |
| pin_attempts | tinyint | capped; lock after too many wrong tries |
| delivered_at, cancelled_at | timestamp null | |
| cancel_reason, failure_reason | string null | |

Indexes: unique(reference), index(status), index(customer_id, created_at), index(rider_id, status), index(depot_id, status).
No soft delete. Jobs are a financial record.

### job_drafts
Purpose: an in-progress customer request that is not yet a delivery job.
`user_id` FK (cascade), nullable `creation_key` UUID, `data` encrypted JSON payload, and timestamps. The key is unique per user and makes new-client create retries idempotent; legacy clients may omit it. The payload contains only allowlisted request-form fields and is encrypted at rest using Laravel's application key. Drafts are private to their owner; quote tokens and calculated prices are never stored. Drafts are deleted when the customer deletes them or atomically when a job is successfully created.
Indexes: (`user_id`, `updated_at`), unique (`user_id`, `creation_key`).

### job_price_lines
Purpose: an auditable itemized price (base, distance, speed, size, waiting). It is what the customer sees before paying and what resolves price disputes.
`job_id` FK (cascade), `type` (base, distance, speed, size, waiting, discount), `label`, `amount_kobo`.

### job_status_history
Purpose: the audit trail and the timestamps for the customer timeline. Every status change writes a row.
`job_id` FK (cascade), `from_status null`, `to_status`, `actor_id` FK users null (null means system), `note null`, `created_at`.
Index: (job_id, created_at).

### job_notes
Purpose: private operational notes attached to a job. These notes are visible to admins only and do not replace customer-facing status history.
`job_id` FK, `author_id` FK users, `body` text, `created_at`. Notes are append-only; they cannot be edited or deleted.
Index: (job_id, created_at).

### job_photos
Purpose: proof at each handoff, which is the trust feature competitors lack.
`job_id` FK (cascade), `type` (waybill, goods_pickup, delivery_proof, issue), `path` (private disk), `taken_by` FK users, `created_at`.

### payments
Purpose: every Paystack attempt for a job. A job can have more than one (failed, then retried).
`job_id` FK, `user_id` FK, `provider` (default paystack), `reference` (**unique**), `amount_kobo`, `currency` (NGN), `status` (initialized, success, failed, abandoned, refunded), `channel null`, `paid_at null`.
Index: (job_id, status).
Rule: the amount is **always taken from the server-side job total**, never from the app.

### webhook_events
Purpose: idempotency and debugging. Paystack can send the same event more than once, and we must process each only once.
`provider`, `event_key` (e.g. event name + reference), `payload` json, `processed_at null`. **Unique(provider, event_key).**
Current limitation: processing failures are not durably recorded here; the handler creates and processes the row in one transaction, so an exception rolls the row back. The admin panel can identify unprocessed records, but a persistent failed-event indicator needs a separately approved design.

### refunds
Purpose: track refunds as their own records, not as edits to payments.
`payment_id` FK, `job_id` FK, `amount_kobo`, `reason`, `status` (pending, processed, failed), `provider_reference null`, `created_by` FK users.

### rider_payouts
Purpose: manual payouts in the MVP, with a record of what was paid and when.
`rider_id` FK users, `job_id` FK **unique** (one payout per job), `amount_kobo`, `status` (pending, paid), `paid_at null`, `paid_by` FK users null, `note null`.
Index: (rider_id, status).

### disputes
Purpose: a structured place for problems instead of WhatsApp threads.
`job_id` FK, `opened_by` FK users, `reason` text, `status` (open, resolved), `resolution_note null`, `resolved_by` FK users null, `resolved_at null`.
Index: (status, created_at).

### audit_logs
Purpose: append-only audit records for administrative changes not covered by `job_status_history`, including rider approvals/suspensions, pricing changes, payouts, refunds, and admin-user changes.
| Column | Type | Notes |
|---|---|---|
| actor_id | FK users null | Null for system-originated changes |
| action | string | Stable action identifier, not display copy |
| subject_type, subject_id | string, unsigned bigint | Polymorphic reference to the affected record |
| before_values | json null | Redacted prior values |
| after_values | json null | Redacted resulting values |
| created_at | timestamp | Append-only event time |

Indexes: (subject_type, subject_id, created_at), (actor_id, created_at), and (action, created_at). Do not store passwords, access tokens, or plaintext delivery PINs in audit payloads. Audit access is admin-only.

### saved_places (phase 4, retention)
Purpose: one-tap rebooking. `user_id` FK (cascade), `label`, `address`, `landmark`, `latitude`, `longitude`, `is_default`. CRUD is ownership-scoped; setting a default clears the other defaults for that user.

### kyc_submissions
Purpose: customer-initiated identity verification reviewed manually by an admin and required before delivery requests. Stores `user_id`, `id_type` (`nin` or `bvn`), encrypted `id_number`, keyed `id_number_digest` (unique), private `document_path`, nullable `document_sha256` integrity digest, `status`, consent timestamp and statement version, review note, reviewer, and review time. New submissions require accepted consent (`kyc-v1`); the consent fields are nullable only for submissions created before consent tracking was added. New document uploads are read back and checked against their SHA-256 digest before the database record is committed; admins' downloads are checked against that digest before serving. Legacy records without a digest remain unverified. Customers see the last four digits only. Phone verification is not a prerequisite. Retain KYC records/documents while the account remains active. Admin access to full record/document and review decisions requires a record-bound WebAuthn step-up.

### refund_details_requests
Purpose: collect bank details only when an administrator requests them for a particular refund. `refund_id` is unique; includes customer/requesting-admin IDs, `status`, administrative request note, request/submission timestamps, and encrypted `bank_name`, `account_name`, and `account_number`. Customer submission is ownership-checked and limited to `requested` status. Admin reads are passkey-gated and audited; list APIs never return the bank fields.

### admin_webauthn_credentials
Purpose: store platform passkeys for admin step-up. Includes `admin_id`, unique base64url `credential_id`, serialized public credential record, and `last_used_at`. The credential record is public-key material, not biometric data. The platform authenticator retains biometric secrets. Sensitive step-up state is stored in the Laravel admin session, bound to one record and expires after five minutes.

## Integrity rules enforced in code (not just the database)
- A job's status changes **only** through the state-machine action classes. No direct `update(['status' => ...])` anywhere.
- `commission_kobo` and `rider_earning_kobo` are written once, at payment confirmation.
- Photos are served through short-lived signed URLs only.
- New delivery jobs require approved customer KYC, valid route coordinates, confirmed pin/readiness, and a valid server-encrypted quote token.

## Open schema questions
- Do we need a `vehicles` table, or is `vehicle_type` enough for the MVP? (Assumed enough.)
- Multiple depots per city with different opening hours? (Not modeled yet.)
- Audit-log retention duration remains to be set; logs are not automatically purged.
- Before/after payloads must be limited to relevant operational fields and redact secrets, credentials, delivery PINs, identity numbers, bank details, and document paths.
- How should failed webhook processing be recorded for admin triage? `webhook_events` currently has no durable failure status or error field.


## Jobs Load Verification Columns (Added Dec 2026)
Migration `2026_12_21_100000_add_load_verification_to_jobs_table.php` adds:
- `verified_size_tier_id` (nullable FK -> `size_tiers.id`)
- `verified_weight_kg` (nullable `decimal(6,2)`)
- `load_adjustment_kobo` (signed `bigint`, default `0`)
- `load_approval_status` (nullable `varchar(32)`: `not_required`, `pending`, `approved`, `rejected`)
- `load_verification_note` (nullable `varchar(500)`)
- `load_verified_by` (nullable FK -> `users.id`)
- `load_verified_at` (nullable `timestamp`)
- `load_approval_decided_at` (nullable `timestamp`)
