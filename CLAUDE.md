# Pikit: Development Guidelines & Rules

## Project Summary
Pikit is a mobile app (Capacitor + Vue 3 + Tailwind) with a Laravel API backend.
Customers request goods collection from depots/motor parks to drop-off destinations, priced by distance and speed.

## Core Rules
1. **Plan First**: For every task, show a concise plan and file list. Wait for explicit approval before writing code.
2. **Minimal Changes**: Make the smallest change that does the job. Do not rewrite working code.
3. **Strict Scope**: Do not add features, packages, tables, or columns not specified in `docs/`. Ask first if anything is missing.
4. **Documentation**: Update `docs/` whenever any decision, schema, or route changes.

## Backend Rules (`api/`)
- **Structure**: Thin controllers. Form Requests for validation, Policies for authorization, API Resources for responses, logic in Actions/Services, enums for statuses.
- **Money**: Handled strictly as integer kobo (unsigned bigint). Never trust client-supplied prices.
- **State Machine**: Job status changes only through dedicated Action classes (`CreateJob`, `AssignRider`, `ReassignRider`, `TransitionJobStatus`, `VerifyDeliveryPin`, `CancelJob`, `OpenDispute`, `ResolveDispute`, `ProcessRefund`). Every transition records `job_status_history` and fires `JobStatusChanged`.
- **Security**: No secrets in code. Rate-limit sensitive routes (`/auth/google`, PIN verify, quote, uploads). Explicit `$fillable` (never fill role or status from request). Use private storage disk with short-lived signed URLs for photos.
- **Testing**: Feature tests required for every endpoint.

## App Rules (`app/`)
- **Stack**: Vue 3 Composition API, Pinia, Vue Router, Tailwind CSS, Capacitor.
- **Design**: Mobile-first, single primary action per screen.
- **Screen States**: Every screen must handle:
  - Loading state
  - Empty state
  - Error state
  - Offline state
- **Contextual Permissions**: Request permissions (camera, location, notifications) only when needed, never all at once at login.
- **Identifiers**: App ID is `com.raven.pikit`.

## Git & Secrets
- Never commit `.env`, keystores (`*.keystore`, `*.jks`), private keys, or credentials.
