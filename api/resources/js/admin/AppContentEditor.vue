<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({
    data: { type: Object, required: true },
    csrfToken: { type: String, required: true },
    verifyTotp: { type: Function, required: true },
});
const emit = defineEmits(['updated']);

const tabs = [
    { id: 'onboarding', label: 'Welcome screens' },
    { id: 'home', label: 'Home' },
    { id: 'help', label: 'Help & contact' },
    { id: 'legal', label: 'Legal' },
    { id: 'notifications', label: 'Notifications' },
    { id: 'feature_flags', label: 'Feature flags' },
];
const activeTab = ref('onboarding');
const content = ref(copy(props.data.draft));
const version = ref(props.data.draft_version);
const saving = ref(false);
const uploading = ref('');
const message = ref('');
const error = ref('');

const isDirty = computed(() => JSON.stringify(content.value) !== JSON.stringify(props.data.draft));
const publishLabel = computed(() => props.data.published_version === version.value ? 'Published' : 'Publish changes');
const notificationNames = {
    awaiting_payment: 'Request received',
    paid: 'Payment confirmed',
    rider_assigned: 'Rider assigned',
    at_depot: 'Rider at depot',
    picked_up: 'Package picked up',
    in_transit: 'Package in transit',
    arrived: 'Rider has arrived',
    delivered: 'Package delivered',
    completed: 'Delivery completed',
    disputed: 'Delivery needs attention',
    failed_pickup: 'Pickup issue',
    failed_delivery: 'Delivery failed',
    cancelled: 'Delivery cancelled',
    refunded: 'Refund processed',
};
const notificationTokens = {
    awaiting_payment: '{reference}',
    paid: '{reference}',
    rider_assigned: '{rider_name}',
    at_depot: '{depot_name}',
    picked_up: 'No placeholders',
    in_transit: '{dropoff_address}',
    arrived: '{delivery_pin}',
    delivered: 'No placeholders',
    completed: '{reference}',
    disputed: '{reference}',
    failed_pickup: '{waybill_number}',
    failed_delivery: '{reference}',
    cancelled: '{reference}',
    refunded: '{reference}',
};

watch(() => props.data, data => {
    content.value = copy(data.draft);
    version.value = data.draft_version;
}, { deep: true });

function copy(value) {
    return JSON.parse(JSON.stringify(value));
}

function previewUrl(assetId) {
    return assetId ? `/admin/api/app-content/assets/${encodeURIComponent(assetId)}` : '';
}

function addSlide() {
    if (content.value.onboarding.slides.length >= 3) return;
    const number = content.value.onboarding.slides.length + 1;
    content.value.onboarding.slides.push({
        id: `welcome-${Date.now()}`,
        title: `Welcome screen ${number}`,
        description: '',
        icon: 'depot',
        image_asset_id: null,
        image_alt: '',
    });
}

function addFaq() {
    content.value.help.faqs.push({ question: '', answer: '' });
}

async function requestJson(url, options = {}) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': props.csrfToken,
            ...(options.headers || {}),
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const validation = payload.errors ? Object.values(payload.errors).flat().join(' ') : '';
        throw new Error(validation || payload.message || `Request failed (${response.status}).`);
    }
    return payload;
}

async function saveDraft(announce = true) {
    saving.value = true;
    error.value = '';
    message.value = '';
    try {
        const response = await requestJson('/admin/api/app-content/draft', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ version: version.value, content: content.value }),
        });
        content.value = copy(response.data.draft);
        version.value = response.data.draft_version;
        if (announce) message.value = 'Draft saved. It is not visible in the app until published.';
        if (announce) emit('updated');
        return true;
    } catch (requestError) {
        error.value = requestError.message || 'Could not save this draft.';
        return false;
    } finally {
        saving.value = false;
    }
}

async function publish() {
    if (!window.confirm('Publish this content to the Pikit app?')) return;
    if (isDirty.value && !(await saveDraft(false))) return;
    saving.value = true;
    error.value = '';
    message.value = '';
    try {
        if (! await props.verifyTotp('app-content:publish')) return;
        const response = await requestJson('/admin/api/app-content/publish', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ version: version.value }),
        });
        content.value = copy(response.data.draft);
        version.value = response.data.draft_version;
        message.value = 'App content published.';
        emit('updated');
    } catch (requestError) {
        error.value = requestError.message || 'Could not publish this content.';
    } finally {
        saving.value = false;
    }
}

async function uploadImage(target, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    uploading.value = target;
    error.value = '';
    message.value = '';
    try {
        const formData = new FormData();
        formData.append('image', file);
        const response = await requestJson('/admin/api/app-content/assets', {
            method: 'POST',
            body: formData,
        });
        const assetId = response.data.asset_id;
        if (target === 'announcement') {
            content.value.home.announcement.image_asset_id = assetId;
            content.value.home.announcement.image_alt ||= 'Home announcement image';
        } else {
            const slide = content.value.onboarding.slides[Number(target)];
            slide.image_asset_id = assetId;
            slide.icon = null;
            slide.image_alt ||= slide.title;
        }
        message.value = 'Image uploaded. Save the draft to keep this change.';
    } catch (requestError) {
        error.value = requestError.message || 'Could not upload this image.';
    } finally {
        uploading.value = '';
        event.target.value = '';
    }
}

