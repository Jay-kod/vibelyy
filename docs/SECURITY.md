# Pikit Security Architecture & Policies

Last updated: 2026-12-17  
App ID: `com.raven.pikit`  
Security Classification: Production Tier 1

---

## 1. Threat Model & Overview

Pikit coordinates real physical assets (parcels, cash transactions, and delivery riders) in Keffi, Nigeria. The platform enforces a zero-trust architecture between client applications and the backend API.

Key risks mitigated:
1. **Theft & Misdelivery**: Handover to incorrect persons.
2. **Payment Forgery & Replay Attacks**: Fake or duplicate webhook notifications.
3. **Brute Force on Delivery PINs**: Guessing 4-digit handover codes.
4. **Data Privacy Leaks**: Unauthorized access to waybills, recipient phone numbers, and delivery photographs.
5. **Privilege Escalation**: Non-admins issuing refunds or assigning jobs.

---

## 2. Authentication & Authorization

### Google Sign-In Verification
- Authenticated via `@capgo/capacitor-social-login` on device.
- The app fetches the public Web OAuth client ID from `GET /api/v1/google-auth-config` at runtime. Android/iOS client IDs are never returned by this endpoint.
- Backend verifies the `id_token` against Google's OAuth2 endpoints (`oauth2.googleapis.com/tokeninfo`).
- Validates:
  - Signature and issuer (`accounts.google.com`).
  - Audience matches a configured Google OAuth client ID; sign-in is rejected if the required Web client ID is missing or the token audience is not allow-listed.
  - Expiration timestamp.
  - `email_verified` is strictly `true`.
- Issues a scoped Laravel Sanctum Bearer token with long expiration, revoked on logout.

### Email/Password Customer Authentication
- Email/password customers register with a 12-character minimum password that must reach an 80% strength score. The server evaluates length, lowercase, uppercase, number, and symbol criteria; the app displays the same score and blocks submission below the threshold. Passwords use Laravel's bcrypt hash cast and are never returned by API resources.
- Registration sends a signed, expiring email-verification link. Email/password login is blocked until `email_verified_at` is set.
- Admin-created rider accounts use the same strong-password and email-verification requirements. Creation requires admin TOTP step-up; accounts remain pending/unavailable until verified and approved, and credentials are never returned or written to audit logs.
- Verification and password-reset routes are rate-limited. Reset and verification responses avoid revealing account existence.
- Brevo email settings are stored encrypted in the existing settings table. Only admins with a purpose-bound TOTP step-up can save them; its API key is write-only and audit logs record configured-state flags, not credentials or sender addresses. Brevo is used only for customer/rider verification notices when the API key and verified sender details are all configured. Password-reset mail remains on the existing mail channel. The admin connection check calls Brevo's account endpoint without sending a message; Brevo delivery failures are surfaced rather than silently falling back.
- Password-reset links are short-lived and single-use; successful resets revoke all existing Sanctum tokens.
- Email/password customers have a nullable `google_id`; Google sign-in remains available as a separate optional method.
- Simulated email verification requires the customer password. It is disabled in production by default; prototype testing can enable it only for exact customer emails in `PIKIT_VERIFICATION_SIMULATION_EMAILS` with `PIKIT_VERIFICATION_SIMULATION_ENABLED=true`. It is a test bypass, not proof of mailbox ownership.
- “Remember me” is a browser-only persistence choice. When selected, the Sanctum token is stored in `localStorage`; otherwise it is stored in tab-scoped `sessionStorage`. Logout clears both locations.

### Biometric Lock
- Fingerprint / Face unlock is opted into on-device via `@capgo/capacitor-native-biometric`.
- Sanctum token is stored in the hardware-backed Android Keystore / iOS Keychain; failure to save it prevents enabling the lock.
- If biometric authentication fails or is cancelled, the token is cleared from memory and the user re-authenticates with Google.
- This is a local device lock, not a server-enforced single-device policy. Other logged-in sessions remain active and can be revoked in Account.

### Policy Gating
Every single resource operation is protected by a dedicated Laravel Policy (`JobPolicy`):
- Customers can only view, cancel, or pay for their own jobs.
- Delivery creation requires the latest customer KYC submission to be approved; phone verification is not treated as proof of identity.
- Riders can only view, update status, upload photos, or submit PINs for jobs specifically assigned to them.
- Admins possess audit-level access across all jobs, disputes, and riders.
- Suspended accounts are denied access to authenticated API routes. The admin panel additionally requires both the admin role and active account status.

