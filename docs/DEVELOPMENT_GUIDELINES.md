# Pikit Engineering & Development Guidelines

Last updated: 2026-12-08  
App ID: `com.raven.pikit`

---

## 1. Prerequisites

- **PHP**: 8.2.12 or higher with extensions: `intl`, `pdo_mysql`, `curl`, `mbstring`, `fileinfo`.
- **Node.js**: v20 or v22 LTS with `npm` 10+.
- **Composer**: v2.2+.
- **Database**: MySQL 8.0+ / MariaDB 10.4+.
- **Mobile Toolchain**: Android Studio with Android SDK Platform 36+ and JDK 21. The Gradle daemon JDK is pinned in `app/android/gradle/gradle-daemon-jvm.properties`.

### Google Maps for the App

The shared location picker and admin maps use Google Maps and Places address autocomplete. The Service areas page lets an admin select a country and its available state/province/region, geocodes that region to zoom the map, then draw the approved delivery boundary. Create a Google Maps Platform browser key, enable **Maps JavaScript API**, **Places API (New)**, and **Geocoding API**, and enable billing for the project. In the admin dashboard, open **API integrations** and save this browser key; the app and admin maps receive it through `GET /api/v1/maps-config`. Map loads, region searches, and the admin connection test may incur usage charges. The same page has a separate card for the server-only Routes key.

In Google Cloud Console, open Google Maps Platform → Credentials, create the browser key, and set application restrictions to **Websites**. Allow every app and admin origin you use, including local development and deployed hosts; restrict API access to Maps JavaScript API, Places API (New), and Geocoding API. The key is visible to browsers by design. Never enter the private server-side Routes key in the browser-key card. The Routes card accepts a distinct key, restricted to Routes API and kept server-side. The Paystack card accepts both public and secret keys; never share the secret key outside the authenticated admin page or environment configuration.

For local PHP integration checks on Windows, cURL error 60 means PHP cannot verify the provider's certificate chain. Set `curl.cainfo` and `openssl.cafile` in PHP's active `php.ini` to a trusted CA bundle, then restart PHP/Apache. Keep certificate verification enabled. The key is visible to browsers by design. Never enter the private server-side Routes key in the browser-key card. The Routes card accepts a distinct key, restricted to Routes API and kept server-side. The Paystack card accepts both public and secret keys; never share the secret key outside the authenticated admin page or environment configuration.

For local development only, `VITE_GOOGLE_MAPS_API_KEY` in `app/.env.local` remains an optional fallback if the runtime API has no browser key or cannot be reached. Restart Vite after changing this fallback. The app allows manual address entry if Places is unavailable, but map pin selection requires Google Maps or device location permission.

---

## 2. Backend Setup (`api/`)

### 1. Environment Configuration
```bash
cd api
cp .env.example .env
php artisan key:generate
```

Configure your MySQL connection in `api/.env`:
```ini
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=pikit
DB_USERNAME=root
DB_PASSWORD=
DB_QUEUE_TABLE=queue_jobs
```

### 2. Database Migrations & Seeds
Run all 13 migrations and seed Keffi depots, distance bands, and pricing tiers:
```bash
php artisan migrate:fresh --seed
```

### 3. Local API Server (Windows/XAMPP)
PHP must be able to write uploaded files to its temporary directory. If uploads fail with `File upload error - unable to create a temporary file`, ensure `C:\xampp\tmp` exists and is writable, then run the local API server from `api/public` with an explicit per-process upload directory:
```powershell
Set-Location api\public
php -d upload_tmp_dir=C:\xampp\tmp -S 127.0.0.1:8001 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
```
This does not change the global PHP configuration. Other local PHP setups can use any writable upload temporary directory.

### 4. Background Queue Worker
Pikit uses the database queue driver with the custom `queue_jobs` table:
```bash
php artisan queue:work --queue=default --tries=3
```

### 5. Local Filament Admin Login
For a browser-test admin account, the email defaults to `admin@pikit.test`. You may create the account before choosing its password. When ready to enable sign-in, set a unique password of at least 12 characters in `api/.env`:
```dotenv
PIKIT_TEST_ADMIN_EMAIL=admin@pikit.test
PIKIT_TEST_ADMIN_PASSWORD=your-unique-local-password
```

From `api/`, create or refresh the local-only test account:
```bash
php artisan db:seed --class=TestAdminSeeder
```
Without a configured password, the account cannot sign in. Set the password and run the seeder again to enable login. The seeder refuses to run outside `APP_ENV=local`, requires the `@pikit.test` email domain, and never supplies a default password. Do not use this test account setup in production.

Open `http://localhost:8001/admin/login` in this workspace (or use the port selected for your local Laravel server). When a local test password is configured, click **DEMO**, then click **Sign in**. This button is hidden and blocked outside `APP_ENV=local`. The panel only permits users with the `admin` role.

