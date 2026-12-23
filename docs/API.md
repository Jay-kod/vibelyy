# Pikit API Reference

Base URL: `https://api.pikit.ng/api/v1` (Production) / `http://localhost:8001/api/v1` (Local)  
Current Version: `v1`  
Protocol: JSON over HTTPS  
Authentication: Bearer Token (Laravel Sanctum)

The production root URL serves the Pikit Android download landing page. Browser app routes such as `/login` remain available for web testing, while `/admin` remains the operations dashboard. `GET /downloads/pikit-p2.apk` returns the current test APK as `pikit-p2.apk`; the production release will use `pikit.apk`.

---

## 1. Authentication & Common Headers

### Request Headers
```http
Accept: application/json
Content-Type: application/json
Authorization: Bearer <sanctum_token>
```

### Standard Error Response Format
All errors return JSON with HTTP status 4xx or 5xx:
```json
{
  "message": "The given data was invalid.",
  "errors": {
    "phone": [
      "The phone has already been taken."
    ]
  }
}
```

---

## 2. Reference Data (Public & Cached)

### `GET /api/v1/depots`
Returns active motor parks and depots in Keffi.

#### Response `200 OK`
```json
{
  "data": [
    {
      "id": 1,
      "name": "Keffi Central Motor Park",
      "address": "Abuja-Keffi Expressway, Keffi",
      "phone": "+2348011223344",
      "latitude": 8.847100,
      "longitude": 7.873100,
      "is_active": true
    }
  ]
}
```

---

### `GET /api/v1/options`
Returns speed tiers and package size tier rates.

#### Response `200 OK`
```json
{
  "speed_tiers": [
    {
      "id": 1,
      "name": "standard",
      "multiplier": 1.0,
      "flat_fee_kobo": 0,
      "description": "Standard delivery within 2 to 3 hours"
    },
    {
      "id": 2,
      "name": "express",
      "multiplier": 1.25,
      "flat_fee_kobo": 50000,
      "description": "Priority delivery within 60 minutes"
    }
  ],
  "size_tiers": [
    {
      "id": 1,
      "name": "small",
      "fee_kobo": 0,
      "description": "Documents, small parcels, phones",
      "max_weight_kg": null,
      "is_active": true
    },
    {
      "id": 2,
      "name": "medium",
      "fee_kobo": 30000,
      "description": "Standard carton or bag",
      "max_weight_kg": null,
      "is_active": true
    },
    {
      "id": 3,
      "name": "large",
      "fee_kobo": 70000,
      "description": "Big sack or multiple cartons",
      "max_weight_kg": null,
      "is_active": true
    },
    {
      "id": 4,
      "name": "bulky",
      "fee_kobo": 150000,
      "description": "Heavy or oversized machinery/appliances",
      "max_weight_kg": null,
      "is_active": true
    }
  ]
}
```

`max_weight_kg` is nullable and is managed with each size tier in the admin Pricing & settings screen. When unset, the customer app displays that no weight limit has been configured; this field is descriptive and is not server-side weight enforcement.

---

### `GET /api/v1/maps-config`
Returns the configured Google Maps browser API key for the app. The key is intentionally delivered to browsers so Maps JavaScript and Places can initialize; it is not a private server credential and must be restricted by website referrer and API in Google Cloud. The response is not cacheable and returns `{"api_key": null}` until an admin configures it.

### `GET /api/v1/google-auth-config`
Returns the public Google Web OAuth client ID needed to initialize native Google Sign-In. Android and iOS client IDs are not included. The response is not cacheable and returns `{"web_client_id": null}` until a Web client ID is configured.

---

### `GET /api/v1/app-content`
Returns published customer-facing app content: onboarding slides, optional home announcement, help/contact content, legal copy, and allow-listed feature flags. This endpoint is public and cacheable; notification templates and drafts are never included. If the home announcement is disabled or its feature flag is off, its public fields are empty. Help and legal content are returned as empty defaults until their respective feature flags are enabled.

Uploaded image URLs are relative API paths and should be resolved against the configured API origin:

```json
{
  "version": 4,
  "published_at": "2026-12-10T12:00:00+00:00",
  "onboarding": {
    "slides": [
      {
        "id": "depot-pickup",
        "title": "Waybill Pickup at the Depot",
        "description": "A vetted rider collects goods from the depot.",
        "icon": null,
        "image_asset_id": "uuid",
        "image_alt": "A depot building",
        "image_url": "/api/v1/app-content/assets/uuid"
      }
    ]
  },
  "home": { "announcement": { "enabled": false, "title": "", "body": "", "image_url": null } },
  "help": { "faqs": [], "contact": { "phone": "", "email": "", "whatsapp_url": "" } },
  "legal": { "terms": { "title": "Terms of service", "body": "" }, "privacy": { "title": "Privacy policy", "body": "" } },
  "feature_flags": { "home_announcements": false, "help_center": false, "legal_pages": false }
}
```

