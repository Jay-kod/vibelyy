<script setup>
import { onMounted, onUnmounted, ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { useRiderStore } from '../stores/rider';
import { useAuthStore } from '../stores/auth';
import { useActionNoticesStore } from '../stores/actionNotices';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const riderStore = useRiderStore();
const authStore = useAuthStore();
const actionNotices = useActionNoticesStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const loadError = ref('');
const isSubmitting = ref(false);
const formError = ref('');

const vehicleType = ref('bike');
const guarantorName = ref('');
const guarantorPhone = ref('');
const idDocument = ref(null);
const idFileName = ref('');

const statusMeta = computed(() => {
  const status = riderStore.profile?.status;
  return ({
    pending: {
      title: 'Application under review',
      body: 'Operations is reviewing your rider application and guarantor details. You will be notified once approved.',
      classes: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
      label: 'Pending approval',
    },
    approved: {
      title: 'You are an approved Pikit rider',
      body: 'Go online in your Rider Portal to receive assigned depot pickups.',
      classes: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
      label: 'Approved',
    },
    suspended: {
      title: 'Rider account suspended',
      body: 'Your rider access is currently suspended. Contact Pikit support for details.',
      classes: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
      label: 'Suspended',
    },
  }[status] || null);
});

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

async function loadProfile() {
  isLoading.value = true;
  loadError.value = '';
  try {
    await riderStore.fetchProfile();
  } catch (err) {
    loadError.value = err.message || 'Could not load your rider status.';
  } finally {
    isLoading.value = false;
  }
}

function onFileChange(event) {
  const file = event.target.files?.[0] || null;
  formError.value = '';
  if (!file) {
    idDocument.value = null;
    idFileName.value = '';
    return;
  }
  if (file.size > 5 * 1024 * 1024) {
    formError.value = 'ID document must be 5 MB or smaller.';
    event.target.value = '';
    return;
  }
  idDocument.value = file;
  idFileName.value = file.name;
}

async function submitApplication() {
  formError.value = '';
  if (!guarantorName.value.trim() || !guarantorPhone.value.trim()) {
    formError.value = 'Please enter your guarantor’s name and phone number.';
    return;
  }

  isSubmitting.value = true;
  try {
    const formData = new FormData();
    formData.append('vehicle_type', vehicleType.value);
    formData.append('guarantor_name', guarantorName.value.trim());
    formData.append('guarantor_phone', guarantorPhone.value.trim());
    if (idDocument.value) {
      formData.append('id_document', idDocument.value);
    }

    await riderStore.apply(formData);
    actionNotices.show({
      status: 'success',
      title: 'Application submitted',
      message: 'We will review your details and get back to you.',
    });
  } catch (err) {
    formError.value = err.serverMessage || err.message || 'Could not submit application.';
  } finally {
    isSubmitting.value = false;
  }
}

function openRiderPortal() {
  authStore.fetchUser().catch(() => {});
  router.push({ name: 'rider-home' });
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadProfile();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 px-4 py-5 dark:bg-slate-950">
    <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Become a Pikit Rider</h1>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Collect goods from Keffi depots and earn per completed delivery.</p>

    <OfflineState v-if="isOffline" class="mt-6" @retry="loadProfile" />
    <LoadingState v-else-if="isLoading" class="mt-6" />
    <ErrorState v-else-if="loadError" class="mt-6" :message="loadError" @retry="loadProfile" />

    <section
      v-else-if="riderStore.applied && statusMeta"
      class="mt-5 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
    >
      <div class="flex items-center justify-between gap-3">
        <h2 class="text-base font-bold text-slate-900 dark:text-slate-100">{{ statusMeta.title }}</h2>
        <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold" :class="statusMeta.classes">
          {{ statusMeta.label }}
        </span>
      </div>
      <p class="text-sm text-slate-600 dark:text-slate-400">{{ statusMeta.body }}</p>

      <div class="rounded-xl bg-slate-50 p-4 text-xs text-slate-600 space-y-1 dark:bg-slate-800 dark:text-slate-300">
        <div><span class="font-semibold">Vehicle:</span> {{ riderStore.profile?.vehicle_type }}</div>
        <div><span class="font-semibold">Guarantor:</span> {{ riderStore.profile?.guarantor_name }}</div>
        <div><span class="font-semibold">Guarantor phone:</span> {{ riderStore.profile?.guarantor_phone }}</div>
      </div>

      <button
        v-if="riderStore.profile?.status === 'approved'"
        type="button"
        class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-800"
        @click="openRiderPortal"
      >
        Open Rider Jobs
      </button>
    </section>

    <form
      v-else
      class="mt-5 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900"
      @submit.prevent="submitApplication"
    >
      <div>
        <label for="rider-vehicle-type" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Vehicle type</label>
        <select
          id="rider-vehicle-type"
          v-model="vehicleType"
          class="mt-1 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        >
          <option value="bike">Motorcycle (Bike)</option>
          <option value="tricycle">Tricycle (Keke)</option>
          <option value="car">Car / Van</option>
        </select>
      </div>

      <div>
        <label for="rider-guarantor-name" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Guarantor full name</label>
        <input
          id="rider-guarantor-name"
          v-model="guarantorName"
          type="text"
          required
          maxlength="255"
          placeholder="Full name of your guarantor"
          class="mt-1 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        >
      </div>

      <div>
        <label for="rider-guarantor-phone" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Guarantor phone number</label>
        <input
          id="rider-guarantor-phone"
          v-model="guarantorPhone"
          type="tel"
          required
          maxlength="20"
          placeholder="08012345678"
          class="mt-1 min-h-12 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        >
      </div>

      <div>
        <label for="rider-id-document" class="block text-sm font-medium text-slate-700 dark:text-slate-200">Government ID document (optional)</label>
        <input
          id="rider-id-document"
          type="file"
          accept=".jpg,.jpeg,.png,.pdf"
          class="mt-1 block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-emerald-800 hover:file:bg-emerald-100 dark:text-slate-300 dark:file:bg-emerald-950 dark:file:text-emerald-200"
          @change="onFileChange"
        >
        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">
          {{ idFileName || 'JPG, PNG, or PDF up to 5 MB. Stored privately for admin review.' }}
        </p>
      </div>

      <p v-if="formError" class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:bg-rose-950/60 dark:text-rose-200" role="alert">
        {{ formError }}
      </p>

      <button
        type="submit"
        :disabled="isSubmitting"
        class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white shadow-sm hover:bg-emerald-800 disabled:opacity-60"
      >
        {{ isSubmitting ? 'Submitting application...' : 'Submit Rider Application' }}
      </button>
    </form>
  </div>
</template>