Production does not have a demo login or default admin credentials. To create a dedicated administrator, run `php artisan admin:provision --confirm-production` in the Railway service shell. The command requires confirmation, prompts for the email and name, and accepts the password through hidden terminal prompts. It refuses to modify an existing account. The resulting account has full administrator access; do not share its password in chat or store it in source control.

### 6. Android Emulator Test Customer
The passwordless customer test login is available in Vite development mode and the dedicated Android local build only. Its API endpoint is blocked outside `APP_ENV=local`. The local test customer is `customer@pikit.test`; it has no password.
To test Paystack checkout while signed in as this local-only customer, set `PIKIT_TEST_CUSTOMER_PAYMENT_EMAIL` in `api/.env` to a valid email address you control. The override is only used for the seeded test customer in `APP_ENV=local`; all other accounts use their Google sign-in email. From `api/`, run `php artisan config:clear` and restart the API after changing `.env`. Never add a real email address or Paystack secrets to `.env.example`.

For a controlled prototype test, build the Android test APK with `VITE_ENABLE_PROTOTYPE_VERIFICATION_SIMULATION=true`. The API remains disabled by default; only enable `PIKIT_VERIFICATION_SIMULATION_ENABLED=true` with the exact test customer email in `PIKIT_VERIFICATION_SIMULATION_EMAILS`. These flows bypass real email/SMS delivery and must not be used for production identity verification. Keep the allowlist limited to dedicated test accounts and disable it after testing.

From `api/`, seed the customer in a local environment:
```bash
php artisan db:seed --class=TestCustomerSeeder
```

From `app/`, build the Android-local web bundle and sync it to Android:
```bash
npm run build:android:local
npx cap sync android
```

The Android debug manifest permits cleartext API traffic only to hosts listed in the debug network-security config: emulator host `10.0.2.2` and the current development LAN IP. The WebView allows mixed content only in debug builds so the HTTPS app origin can call the local HTTP API; release builds retain the default secure behavior. Run the `app` configuration from Android Studio on an emulator. Standard `npm run build` uses production mode and omits the test-login button.

For a physical phone on a trusted Wi-Fi network, set the Windows network profile to Private and add an inbound firewall rule for TCP port 8001 scoped to `LocalSubnet` and the Private profile. Run PowerShell as Administrator:
```powershell
New-NetFirewallRule -DisplayName "Pikit local API 8001 (Private)" -Direction Inbound -Action Allow -Protocol TCP -LocalPort 8001 -RemoteAddress LocalSubnet -Profile Private
```

Find the PC's current IPv4 address with `ipconfig`, then build with that address and sync:
```powershell
$env:VITE_API_BASE_URL = "http://<PC-LAN-IPv4>:8001/api/v1"
npm run build:android:local
npx cap sync android
```
The current debug network allowlist includes `192.168.0.185`; if the PC's LAN address changes, update `../app/android/app/src/debug/res/xml/network_security_config.xml` to match before building. Do not use this HTTP setup on a public Wi-Fi network. The test-customer endpoint remains available only when the API runs with `APP_ENV=local`.

For a physical phone over USB without changing Wi-Fi settings, enable USB debugging, connect and authorize the phone, then build with the loopback API address:
```powershell
$env:VITE_API_BASE_URL = "http://127.0.0.1:8001/api/v1"
npm run build:android:local
npx cap sync android
```
With the API running on the PC at port 8001, forward the device port and install the debug APK:
```powershell
adb reverse tcp:8001 tcp:8001
adb install -r android/app/build/outputs/apk/debug/app-debug.apk
```
The USB connection and `adb reverse` must remain active while using the app. The debug network allowlist includes `127.0.0.1`; this does not change release networking.

Save numbered Android test bundles as `appt1.apk`, `appt2.apk`, and so on. These are debug/test builds and must not be distributed as production releases. Reserve `pikitv1.apk` for the first signed production-ready release after the production HTTPS API and release signing are configured.

For each customer update, set the human-readable version in `app/package.json`, increment `versionCode` in `app/android/app/build.gradle`, and keep the current/previous labels in `api/resources/views/welcome.blade.php` in sync. Android `versionName` and the Account page's displayed app version both use the package version. The welcome page keeps the previous version visible but disabled; the installed APK displays its own version so customers can compare.

On Android, the social-login plugin already requests the default `openid`, `email`, and `profile` scopes. Do not pass a `scopes` array to Google login unless `MainActivity` implements and forwards the plugin's required activity-result interface.

For a signed release APK that can be uploaded to the production landing page, create a release keystore outside the repository. Keep a secure backup of the keystore and its passwords; all future app updates must use the same signing key.

