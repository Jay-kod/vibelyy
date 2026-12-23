# Pikit: UI & Design Guidelines

Last updated: 2026-12-05  
App ID: `com.raven.pikit`  
Design System Version: 1.0 (MVP)

---

## 1. Brand Identity & Color Palette

Pikit uses a **single primary brand color** grounded in Nigerian Emerald Green, paired with high-contrast neutrals designed for outdoor sunlight readability on budget Android devices.

### Primary Colors
- **Brand Primary**: `#0D7A57` (`emerald-700`) — Primary buttons, active tabs, brand accents.
- **Brand Dark**: `#064E3B` (`emerald-900`) — Headings, top navigation background.
- **Brand Surface**: `#ECFDF5` (`emerald-50`) — Selected cards, badge backgrounds, input highlights.
- **Brand Light**: `#10B981` (`emerald-500`) — Secondary accents, active indicator dots.
- **Logo Mark**: `#0B6F50` — Parcel-and-route symbol paired with the Pikit wordmark.

### Neutrals
- **Background**: `#F8FAFC` (`slate-50`) — Screen background.
- **Card / Surface**: `#FFFFFF` (`white`) — Cards, bottom sheets, modals.
- **Border**: `#E2E8F0` (`slate-200`) — Dividers, input outlines.
- **Text Primary**: `#0F172A` (`slate-900`) — Primary headings, body copy.
- **Text Secondary**: `#64748B` (`slate-500`) — Subtitles, captions, timestamps.
- **Text Muted**: `#94A3B8` (`slate-400`) — Placeholders, inactive icons.

---

## 2. Job Status Color System

All badges, progress bars, and timeline indicators MUST use these consistent status colors:

| Status | Background Token | Text / Icon Token | Meaning |
| :--- | :--- | :--- | :--- |
| `awaiting_payment` | `bg-amber-100` | `text-amber-800` | Created, waiting for checkout |
| `paid` | `bg-blue-100` | `text-blue-800` | Payment confirmed, matching rider |
| `rider_assigned` | `bg-sky-100` | `text-sky-800` | Rider dispatched to depot |
| `at_depot` | `bg-sky-100` | `text-sky-800` | Rider arrived at park/depot |
| `picked_up` | `bg-orange-100` | `text-orange-800` | Waybill verified, goods collected |
| `in_transit` | `bg-orange-100` | `text-orange-800` | Moving towards drop-off location |
| `arrived` | `bg-purple-100` | `text-purple-800` | At customer gate, PIN required |
| `delivered` | `bg-emerald-100` | `text-emerald-800` | PIN verified, handover complete |
| `completed` | `bg-emerald-100` | `text-emerald-800` | Payout finished, order closed |
| `failed_pickup` | `bg-rose-100` | `text-rose-800` | Issue at park (e.g. not arrived) |
| `failed_delivery`| `bg-rose-100` | `text-rose-800` | Customer unreachable |
| `disputed` | `bg-purple-100` | `text-purple-800` | Under review by support |
| `cancelled` | `bg-slate-100` | `text-slate-700` | Cancelled by user or expired |
| `refunded` | `bg-rose-100` | `text-rose-800` | Money refunded to customer |

---

## 3. Typography Scale

Using system default sans-serif font stack (`Inter`, `-apple-system`, `BlinkMacSystemFont`, `Segoe UI`, `Roboto`, `sans-serif`) for zero-download load times on low-end networks:

- **Hero Title**: `text-2xl font-bold leading-tight` (24px)
- **Section Heading**: `text-lg font-semibold` (18px)
- **Subheading**: `text-base font-medium` (16px)
- **Body / Input**: `text-base font-normal` (16px — prevents iOS zoom on focus)
- **Caption / Label**: `text-sm font-medium` (14px)
- **Meta / Timestamp**: `text-xs text-slate-500` (12px)
- **Paragraphs**: Use justified alignment; do not apply text-alignment utility classes directly to paragraph elements.

---

## 4. Spacing & Touch Targets

- **Base Grid**: 4px / 8px (`p-2`, `p-4`, `p-6`, `gap-3`, `gap-4`).
- **Minimum Touch Target**: 48x48px on all interactive elements (buttons, inputs, clickable cards, icon buttons).
- **Safe Area Insets**: Full-screen mobile flows use the shared `.screen-safe` height to keep actions above system bars. Fixed bottom actions must include `var(--sab)` in their inset and reserve equivalent scroll space; keep long screens scrollable on short devices.
- **One Primary Action**: Every screen has exactly **one** primary high-emphasis button (`bg-emerald-700 text-white font-semibold py-3.5 rounded-xl shadow-sm`). Secondary actions use ghost, outline, or muted links.

---

## 5. Mandatory Screen States
Every screen in `app/src/views/` MUST implement:
1. **Loading State**: Uses `LoadingState.vue` skeleton or spinner during asynchronous network requests.
2. **Empty State**: Uses `EmptyState.vue` with an encouraging illustration/icon and a clear call-to-action button when lists are empty.
3. **Error State**: Uses `ErrorState.vue` with a retry button and human-friendly explanation.
4. **Offline State**: Uses `OfflineState.vue` or banner when device connectivity drops, allowing cached viewing where applicable.

