# Pikit: TODO

Last updated: 2026-12-06
Rule: finish a phase before starting the next. Phase 0 runs **in parallel** with Phase 1.

## Phase 0: Validation and product definition (parallel, start now)
- [ ] Pick one Keffi depot and one trusted rider
- [ ] Take pickup requests on WhatsApp (goods, waybill number, drop-off, urgency)
- [ ] Charge a flat zone fee; log every job: time spent, price, problems
- [ ] Target: 15 to 20 paid jobs in 2 weeks
- [ ] Answer the open questions in PROJECT_CONTEXT.md (liability cap, commission, depots, rider vetting, cash policy)
- [ ] Check name availability: Play Store, X/Instagram/TikTok handles, domain, CAC name search
- [ ] Say "Pikit" aloud to 5 people and ask them to type it
- [ ] Confirm the market-facing product name after availability checks; **Pikit** remains the working name.
- [ ] Approve the app icon; recommendation is an emerald parcel with a route/pin mark, pending design approval.

## Phase 1: Architecture and foundation
- [x] App ID fixed: `com.raven.pikit`
- [x] Create repo, branches, `.env.example`, `CLAUDE.md` with project rules
- [x] Laravel install, Sanctum, Filament, queue (database driver)
- [x] Migrations and seeders from DATABASE.md (seed depots, tiers, settings)
- [x] Enums, JobStatus transitions map
- [x] Vue 3 + Tailwind + Capacitor shell running on an Android phone
- [ ] Staging deploy with HTTPS (e.g. Railway)
- [ ] **Google Sign-In end to end (first feature):**
  - [ ] Google Cloud project, consent screen published, Web and Android client IDs (debug SHA-1)
  - [ ] `@capgo/capacitor-social-login` working on a real phone
  - [x] `POST /auth/google`: verify ID token (audience, expiry, email_verified), find or create by `google_id`, issue Sanctum token
  - [x] Profile step (phone) and `GET/PATCH /me`
  - [x] Intro slides (3 max, skippable, shown once) and launch routing
  - [x] Fingerprint opt-in: secure token storage plus biometric unlock, with Settings toggle
  - [ ] Add the release-key SHA-1 before sharing any APK

## Phase 2: MVP core features
- [x] Rider application flow (Google sign-in, apply, admin approves)
- [x] PriceCalculator plus `POST /quotes` with itemized price
- [x] Customer request flow (depot, waybill, collector, drop-off, speed)
- [x] Customer-side request refinements: registered pickup pins, confirmed customer drop-off pin, readiness acknowledgement, and location-dependent quote gating
- [ ] Verify real shop/depot names, addresses, and coordinates in the admin panel before customer use
- [x] Admin: approve riders, assign rider to job
- [x] Rider app: job list, status steps, photo proof
- [x] Delivery PIN flow
- [x] Customer job timeline and history

### Admin panel MVP
- [x] **Today dashboard:** jobs by status, paid jobs without a rider, stuck jobs (`at_depot` >2h and `in_transit` >3h), failed pickups/deliveries, open disputes, today's revenue/commission, and available riders.
- [x] **Jobs:** filters for status/depot/date/rider/customer; detail timeline, itemized price, private photos, payment, and PIN attempts; reasoned assign/reassign, cancel, fail, refund, dispute, and internal-note actions.
- [x] **Assign queue:** paid unassigned jobs prioritized by shortest SLA then oldest successful payment, with available riders ordered by active workload.
- [x] **Riders:** pending applications and private ID documents; approve/suspend, availability, completed jobs, failure rate, and earnings owed. Guarantor document storage is not represented in the existing schema.
- [x] **Payouts:** earnings per completed job, mark paid with a reference, and CSV export.
- [x] **Payments and refunds:** payment attempts, unprocessed webhook indicators, and reasoned refund actions. Failed webhook processing is not durably recorded by the current schema/transaction behavior.
- [x] **Disputes:** open queue, job evidence, resolution note, and refunds associated with the same job; there is no direct dispute-to-refund field.
- [x] **Customers:** list, job history, and account suspension; suspended accounts receive 403 on authenticated API routes.
- [x] **Depots:** create, edit, and toggle active.
- [x] **Service areas:** draw and manage named delivery polygons from the admin dashboard; enforce them for quotes and recheck them at job creation.
- [x] **Service-area map controls:** switch between street, satellite, and terrain layers; zoom to GPS coordinates without sending address searches to a geocoder.
- [x] **Dashboard service-area preview:** display configured polygons and clear missing/invalid states on Today.
- [x] **API integrations:** add server-side status and rate-limited connection tests for Routes, Paystack, and Google Sign-In; display FCM and SMS/WhatsApp as not connected.
- [x] **Pricing and settings:** distance bands, speed/size tiers, base fee, commission, waiting-fee rule, and unpaid-job expiry.
- [x] **Admin users, identity reviews, and audit log:** manage authorized admins, review customer KYC, and search administrative changes; platform passkeys protect sensitive KYC and refund-bank reads.
- [x] Add append-only `audit_logs` and admin-only `job_notes` migrations/models; redact secret fields in audit payloads. Audit retention duration remains open.
- [x] Replace the Filament-facing admin experience with a Laravel-hosted Vue dashboard, session-protected JSON endpoints, and dark/light themes; verify core screens in the browser.
- [x] Add customer account pages for profile/photo, verified email and phone status, login-session management, saved locations, notification preference, and local biometric lock.
- [x] Add user-started manual KYC with private National ID uploads and encrypted NIN/BVN; require admin WebAuthn step-up for record/document access and audited decisions.
- [x] Add admin-triggered refund bank-details requests, encrypted customer submissions, and passkey-protected admin reads.
- [x] Add account feature tests for ownership, encryption/privacy, demo OTP environment gating, admin passkey options, KYC review access, refund requests, audit redaction, and notification preferences.
- [ ] Configure production phone OTP/SMS delivery; the visible fixed code is local/testing demo only and is not production verification.
- [x] Remove the temporary Filament fallback at `/filament-legacy` after custom dashboard workflows have been fully verified.

