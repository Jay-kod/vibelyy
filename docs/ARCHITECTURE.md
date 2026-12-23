# Pikit: Architecture

Last updated: 2026-12-17
Principle: **the simplest architecture that safely supports the MVP.** One Laravel app and one mobile app, no microservices.

## Components
```
[Capacitor app: Vue 3 + Tailwind]  --HTTPS/JSON-->  [Laravel API]  --> [MySQL]
        |  (camera, push, geolocation)                  |--> [Queue worker + scheduler]
        |                                                |--> [Private file storage]
[Vue admin interface] ------------------ same Laravel app
                                                         |--> Paystack (payments + webhooks)
                                                         |--> FCM (push), SMS provider (job-status fallback only)
                                                         |--> Google (ID token verification)
```

## Stack
| Layer | Choice | Why |
|---|---|---|
| Mobile | Vue 3, Vite, Pinia, Vue Router, Tailwind, **Capacitor** | Reuses existing skills; one codebase for Android and iOS |
| Login | **Google Sign-In** via `@capgo/capacitor-social-login`, plus verified email/password authentication | Native Google account picker; email/password supports browser testing and password reset |
| Native plugins | push-notifications, camera, geolocation, browser, preferences | Photo proof, notifications, hosted checkout |
| API | Laravel (current stable), **Sanctum** token auth | Mobile token auth, not SPA cookies |
| DB | MySQL | Existing skill; see DATABASE.md |
| Admin | Laravel-hosted **Vue 3 + Vite** interface; Laravel session auth and Actions | Full control of the operations UI while retaining server-side authorization and workflows |
| Queue | `database` driver first, Redis later | No extra service at the start |
| Files | Private disk, signed temporary URLs | Photos hold waybills and phone numbers |
| Push | Firebase Cloud Messaging (Android now, APNs for iOS later) | |
| Errors | Sentry (optional but recommended) | You must see failures from real riders |
| Hosting | Always-on host with HTTPS (e.g. Railway) | Paystack webhooks need a reliable public endpoint |

### Production file storage

The Railway `pikit-api` production service mounts the `pikit-api-volume` persistent volume at `/var/www/html/storage/app/private`, backing Laravel's private disk. KYC uploads retain their original bytes; the API reads the stored file back and checks its SHA-256 digest before saving the database reference. Admin downloads verify that digest again and refuse a changed file. The database stores the encrypted ID number, document path, and digest—not the document bytes. Legacy files without a digest are marked unverified. Keep this volume private and back it up independently from MySQL. The volume preserves new writes; it does not recover files missing before attachment. Restore missing files from backup or request a new upload.

## Laravel structure
```
app/
  Enums/            JobStatus, UserRole, PaymentStatus, PhotoType ...
  Models/
  Actions/Jobs/     CreateJob, AssignRider, MarkAtDepot, MarkPickedUp,
                    MarkInTransit, MarkArrived, VerifyDeliveryPin,
                    CancelJob, FailPickup, FailDelivery, CompleteJob
  Services/
    Pricing/        PriceCalculator (single source of truth for price)
    Payments/       PaystackGateway, PaymentReconciler
    Notifications/  JobNotifier (push + SMS fallback)
  Policies/         JobPolicy, PhotoPolicy ...
  Http/
    Controllers/Api/   thin controllers only
    Requests/          Form Requests for all validation
    Resources/         API Resources (never return raw models)
  Events/ + Listeners/ JobStatusChanged -> notify, write history
  Console/            scheduled tasks
```
Controllers validate (Form Request), authorize (Policy), call **one Action**, and return a Resource. Business logic lives in Actions and Services.

## Authentication (Google Sign-In)
Flow:
1. The app fetches the public Web OAuth client ID from `GET /api/v1/google-auth-config`, then initializes the plugin, which opens the **native Google account picker** (Android uses Credential Manager). Google blocks OAuth inside embedded WebViews, so a web login page inside Capacitor will not work.
2. The plugin returns a Google **ID token** to the app.
3. App sends it to `POST /auth/google`.
4. Laravel verifies the token with Google's tokeninfo endpoint: valid issuer, not expired, **audience matches an allowed client ID**, and `email_verified` is true. Sign-in fails closed when the required Web client ID is missing.
5. Find or create the user by an active Google identity (never by email alone). Retired identities cannot create another account. Issue a Sanctum token. Return the user and whether `profile_completed_at` is set.
6. If the profile is incomplete, the app shows a one-screen form for the phone number before any job can be requested.
7. Customers can reverify their current Google email at any time or change to a different verified Google email while keeping the same Pikit account. The server enforces a six-calendar-month cooldown after a successful change and retires the previous Google identity.
8. Signed-in customers can open Account from the bottom navigation. The account hub links to profile/photo, Google email status, phone verification, manual identity verification, logged-in devices, saved places, local device lock/notification preferences, and the separate refund-details page. It shows the account creation date and a live action-needed indicator. Profile fields use `/me`; sensitive customer records use private storage and encrypted columns.