`GET /api/v1/app-content/assets/{uuid}` serves an image only when it is referenced by content currently visible to the app. App clients should cache the latest response and use bundled defaults when offline. Set `VITE_API_BASE_URL` to override the local default in other environments; Android emulator requests use `10.0.2.2` on port `8001`.

---

### `POST /api/v1/quotes`
Calculates a server-side itemized price quote in integer kobo using Google Maps driving distance. Both coordinates are required, the pickup depot must be active and have verified coordinates, and the destination pin must lie inside one configured service-area polygon. A destination outside all areas returns `422` with a `dropoff_location` validation error. Missing or invalid area configuration returns `503` with `code: "service_areas_unavailable"`. A quote beyond configured distance bands or an unavailable route service also returns an explicit error.  
**Rate limit**: 30 requests / minute.

#### Request Body
```json
{
  "depot_id": 1,
  "dropoff_lat": 8.8480,
  "dropoff_lng": 7.8750,
  "speed_tier_id": 1,
  "size_tier_id": 1
}
```

#### Response `200 OK`
```json
{
  "distance_km": 2.4,
  "subtotal_kobo": 150000,
  "total_kobo": 150000,
  "commission_kobo": 30000,
  "rider_earning_kobo": 120000,
  "quote_token": "encrypted_server_quote_token",
  "quote_expires_at": "2026-12-06T22:30:00+00:00",
  "lines": [
    {
      "type": "base",
      "label": "Base Pickup Fee",
      "amount_kobo": 100000
    },
    {
      "type": "distance",
      "label": "Distance Charge (2.4 km)",
      "amount_kobo": 50000
    }
  ]
}
```

---

## 3. Authentication & Profile

### `GET /payments/callback`
Paystack redirects browser payment callbacks here. The server reads `reference` or `trxref`, verifies the transaction through Paystack's server API, updates the local payment/job state, and redirects to the app job page. A missing or unknown reference redirects to the app request page with `payment=invalid`. Local callback URL: `http://127.0.0.1:8001/payments/callback`.

### `POST /api/v1/auth/google`
Verifies a Google ID token from `@capgo/capacitor-social-login`, creates or finds the user, and issues a Sanctum token.  
**Rate limit**: 10 requests / minute.
Suspended accounts cannot sign in and receive `403 Forbidden`.

### `POST /api/v1/auth/test-customer`
Signs into the seeded local test customer and issues a Sanctum token. This development-only route returns `404` unless `APP_ENV=local`. Create the account with `php artisan db:seed --class="Database\Seeders\TestCustomerSeeder"`; the app's TEST LOGIN button is only shown in development builds.

No request body is required.

#### Response `200 OK`
```json
{
  "token": "1|sanctum_token_string_here",
  "user": {
    "id": 1,
    "name": "Ibrahim Bello",
    "email": "ibrahim@gmail.com",
    "email_change_available_at": null,
    "email_contact_consented": false,
    "email_contact_consent_updated_at": null,
    "email_contact_consent_version": null,
    "avatar_url": "https://lh3.googleusercontent.com/...",
    "phone": "+2348011223344",
    "is_email_verified": true,
    "is_phone_verified": false,
    "kyc_status": null,
    "notification_preferences": { "delivery_updates": true },
    "role": "customer",
    "status": "active",
    "is_profile_complete": true
  }
}
```

### `POST /api/v1/auth/register`
Creates a customer account with an email and password. The email is normalized, the password is hashed, and a signed verification link is sent. The account cannot sign in until the email is verified. The password must be at least 12 characters and reach an 80% strength score across length, lowercase, uppercase, number, and symbol criteria.

#### Request Body
```json
{
  "name": "Ibrahim Bello",
  "email": "ibrahim@example.com",
  "password": "a-strong-password",
  "password_confirmation": "a-strong-password"
}
```

### `POST /api/v1/auth/email/login`
Authenticates a verified email/password customer and issues a Sanctum token.

#### Request Body
```json
{
  "email": "ibrahim@example.com",
  "password": "a-strong-password",
  "device_name": "Browser"
}
```

### `POST /api/v1/auth/email/verification-notification`
Resends a verification link for an unverified customer account. The response intentionally does not reveal whether the email exists.

### `POST /api/v1/auth/email/simulate-verification`
Development endpoint that marks an email/password customer as verified and issues a Sanctum token. It requires the account password. In production it is disabled by default; a controlled prototype deployment can enable it with `PIKIT_VERIFICATION_SIMULATION_ENABLED=true` and an exact `PIKIT_VERIFICATION_SIMULATION_EMAILS` allowlist. Other accounts continue to receive `404`. This is a test bypass, not email ownership verification.

