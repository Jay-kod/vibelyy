<script setup>
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    savedCredentials: { type: Object, default: () => ({}) },
    saving: { type: Boolean, default: false },
    savedAt: { type: Number, default: 0 },
    testing: { type: Boolean, default: false },
    testResult: { type: Object, default: null },
});

const emit = defineEmits(['save', 'test', 'refresh']);
const showApiKey = ref(false);
const credentials = reactive({
    api_key: '',
    sender_email: '',
    sender_name: '',
});

const brevoCredentials = computed(() => props.savedCredentials['brevo-email'] || {});
const apiKeyConfigured = computed(() => Boolean(brevoCredentials.value.api_key_configured));
const configured = computed(() => props.data.status === 'configured');
const canSave = computed(() => credentials.sender_email.trim() !== ''
    && credentials.sender_name.trim() !== ''
    && (credentials.api_key.trim() !== '' || apiKeyConfigured.value));

watch(brevoCredentials, saved => {
    credentials.api_key = '';
    credentials.sender_email = saved.sender_email || '';
    credentials.sender_name = saved.sender_name || '';
    showApiKey.value = false;
}, { immediate: true, deep: true });

watch(() => props.savedAt, () => {
    credentials.api_key = '';
    showApiKey.value = false;
});

function saveSettings() {
    if (!canSave.value) return;

    const payload = {
        sender_email: credentials.sender_email.trim(),
        sender_name: credentials.sender_name.trim(),
    };
    const apiKey = credentials.api_key.trim();
    if (apiKey) payload.api_key = apiKey;
    emit('save', payload);
}
</script>

<template>
    <section class="page-stack email-api-page">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Configuration</p>
                <h1>{{ data.title }}</h1>
                <p class="admin-muted">{{ data.description }}</p>
            </div>
            <button type="button" class="admin-button" @click="emit('refresh')">
                Refresh
            </button>
        </div>

        <section class="email-api-status" :class="{ 'email-api-status-ready': configured }" aria-live="polite">
            <span class="email-api-status-indicator" aria-hidden="true"></span>
            <div>
                <strong>{{ configured ? 'Email delivery is configured' : 'Email delivery needs setup' }}</strong>
                <p class="admin-muted">
                    {{ configured
                        ? 'Brevo is ready to deliver customer and rider verification emails.'
                        : 'Add a Brevo API key and a sender address verified in Brevo.' }}
                </p>
            </div>
        </section>

        <section class="admin-card email-api-card">
            <div class="section-heading">
                <div>
                    <h2>Brevo sender settings</h2>
                    <p class="admin-muted">These settings are used only for email-verification messages.</p>
                </div>
            </div>

            <form class="email-api-form" @submit.prevent="saveSettings">
                <label for="email-api-key">Brevo API key</label>
                <div class="email-api-key-field">
                    <input
                        id="email-api-key"
                        v-model="credentials.api_key"
                        class="admin-input"
                        :type="showApiKey ? 'text' : 'password'"
                        autocomplete="new-password"
                        spellcheck="false"
                        minlength="20"
                        maxlength="255"
                        :required="!apiKeyConfigured"
                        :placeholder="apiKeyConfigured ? `Saved (${brevoCredentials.api_key_masked}) — leave blank to keep` : 'Enter a Brevo API key'"
                    >
                    <button
                        type="button"
                        class="email-api-visibility"
                        :aria-label="`${showApiKey ? 'Hide' : 'Show'} Brevo API key`"
                        :aria-pressed="showApiKey"
                        @click="showApiKey = !showApiKey"
                    >
                        {{ showApiKey ? 'Hide' : 'Show' }}
                    </button>
                </div>

                <label for="email-api-sender-email">Verified sender email</label>
                <input
                    id="email-api-sender-email"
                    v-model="credentials.sender_email"
                    class="admin-input"
                    type="email"
                    autocomplete="email"
                    maxlength="254"
                    required
                    placeholder="verified-sender@example.com"
                >

                <label for="email-api-sender-name">Sender name</label>
                <input
                    id="email-api-sender-name"
                    v-model="credentials.sender_name"
                    class="admin-input"
                    type="text"
                    autocomplete="organization"
                    maxlength="100"
                    required
                    placeholder="Pikit"
                >

                <p class="email-api-note">
                    The API key is encrypted at rest and never returned to the browser. Saving requires administrator TOTP verification.
                    Password-reset emails continue to use the existing mail channel.
                </p>

                <div class="email-api-actions">
                    <button
                        type="submit"
                        class="admin-button admin-button-primary"
                        :disabled="saving || !canSave"
                    >
                        {{ saving ? 'Saving…' : 'Save email settings' }}
                    </button>
                    <button
                        type="button"
                        class="admin-button"
                        :disabled="!configured || testing || saving"
                        @click="emit('test')"
                    >
                        {{ testing ? 'Testing…' : 'Test connection' }}
                    </button>
                </div>

                <p v-if="testResult" class="email-api-test-result" :class="{ 'email-api-test-failed': !testResult.success }" role="status" aria-live="polite">
                    {{ testResult.message }}
                </p>
                <p class="email-api-note">
                    The connection test checks the Brevo account endpoint only; it does not send an email.
                </p>
            </form>
        </section>
    </section>
</template>

<style scoped>
.email-api-status { display: flex; align-items: flex-start; gap: .75rem; border: 1px solid var(--admin-border); border-radius: .85rem; background: var(--admin-surface); padding: 1rem 1.1rem; }
.email-api-status-indicator { width: .65rem; height: .65rem; flex: 0 0 auto; margin-top: .3rem; border-radius: 50%; background: var(--admin-warning); }
.email-api-status-ready .email-api-status-indicator { background: var(--admin-primary); }
.email-api-status p { margin: .25rem 0 0; font-size: .8rem; }
.email-api-card { padding: 1.2rem; }
.email-api-form { display: grid; max-width: 42rem; gap: .65rem; }
.email-api-form label { color: var(--admin-text); font-size: .8rem; font-weight: 650; }
.email-api-key-field { position: relative; }
.email-api-key-field .admin-input { padding-right: 4.5rem; }
.email-api-visibility { position: absolute; top: 50%; right: .6rem; border: 0; background: transparent; color: var(--admin-primary); font-size: .75rem; font-weight: 700; transform: translateY(-50%); }
.email-api-note { margin: .25rem 0; color: var(--admin-muted); font-size: .75rem; line-height: 1.5; }
.email-api-actions { display: flex; flex-wrap: wrap; gap: .6rem; margin-top: .3rem; }
.email-api-test-result { margin: 0; border-radius: .65rem; background: color-mix(in srgb, var(--admin-primary) 10%, var(--admin-surface)); padding: .7rem .8rem; color: var(--admin-text); font-size: .8rem; }
.email-api-test-failed { background: color-mix(in srgb, var(--admin-danger) 10%, var(--admin-surface)); color: var(--admin-danger); }
</style>