### Admin Web Session
- The Laravel-hosted dashboard uses the web session and CSRF protection; it is separate from mobile Google/Sanctum sign-in.
- Local admin requests to `127.0.0.1` or `::1` are redirected to `localhost` before session and CSRF middleware run. Use the same `localhost` hostname for login and passkey workflows; the host-only session cookie is not shared between `localhost` and IP addresses.
- Login is rate limited. Both the dashboard and its JSON/action routes require an active `role = admin` user.
- Sensitive changes are reason-validated where required and recorded in append-only audit logs. Job status transitions use the existing Actions and status history.
- `POST /admin/api/riders/{rider}/password-reset` is authenticated and rate-limited; it emails a secure reset link and never returns or sets the rider's password. `GET /admin/api/riders/{rider}/activity` returns a paginated report combining retained rider audit events, job assignment/status records, rider-uploaded evidence metadata, and payout records. It does not expose passwords, delivery PINs, identity documents, or photo URLs. The report reflects recorded operations only and is not login, screen-use, or continuous-location tracking.
- Private rider documents and job photos are only exposed through authorized, short-lived signed URLs. Delivery PIN values are not included in the custom dashboard response.
- Admins register a platform passkey after confirming their admin password. KYC records/documents and refund bank details require a five-minute, purpose- and record-bound WebAuthn step-up. Full KYC ID access and decisions are audited; bank details and ID numbers are excluded from audit values. The server requires the KYC record to be opened before it accepts security checks or a decision. Each KYC security-check result is independently recorded in the append-only audit log. Approval requires all five checks to pass; a failed check blocks approval. A pending review can be held for follow-up and resumed by updating a check; a final decision closes the hold.
- `WEBAUTHN_ADMIN_ORIGINS` must contain the exact scheme/host/port of each trusted dashboard origin. Do not use IP-address origins for passkeys; local development must use `http://localhost:<port>` consistently because passkeys are bound to that hostname. Do not use wildcard origins; production must use HTTPS.

### Customer Account Data
- Google email verification is persisted from the verified Google ID token. Reverification and changing to another verified Google email require current customer consent to use the address for essential Pikit service communications; consent state, update time, and statement version are stored. Reverification requires a fresh token for the current Google identity. Changing to another verified Google email requires a signed-in account, a valid Google ID token for the new identity, a unique email, and an available six-calendar-month change window. Retired Google identities are retained and rejected at login to prevent accidental duplicate Pikit accounts. Changing a phone number clears its verification timestamp.
- The fixed phone code `123456` is a visible local/testing demo. It sends no SMS. A controlled prototype deployment may enable it only for exact customer emails in `PIKIT_VERIFICATION_SIMULATION_EMAILS` with `PIKIT_VERIFICATION_SIMULATION_ENABLED=true`; all other accounts remain blocked. It must not be used to approve a production identity.
- Phone simulation requires an authenticated allowlisted customer when enabled. Production simulation rejects phone numbers already associated with another account; duplicate-number reassignment remains local/testing-only.
- The local admin passkey simulation endpoint is guarded to `APP_ENV=local`, requires an authenticated administrator, and grants only the requested five-minute sensitive-data step-up. It is not available in production or testing builds and never replaces real passkey verification in production.
- Production admin creation is a console-only operation that requires explicit production confirmation and hidden password entry. The public admin login has no demo bypass or embedded credentials; every production admin account has full administrative access.
- Production administrators register Google Authenticator-compatible TOTP on the Admin Security page. TOTP enrollment requires the administrator password and a valid 6-digit authenticator code. A purpose-bound, five-minute TOTP step-up is required for sensitive KYC/refund data, role/status changes, payouts/refunds, integration credentials, and app-content publishing. Secrets are encrypted at rest and never returned to the browser.
- NIN/BVN values and refund bank/account fields use Laravel encrypted casts. The customer form displays the ID number while it is being entered; customer API responses expose only the last four digits. KYC submission requires explicit customer consent, recorded with a server timestamp and consent-statement version. Customers can read only their own masked KYC status, generic check progress counts, hold state, and reviewer-opened timestamp; individual check criteria/results, reviewer identity, and document-download events are not exposed. Active admins alone can view the full submitted ID and document after record-bound WebAuthn step-up. Bank fields are not returned in request lists.
- Google Maps Routes receives pickup and drop-off coordinates to calculate road distance. Keep its API key on the server, restrict it to the Routes API, monitor quotas/costs, and disclose this location processing in the privacy policy. Do not log route request coordinates or credentials. Admin-saved Routes and Paystack credentials are encrypted in the existing settings table and take precedence over their environment values; the environment remains a fallback. The admin-only credentials endpoint returns saved API keys to authenticated admins with `Cache-Control: private, no-store`; environment fallback API keys are not returned. Audit records contain configured-state metadata only.
- Google OAuth client IDs are public identifiers, not client secrets. Admin-saved Web, Android, and iOS IDs are encrypted in the existing settings table and override their environment values. The admin-only credentials endpoint may return their effective values for editing, while public runtime configuration exposes only the Web ID needed by the native plugin. TOTP step-up is required to save them; audit records contain only configured-state metadata.
- The app's separate Google Maps browser key is stored encrypted in the settings table, but `GET /api/v1/maps-config` intentionally delivers it to the app; treat it as a public browser key, not a secret. Restrict it by HTTP referrer to the app and admin origins and by API to Maps JavaScript API and Places API (New). Never reuse or expose `GOOGLE_MAPS_ROUTES_API_KEY`. The admin connection check loads a sample map and performs a Places autocomplete request, which may incur Google Maps Platform usage charges.
- KYC documents and profile photos use the private disk. Customer photo URLs are short-lived signed URLs. New KYC uploads are read back and checked against a SHA-256 digest before their database records are committed; the digest is checked again before an admin download, and mismatches are refused. Legacy documents without a digest remain unverified. KYC document access is admin-session and record-bound WebAuthn protected. KYC files from failed database writes and replaced documents are cleaned up; cleanup failures are logged.
- If a pending KYC document is missing from private storage, an active admin can request a replacement only after record-bound Google Authenticator verification and with a required reason. The request is audited, changes the submission to rejected so the customer can resubmit, and sends an identity-update notification. This recovery path is unavailable while the document remains present.
- Saved places, login sessions, and push-notification tokens are scoped to the authenticated user. Sanctum login sessions are distinct from push tokens. Push permission is requested only after an explicit customer action in Account settings; sign-out removes the server token and unregisters the native device where possible, and account deactivation removes all stored push tokens.
- FCM uses Firebase HTTP v1 through a private service-account file configured by `FIREBASE_CREDENTIALS`. Keep the service-account JSON outside source control and enable PHP Sodium. Push content avoids bank details and delivery PINs; routine delivery-update preferences do not suppress payment, identity, refund, dispute, failure, or cancellation notices.
- Customer account deactivation changes status to suspended, revokes all Sanctum tokens, and blocks future Google sign-in. It does not delete customer or delivery records; active administrators retain access to those records.
- Disabling `delivery_updates` suppresses routine delivery progress in-app and push notifications, but does not suppress important payment, identity, refund, dispute, failure, or cancellation notices. Location access is requested only when the customer explicitly asks to use their current position.