#### Request Body
```json
{
  "email": "ibrahim@example.com",
  "password": "a-strong-password",
  "device_name": "Browser"
}
```

### `GET /api/v1/auth/email/verify/{id}/{hash}`
Verifies a signed email-link URL and redirects to the app login page. The signature, user ID, and email hash are checked.

### `POST /api/v1/auth/password/forgot`
Sends a password-reset link for a customer account. The response intentionally does not reveal whether the email exists.

### `POST /api/v1/auth/password/reset`
Resets a customer password using the token from the reset email and revokes existing Sanctum tokens. The new password uses the same 80% strength requirement as registration.

#### Request Body
```json
{
  "email": "ibrahim@example.com",
  "token": "reset-token",
  "password": "a-new-strong-password",
  "password_confirmation": "a-new-strong-password"
}
```

The email/password guest routes are rate-limited: registration, verification resend, forgot-password, and reset-password allow 5 requests/minute; email login allows 10 requests/minute.

---

### `GET /api/v1/me`
Fetches the authenticated user profile, including account creation time (`created_at`), Google email verification, `email_change_available_at` (null when a different email can be set immediately), email contact consent state/version/timestamp, phone verification, latest KYC status, open refund-details request count, notification preferences, and the derived `account_needs_action` flag. The flag is true for an incomplete profile, unverified email or phone, rejected KYC, or an open refund-details request; KYC remains optional unless rejected. A private profile photo URL is signed for 15 minutes.

### `PATCH /api/v1/me/email-consent`
Save or withdraw consent to use the current Google email for essential Pikit account, delivery, and payment service communications (not marketing). Reverification and email changes require current consent.
**Rate limit**: 10 requests / minute.

#### Request Body
```json
{
  "consented": true
}
```

The response includes the updated `user` resource with `email_contact_consented`, `email_contact_consent_updated_at`, and `email_contact_consent_version`.

### `POST /api/v1/me/email/reverify`
Reverifies the current sign-in email using a fresh, verified Google ID token and current email-contact consent. This may be used at any time and does not affect the email-change cooldown.

#### Request Body
```json
{
  "id_token": "eyJhbGciOiJSUzI1NiIs..."
}
```

### `POST /api/v1/me/email/change`
Replaces the current sign-in email while keeping the same Pikit account and records. Current email-contact consent is required, and the Google ID token must prove ownership of the new email. A different email can be set once every six calendar months after the last successful change. The previous Google identity is retired and cannot create a separate Pikit account. Both endpoints are limited to 5 requests per minute.

All authenticated API endpoints return `403 Forbidden` with `{"message":"This account is suspended."}` when the account status is suspended.

---

### `DELETE /api/v1/me`
Deactivates the authenticated customer's account. This sets the account status to `suspended` and revokes all Sanctum tokens. It does not soft-delete the account or remove customer, delivery, or other related records; administrators retain access to those records. The endpoint is limited to 5 requests per minute.

#### Response `200 OK`
```json
{
  "message": "Your account has been deactivated. Your records remain available to administrators."
}
```

---

### `PATCH /api/v1/me`
Updates the profile name and phone number and completes the profile. Changing the phone clears `phone_verified_at`; this endpoint does not verify a phone number.

#### Request Body
```json
{
  "phone": "+2348011223344"
}
```

### Account security and profile

All routes below require an active Sanctum-authenticated user.