### Customer navigation and appearance

The authenticated app shell provides bottom destinations for Home, Deliveries, Request, and Account. The hamburger menu contains Settings, Help, Terms of Service, Privacy Policy, and Sign out. The bottom navigation is hidden during onboarding, authentication, profile completion, delivery creation, and delivery details.

Account subpages preserve the same app shell. Biometric lock applies only on the current device; other sessions remain allowed and can be individually revoked. Phone-code verification is a visible fixed-code demo that sends no SMS; it is disabled outside local/testing unless the prototype server allowlist is explicitly enabled. Customers submit a National ID card and either NIN or BVN for manual admin review; phone verification is not required for KYC. Delivery creation is blocked until the latest KYC submission is approved. Refund bank details are collected only for a refund-specific request created by an admin.

Settings cycles the local appearance preference through Light, Night, and Device, starting in Light mode. Device follows the operating-system color preference. Appearance is stored on the device and applies to all customer-facing app screens; it does not affect the admin panel.

### Customer request flow and handoff

When the customer opens request creation, the app loads their private saved drafts. They can resume or delete an existing draft, or start a new one; a new draft is created immediately and form changes are autosaved. New clients retain a per-attempt UUID creation key and the API enforces a per-user unique constraint, so duplicate requests or retries for one attempt return the same draft instead of inserting another. Draft payloads are owner-scoped and encrypted at rest. The app never saves the short-lived quote token or price, and recalculates the quote after resuming. A draft remains available after validation or quote failures and is removed only when explicitly deleted or when its linked job is successfully created.

1. The customer selects an active, admin-managed pickup point. The existing `depots` records represent shops, depots, and motor parks for this flow; a point is selectable only when its latitude and longitude are valid. The app shows that registered point on an OpenStreetMap map.
2. The customer places and confirms an exact destination pin; this pin is the navigation source, while a typed street address is optional and a nearby landmark remains required to help the rider. Device location is requested only after the customer taps **Use my location**; the marker can also be moved manually. Changing the pin invalidates the confirmation and quote.
3. The customer describes the item, chooses an existing size tier and speed tier, and confirms that the item is ready at the pickup point. The rider is expected to verify that the item is present and that its size tier is appropriate before collection.
4. The app requests a quote only after both source and destination coordinates are valid and the destination pin is confirmed. The server first requires that the pin fall inside an admin-configured named service-area polygon, then calls Google Maps Routes for driving distance, applies configured pricing, and returns a short-lived encrypted quote token bound to the pickup, drop-off, speed, size, and price. Job creation rechecks the current boundary and validates that token before copying the server-generated price snapshot; it never trusts a client price or silently reprices an expired/changed quote.
5. The public job reference is for tracking only. The delivery PIN remains a separate secret; the customer shares it with the assigned rider at handoff, and it must not appear in public tracking or be shared with the pickup shop.

New job requests require valid drop-off coordinates, explicit pin confirmation, and pickup-readiness confirmation; both confirmation times are persisted. The customer’s editable map offers OpenStreetMap street, Esri satellite, and OpenTopoMap terrain layers, plus GPS-coordinate zoom without address geocoding; zooming to coordinates does not change or confirm the delivery pin. Admins select a country and an available state/province/region on the Service areas page, zoom to its map bounds, and draw only the approved named service-area polygon; the browser key requires Maps JavaScript, Places, and Geocoding APIs. The polygons are stored as JSON in the existing `settings` table, and boundary pins count as inside. Quotes and job creation fail closed when no valid areas are configured. Populate and field-verify the Keffi polygons before launch; distance pricing bands are not a safety geofence. A rider-verified physical weight/size and customer approval flow for a changed quote remain follow-up work. Do not treat the selected size tier or a future AI/catalog estimate as a completed physical weight verification. Verify registered pickup coordinates before operational use. The admin service-area editor uses the same three map layers with attribution and GPS-coordinate zoom. Selected map-tile providers receive requests for the visible area. Google Maps Routes supplies server-side driving distance, and its API credentials remain server-only.

