<script setup>
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    testing: { type: Object, default: () => ({}) },
    results: { type: Object, default: () => ({}) },
    credentialsSaving: { type: Object, default: () => ({}) },
    credentialsSavedAt: { type: Object, default: () => ({}) },
    savedCredentials: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['test', 'refresh', 'save-credentials', 'manage-email-api']);
const searchTerm = ref('');
const statusFilter = ref('all');
const copiedValue = ref('');
const copyFeedback = ref('');
const credentials = reactive({
    'google-routes': { api_key: '' },
    'google-maps-browser': { api_key: '' },
    'google-signin': { client_id_web: '', client_id_android: '', client_id_ios: '' },
    paystack: { public_key: '', secret_key: '' },
});
const credentialVisibility = reactive({
    'google-routes': false,
    'google-maps-browser': false,
    'paystack-public': false,
    'paystack-secret': false,
});

const integrations = computed(() => props.data.integrations || []);
const categories = computed(() => props.data.categories || []);
const googleAuthEndpoint = computed(() => new URL('/api/v1/auth/google', window.location.origin).toString());
const configuredCount = computed(() => integrations.value.filter(item => item.status === 'configured').length);
const unconfiguredCount = computed(() => integrations.value.filter(item => item.status === 'not_configured').length);
const plannedCount = computed(() => integrations.value.filter(item => item.status === 'not_implemented').length);

const filters = computed(() => [
    { id: 'all', label: 'All connections', count: integrations.value.length },
    { id: 'configured', label: 'Connected', count: configuredCount.value },
    { id: 'not_configured', label: 'Needs setup', count: unconfiguredCount.value },
    { id: 'not_implemented', label: 'Planned', count: plannedCount.value },
]);

const matchingIntegrations = computed(() => {
    const query = searchTerm.value.trim().toLocaleLowerCase();

    return integrations.value.filter(integration => {
        if (statusFilter.value !== 'all' && integration.status !== statusFilter.value) return false;
        if (!query) return true;

        const category = categories.value.find(item => item.id === integration.category);
        const searchableText = [
            integration.name,
            integration.description,
            integration.details,
            category?.name,
        ].filter(Boolean).join(' ').toLocaleLowerCase();

        return searchableText.includes(query);
    });
});

const visibleGroups = computed(() => {
    const categoryIds = new Set(categories.value.map(category => category.id));
    const groups = categories.value.map(category => ({
        ...category,
        integrations: matchingIntegrations.value.filter(item => item.category === category.id),
    })).filter(group => group.integrations.length > 0);
    const uncategorized = matchingIntegrations.value.filter(item => !categoryIds.has(item.category));

    if (uncategorized.length) {
        groups.push({
            id: 'other',
            name: 'Other connections',
            description: 'Additional providers.',
            icon: '⌁',
            integrations: uncategorized,
        });
    }

    return groups;
});

watch(() => props.savedCredentials, saved => {
    const browserKey = saved['google-maps-browser']?.api_key || '';
    const googleWebClientId = saved['google-signin']?.client_id_web || '';
    const googleAndroidClientId = saved['google-signin']?.client_id_android || '';
    const googleIosClientId = saved['google-signin']?.client_id_ios || '';
    const paystackPublicKey = saved.paystack?.public_key || '';
    // Server-only secrets are write-only and never returned from the backend.
    credentials['google-routes'].api_key = '';
    credentials['google-maps-browser'].api_key = browserKey;
    credentials['google-signin'].client_id_web = googleWebClientId;
    credentials['google-signin'].client_id_android = googleAndroidClientId;
    credentials['google-signin'].client_id_ios = googleIosClientId;
    credentials.paystack.public_key = paystackPublicKey;
    credentials.paystack.secret_key = '';
    credentialVisibility['google-routes'] = false;
    if (browserKey) credentialVisibility['google-maps-browser'] = true;
    if (paystackPublicKey) credentialVisibility['paystack-public'] = true;
    credentialVisibility['paystack-secret'] = false;
}, { immediate: true, deep: true });

watch(() => props.credentialsSavedAt['google-routes'], () => {
    credentials['google-routes'].api_key = '';
    credentialVisibility['google-routes'] = false;
});
watch(() => props.credentialsSavedAt['google-maps-browser'], () => {
    credentialVisibility['google-maps-browser'] = true;
});
watch(() => props.credentialsSavedAt.paystack, () => {
    credentials.paystack.secret_key = '';
    credentialVisibility['paystack-public'] = true;
    credentialVisibility['paystack-secret'] = false;
});
function canSaveCredentials(provider) {
    if (provider === 'google-signin') {
        return Boolean(credentials['google-signin'].client_id_web.trim());
    }

    if (provider === 'paystack') {
        return credentials.paystack.public_key.trim() !== ''
            && (credentials.paystack.secret_key.trim() !== '' || Boolean(props.savedCredentials.paystack?.secret_key_configured));
    }

    return Boolean(credentials[provider]?.api_key.trim());
}