| Method and path | Purpose |
|---|---|
| `PATCH /api/v1/me/email-consent` | Record or withdraw permission to use the Google email for essential Pikit service communications. |
| `POST /api/v1/me/email/reverify` | Reverify the current sign-in email with Google; available during the email-change cooldown. |
| `POST /api/v1/me/email/change` | Change the sign-in email to another verified Google address; limited to once every six calendar months. |
| `DELETE /api/v1/me` | Deactivate the customer account, revoke all login sessions, and retain all records for administrator access. |
| `POST /api/v1/me/avatar` | Upload a private JPG, PNG, or WebP profile photo (up to 5 MB; multipart field `avatar`). |
| `DELETE /api/v1/me/avatar` | Remove the profile photo. |
| `GET /api/v1/me/devices` | List Sanctum login sessions; push-notification tokens are listed separately. |
| `DELETE /api/v1/me/devices/{token}` | Revoke a login session belonging to the current user. |
| `PATCH /api/v1/me/preferences` | Update `delivery_updates`; opting out suppresses routine delivery progress, but not request receipt, payment, failure, cancellation, refund, dispute, completion, identity, or account notices. |
| `GET /api/v1/me/notifications` | List the latest 50 in-app notifications and the total unread count. |
| `PATCH /api/v1/me/notifications/{uuid}/read` | Mark one owned notification as read. |
| `POST /api/v1/me/notifications/read-all` | Mark all of the current user's notifications as read. |
| `POST /api/v1/devices` | Register or refresh this device's FCM token after the customer enables push alerts in Account settings. |
| `DELETE /api/v1/devices` | Remove this device's FCM token during sign-out. |
| `GET /api/v1/me/kyc` | Customer-only. Return that customer's latest identity submission with only the identifier's last four digits, submission/review timestamps, a generic authorized-reviewer-opened timestamp when available, and generic security-check progress counts/hold status. Individual check names and results, reviewer identity, and document-download events are not returned. |
| `POST /api/v1/me/kyc` | Customer-only. Start or resubmit KYC without requiring phone verification. Multipart fields: `id_type` (`nin` or `bvn`), 11-digit `id_number`, `national_id` (JPG, PNG, or PDF up to 10 MB), and required accepted `consent`. The server records the consent time and statement version with the submission. The identifier is encrypted in the database; the original document bytes are stored on the private disk and their SHA-256 digest is saved in the database after a read-back integrity check. Government-ID approval is required before delivery creation. Approved KYC cannot be resubmitted; pending KYC can be resubmitted after review or an admin-requested replacement for a missing document. |
| `GET /api/v1/me/places` | List the customer's saved locations. |
| `POST /api/v1/me/places` | Create a saved location with address, coordinates, and optional default flag. |
| `PUT /api/v1/me/places/{place}` | Update an owned saved location. |
| `DELETE /api/v1/me/places/{place}` | Delete an owned saved location. |
| `GET /api/v1/me/refund-details` | List refund bank-detail requests without returning bank account values. |
| `POST /api/v1/me/refund-details/{request}/submit` | Submit bank name, account name, and account number only for an open admin-created request. |

Phone demo routes are deliberately separate: `POST /api/v1/me/phone-verification/demo-code`, `POST /api/v1/me/phone-verification/verify`, and `POST /api/v1/me/phone-verification/simulate`. They send no SMS and are available in `local`/`testing`; production remains disabled by default and can be enabled only for exact allowlisted prototype customer emails using `PIKIT_VERIFICATION_SIMULATION_ENABLED=true` and `PIKIT_VERIFICATION_SIMULATION_EMAILS`. Other accounts receive `404`. Production simulation rejects a phone already associated with another account; only local/testing may reassign duplicate numbers. These routes are test bypasses, not production verification, and are not a prerequisite for KYC or delivery creation.

KYC consent statement `kyc-v1`: “I consent to Pikit collecting and securely storing my NIN/BVN and ID document and allowing authorized administrators to review them to verify my account.” Update the stored consent version whenever this statement changes.

KYC identifiers and refund bank fields are encrypted at rest. Identity documents are stored as original bytes on the private disk; the database stores their path and SHA-256 digest, not the image bytes. Admin document downloads verify the digest and fail with HTTP 409 if the file has changed. Legacy records without a digest are served with `X-KYC-Document-Integrity: unverified`; new verified downloads return `verified`. Customers can view only their own masked KYC status and generic submission progress; the timeline does not reveal individual security-check criteria/results, reviewer identity, or document-download events. Only active admins can view a submitted document and full ID number after a record-bound WebAuthn passkey step-up. Sensitive access is audited without storing the ID number in audit values.

Delivery request creation/deletion, rider reassignment, and job status changes are processed by queued, after-commit listeners. Job events are stored in the affected customer's inbox and sent to active administrators; assigned/reassigned riders receive relevant updates. Admin notifications include the actor and recorded reason when available. The customer browser refreshes its inbox while open; the Operations Notifications page refreshes its feed and unread badge while open. These are allow-listed business events, not a notification for every low-level database write.

Important customer notices are also sent through queued Firebase Cloud Messaging jobs to registered Android devices; push payloads contain only navigation metadata, not bank details or delivery PINs. The arrival notification does not store the delivery PIN; customers can view it on the authenticated job page. Notification templates missing from older published content fall back to built-in templates, including request-created, disputed, and completed statuses.

For Android push delivery, set `FIREBASE_CREDENTIALS` to a private service-account JSON file path (the example path is `storage/app/private/firebase-service-account.json`) and place the matching Firebase `google-services.json` in `app/android/app/`. Never commit either file. PHP's Sodium extension must be enabled for Firebase authentication. A queue worker must be running to deliver push jobs. Push permission is requested only after the customer taps **Enable push alerts** in Account settings.

---

### `POST /api/v1/auth/logout`
Revokes the current access token.

---

## 4. Customer Deliveries

### `GET /api/v1/job-drafts`
List the authenticated customer's saved request drafts, including their form data. Drafts are private to their owner and can be created before KYC approval.