Page-level loading states use a skeleton shaped like the content being loaded. Skeleton placeholders use a pale green fill with a left-to-right shimmer, support light and dark themes, expose a screen-reader loading message, and stop animating when reduced motion is requested. Keep action-level button indicators for tasks such as signing in or saving a form.

The header notification button shows a numeric badge for unread notifications, hides it when the count is zero or unavailable, and caps large counts at `99+`.

Every Android app cold start or restart begins with a pale-mint native launch screen using the Pikit mark, followed by the full-screen intro while the initial route resolves. Keep the handoff and logo motion smooth and restrained; fade the intro away after navigation is ready and animate the Pikit wordmark letter color from left to right. Disable animation and skip the artificial minimum delay when reduced motion is requested. This does not auto-launch Pikit after the phone itself reboots. Page-level content remains responsible for its own loading state.

Onboarding slides display their published CMS image in a prominent, consistently cropped frame. If an image cannot load, show the slide's existing illustration icon instead of a broken-image placeholder. The login screen uses the Pikit mark and offers Google, verified email/password, and forgot-password actions. The passwordless test-customer action is restricted to local development and the dedicated Android-local build.

---

## 6. WhatsApp "Get Help" Integration

- On any active job detail screen, provide a fixed floating WhatsApp support button.
- Format: `https://wa.me/2348000000000?text=Hello%20Pikit%20support,%20I%20need%20help%20with%20delivery%20#<REF>`
- Automatically includes the current job reference so customers never have to copy-paste numbers.

---

## 7. Low-End Android & Low-Data Optimization

1. **Zero External Font Downloads**: Rely on system native fonts.
2. **Iconography**: Inline SVG Heroicons; zero icon font bundles.
3. **Images**: Lazy loaded, compressed, private disk signed thumbnail URLs.
4. **Network Payloads**: Money strictly in integer kobo; lean JSON API Resources.

## 8. Admin Dashboard

- The Filament admin panel, including login, Jobs, and Riders, uses a consistent dark theme with emerald accents.
- The custom admin dashboard maps registered pickup depots with distinct, named pin colors and shows each job's drop-off using its saved address and landmark. In the Add/Edit Depot form, admins can click or drag the location pin; coordinates remain a draft until the form is saved. Points without valid coordinates must be called out instead of silently omitted.
- The dashboard uses a responsive one-column mobile layout, two columns at medium widths, and a four-column desktop layout. Collections occupy the full row; supporting charts and quick actions sit below.
- Dashboard amounts remain integer kobo in storage and calculations, and are formatted as NGN only for display.
- The custom admin pricing page presents distance charges as explicit kilometer ranges and package/speed prices as cards. Fee entry uses one Naira amount with optional two-digit kobo decimals; convert to integer kobo before saving, and preserve the configured size tiers.
- Use only existing operational data: collected payments by `paid_at`, job creation counts, approved available riders, processed refunds by `created_at`, and collections grouped by configured speed tiers.
- Gross collections include successful and fully refunded payment records and are not reduced by refunds. Refund activity is shown separately.
- Do not display inferred conversion rates, store categories, or other metrics for which Pikit has no tracking or data model.
- Dashboard widgets provide an explicit empty state when their source data is absent. Quick actions link to the existing Jobs and Riders resources.

## 9. Customer App Navigation & Appearance

- The authenticated customer app uses a fixed bottom navigation for **Home**, **Deliveries**, **Request**, and **Account**. The Request control is the prominent primary action.
- The top-bar hamburger opens secondary destinations: Settings, Help, Terms of Service, Privacy Policy, and Sign out.
- The secondary navigation is a right-side drawer with the customer's name, grouped destinations, a visible current-page state, and Sign out anchored at the bottom. Keep it safe-area aware, scrollable on short screens, and respectful of reduced-motion preferences.
- The Account page keeps Sign out and Delete account as separate actions after the grouped settings list. Delete account requires confirmation, suspends customer access, revokes login sessions, and retains records for administrator access; explain this clearly before submission.
- The shared app header places a compact appearance control beside the hamburger. It cycles **Light → Night → Device** and shares the persisted preference with Settings.
- Keep onboarding, authentication, profile completion, delivery creation, and delivery detail focused; hide the primary navigation during those flows.
- The delivery request page groups pickup/package and destination details beside delivery options and a quote summary on wide screens, stacking these sections on mobile. Keep quote and submit actions clear but compact, with interactive controls retaining 48px touch targets. Pickup maps identify the selected depot and use its saved coordinates; readiness acknowledgements stay compact while the full label remains tappable. Speed and package choices use aligned two-column cards, clear selected indicators, actual delivery SLAs, and package descriptions/weight limits.
- Settings provides one appearance button that cycles **Light → Night → Device**, starting in Light mode. Persist the selection locally; Device follows the operating-system color preference, including changes while the app is open.
- Apply the selected appearance consistently across customer-facing screens and common loading, empty, error, and offline states. Do not apply customer appearance preferences to the admin panel.