Google Cloud setup (the Admin → API integrations page presents these as numbered steps, with links, copyable Pikit values, and field mappings):
1. **Create one Google Cloud project** for all Pikit OAuth clients.
2. **Configure consent and audience.** Complete [Branding](https://console.cloud.google.com/auth/branding), choose **External** in [Audience](https://console.cloud.google.com/auth/audience) for public customers, and add tester accounts while the OAuth consent screen is in Testing. Publish the consent screen to allow general customer sign-in; this is separate from publishing the Android app on Google Play.
3. **Keep scopes minimal.** In [Data Access](https://console.cloud.google.com/auth/data-access), use only `openid`, `email`, and `profile`.
4. **Create the required Web client.** In [Google Auth Platform → Clients](https://console.cloud.google.com/auth/clients), create a **Web application** client and paste its **Client ID** into the admin Web field. The app passes it to the native plugin as `webClientId`; Laravel requires it as a token audience. Never use a client secret in the app. Pikit's native ID-token flow posts to `POST /api/v1/auth/google` and does not use Authorized JavaScript origins or OAuth redirect URIs. If Google's form blocks creation because the origin field is empty, enter the development-only `http://localhost` value shown in the admin copy panel; this origin is unused by native sign-in. Leave redirect URIs empty and do not enter the API endpoint in either field. Add an actual site origin only if Pikit later implements browser-based Google sign-in.
5. **Create an Android client for the APK being tested; a Play Store listing is not required.** Use package name **`com.raven.pikit`** and the SHA-1 fingerprint matching that APK's signing key. For a locally installed debug APK, use the debug SHA-1; run `.\gradlew.bat signingReport` from `app\android` to find it. For an APK installed from Google Play, use the Play App Signing SHA-1 from Play Console → App integrity → App signing key certificate. Paste the Android Client ID into the Android field; add the fingerprint in Google Cloud, not in the admin form.
6. **Configure iOS only if adding an iOS app.** The optional iOS field only adds a server-side audience. An iOS target also needs a native project, plugin `iOSClientId` configuration, and the reversed client ID URL scheme in `Info.plist`; entering an ID alone does not enable iOS sign-in.
7. **Save and verify.** Paste each configured Client ID into its matching admin field and save. OAuth Client IDs are not API keys or secrets; Google Maps API keys belong in the separate Maps cards. The admin connection test checks OpenID endpoint reachability only; complete a real native sign-in to verify client IDs and signing configuration.

Notes:
- A rider is a user who signs in with Google, applies (creates a `riders` row with status `pending`), and is approved by admin, who then sets their role to `rider`.
- If the user later wants a different Google account, they sign out and in; accounts are keyed by `google_id`.
- Sign in with Apple becomes necessary if the app is ever listed on the App Store with third-party login. Not needed for APK links, and not planned for TestFlight-only distribution (confirm when you get there).

### App launch and onboarding flow
```
Launch -> read local state (onboarding_seen, token, biometric_enabled)

1. No onboarding_seen        -> Intro slides (max 3, Skip button, shown once) -> Login
2. Token + biometric on      -> Fingerprint prompt -> Home
                                (fail or cancel -> Login with Google)
3. Token, biometric off      -> Home (GET /me confirms the token is still valid)
4. No token                  -> Login (Google)

After a successful Google sign-in, route by server state:
  profile_completed_at null  -> Profile step (confirm name, phone)
  biometric not yet asked,
  device supports it         -> "Use fingerprint next time?" (Enable / Not now)
  then                       -> Home
```
Rules:
- Permissions are requested **in context**: location when the user taps "use my current location" for the drop-off; push notifications only after the customer taps Enable push alerts in Account settings; camera when a rider takes proof. Stacking permission dialogs right after login makes users deny them.
- **Fingerprint unlocks a token stored in the device's secure storage** (Keystore/Keychain). If the fingerprints on the phone change, or the token is expired or revoked, the user signs in with Google again.
- Sanctum tokens get an expiry long enough to be convenient (e.g. weeks) and are revoked on logout.
- "Not now" on fingerprint is never a dead end: the same option lives in Settings.
- Biometric plugin: a Capacitor native-biometric plugin (e.g. `@capgo/capacitor-native-biometric`; verify it is current before adopting).
- Account recovery is Google's: if a user loses access to their Google account, they lose access to their Pikit account. Acceptable for the MVP; admin can reassign manually in a support case.
- Keep the post-login steps to the minimum: profile (phone), then the fingerprint offer.

## Admin panel (MVP)

The custom Vue operations interface is served by Laravel at `/admin`, uses a separate session-based admin login, and grants access only to active users with `role = admin`. The working panel label is **Pikit Operations**; the product name remains **Pikit** pending the availability checks in TODO.md. The previous Filament panel is temporarily retained at `/filament-legacy` as a fallback while the custom interface is verified.

The custom interface calls same-origin `/admin/api` endpoints; state changes continue through the existing Action classes and are audited. Admin access requires an active `admin` account. Rider creation has a dedicated `/admin/riders/create` page; account submission uses the TOTP-protected, rate-limited `/admin/api/riders` endpoint. The rider-document download route is admin-session protected and signed for 15 minutes.

### MVP pages, in priority order

1. **Today dashboard:** jobs by status; paid jobs without a rider; jobs exceeding the status thresholds; failed pickups/deliveries; open disputes; today's revenue and commission; available riders; and a read-only service-area map preview with configured, empty, and invalid states. The current alert command covers `at_depot` after 2 hours and `in_transit` after 3 hours; broaden coverage only with agreed thresholds.
2. **Jobs:** filter by status, depot, date, rider, and customer. Detail view includes status timeline, itemized price, photos, payment, and PIN-attempt history. Actions include assign/reassign, cancel, mark failed, refund, and open a dispute.
3. **Assign queue:** paid jobs without an assigned rider, ordered by shortest SLA first and then oldest successful payment; each row shows its payment-based SLA deadline. Approved available riders are shown with active-job counts and ordered by lowest workload. Assignment remains a manual admin decision.
4. **Riders:** pending applications and private ID documents; an administrator may also create a rider's email/password account and pending profile. Riders must verify email before approval, then be approved and marked available before assignment. The page also manages suspend/availability, completed jobs, failure rate, and unpaid earnings. The current schema stores guarantor name and phone but has no guarantor-document field.
5. **Payouts:** completed-job earnings, mark paid with a reference, and export.
6. **Payments and refunds:** payment attempts, webhook events needing attention, and reasoned refund actions. `processed_at` identifies unprocessed rows; durable failed-processing details are not stored.
7. **Disputes:** open queue, job evidence, resolution note, and refunds associated with the same job. The current schema has no direct dispute-to-refund foreign key.
8. **Customers:** customer list, job history, and account suspension.
9. **Depots and service areas:** create depots on a dedicated admin page with Nigerian state and state-filtered curated city dropdowns, manage active pickup points, and draw/edit named delivery-area polygons. Existing depot editing retains the saved city and state values. Service-area changes are audited; areas use the existing settings record, so no migration is needed.
10. **Pricing and settings:** distance bands, speed/size tiers, base fee, commission percent, waiting-fee rule, and unpaid-job expiry.
11. **API integrations:** manage Google Maps browser/Routes keys and Google Sign-In Web/Android/iOS client IDs, with configuration status and connection tests; show FCM and SMS/WhatsApp as not implemented/not configured. Maps and OAuth values are stored encrypted; only the public Maps browser key and Google Web client ID are exposed to the app. The Routes sample can incur usage charges; Paystack's read-only test does not display balances; Google Sign-In's test checks endpoint reachability, not client ID validity or token audience.
12. **Admin users and audit log:** authorized admin access management and a searchable record of administrative changes.
13. **Identity reviews and admin security:** KYC queue with masked identifiers; opening a record shows a full-page customer, document, and checklist review in the existing admin shell without changing the URL. Private document review and decisions require record-bound WebAuthn step-up; admin passkey enrollment. Refund bank details use the same passkey-protected, audited access model.

### Admin guardrails

- Every job or rider status transition must use a dedicated Action, not a raw table edit. Job transitions also write `job_status_history` and fire `JobStatusChanged`.
- Job/payment/payout amounts are read-only. Pricing configuration is editable and audited; refunds and payouts use dedicated Actions with server-side amounts.
- Cancel, refund, and any delivery-PIN override require a reason and an audit record. Never expose an override that bypasses the state machine.
- Admin login remains separate from app-user Google sign-in and restricted to active admin accounts. KYC and refund banking access require an origin-bound platform passkey; configure exact origins through `WEBAUTHN_ADMIN_ORIGINS`.
- ID documents and job evidence remain on private storage. Rider documents and job photos use short-lived signed URLs; customer KYC access is protected by admin session plus a record-bound WebAuthn step-up.
- The Branding page lets an administrator replace the project icon and browser favicon with square PNGs. Images are stored on the private disk; a narrow public route serves only these two configured assets and otherwise uses the bundled placeholder. Uploads are audited and use the existing `settings` table, so no schema change is needed.
- The App Content page manages onboarding slides, home announcements, help/contact details, legal copy, notification templates, and allow-listed feature flags. Admin edits are versioned drafts; publishing copies a validated draft to the public app-content API and records an audit event. CMS images remain on private storage and are served publicly only after a published content reference exists. Mobile clients cache the last valid response and fall back to bundled onboarding defaults offline.
- The demo seeder adds three original depot/pricing/PIN illustrations and project-specific sample copy as an unpublished draft. It leaves the customer-facing published bundle unchanged, keeps demo legal text marked for review, leaves contact details blank, and disables optional content features by default.
- `job_status_history` remains the authoritative job timeline. Append-only `audit_logs` supplement it for other administrative changes; append-only `job_notes` are internal-only. Audit-log retention is not yet configured.

Later reporting, live rider maps, support inbox, promo codes, and business accounts are not part of this MVP admin scope.

The custom UI is built from `api/resources/js/admin/AdminApp.vue` and `api/resources/css/admin.css`; its Laravel shell and session-protected JSON routes are defined in `api/routes/web.php`. Build production assets with `npm run build` from `api/`.

## Job state machine
Single source of truth: `JobStatus` enum plus an allowed-transitions map, used by every Action.

| From | To | Who | Condition |
|---|---|---|---|
| (new) | awaiting_payment | system | job created; price calculated |
| awaiting_payment | paid | webhook | verified Paystack success |
| awaiting_payment | cancelled | customer / scheduler | manual or expiry |
| paid | rider_assigned | admin | rider approved and available |
| paid | cancelled | customer / admin | triggers refund flow |
| rider_assigned | at_depot | rider | |
| at_depot | picked_up | rider | goods photo + waybill photo required |
| at_depot | failed_pickup | rider | reason + photo required |
| picked_up | in_transit | rider | |
| in_transit | arrived | rider | |
| arrived | delivered | rider | correct PIN; no admin override is implemented |
| arrived | failed_delivery | rider | reason required |
| delivered | completed | system | after dispute window |
| any non-terminal | disputed | customer / admin | |
| failed_* / disputed | refunded | admin | |

Every transition writes `job_status_history` and fires `JobStatusChanged`.

## Pricing
`PriceCalculator::quote(depot, dropoff, speedTier, sizeTier, [waitingMinutes])` returns itemized lines and a total in kobo.
- Driving distance is computed server-side through Google Maps Routes using verified pickup and customer-confirmed drop-off coordinates. Missing credentials, provider failure, or no route returns an explicit error; there is no straight-line or default-distance fallback.
- A route must fit a configured distance band to be quoted; the highest band is not silently applied beyond its range.
- The quote endpoint returns a short-lived encrypted token. Job creation validates the token against request details and uses its price snapshot, so the customer must obtain and review a fresh quote if the token expires or inputs change.
- Waiting fee is added at completion if the rider waited beyond the free window. The rule is displayed to the customer **before** they pay.
- `POST /api/quotes` returns a preview. `POST /api/jobs` recalculates and **ignores any price the client sends**.

## Payments (Paystack)
1. App calls `POST /api/jobs`. The server creates the job, calculates the price, and calls Paystack *initialize* (amount in kobo, our unique reference).
2. App opens the returned `authorization_url` in an in-app browser (Capacitor Browser).
3. Paystack calls `POST /api/webhooks/paystack`.
4. Server verifies the `x-paystack-signature` header (HMAC SHA512 of the **raw body** with the secret key). Invalid means 401.
5. Server records the event in `webhook_events` (unique key = idempotent), then verifies the transaction with Paystack's verify endpoint and checks **amount and reference match the job**.
6. Only then: payment marked success, job moves to `paid`, commission and rider earning are fixed.
7. The app's own "payment done" screen is **never trusted**. It just polls the job status.

## API surface (v1 draft; details go in API.md)
- Auth: `POST /auth/google` (exchange Google ID token for a Sanctum token), `POST /auth/logout`, `GET /me`, `PATCH /me` (complete profile: phone)
- Reference: `GET /depots`, `GET /options` (speed and size tiers)
- Customer: `GET /job-drafts`, `POST /job-drafts`, `PATCH /job-drafts/{draft}`, `DELETE /job-drafts/{draft}`, `POST /quotes`, `POST /jobs`, `GET /jobs`, `GET /jobs/{job}`, `POST /jobs/{job}/cancel`, `POST /jobs/{job}/pay`, `POST /jobs/{job}/disputes`
- Rider: `GET /rider/jobs`, `POST /rider/jobs/{job}/status`, `POST /rider/jobs/{job}/photos`, `POST /rider/jobs/{job}/verify-pin`, `PATCH /rider/availability`
- Devices: `POST /devices`
- Webhook: `POST /webhooks/paystack` (no auth; signature only)
- All responses via API Resources, versioned under `/api/v1`.

## Notifications
- Delivery domain events are dispatched from request-draft actions, rider reassignment, and job status transitions. Their queued listeners run after the transaction commits and notify the affected customer, the assigned or reassigned rider when relevant, and active administrators.
- Customer notifications use the durable in-app inbox; administrator updates appear in the Operations Notifications page and unread badge. Both browser clients refresh notification state while open. Admin activity includes the actor and recorded reason when available.
- Job creation, payment, assignment, delivery progress, delivery completion, cancellation, refund, and dispute statuses have notification templates. Missing templates in older published app-content records fall back to the built-in defaults.
- Notifications follow allow-listed business events rather than observing every database write. Queue internals, read receipts, tokens, delivery PINs, and other sensitive values are not copied into notification payloads.
- SMS or WhatsApp link fallback for: rider assigned, picked up, arrived, delivered. Push alone will not reach everyone.
- FCM push notifications are sent by per-device queued jobs with bounded retries; invalid tokens are removed. A queue worker and private Firebase service-account credentials are required.
- Customers can opt out of routine delivery progress in Account. Payment, failure, cancellation, refund, dispute, completion, identity, and account notices remain enabled. Android FCM payloads contain navigation metadata only and never include delivery PINs or bank details.
- The app checks permission without prompting at sign-in, registers already-authorized devices, and requests permission only from the customer's explicit Account settings action. Notification taps route to the related delivery or account section. No production SMS verification provider is configured yet.

## Staged service expansion
- Phase 1 is verified Keffi depot-to-customer delivery with manual admin assignment.
- Phase 2 adds verified merchant pickups; the customer pays the merchant directly and Pikit charges the fixed delivery price.
- Phase 3 adds shopping errands only after itemized pricing, customer prepayment, controlled rider purchase funds, receipt evidence, substitution approval, and unused-fund refunds are designed and tested.
- A catalog or AI lookup may suggest typical item weight/size with provenance and confidence, but actual parcel measurements must be rider-verified. Any quote change requires customer approval before pickup.

## Scheduler tasks
- Expire unpaid jobs after the configured window.
- Flag jobs stuck in one status too long (admin alert).

## Security checklist
- Sanctum tokens with expiry; revoke on logout.
- Rate limits: `/auth/google`, PIN verify, quote, uploads.
- Policies on every job action (a customer sees only their jobs; a rider only their assigned jobs).
- Mass assignment: explicit `$fillable`; role and status never fillable from requests.
- Validation through Form Requests; uploads limited by type and size, stored on the private disk, served via signed URLs.
- Delivery PIN: encrypted at rest, attempt-limited, lock plus admin alert after repeated failures.
- No passwords for app users. The only secret on the device is the Sanctum token, kept in secure storage.
- Admin panel login is separate and restricted to admins.
- Secrets only in environment variables; `APP_DEBUG=false` in production.
- Paystack secret key never in the mobile app.
- Daily database backups, tested restore.
- HTTPS only; CORS limited.

## Mobile app notes (Capacitor)
- Compress photos on the device before upload (weak data connections).
- Cache the last known job list so the app opens instantly and shows stale data with a "refreshing" indicator when offline.
- Every screen needs loading, empty, error, and offline states.
- MVP has no background GPS. Status steps are rider-tapped. A background-location plugin comes later, for Android riders first.
- Android release: signed APK shared by link. iOS: TestFlight via a Mac, only after demand is proven.

## Scale
Not a concern for the MVP. Indexes are defined in DATABASE.md. Move the queue to Redis and add read caching when job volume or admin load makes it necessary, and not before.

## Open architecture questions
- Distance: straight-line is good enough to launch; is a routing API worth the cost later?
- Do riders need an offline queue for status updates when data drops mid-delivery? (Likely yes in a later phase.)