### `POST /api/v1/job-drafts`
Create a draft. `data` may be omitted or may contain any subset of the allowlisted request-form fields; no quote token or calculated price is accepted. New clients must include a UUID `creation_key` and reuse it for retries of that create attempt; the API returns the same draft with `200 OK` instead of inserting another row. Older clients may omit the key and receive normal non-idempotent `201 Created` behavior. The API encrypts the payload at rest.

```json
{
  "creation_key": "550e8400-e29b-41d4-a716-446655440000",
  "data": {
    "goods_description": "2 cartons of footwear",
    "dropoff_lat": 8.8471,
    "dropoff_lng": 7.8731
  }
}
```

Returns `201 Created` for a new draft or `200 OK` for a replay with the same per-user `creation_key`; both responses contain a `draft` with its `id`, saved `data`, and timestamps.

### `PATCH /api/v1/job-drafts/{draft}`
Save the latest request-form snapshot. The `data` object is required; its fields are optional and restricted to the same allowlist as draft creation. Draft values are not checked against current depot/tier catalogs until final job submission.

### `DELETE /api/v1/job-drafts/{draft}`
Permanently delete the authenticated customer's draft. Returns `204 No Content`. Drafts are also deleted only after a linked job is successfully created; validation, quote, and service-area failures leave the draft intact.

### `GET /api/v1/jobs`
List user's delivery requests with pagination.  
**Query Parameters**: `status` (optional), `page` (optional).

---

### `POST /api/v1/jobs`
Create a new delivery request. Requires the latest government-ID KYC submission to be approved, a valid quote token matching the submitted details, a customer-confirmed map pin, and pickup readiness confirmation. Generates encrypted `delivery_pin` and itemized price lines. Quote tokens expire after 30 minutes; if inputs change or a token expires, request a fresh quote and show it to the customer before retrying.

#### Request Body
```json
{
  "depot_id": 1,
  "waybill_number": "WB-49012",
  "goods_description": "2 cartons of footwear",
  "collector_name": "Ibrahim Bello",
  "collector_phone": "+2348011223344",
  "collector_note": "Ask for driver Danjuma at Kano line",
  "dropoff_address": "House 12, High Court Road, GRA, Keffi",
  "dropoff_landmark": "Opposite Central Mosque",
  "dropoff_lat": 8.8471,
  "dropoff_lng": 7.8731,
  "dropoff_pin_confirmed": true,
  "pickup_ready_confirmed": true,
  "receiver_name": "Fatima Bello",
  "receiver_phone": "+2348055556666",
  "speed_tier_id": 1,
  "size_tier_id": 2,
  "draft_id": 18,
  "quote_token": "encrypted_server_quote_token"
}
```

`draft_id` is optional and must identify a draft owned by the authenticated customer. When supplied, it is deleted in the same transaction as successful job creation.

`waybill_number` is required for every new delivery request; customers should enter the tracking or waybill number supplied in their shopping app. The database column remains nullable only to preserve historical jobs.

`dropoff_lat` and `dropoff_lng` are required for new jobs and the confirmed pin is the navigation source. `dropoff_address` is optional; when omitted, the server stores `Pinned location` as its display label. `dropoff_landmark` remains required to help the rider identify the destination. The server verifies the quote token against the depot, coordinates, speed tier, and size tier, then rechecks the current service-area polygons before creation; client-supplied prices are ignored. A failed Google Maps Routes request returns `503` with `code: "route_unavailable"`. Set `GOOGLE_MAPS_ROUTES_API_KEY` in the API environment; never put this key in the mobile app.

#### Response `201 Created`
```json
{
  "job": {
    "id": 42,
    "reference": "PKT-20261116-A1B2C3",
    "status": "awaiting_payment",
    "delivery_pin": "5821",
    "total_kobo": 200000,
    "created_at": "2026-11-16T20:00:00Z"
  },
  "message": "Delivery request created successfully."
}
```

---

### `GET /api/v1/jobs/{job}`
Returns full job details, real-time status timeline, assigned rider, and proof photo thumbnails.  
*Note: The 4-digit `delivery_pin` is strictly visible only to the owning customer and admin.*

---

### `POST /api/v1/jobs/{job}/cancel`
Cancels a delivery request prior to physical goods collection.

#### Request Body
```json
{
  "reason": "Changed my mind"
}
```

---

### `POST /api/v1/jobs/{job}/pay`
Initializes Paystack hosted checkout for an `awaiting_payment` delivery.
The payment email comes from the authenticated customer's verified Google account. For local browser testing only, the seeded test customer requires `PIKIT_TEST_CUSTOMER_PAYMENT_EMAIL` in `api/.env`; production never uses this override. Failed Paystack initialization attempts are recorded with `failed` status.