function saveProviderCredentials(provider) {
    const values = credentials[provider];
    if (!values || !canSaveCredentials(provider)) return;
    const payload = Object.fromEntries(
        Object.entries(values)
            .map(([field, value]) => [field, value.trim()])
            .filter(([field, value]) => !(provider === 'paystack' && field === 'secret_key' && value === '')),
    );
    emit('save-credentials', provider, payload);
}

function toggleCredentialVisibility(field) {
    credentialVisibility[field] = !credentialVisibility[field];
}

function credentialVisibilityLabel(field, name) {
    return `${credentialVisibility[field] ? 'Hide' : 'Show'} ${name}`;
}

async function copyConfigValue(label, value) {
    if (!navigator.clipboard?.writeText) {
        copiedValue.value = '';
        copyFeedback.value = 'Clipboard access is unavailable here. Select and copy the value manually.';
        return;
    }

    try {
        await navigator.clipboard.writeText(value);
        copiedValue.value = label;
        copyFeedback.value = `${label} copied to clipboard.`;
    } catch {
        copiedValue.value = '';
        copyFeedback.value = `Could not copy ${label}. Select and copy the value manually.`;
    }
}

function statusLabel(status) {
    return {
        configured: 'Connected',
        not_configured: 'Needs setup',
        not_implemented: 'Planned',
    }[status] || status;
}

function testNote(integration) {
    if (integration.status === 'not_implemented') return 'Provider setup coming later';
    if (integration.status === 'configured') return 'Status available; connection test unavailable';
    return 'Configure this provider to test it';
}

function clearFilters() {
    searchTerm.value = '';
    statusFilter.value = 'all';
}
</script>