Create a new key in PowerShell (keytool prompts for passwords; do not put them in chat or source control):
```powershell
$keystoreDir = Join-Path $env:USERPROFILE '.pikit'
New-Item -ItemType Directory -Force $keystoreDir
keytool -genkeypair -v -keystore (Join-Path $keystoreDir 'pikit-release.jks') -alias pikit-release -keyalg RSA -keysize 4096 -validity 10000
```

Create `app/android/keystore.properties` locally with the following values. This file is ignored by Git and Docker:
```properties
storeFile=C:\\Users\\<username>\\.pikit\\pikit-release.jks
storePassword=<store password>
keyAlias=pikit-release
keyPassword=<key password>
```

Then build:
```powershell
$env:VITE_API_BASE_URL = "https://pikit-api-production.up.railway.app/api/v1"
npm run build
npx cap sync android
cd android
.\gradlew.bat assembleRelease
```
The signed output is `android/app/build/outputs/apk/release/app-release.apk`. Verify it with `apksigner verify --verbose` before a production deployment. A new signing key cannot update apps signed with another key; uninstall those test builds before installing the release APK.

For the p2 test download, enable the prototype simulation controls in the Android build only:
```powershell
$env:VITE_API_BASE_URL = "https://pikit-api-production.up.railway.app/api/v1"
$env:VITE_ENABLE_PROTOTYPE_VERIFICATION_SIMULATION = "true"
npm run build
npx cap sync android
cd android
.\gradlew.bat assembleDebug
```
The API simulation remains disabled unless `PIKIT_VERIFICATION_SIMULATION_ENABLED=true` and `PIKIT_VERIFICATION_SIMULATION_EMAILS` contains the exact dedicated test customer email. The Docker web build does not enable the frontend simulation flag. The image currently copies `android/app/build/outputs/apk/debug/app-debug.apk` to `/downloads/pikit.apk`; this direct-download APK uses the existing debug signing key so current direct-install customers can update in place. Do not replace it with an APK signed by a different key without planning a one-time migration. This debug-signed APK is not a Play Store release. Name test downloads sequentially (`pikit-p1.apk`, `pikit-p2.apk`, `pikit-p3.apk`, and so on); Play Store distribution remains a separately signed release and is deferred.

### 7. Running Tests
Run the complete automated test suite (77 tests, 344 assertions):
```bash
php artisan test
```

---

## 3. Frontend Mobile App Setup (`app/`)

### 1. Dependencies & Development Server
```bash
cd app
npm install
npm run dev
```

### 2. Production Build

Set the deployed HTTPS API base URL before building. Production builds reject missing, local, non-HTTPS, or incorrectly versioned API URLs.

```powershell
$env:VITE_API_BASE_URL = "https://<your-api-host>/api/v1"
npm run build
```

The native app fetches its public Google Web OAuth client ID from the API at runtime; configure it on the admin API integrations page or through `GOOGLE_CLIENT_ID_WEB`. A code update/build is required once to use runtime configuration, but changing the ID afterward does not require another app build. Never put server keys or service-account credentials in the app environment.

### 3. Capacitor Android Sync & Build
Sync the compiled Vite bundle and native plugins to Android:
```bash
npx cap sync android
npx cap open android
```
Or run directly onto a connected physical Android device / emulator:
```bash
npx cap run android
```

### 4. Automated Build Checks

The GitHub Actions workflow builds the customer and admin web bundles and runs the Laravel feature tests on Node.js 22 and PHP 8.4. The customer bundle uses a reserved example API URL for compilation only; CI does not deploy that bundle. These checks do not build or sign an Android release APK, verify production credentials, or confirm external provider availability.

---

## 4. Architectural Rules & Standards

### Backend (Laravel 12)
- **Thin Controllers**: Controllers must only receive requests, authorize via Policies, invoke Action/Service classes, and return API Resources.
- **Form Requests**: Every incoming POST/PATCH/PUT payload must be validated via a dedicated `FormRequest`.
- **Policies**: Every domain resource operation must be guarded by a `Policy`.
- **State Machine Transitions**: Job status transitions MUST occur through `TransitionJobStatus` or dedicated Action classes. Direct column mutation on `job->status` without history tracking is strictly forbidden.
- **Monetary Units**: All money fields are integer **kobo**. Never use floats.
- **Queue Collisions**: Never rename queue jobs table back to `jobs` (collision with Pikit `jobs` table). Always use `queue_jobs`.

### Frontend (Vue 3 + Capacitor)
- **Script Setup**: Use Vue 3 `<script setup>` syntax with Composition API.
- **State Management**: Use Pinia stores for cross-component shared state (`stores/auth.js`, `stores/jobs.js`).
- **Touch Targets**: Minimum 48x48px on all buttons and inputs.
- **Four Screen States**: Every screen must handle Loading, Empty, Error, and Offline states.
- **Design Tokens**: Follow `docs/UI_GUIDELINES.md` for colors, status tokens, and typography.