#### Response `200 OK`
```json
{
  "authorization_url": "https://checkout.paystack.com/3910abc...",
  "access_code": "3910abc",
  "reference": "PKP-20261116-XYZ123",
  "amount_kobo": 200000,
  "message": "Payment initialized successfully."
}
```

---

## 5. Rider Operations

### `POST /api/v1/rider/apply`
Submit application to become a delivery rider (requires vehicle type, guarantor, and ID document upload).

---

### `GET /api/v1/rider/profile`
Check rider verification status (`pending`, `approved`, `suspended`).

---

### `PATCH /api/v1/rider/availability`
Toggle rider online/offline status (`is_available: true|false`).

---

### `GET /api/v1/rider/jobs`
List jobs assigned to the authenticated rider.  
**Query Parameters**: `scope=active|completed`.

---

### `POST /api/v1/rider/jobs/{job}/status`
Transition job along the state machine.  
Allowed transitions:
- `at_depot`
- `picked_up` *(requires at least one waybill or goods proof photo)*
- `in_transit`
- `arrived`
- `failed_pickup` *(requires reason note)*
- `failed_delivery` *(requires reason note)*

#### Request Body
```json
{
  "status": "picked_up",
  "note": "Waybill verified and goods loaded"
}
```

---

### `POST /api/v1/rider/jobs/{job}/photos`
Upload private proof photo (`multipart/form-data`).

#### Form Fields
- `type`: `waybill` | `goods_pickup` | `delivery_proof` | `issue`
- `photo`: Image file (jpeg, png, max 10MB)

---

### `POST /api/v1/rider/jobs/{job}/verify-pin`
Verify customer 4-digit PIN upon drop-off.  
**Protection**: Locked after 3 incorrect attempts.

#### Request Body
```json
{
  "pin": "5821"
}
```

#### Response `200 OK`
Transitions job to `delivered`.

---

## 6. App Installation Reporting

### `POST /api/v1/installations`
Public endpoint, limited to 30 requests per minute. The app reports at startup and when network connectivity returns, sending a random UUID persisted in its local storage; the server upserts the record and refreshes `last_seen_at`.

#### Request Body
```json
{
  "installation_id": "d290f1ee-6c54-4b01-90e6-d701748f0851",
  "platform": "android",
  "app_version": "0.1.0"
}
```

The admin dashboard counts unique IDs cumulatively. Uninstalls are not reported, and reinstalling or clearing app storage creates a new ID, so this metric is not a count of devices currently running the app.

---

## 7. Push Device Tokens

### `POST /api/v1/devices`
Register or refresh an FCM push token after the customer grants device permission.

#### Request Body
```json
{
  "token": "fcm_token_string_here",
  "platform": "android"
}
```

---

### `DELETE /api/v1/devices`
Deregister the authenticated user's device token on sign-out. The token is sent in the request body:

```json
{
  "token": "fcm_token_string_here"
}
```

---

## 8. Webhooks (External)

### `POST /api/v1/webhooks/paystack`
Receives Paystack payment events.  
**Header**: `x-paystack-signature` (HMAC SHA512).  
**Idempotency**: Tracked via `webhook_events.event_key`.

## 9. Admin Web Interface

The operations dashboard is served by Laravel at `/admin` and uses the Laravel web session, not mobile Sanctum tokens. Sign-in is available at `GET /admin/login` and `POST /admin/login`; only active users with `role = admin` are admitted. Login attempts are rate limited.

The Vue interface reads same-origin JSON endpoints:

- `GET /admin/api/sections/{section}` loads dashboard and resource data. The `jobs` section accepts `status`, `depot_id`, `rider_id`, `customer_id`, `from`, and `to` query filters.
- `GET /admin/api/dashboard/activity` returns the authenticated admin's searchable, paginated activity history. It combines recorded job-status transitions and admin audit events, defaults to 20 newest events, and accepts `search`, `page`, and `per_page` (maximum 100). Search covers actor, admin action/subject, job reference, and job statuses. Sensitive audit payloads are not included; history is limited to records retained in `job_status_history` and `audit_logs`.
- `GET /admin/api/sections/notifications` lists the authenticated administrator's latest 100 delivery notifications, including actor and reason metadata.
- `GET /admin/api/notifications/unread-count` returns the authenticated administrator's unread notification count.
- `PATCH /admin/api/notifications/{uuid}/read` marks one notification owned by the authenticated administrator as read.
- The dashboard's `customer_attention` queue groups pending identity reviews, refund-detail requests awaiting customer action or secure admin review, and open delivery disputes. Pending identity reviews are listed first.
- The dashboard section includes service-area status, configured polygons, and the active-depot map center for its read-only map preview. `GET /admin/api/sections/service-areas` provides the same configuration to the full editor and reports missing or invalid configuration explicitly.
- `GET /admin/api/sections/depots` returns named depots with their saved coordinates for the admin map; depots with missing or invalid coordinates are reported as not mapped. Depot map pins use distinct colors. The full-page Add/Edit Depot screens let an admin click or drag the pin to stage coordinates; submitting the form with `POST /admin/api/actions/depot.create` or `POST /admin/api/actions/depot.update/{id}` persists and audits them. Depot landmarks are optional and stored as nullable values. Saved depot coordinates are returned by the customer depot API and used by subsequent route quotes; existing quoted prices are not recalculated. `GET /admin/api/jobs/{job}` includes a named `job.dropoff_location` with the address, landmark/job reference, and saved coordinates for the job detail map.
- `POST /admin/api/actions/service-areas.update` saves the full list of named polygons as JSON in the existing settings record. Each polygon needs a unique name and at least three distinct `[latitude, longitude]` points; changes are audited.
- `GET /admin/api/sections/integrations` returns integration categories and provider records with status, description, and test availability for the Connections page. Categories let the UI group and filter additional providers. The response never returns saved credentials; FCM status reflects the presence of the private server service-account file, and SMS/WhatsApp remain unconfigured.
- `/admin/email-api` is the dedicated Email API settings page. `GET /admin/api/sections/email-api` supplies its configuration status; the Brevo settings form and connection test are managed there, while Integrations keeps a read-only Brevo status and link.
- `GET /admin/api/integrations/credentials` returns credential values for the authenticated administrator's Connections page. It is private and non-cacheable; environment-fallback API keys are not returned. Google OAuth client IDs are public identifiers, so their effective values (saved or environment-backed) are included for editing. Brevo returns only a configured flag, masked API-key suffix, and sender details; the API key itself is write-only.
- `POST /admin/api/actions/google-maps.browser-key` saves the Google Maps browser key in the existing settings table using Laravel encryption. The admin interface reads back only the admin-saved value through the protected credentials endpoint; it tests Maps JavaScript and Places from the browser using `GET /api/v1/maps-config`. Configure a website-restricted key for both app and admin origins, and restrict it to Maps JavaScript API and Places API (New).
- `POST /admin/api/actions/google-maps.routes-key` saves the server-only Routes API key encrypted. `POST /admin/api/actions/paystack.keys` saves the Paystack public/secret key pair encrypted. Saved values override the corresponding environment values; the environment remains the fallback. Save-action responses and audit records include configured status only; stored values are available only from the protected credentials endpoint.
- `POST /admin/api/actions/google-signin.client-ids` saves the required Web OAuth client ID and optional Android/iOS audience IDs in the existing settings table using Laravel encryption. Saved values override their corresponding environment values. The action requires admin TOTP step-up; audit records contain configured-state metadata only.
- `POST /admin/api/actions/brevo.email` saves the Brevo API key and verified sender email/name in the existing settings table using Laravel encryption. An admin TOTP step-up is required; the API key is write-only, and audit records include configuration flags only. Leave the API-key field blank to retain the saved key when changing sender details.
- `POST /admin/api/integrations/{provider}/test` runs a rate-limited (5/minute), admin-only test for `google-routes`, `paystack`, `google-signin`, or `brevo-email`. The Google Routes sample call may incur provider charges. Paystack uses a read-only balance endpoint but never returns balance data. Google Sign-In requires a configured Web client ID and checks OpenID endpoint reachability; this test does not validate client IDs or user tokens. Brevo checks the API account endpoint and does not send an email. Token audience validation runs during sign-in and fails closed when the audience is not configured.
- When Brevo is fully configured, customer and rider email-verification notifications are sent through its transactional email API. If it is not configured, Laravel's existing mail channel is used. Password-reset email delivery is unchanged.
- `POST /admin/api/app-content/assets` uploads a private CMS image (JPEG, PNG, or WebP; up to 2 MB and 2048 × 2048 pixels).
- `GET /admin/api/app-content/assets/{uuid}` previews an uploaded image in the admin editor.
- `POST /admin/api/app-content/draft` saves a validated content draft using its expected version; `POST /admin/api/app-content/publish` publishes that version. Both require an admin session and are audited.
- `GET /admin/api/jobs/{job}` loads job evidence and history.
- `GET /admin/api/customers/{customer}` loads organized account, masked identity, saved-place, device, notification, audit, refund/dispute, and paginated job details. Raw identity numbers, bank details, push tokens, authentication tokens, and delivery PINs are not returned. Private profile photos are signed for 15 minutes; otherwise the customer's existing Google avatar URL is returned.
- `POST /admin/api/riders` creates a rider's email/password account and a pending, unavailable rider profile. It is admin-only, rate-limited, and requires TOTP step-up. A signed email-verification link is sent; approval is blocked until the rider verifies the email, and the admin must then approve and mark the rider available before assignment. Passwords are hashed and excluded from responses and audit records.
- `GET /admin/api/riders/{rider}/activity` returns a paginated activity report from retained records: profile submission, rider-related audit actions, assignment and job-status history, rider-uploaded evidence metadata, and payouts. It excludes passwords, delivery PINs, identity documents, and photo URLs. Rider availability toggles, login events, app screen use, and continuous location are not historically tracked.
- `POST /admin/api/riders/{rider}/password-reset` sends the rider a secure password-reset link by email. It is admin-only, rate-limited, and audited; it does not expose or set a password.
- `GET /admin/riders/{rider}/document` downloads a private ID document through an admin-session-protected signed URL.
- `POST /admin/api/actions/{action}/{record?}` performs admin workflows. Requests use the session CSRF token; state changes are validated and delegated to server-side Actions.
- `POST /admin/api/actions/refund.request-details/{refund}` creates a customer-visible request with an administrative reason.
- `GET /admin/api/sections/kyc` lists identity-review records with masked ID values.
- `GET /admin/api/kyc/{submission}` and `GET /admin/api/kyc/{submission}/document` expose the full submitted ID number and private document only after a passkey step-up bound to that KYC submission. Opening the detail endpoint records the reviewer-viewed milestone. Identifier access is audited without recording the identifier value.
- `POST /admin/api/kyc/{submission}/replacement-request` requires an active admin session, record-bound Google Authenticator step-up, and a reason. It is allowed only for a pending submission whose private document is missing; it records an audited rejected decision and notifies the customer so they can resubmit through the existing KYC endpoint.
- `POST /admin/api/kyc/{submission}/security-checks` records one of the five defined checks as `passed` or `failed`, and is rejected until the record has been opened. Each update is audited and returns the admin checklist plus generic progress.
- `POST /admin/api/kyc/{submission}/hold` places a pending review on hold after a failed check, keeps its KYC status pending, and sends the customer a generic follow-up notification. Updating a check resumes a held review; recording a final decision resolves the hold.
- `POST /admin/api/kyc/{submission}/review` records an approval or needs-changes decision with a required note only after all five checks have a result. Approval is rejected if any check failed; needs-changes follows the existing rejected/resubmission flow.