<template>
    <section class="page-stack integrations-page">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Configuration</p>
                <h1>{{ data.title }}</h1>
                <p class="admin-muted">Manage provider connections, credentials, and health checks in one place.</p>
            </div>
            <button type="button" class="admin-button" @click="emit('refresh')">
                <span aria-hidden="true">↻</span>
                Refresh
            </button>
        </div>

        <section class="connections-overview" aria-label="Connection status summary">
            <div class="overview-copy">
                <span class="overview-mark" aria-hidden="true">⌁</span>
                <div>
                    <strong>{{ integrations.length }} connections tracked</strong>
                    <p class="admin-muted">Provider status and configuration at a glance.</p>
                </div>
            </div>
            <div class="overview-stats">
                <div class="overview-stat overview-stat-connected">
                    <strong>{{ configuredCount }}</strong>
                    <span>Connected</span>
                </div>
                <div class="overview-stat overview-stat-setup">
                    <strong>{{ unconfiguredCount }}</strong>
                    <span>Needs setup</span>
                </div>
                <div v-if="plannedCount" class="overview-stat">
                    <strong>{{ plannedCount }}</strong>
                    <span>Planned</span>
                </div>
            </div>
        </section>

        <div class="connections-toolbar">
            <label class="connection-search">
                <span class="search-icon" aria-hidden="true">⌕</span>
                <span class="sr-only">Search connections</span>
                <input
                    v-model="searchTerm"
                    class="admin-input"
                    type="search"
                    placeholder="Search providers or services"
                >
            </label>
            <div class="connection-filters" role="group" aria-label="Filter connections by status">
                <button
                    v-for="filter in filters"
                    :key="filter.id"
                    type="button"
                    class="connection-filter"
                    :class="{ 'connection-filter-active': statusFilter === filter.id }"
                    :aria-pressed="statusFilter === filter.id"
                    @click="statusFilter = filter.id"
                >
                    {{ filter.label }}
                    <span>{{ filter.count }}</span>
                </button>
            </div>
        </div>

        <div v-if="visibleGroups.length" class="connection-groups">
            <section v-for="group in visibleGroups" :key="group.id" class="connection-group">
                <header class="connection-group-heading">
                    <span class="group-icon" aria-hidden="true">{{ group.icon || '⌁' }}</span>
                    <div class="group-heading-copy">
                        <h2>{{ group.name }}</h2>
                        <p class="admin-muted">{{ group.description }}</p>
                    </div>
                    <span class="group-count">{{ group.integrations.length }} {{ group.integrations.length === 1 ? 'connection' : 'connections' }}</span>
                </header>

                <div class="integration-grid">
                    <article
                        v-for="integration in group.integrations"
                        :key="integration.id"
                        class="integration-card"
                    >
                        <div class="integration-card-heading">
                            <span class="integration-mark" aria-hidden="true">{{ integration.name.slice(0, 1) }}</span>
                            <span class="integration-status" :class="`integration-status-${integration.status}`">
                                <span class="status-indicator" aria-hidden="true"></span>
                                {{ statusLabel(integration.status) }}
                            </span>
                        </div>

                        <div class="integration-card-copy">
                            <h3>{{ integration.name }}</h3>
                            <p class="admin-muted integration-description">{{ integration.description }}</p>
                            <p class="integration-details">{{ integration.details }}</p>
                        </div>

                        <p v-if="integration.id === 'google-routes'" class="integration-notice">
                            Sample route tests may incur Google Maps Platform usage charges.
                        </p>
                        <p v-if="integration.id === 'paystack'" class="integration-notice">
                            This read-only test does not display account balances.
                        </p>
                        <p v-if="integration.id === 'google-signin'" class="integration-notice">
                            Start with the checklist below. Copy each OAuth Client ID (not a client secret or Maps API key) into its matching field.
                        </p>

                        <section v-if="integration.id === 'google-signin'" class="google-copy-panel" aria-label="Pikit Google Sign-In values">
                            <header>
                                <strong>Values for Pikit</strong>
                                <span class="admin-muted">Copy these into the matching Google Cloud setup fields.</span>
                            </header>
                            <div class="google-copy-row">
                                <div class="google-copy-content">
                                    <span class="google-copy-label">Android package name</span>
                                    <code>com.raven.pikit</code>
                                </div>
                                <button
                                    type="button"
                                    class="google-copy-button"
                                    :aria-label="copiedValue === 'Android package name' ? 'Android package name copied' : 'Copy Android package name'"
                                    @click="copyConfigValue('Android package name', 'com.raven.pikit')"
                                >
                                    {{ copiedValue === 'Android package name' ? 'Copied' : 'Copy' }}
                                </button>
                            </div>
                            <div class="google-copy-row">
                                <div class="google-copy-content">
                                    <span class="google-copy-label">Social Login API endpoint</span>
                                    <code>{{ googleAuthEndpoint }}</code>
                                </div>
                                <button
                                    type="button"
                                    class="google-copy-button"
                                    :aria-label="copiedValue === 'Social Login API endpoint' ? 'Social Login API endpoint copied' : 'Copy Social Login API endpoint'"
                                    @click="copyConfigValue('Social Login API endpoint', googleAuthEndpoint)"
                                >
                                    {{ copiedValue === 'Social Login API endpoint' ? 'Copied' : 'Copy' }}
                                </button>
                            </div>
                            <div class="google-copy-row">
                                <div class="google-copy-content">
                                    <span class="google-copy-label">Authorized JavaScript origin (if required)</span>
                                    <code>http://localhost</code>
                                </div>
                                <button
                                    type="button"
                                    class="google-copy-button"
                                    :aria-label="copiedValue === 'Development JavaScript origin' ? 'Development JavaScript origin copied' : 'Copy development JavaScript origin'"
                                    @click="copyConfigValue('Development JavaScript origin', 'http://localhost')"
                                >
                                    {{ copiedValue === 'Development JavaScript origin' ? 'Copied' : 'Copy' }}
                                </button>
                            </div>
                            <div class="google-copy-row google-copy-row-note">
                                <div class="google-copy-content">
                                    <span>Development-only fallback if Google's Web client form requires an origin. Pikit's native sign-in does not use it.</span>
                                </div>
                            </div>
                            <div class="google-copy-row google-copy-row-note">
                                <div class="google-copy-content">
                                    <span class="google-copy-label">Authorized redirect URI</span>
                                    <span>Leave empty. Native sign-in has no redirect URI; the API endpoint above is not one.</span>
                                </div>
                            </div>
                            <p class="google-copy-feedback" role="status" aria-live="polite">{{ copyFeedback }}</p>
                        </section>

                        <details v-if="integration.id === 'google-signin'" class="credential-help" open>
                            <summary>Google Sign-In setup — follow these steps in order</summary>
                            <ol class="google-setup-steps">
                                <li>
                                    <strong>Create or select one Google Cloud project.</strong>
                                    Use it for all Pikit OAuth clients. Open
                                    <a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener noreferrer">Google Auth Platform → Clients</a>.
                                </li>
                                <li>
                                    <strong>Set up consent and test access.</strong>
                                    Complete <a href="https://console.cloud.google.com/auth/branding" target="_blank" rel="noopener noreferrer">Branding</a>
                                    with Pikit's app name, support email, homepage, privacy policy, terms (if available), and verified authorized domain.
                                    In <a href="https://console.cloud.google.com/auth/audience" target="_blank" rel="noopener noreferrer">Audience</a>,
                                    choose External for public customers. While status is Testing, add tester accounts.
                                    To allow general customer sign-in, publish the OAuth consent screen in Google Auth Platform.
                                    This is separate from publishing the Android app on Google Play.
                                </li>
                                <li>
                                    <strong>Keep the requested scopes minimal.</strong>
                                    In <a href="https://console.cloud.google.com/auth/data-access" target="_blank" rel="noopener noreferrer">Data Access</a>,
                                    keep only the basic <code>openid</code>, <code>email</code>, and <code>profile</code> scopes used by Pikit.
                                    See Google's <a href="https://developers.google.com/identity/gsi/web/guides/get-google-api-clientid" target="_blank" rel="noopener noreferrer">OAuth client and consent setup guide</a>.
                                </li>
                                <li>
                                    <strong>Create the required Web client.</strong>
                                    Create a <strong>Web application</strong> client and copy its <strong>Client ID</strong> into the Web field below.
                                    Pikit passes it to native sign-in and the API requires it as a token audience. Never use a Web client secret in the app.
                                    Pikit's native flow does not use Authorized JavaScript origins or redirect URIs.
                                    If Google blocks creation because the origin field is empty, enter the development-only <code>http://localhost</code> value from the copy panel.
                                    Leave redirect URIs empty; do not enter the Social Login API endpoint in either field.
                                </li>
                                <li>
                                    <strong>Create the Android client for the APK you are testing — a Play Store listing is not required.</strong>
                                    Use package name <code>com.raven.pikit</code> and the SHA-1 fingerprint matching that APK's signing key.
                                    For a locally installed debug APK, use the <strong>debug</strong> SHA-1. Find it by running
                                    <code>.\gradlew.bat signingReport</code> from <code>app\android</code>.
                                    For an APK installed from Google Play, use the Play App Signing SHA-1 from Play Console → App integrity → App signing key certificate.
                                    Copy the Android client's <strong>Client ID</strong> into the Android field; add the fingerprint in Google Cloud, not in this form.
                                    See the official <a href="https://developer.android.com/identity/sign-in/credential-manager-siwg" target="_blank" rel="noopener noreferrer">Android Sign in with Google guide</a>
                                    and <a href="https://github.com/Cap-go/capacitor-social-login/blob/main/docs/setup_google.md" target="_blank" rel="noopener noreferrer">Capacitor plugin setup</a>.
                                </li>
                                <li>
                                    <strong>Configure iOS only if you are adding an iOS app.</strong>
                                    The iOS field is an optional server-side audience allowlist. Saving an iOS ID alone does not enable iOS sign-in:
                                    that requires an iOS project, the plugin's iOS client configuration, and the reversed client ID URL scheme in <code>Info.plist</code>.
                                    Follow the plugin setup guide when adding the iOS target.
                                </li>
                                <li>
                                    <strong>Save the client IDs.</strong>
                                    Paste each configured client's <strong>Client ID</strong> into its matching field below, then choose <strong>Save client IDs</strong>.
                                    Saved IDs are used immediately by the API; the app must first be updated to a runtime-config-enabled build.
                                </li>
                                <li>
                                    <strong>Verify with a real sign-in.</strong>
                                    Install the app on a device and complete native Google sign-in. <strong>Test connection</strong> checks Google's OpenID endpoint only; it does not verify client IDs or signing setup.
                                    Google Cloud changes may take time to propagate.
                                </li>
                            </ol>
                            <p class="integration-notice">
                                These fields accept OAuth Client IDs only. Google Maps API keys are configured in the Maps cards above; never paste API keys, client secrets, or keystore passwords here.
                            </p>
                        </details>

                        <template v-if="['google-routes', 'google-maps-browser', 'google-signin', 'paystack'].includes(integration.id)">
                            <form class="credential-form" @submit.prevent="saveProviderCredentials(integration.id)">
                                <div v-if="integration.id === 'google-routes'" class="credential-fields">
                                    <label :for="`${integration.id}-api-key`">Google Maps Routes API key</label>
                                    <div class="credential-input-wrap">
                                        <input
                                            :id="`${integration.id}-api-key`"
                                            v-model="credentials['google-routes'].api_key"
                                            class="admin-input"
                                            :type="credentialVisibility['google-routes'] ? 'text' : 'password'"
                                            autocomplete="new-password"
                                            spellcheck="false"
                                            minlength="20"
                                            maxlength="255"
                                            required
                                            :placeholder="savedCredentials['google-routes']?.configured ? `Saved (${savedCredentials['google-routes'].api_key_masked}) — enter a new key to replace` : 'Enter a server-restricted key'"
                                        >
                                        <button
                                            type="button"
                                            class="credential-visibility-toggle"
                                            :aria-label="credentialVisibilityLabel('google-routes', 'API key')"
                                            :aria-pressed="credentialVisibility['google-routes']"
                                            @click="toggleCredentialVisibility('google-routes')"
                                        >
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                                <circle cx="12" cy="12" r="3" />
                                                <path v-if="!credentialVisibility['google-routes']" d="m3 3 18 18" />
                                            </svg>
                                        </button>
                                    </div>
                                    <p class="integration-notice">Server-only key (write-only once saved). Restrict it to the Routes API; it is never sent back to the browser or app.</p>
                                </div>
                                <div v-else-if="integration.id === 'google-maps-browser'" class="credential-fields">
                                    <label :for="`${integration.id}-api-key`">Google Maps browser API key</label>
                                    <div class="credential-input-wrap">
                                        <input
                                            :id="`${integration.id}-api-key`"
                                            v-model="credentials['google-maps-browser'].api_key"
                                            class="admin-input"
                                            :type="credentialVisibility['google-maps-browser'] ? 'text' : 'password'"
                                            autocomplete="new-password"
                                            spellcheck="false"
                                            minlength="20"
                                            maxlength="255"
                                            required
                                            placeholder="Enter a restricted browser key"
                                        >
                                        <button
                                            type="button"
                                            class="credential-visibility-toggle"
                                            :aria-label="credentialVisibilityLabel('google-maps-browser', 'API key')"
                                            :aria-pressed="credentialVisibility['google-maps-browser']"
                                            @click="toggleCredentialVisibility('google-maps-browser')"
                                        >
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                                <circle cx="12" cy="12" r="3" />
                                                <path v-if="!credentialVisibility['google-maps-browser']" d="m3 3 18 18" />
                                            </svg>
                                        </button>
                                    </div>
                                    <p class="integration-notice">This key is visible to app users. Restrict it to app/admin origins and Maps JavaScript, Places, and Geocoding APIs.</p>
                                    <p class="integration-notice">The browser test loads a sample map and makes a Places request; usage charges may apply. Reload this page before testing a different key.</p>
                                </div>
                                <div v-else-if="integration.id === 'google-signin'" class="credential-fields">
                                    <label for="google-signin-client-id-web">Google Web OAuth client ID</label>
                                    <input
                                        id="google-signin-client-id-web"
                                        v-model="credentials['google-signin'].client_id_web"
                                        class="admin-input"
                                        type="text"
                                        autocomplete="off"
                                        spellcheck="false"
                                        minlength="20"
                                        maxlength="255"
                                        required
                                        placeholder="Enter the Web client ID"
                                    >
                                    <label for="google-signin-client-id-android">Android OAuth client ID (optional)</label>
                                    <input
                                        id="google-signin-client-id-android"
                                        v-model="credentials['google-signin'].client_id_android"
                                        class="admin-input"
                                        type="text"
                                        autocomplete="off"
                                        spellcheck="false"
                                        minlength="20"
                                        maxlength="255"
                                        placeholder="Enter the Android client ID"
                                    >
                                    <label for="google-signin-client-id-ios">iOS OAuth client ID (optional)</label>
                                    <input
                                        id="google-signin-client-id-ios"
                                        v-model="credentials['google-signin'].client_id_ios"
                                        class="admin-input"
                                        type="text"
                                        autocomplete="off"
                                        spellcheck="false"
                                        minlength="20"
                                        maxlength="255"
                                        placeholder="Enter the iOS client ID"
                                    >
                                    <p class="integration-notice">These OAuth client IDs are public identifiers, not API keys or secrets. Android and iOS IDs are optional audience allowlists. Saved values override matching server environment values.</p>
                                </div>
                                <div v-else class="credential-fields">
                                    <label for="paystack-public-key">Paystack public key</label>
                                    <div class="credential-input-wrap">
                                        <input
                                            id="paystack-public-key"
                                            v-model="credentials.paystack.public_key"
                                            class="admin-input"
                                            :type="credentialVisibility['paystack-public'] ? 'text' : 'password'"
                                            autocomplete="new-password"
                                            spellcheck="false"
                                            minlength="20"
                                            maxlength="255"
                                            required
                                            placeholder="Enter public key"
                                        >
                                        <button
                                            type="button"
                                            class="credential-visibility-toggle"
                                            :aria-label="credentialVisibilityLabel('paystack-public', 'public key')"
                                            :aria-pressed="credentialVisibility['paystack-public']"
                                            @click="toggleCredentialVisibility('paystack-public')"
                                        >
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                                <circle cx="12" cy="12" r="3" />
                                                <path v-if="!credentialVisibility['paystack-public']" d="m3 3 18 18" />
                                            </svg>
                                        </button>
                                    </div>
                                    <label for="paystack-secret-key">Paystack secret key</label>
                                    <div class="credential-input-wrap">
                                        <input
                                            id="paystack-secret-key"
                                            v-model="credentials.paystack.secret_key"
                                            class="admin-input"
                                            :type="credentialVisibility['paystack-secret'] ? 'text' : 'password'"
                                            autocomplete="new-password"
                                            spellcheck="false"
                                            minlength="20"
                                            maxlength="255"
                                            :required="!savedCredentials.paystack?.secret_key_configured"
                                            :placeholder="savedCredentials.paystack?.secret_key_configured ? `Saved (${savedCredentials.paystack.secret_key_masked}) — leave blank to keep` : 'Enter secret key'"
                                        >
                                        <button
                                            type="button"
                                            class="credential-visibility-toggle"
                                            :aria-label="credentialVisibilityLabel('paystack-secret', 'secret key')"
                                            :aria-pressed="credentialVisibility['paystack-secret']"
                                            @click="toggleCredentialVisibility('paystack-secret')"
                                        >
                                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" />
                                                <circle cx="12" cy="12" r="3" />
                                                <path v-if="!credentialVisibility['paystack-secret']" d="m3 3 18 18" />
                                            </svg>
                                        </button>
                                    </div>
                                    <p class="integration-notice">Get both keys from Paystack Dashboard → Settings → API Keys & Webhooks. Secret keys are write-only once saved and never returned to the browser.</p>
                                </div>

                                <div class="credential-actions">
                                    <button
                                        type="submit"
                                        class="admin-button admin-button-primary"
                                        :disabled="credentialsSaving[integration.id] || !canSaveCredentials(integration.id)"
                                    >
                                        {{ credentialsSaving[integration.id] ? 'Saving…' : (integration.id === 'paystack' ? 'Save keys' : integration.id === 'google-signin' ? 'Save client IDs' : 'Save key') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="admin-button"
                                        :disabled="!integration.testable || testing[integration.id] || credentialsSaving[integration.id]"
                                        @click="emit('test', integration.id)"
                                    >
                                        {{ testing[integration.id] ? 'Testing…' : (integration.testable ? 'Test connection' : 'Save to enable test') }}
                                    </button>
                                </div>
                            </form>

                            <details v-if="integration.id === 'google-maps-browser'" class="credential-help">
                                <summary>How to get and restrict a key</summary>
                                <ol>
                                    <li>
                                        <a href="https://console.cloud.google.com/google/maps-apis/credentials" target="_blank" rel="noopener noreferrer">Open Google Maps Platform credentials</a>
                                        and select or create a project with billing enabled.
                                    </li>
                                    <li>Enable Maps JavaScript API, Places API (New), and Geocoding API, then create a key.</li>
                                    <li>Restrict it to Websites and allow app/admin origins, including Capacitor and deployed hosts. For local web, allow <code>http://localhost:3000/*</code> and <code>http://localhost:8001/*</code>.</li>
                                </ol>
                            </details>
                            <details v-if="integration.id === 'google-routes'" class="credential-help">
                                <summary>How to get a server Routes key</summary>
                                <ol>
                                    <li>
                                        <a href="https://console.cloud.google.com/google/maps-apis/credentials" target="_blank" rel="noopener noreferrer">Open Google Maps Platform credentials</a>
                                        and enable billing for the project.
                                    </li>
                                    <li>Enable Routes API, create a key, and restrict it to Routes API. Do not use this key in the mobile app.</li>
                                </ol>
                            </details>
                        </template>
                        <div v-else class="integration-card-footer">
                            <button
                                v-if="integration.id === 'brevo-email'"
                                type="button"
                                class="admin-button admin-button-primary"
                                @click="emit('manage-email-api')"
                            >
                                Manage Email API
                            </button>
                            <button
                                v-else-if="integration.testable"
                                type="button"
                                class="admin-button admin-button-primary"
                                :disabled="testing[integration.id]"
                                @click="emit('test', integration.id)"
                            >
                                {{ testing[integration.id] ? 'Testing…' : 'Test connection' }}
                            </button>
                            <span v-else class="admin-muted integration-status-note">
                                {{ testNote(integration) }}
                            </span>
                        </div>

                        <div
                            v-if="results[integration.id] && integration.id !== 'brevo-email'"
                            class="integration-test-result"
                            :class="{ 'integration-test-failed': !results[integration.id].success }"
                            role="status"
                            aria-live="polite"
                        >
                            <strong>{{ results[integration.id].success ? 'Connection successful' : 'Connection failed' }}</strong>
                            <p>{{ results[integration.id].message }}</p>
                            <small>Tested {{ new Date(results[integration.id].tested_at).toLocaleString() }}</small>
                        </div>
                    </article>
                </div>
            </section>
        </div>

        <section v-else class="connection-empty admin-card">
            <span class="empty-mark" aria-hidden="true">⌕</span>
            <h2>No connections found</h2>
            <p class="admin-muted">Try another search or clear the current status filter.</p>
            <button type="button" class="admin-button" @click="clearFilters">Clear filters</button>
        </section>
    </section>
</template>

<style scoped>
.integrations-page { --connection-gap: 1rem; }
.connections-overview { display: flex; align-items: center; justify-content: space-between; gap: 1.5rem; border: 1px solid var(--admin-border); border-radius: 1rem; background: linear-gradient(110deg, color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface)), var(--admin-surface) 70%); padding: 1.1rem 1.25rem; }
.overview-copy { display: flex; min-width: 0; align-items: center; gap: .85rem; }
.overview-mark { display: grid; width: 2.8rem; height: 2.8rem; flex: 0 0 auto; place-items: center; border: 1px solid color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border)); border-radius: .85rem; background: color-mix(in srgb, var(--admin-primary) 9%, var(--admin-surface-raised)); color: var(--admin-primary); font-size: 1.3rem; }
.overview-copy strong { font-size: .9rem; }
.overview-copy p { margin: .25rem 0 0; font-size: .73rem; }
.overview-stats { display: flex; align-items: stretch; gap: .6rem; }
.overview-stat { display: grid; min-width: 5.7rem; gap: .12rem; align-content: center; border-left: 1px solid var(--admin-border); padding: .2rem .8rem; }
.overview-stat strong { font-size: 1.15rem; line-height: 1; }
.overview-stat span { color: var(--admin-muted); font-size: .65rem; }
.overview-stat-connected strong { color: var(--admin-primary); }
.overview-stat-setup strong { color: var(--admin-warning); }
.connections-toolbar { display: flex; align-items: center; justify-content: space-between; gap: .8rem; border-bottom: 1px solid var(--admin-border); padding-bottom: .85rem; }
.connection-search { position: relative; display: block; width: min(100%, 22rem); }
.connection-search .admin-input { min-height: 2.55rem; padding-left: 2.25rem; font-size: .77rem; }
.search-icon { position: absolute; z-index: 1; top: 50%; left: .8rem; color: var(--admin-muted); font-size: 1.1rem; transform: translateY(-53%); }
.connection-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
.connection-filter { display: inline-flex; min-height: 2.2rem; align-items: center; gap: .4rem; border: 1px solid transparent; border-radius: .65rem; background: transparent; color: var(--admin-muted); padding: .35rem .65rem; font-size: .7rem; font-weight: 650; transition: background .15s ease, color .15s ease, border-color .15s ease; }
.connection-filter:hover { background: var(--admin-surface-raised); color: var(--admin-text); }
.connection-filter-active { border-color: var(--admin-border); background: var(--admin-surface-raised); color: var(--admin-text); }
.connection-filter span { display: inline-grid; min-width: 1.15rem; height: 1.15rem; place-items: center; border-radius: 999px; background: color-mix(in srgb, var(--admin-muted) 13%, transparent); font-size: .61rem; }
.connection-groups { display: grid; gap: 1.5rem; }
.connection-group { display: grid; gap: .75rem; }
.connection-group-heading { display: flex; align-items: center; gap: .75rem; }
.group-icon { display: grid; width: 2.35rem; height: 2.35rem; flex: 0 0 auto; place-items: center; border: 1px solid var(--admin-border); border-radius: .7rem; background: var(--admin-surface-raised); color: var(--admin-primary); font-size: 1.05rem; }
.group-heading-copy { min-width: 0; }
.group-heading-copy h2 { margin: 0; font-size: .88rem; }
.group-heading-copy p { margin: .18rem 0 0; font-size: .68rem; }
.group-count { margin-left: auto; color: var(--admin-muted); font-size: .68rem; white-space: nowrap; }
.integration-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: .75rem; }
.integration-card { display: flex; min-width: 0; flex-direction: column; border: 1px solid var(--admin-border); border-radius: .9rem; background: var(--admin-surface); padding: 1rem; transition: border-color .15s ease, transform .15s ease; }
.integration-card:hover { border-color: color-mix(in srgb, var(--admin-primary) 30%, var(--admin-border)); transform: translateY(-1px); }
.integration-card-heading { display: flex; align-items: center; justify-content: space-between; gap: .65rem; }
.integration-mark { display: grid; width: 2.35rem; height: 2.35rem; flex: 0 0 auto; place-items: center; border: 1px solid var(--admin-border); border-radius: .7rem; background: var(--admin-surface-raised); color: var(--admin-primary); font-size: .85rem; font-weight: 800; }
.integration-status { display: inline-flex; align-items: center; gap: .38rem; border: 1px solid var(--admin-border); border-radius: 999px; padding: .28rem .55rem; color: var(--admin-muted); font-size: .63rem; font-weight: 700; white-space: nowrap; }
.status-indicator { width: .42rem; height: .42rem; border-radius: 50%; background: currentColor; }
.integration-status-configured { border-color: color-mix(in srgb, var(--admin-primary) 36%, var(--admin-border)); background: color-mix(in srgb, var(--admin-primary) 8%, transparent); color: var(--admin-primary); }
.integration-status-not_configured { border-color: color-mix(in srgb, var(--admin-warning) 32%, var(--admin-border)); background: color-mix(in srgb, var(--admin-warning) 8%, transparent); color: var(--admin-warning); }
.integration-status-not_implemented { color: var(--admin-muted); }
.integration-card-copy { margin-top: .8rem; }
.integration-card-copy h3 { margin: 0; font-size: .87rem; }
.integration-description { min-height: 2rem; margin: .28rem 0 0; font-size: .71rem; line-height: 1.45; }
.integration-details { margin: .6rem 0 0; color: var(--admin-text); font-size: .68rem; line-height: 1.45; }
.integration-notice { margin: .55rem 0 0; color: var(--admin-muted); font-size: .66rem; line-height: 1.45; }
.integration-card-footer { display: flex; min-height: 2.45rem; align-items: center; margin-top: auto; padding-top: .85rem; }
.integration-status-note { font-size: .66rem; }
.credential-form { display: grid; gap: .65rem; margin-top: .8rem; }
.credential-fields { display: grid; gap: .45rem; }
.credential-fields label { color: var(--admin-text); font-size: .67rem; font-weight: 700; }
.credential-fields .admin-input { min-height: 2.45rem; font-size: .7rem; }
.credential-fields .integration-notice { margin: .05rem 0 0; }
.credential-input-wrap { position: relative; }
.credential-input-wrap .admin-input { padding-right: 2.7rem; }
.credential-visibility-toggle { position: absolute; top: 50%; right: .4rem; display: grid; width: 2rem; height: 2rem; place-items: center; transform: translateY(-50%); border: 0; border-radius: .45rem; background: transparent; color: var(--admin-muted); padding: 0; }
.credential-visibility-toggle:hover { background: color-mix(in srgb, var(--admin-muted) 10%, transparent); color: var(--admin-text); }
.credential-visibility-toggle:focus-visible { outline: 2px solid var(--admin-primary); outline-offset: 1px; }
.credential-visibility-toggle svg { width: 1.05rem; height: 1.05rem; fill: none; stroke: currentColor; stroke-linecap: round; stroke-linejoin: round; stroke-width: 1.7; }
.credential-actions { display: flex; flex-wrap: wrap; gap: .45rem; }
.credential-actions .admin-button { min-height: 2.35rem; padding: .5rem .7rem; font-size: .68rem; }
.google-copy-panel { display: grid; gap: 0; margin-top: .65rem; border: 1px solid color-mix(in srgb, var(--admin-primary) 24%, var(--admin-border)); border-radius: .7rem; background: var(--admin-surface-raised); padding: .15rem .75rem; }
.google-copy-panel > header { display: grid; gap: .2rem; border-bottom: 1px solid var(--admin-border); padding: .65rem 0; }
.google-copy-panel > header strong { font-size: .7rem; }
.google-copy-panel > header span { font-size: .61rem; }
.google-copy-row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: .65rem; border-bottom: 1px solid var(--admin-border); padding: .62rem 0; }
.google-copy-row:last-of-type { border-bottom: 0; }
.google-copy-content { display: grid; min-width: 0; gap: .3rem; color: var(--admin-muted); font-size: .63rem; line-height: 1.4; }
.google-copy-label { color: var(--admin-text); font-size: .61rem; font-weight: 750; letter-spacing: .035em; text-transform: uppercase; }
.google-copy-content code { overflow-wrap: anywhere; color: var(--admin-text); font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: .65rem; }
.google-copy-button { min-width: 3.8rem; min-height: 2rem; border: 1px solid var(--admin-border); border-radius: .55rem; background: var(--admin-surface); color: var(--admin-text); padding: .35rem .55rem; font-size: .62rem; font-weight: 700; }
.google-copy-button:hover { border-color: color-mix(in srgb, var(--admin-primary) 55%, var(--admin-border)); color: var(--admin-primary); }
.google-copy-button:focus-visible { outline: 2px solid var(--admin-primary); outline-offset: 2px; }
.google-copy-row-note .google-copy-content { gap: .2rem; }
.google-copy-feedback { min-height: .8rem; margin: .4rem 0; color: var(--admin-muted); font-size: .6rem; }
.credential-help { margin-top: .65rem; border: 1px solid var(--admin-border); border-radius: .6rem; background: var(--admin-surface-raised); }
.credential-help > summary { cursor: pointer; color: var(--admin-muted); font-size: .66rem; font-weight: 650; list-style-position: inside; padding: .6rem .65rem; }
.credential-help[open] > summary { border-bottom: 1px solid var(--admin-border); color: var(--admin-text); }
.credential-help ol { display: grid; gap: .45rem; margin: 0; padding: .65rem .7rem .7rem 1.8rem; color: var(--admin-muted); font-size: .63rem; line-height: 1.45; }
.credential-help ol.google-setup-steps { list-style: decimal; }
.google-setup-steps li::marker { color: var(--admin-primary); font-size: .72rem; font-weight: 800; }
.google-setup-steps li > strong { color: var(--admin-text); }
.credential-help a { color: var(--admin-primary); }
.credential-help code { overflow-wrap: anywhere; color: var(--admin-text); font-size: .59rem; }
.integration-test-result { margin-top: .7rem; border: 1px solid color-mix(in srgb, var(--admin-primary) 35%, var(--admin-border)); border-radius: .65rem; background: color-mix(in srgb, var(--admin-primary) 7%, transparent); padding: .65rem .7rem; }
.integration-test-result strong { color: var(--admin-primary); font-size: .7rem; }
.integration-test-result p { margin: .28rem 0; font-size: .67rem; line-height: 1.45; }
.integration-test-result small { color: var(--admin-muted); font-size: .6rem; }
.integration-test-failed { border-color: color-mix(in srgb, var(--admin-danger) 35%, var(--admin-border)); background: color-mix(in srgb, var(--admin-danger) 7%, transparent); }
.integration-test-failed strong { color: var(--admin-danger); }
.connection-empty { display: grid; justify-items: center; gap: .45rem; padding: 2rem 1rem; text-align: center; }
.connection-empty .empty-mark { color: var(--admin-primary); font-size: 1.5rem; }
.connection-empty h2 { margin: .2rem 0 0; font-size: .95rem; }
.connection-empty p { margin: 0 0 .45rem; font-size: .73rem; }

@media (max-width: 760px) {
    .connections-overview { align-items: flex-start; flex-direction: column; gap: .8rem; }
    .overview-stats { width: 100%; }
    .overview-stat:first-child { border-left: 0; padding-left: 0; }
    .connections-toolbar { align-items: stretch; flex-direction: column; }
    .connection-search { width: 100%; }
    .connection-filters { overflow-x: auto; flex-wrap: nowrap; padding-bottom: .15rem; }
    .connection-filter { flex: 0 0 auto; }
    .integration-grid { grid-template-columns: 1fr; }
}
</style>