function clearSlideImage(slide) {
    slide.image_asset_id = null;
    slide.image_alt = '';
}

function clearAnnouncementImage() {
    content.value.home.announcement.image_asset_id = null;
    content.value.home.announcement.image_alt = '';
}
</script>

<template>
    <section class="page-stack app-content-editor">
        <div class="page-heading-row">
            <div>
                <p class="admin-kicker">Mobile app CMS</p>
                <h1>App content</h1>
                <p class="admin-muted">Edit customer-facing copy and artwork. Drafts stay private until you publish.</p>
            </div>
            <div class="app-content-version">
                <span class="admin-badge" :class="isDirty ? 'admin-badge-warning' : 'admin-badge-success'">
                    {{ isDirty ? 'Unsaved changes' : `Draft v${version}` }}
                </span>
                <small class="admin-muted">Published v{{ data.published_version }}</small>
            </div>
        </div>

        <div v-if="message" class="success-banner" role="status">{{ message }}</div>
        <div v-if="error" class="error-banner" role="alert">{{ error }}</div>

        <nav class="app-content-tabs" aria-label="App content areas">
            <button
                v-for="tab in tabs"
                :key="tab.id"
                type="button"
                class="app-content-tab"
                :class="{ 'app-content-tab-active': activeTab === tab.id }"
                @click="activeTab = tab.id"
            >
                {{ tab.label }}
            </button>
        </nav>

        <div v-if="activeTab === 'onboarding'" class="app-content-stack">
            <article v-for="(slide, index) in content.onboarding.slides" :key="slide.id" class="admin-card app-content-card">
                <header class="app-content-card-heading">
                    <div><p class="admin-kicker">Welcome screen {{ index + 1 }}</p><h2>{{ slide.title || 'Untitled screen' }}</h2></div>
                    <button v-if="content.onboarding.slides.length > 1" type="button" class="admin-button admin-button-danger" @click="content.onboarding.slides.splice(index, 1)">Remove</button>
                </header>
                <div class="app-content-slide-grid">
                    <div class="app-content-preview">
                        <img v-if="slide.image_asset_id" :src="previewUrl(slide.image_asset_id)" :alt="slide.image_alt || ''">
                        <span v-else class="app-content-icon-preview">{{ slide.icon || 'P' }}</span>
                    </div>
                    <div class="app-content-fields">
                        <label class="app-content-field">Title<input v-model="slide.title" class="admin-input" maxlength="100"></label>
                        <label class="app-content-field">Description<textarea v-model="slide.description" class="admin-input" rows="3" maxlength="400"></textarea></label>
                        <label class="app-content-field">Built-in illustration
                            <select v-model="slide.icon" class="admin-input" @change="slide.icon && clearSlideImage(slide)">
                                <option value="depot">Depot</option><option value="price">Pricing</option><option value="proof">Delivery proof</option>
                                <option :value="null">Use uploaded image</option>
                            </select>
                        </label>
                        <label class="admin-button app-content-upload">
                            {{ uploading === String(index) ? 'Uploading…' : 'Upload image' }}
                            <input type="file" accept="image/png,image/jpeg,image/webp" :disabled="Boolean(uploading)" @change="uploadImage(String(index), $event)">
                        </label>
                        <template v-if="slide.image_asset_id">
                            <label class="app-content-field">Image alternative text<input v-model="slide.image_alt" class="admin-input" maxlength="160"></label>
                            <button type="button" class="text-link" @click="clearSlideImage(slide); slide.icon = 'depot'">Remove uploaded image</button>
                        </template>
                    </div>
                </div>
            </article>
            <button v-if="content.onboarding.slides.length < 3" type="button" class="admin-button" @click="addSlide">＋ Add welcome screen</button>
            <p class="admin-muted">Up to three screens. Users who have already completed onboarding will not see it again.</p>
        </div>

        <div v-else-if="activeTab === 'home'" class="admin-card app-content-card app-content-fields">
            <div class="app-content-card-heading"><div><p class="admin-kicker">Home screen</p><h2>Announcement</h2></div><label class="app-content-toggle"><input v-model="content.home.announcement.enabled" type="checkbox"> Enabled</label></div>
            <label class="app-content-field">Feature availability<input v-model="content.feature_flags.home_announcements" type="checkbox"> Allow announcements in the app</label>
            <label class="app-content-field">Title<input v-model="content.home.announcement.title" class="admin-input" maxlength="100"></label>
            <label class="app-content-field">Message<textarea v-model="content.home.announcement.body" class="admin-input" rows="4" maxlength="400"></textarea></label>
            <label class="admin-button app-content-upload">
                {{ uploading === 'announcement' ? 'Uploading…' : 'Upload announcement image' }}
                <input type="file" accept="image/png,image/jpeg,image/webp" :disabled="Boolean(uploading)" @change="uploadImage('announcement', $event)">
            </label>
            <template v-if="content.home.announcement.image_asset_id">
                <img :src="previewUrl(content.home.announcement.image_asset_id)" :alt="content.home.announcement.image_alt" class="app-content-announcement-preview">
                <label class="app-content-field">Image alternative text<input v-model="content.home.announcement.image_alt" class="admin-input" maxlength="160"></label>
                <button type="button" class="text-link" @click="clearAnnouncementImage">Remove image</button>
            </template>
        </div>

        <div v-else-if="activeTab === 'help'" class="app-content-stack">
            <article class="admin-card app-content-card app-content-fields">
                <div class="app-content-card-heading"><div><p class="admin-kicker">Support</p><h2>Help center</h2></div><label class="app-content-toggle"><input v-model="content.feature_flags.help_center" type="checkbox"> Enabled</label></div>
                <label class="app-content-field">Phone<input v-model="content.help.contact.phone" class="admin-input" maxlength="32" placeholder="+234…"></label>
                <label class="app-content-field">Email<input v-model="content.help.contact.email" class="admin-input" type="email" maxlength="255"></label>
                <label class="app-content-field">WhatsApp link<input v-model="content.help.contact.whatsapp_url" class="admin-input" type="url" placeholder="https://wa.me/…"></label>
            </article>
            <article v-for="(faq, index) in content.help.faqs" :key="index" class="admin-card app-content-card app-content-fields">
                <div class="app-content-card-heading"><h2>Question {{ index + 1 }}</h2><button type="button" class="admin-button admin-button-danger" @click="content.help.faqs.splice(index, 1)">Remove</button></div>
                <label class="app-content-field">Question<input v-model="faq.question" class="admin-input" maxlength="160"></label>
                <label class="app-content-field">Answer<textarea v-model="faq.answer" class="admin-input" rows="4" maxlength="1200"></textarea></label>
            </article>
            <button type="button" class="admin-button" :disabled="content.help.faqs.length >= 20" @click="addFaq">＋ Add FAQ</button>
        </div>

        <div v-else-if="activeTab === 'legal'" class="app-content-stack">
            <article v-for="(document, key) in content.legal" :key="key" class="admin-card app-content-card app-content-fields">
                <p class="admin-kicker">Customer legal copy</p>
                <h2>{{ key === 'terms' ? 'Terms of service' : 'Privacy policy' }}</h2>
                <label class="app-content-field">Page title<input v-model="document.title" class="admin-input" maxlength="100"></label>
                <label class="app-content-field">Content<textarea v-model="document.body" class="admin-input app-content-legal" rows="12" maxlength="20000"></textarea></label>
            </article>
            <label class="app-content-toggle"><input v-model="content.feature_flags.legal_pages" type="checkbox"> Show legal pages in the app</label>
        </div>

        <div v-else-if="activeTab === 'notifications'" class="app-content-stack">
            <article v-for="(template, event) in content.notifications" :key="event" class="admin-card app-content-card app-content-fields">
                <div class="app-content-card-heading"><div><p class="admin-kicker">{{ event.replaceAll('_', ' ') }}</p><h2>{{ notificationNames[event] || event }}</h2></div><span class="admin-badge">Allowed: {{ notificationTokens[event] }}</span></div>
                <label class="app-content-field">Title<input v-model="template.title" class="admin-input" maxlength="100"></label>
                <label class="app-content-field">Message<textarea v-model="template.body" class="admin-input" rows="3" maxlength="500"></textarea></label>
            </article>
            <p class="admin-muted">Only the listed placeholders are accepted. The delivery PIN placeholder is permitted only for the arrival notification.</p>
        </div>

        <div v-else class="admin-card app-content-card app-content-fields">
            <p class="admin-kicker">Controlled rollout</p><h2>Feature flags</h2>
            <label class="app-content-toggle"><input v-model="content.feature_flags.home_announcements" type="checkbox"> Home announcements</label>
            <label class="app-content-toggle"><input v-model="content.feature_flags.help_center" type="checkbox"> Help center</label>
            <label class="app-content-toggle"><input v-model="content.feature_flags.legal_pages" type="checkbox"> Legal pages</label>
            <p class="admin-muted">These flags only enable the built-in content surfaces. They cannot change pricing, payment, or delivery workflows.</p>
        </div>

        <footer class="app-content-actions">
            <button type="button" class="admin-button" :disabled="saving || !isDirty" @click="saveDraft()">{{ saving ? 'Saving…' : 'Save draft' }}</button>
            <button type="button" class="admin-button admin-button-primary" :disabled="saving || (!isDirty && publishLabel === 'Published')" @click="publish">{{ saving ? 'Working…' : publishLabel }}</button>
        </footer>
    </section>
</template>