---

## 3. Delivery PIN Protection

The 4-digit delivery PIN prevents theft and confirms physical handover.

1. **Generation**: Generated on job creation using cryptographically secure `random_int(1000, 9999)`.
2. **Encryption at Rest**: Stored using Laravel's `'delivery_pin' => 'encrypted'` attribute cast (AES-256-CBC).
3. **Information Hiding**: The PIN is strictly stripped from rider-facing API responses, in-app and push notification payloads, and custom admin JSON. Only the owning customer can see it on the authenticated job page.
4. **Brute-Force Lockout**:
   - Tracked by `jobs.pin_attempts`.
   - Capped at **3 failed attempts**.
   - Upon the 3rd failed attempt, the job locks and cannot be verified via API without manual administrator intervention.

---

## 4. Payment & Webhook Security

### Monetary Integrity
- All money values are strictly handled as unsigned 64-bit integer **kobo** (`amount_kobo`, `total_kobo`, `subtotal_kobo`). Floating-point currency representation is completely forbidden.

### Paystack Webhook Validation
- Paystack webhook endpoint (`POST /api/v1/webhooks/paystack`) is public but strictly guarded by HMAC SHA512 signature verification.
- Validated via `hash_hmac('sha512', $payload, $secretKey)` using timing-attack safe `hash_equals()`.
- Unsigned or invalid requests are aborted immediately with `400 Bad Request`.

### Paystack Callback Validation
- The browser callback route (`GET /payments/callback`) accepts only the payment reference from the query string.
- The server verifies that reference with Paystack's transaction API before updating payment/job state.
- Production callback URLs must use the exact HTTPS origin configured in `PAYSTACK_CALLBACK_URL`; local development uses `http://127.0.0.1:8001/payments/callback`.

### Idempotency Protection
- All incoming webhooks are logged to the `webhook_events` table by composite `event_key` (`paystack_{event}_{id/reference}`).
- Replayed webhooks are recognized and return `200 OK` with status `duplicate`, preventing duplicate job status transitions or double crediting.

### Amount Verification
- On `charge.success`, the backend verifies that `data.amount >= job.total_kobo`. Underpaid transactions fail automatically and flag for admin investigation.

---

## 5. File & Photo Privacy

Delivery photos contain sensitive information (waybill tags, receiver addresses, contact phone numbers).

1. **Private Storage**: Stored exclusively on the `private` storage disk (`storage/app/private`), which is outside the public web root. In Railway production, `pikit-api-volume` backs this directory at `/var/www/html/storage/app/private`; keep the volume private and back it up independently from MySQL.
2. **Signed Temporary URLs**: Job photos, rider ID-document downloads, and profile photos use signed URLs with a short expiration window. Customer KYC document downloads instead require an authenticated admin session and matching WebAuthn step-up.
3. **Tamper Prevention**: Any alteration to query parameters or expired timestamps immediately triggers `403 Forbidden`.

The Railway volume preserves new file writes across container deployments but does not restore files that were already missing when it was attached. If a database record points to a missing private file, restore that file from backup or request a new upload.

---

## 6. Rate Limiting

Sensitive public and authenticated endpoints are rate-limited at the routing layer:
- `POST /api/v1/auth/google`: 10 attempts per minute.
- `POST /api/v1/quotes`: 30 quote calculations per minute.
- KYC upload: 3 requests per hour; phone demo code/verification and profile photo upload have dedicated limits.
- Admin passkey enrollment/assertion endpoints have dedicated limits.
- Global API throttle: standard 60 requests per minute per IP.