The admin-only checklist keys are `document_complete` (document is clear and complete), `document_authentic` (document appears authentic and unaltered), `name_match` (ID name matches the customer profile), `id_match` (ID type and last four digits match the submission), and `id_current` (ID is current, checking expiry where applicable). Customer responses never include these keys, labels, or individual results.
- `GET /admin/api/admin-security` reports registered admin passkeys. Register one with `POST /admin/api/admin-security/passkey/options` (administrator password required), then `POST /admin/api/admin-security/passkey`.
- Sensitive admin access uses `POST /admin/api/webauthn/assertion/options` and `POST /admin/api/webauthn/assertion`; an assertion is bound to one `kyc:{id}` or `refund-details:{id}` record for five minutes.
- `GET /admin/api/refund-details/{request}` returns decrypted bank details only after the matching WebAuthn step-up. A read consumes that step-up.
- `GET /admin/branding-assets/{kind}` serves the project icon or favicon (`kind` is restricted to `icon` or `favicon`) and falls back to the bundled placeholder.
- `POST /admin/api/actions/branding.project-icon` and `POST /admin/api/actions/branding.favicon` replace the respective assets. These require an admin session and accept square PNGs from 64 to 1024 pixels, up to 2 MB; files are stored privately and changes are audited.

These are internal browser routes, not part of the versioned mobile API.
Set `WEBAUTHN_ADMIN_ORIGINS` to a comma-separated exact list of dashboard origins, including scheme and port (for example `https://admin.example.com`). Passkeys require a secure origin; localhost is suitable for development.


## Load Verification Endpoints (Added Dec 2026)

### `POST /api/v1/rider/jobs/{job}/verify-load`
Records the rider-verified physical size tier and optional measured weight at the depot (`at_depot`). If the verified tier fee differs from the quoted tier fee, `load_approval_status` becomes `pending`, pickup (`picked_up`) is blocked until the customer decides, and customer/operations are notified.
- Body: `{ "verified_size_tier_id": int, "verified_weight_kg"?: number, "note"?: string }`
- Throttled: `20,1`

### `POST /api/v1/jobs/{job}/load-approval`
Customer endpoint to approve or decline a pending revised load fee while the job is `at_depot`. Approving updates `size_tier_id`, `subtotal_kobo`, `total_kobo`, `commission_kobo`, `rider_earning_kobo`, appends a `JobPriceLine`, and unblocks pickup. Declining sets `rejected` and cancels the job.
- Body: `{ "decision": "approve" | "reject", "reason"?: string }`
- Throttled: `10,1`