## Phase 3: Payments, security and permissions
- [x] Require valid destination coordinates server-side; persist customer pin confirmation and pickup readiness; require a valid server-generated quote token
- [x] Require approved government-ID KYC before job creation; allow KYC submission without phone verification
- [x] Calculate driving distance through Google Maps Routes; fail explicitly if credentials, routing, or a matching distance band is unavailable
- [x] Add audited admin-managed service-area polygons; require the confirmed destination pin to be inside an area for quotes and recheck at job creation
- [ ] Populate and field-verify the actual Keffi service-area polygons in the admin dashboard before launch; do not treat distance pricing bands as a safety geofence
- [x] Record rider-verified weight/size and require customer approval if verification changes the quote before pickup
- [x] Paystack initialize plus in-app browser checkout
- [x] Webhook: signature check, idempotency, amount and reference verification
- [x] Refund flow (admin)
- [x] Policies on all actions; rate limits; private file storage with signed URLs
- [x] Push notifications plus SMS/WhatsApp fallback
- [x] Scheduler: unpaid expiry, stuck-job alert

## Phase 4: UX/UI refinement
- [x] UI_GUIDELINES.md (one brand color, status color set, type scale, spacing)
- [x] Loading, empty, error, offline states on every screen
- [x] "Get help" WhatsApp button with job ID
- [x] Saved places and one-tap rebook
- [x] Low-data and low-end Android pass

## Phase 5: Testing and QA
- [x] Feature tests: state machine, pricing, payment webhook, policies
- [x] Test payments with Paystack test keys, including duplicate and forged webhooks
- [ ] Real jobs with 2 to 3 riders on real phones
- [ ] Fix what the riders and customers actually hit

## Phase 6: Deployment
- [ ] Production environment, backups, monitoring (Sentry)
- [ ] Signed Android APK on a link, with an install guide for "unknown sources"
- [ ] Switch Paystack to live keys
- [ ] Soft launch in Keffi
- [ ] Later: Play Store ($25 one-time), iOS TestFlight (Apple Developer, $99/year)

## Phase 7: Analytics, optimization and monetization
- [ ] Track: jobs per day, cancel rate, failed pickups, average waiting time, repeat customers, margin per job
- [ ] Tune prices and commission from real data
- [ ] Consider subscriptions or business accounts

## Phase 8: Scaling and advanced features
- [ ] Auto-matching, live GPS (Android riders first), in-app chat, ratings, wallet, more cities
- [ ] Build source-attributed item catalog and background weight/size lookup; estimates remain provisional until rider verification
- [ ] Add verified merchant pickup service with customer-paid-to-merchant goods
- [ ] Add shopping errands after itemized quote, customer prepayment, purchase-fund reconciliation, receipts, substitutions, and refund rules

## Core Documentation
- [x] API.md
- [x] SECURITY.md
- [x] UI_GUIDELINES.md
- [x] DEVELOPMENT_GUIDELINES.md
- [x] CHANGELOG.md
