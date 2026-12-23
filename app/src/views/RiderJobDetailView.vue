<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useRiderStore } from '../stores/rider';
import { useActionNoticesStore } from '../stores/actionNotices';
import { jobsService } from '../services/jobs';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const route = useRoute();
const router = useRouter();
const riderStore = useRiderStore();
const actionNotices = useActionNoticesStore();

const jobId = Number(route.params.id);
const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const errorMessage = ref('');
const isUpdating = ref(false);
const isUploading = ref(false);
const isVerifyingLoad = ref(false);
const sizeTiers = ref([]);
const verifiedSizeTierId = ref('');
const verifiedWeightKg = ref('');
const loadNote = ref('');
const photoType = ref('goods_pickup');
const pinInput = ref('');
const showFailModal = ref(false);
const failStatus = ref('failed_pickup');
const failReason = ref('');

const job = computed(() => riderStore.currentJob);
const hasPickupPhoto = computed(() => {
  const photos = job.value?.photos || [];
  return photos.some(photo => ['waybill', 'goods_pickup'].includes(photo.type));
});
const loadApprovalStatus = computed(() => job.value?.load_verification?.approval_status || null);
const isPickupBlockedByLoad = computed(() => ['pending', 'rejected'].includes(loadApprovalStatus.value));
const remainingPinAttempts = computed(() => Math.max(0, 3 - (job.value?.pin_attempts ?? 0)));
const isPinLocked = computed(() => (job.value?.pin_attempts ?? 0) >= 3);
const depotDirectionsUrl = computed(() => {
  const lat = job.value?.depot?.lat;
  const lng = job.value?.depot?.lng;
  if (lat != null && lng != null) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${lat},${lng}`)}`;
  }
  return null;
});
const dropoffDirectionsUrl = computed(() => {
  const lat = job.value?.dropoff_lat;
  const lng = job.value?.dropoff_lng;
  if (lat != null && lng != null) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${lat},${lng}`)}`;
  }
  if (job.value?.dropoff_address) {
    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(job.value.dropoff_address)}`;
  }
  return null;
});
let pollingInterval = null;

function normalizeWhatsApp(phone) {
  const clean = String(phone || '').replace(/[^0-9]/g, '');
  if (clean.startsWith('0') && clean.length === 11) {
    return `https://wa.me/234${clean.slice(1)}`;
  }
  return `https://wa.me/${clean}`;
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

async function loadJob() {
  isLoading.value = true;
  errorMessage.value = '';
  try {
    await riderStore.fetchJob(jobId);
    if (job.value?.status === 'at_depot') {
      await loadSizeTiers();
      if (!verifiedSizeTierId.value) {
        verifiedSizeTierId.value = String(job.value.load_verification?.verified_size_tier_id || job.value.size_tier?.id || '');
      }
      if (!verifiedWeightKg.value && job.value.load_verification?.verified_weight_kg != null) {
        verifiedWeightKg.value = String(job.value.load_verification.verified_weight_kg);
      }
    }
    if (job.value?.status === 'arrived') {
      photoType.value = 'delivery_proof';
    }
  } catch (err) {
    errorMessage.value = err.message || 'Could not load job details.';
  } finally {
    isLoading.value = false;
  }
}

async function loadSizeTiers() {
  if (sizeTiers.value.length) return;
  try {
    const options = await jobsService.getOptions();
    sizeTiers.value = Array.isArray(options?.size_tiers) ? options.size_tiers : [];
  } catch {
    // Non-fatal; retry next time the screen refreshes.
  }
}

async function submitLoadVerification() {
  if (isVerifyingLoad.value || !verifiedSizeTierId.value) return;
  isVerifyingLoad.value = true;
  try {
    const payload = {
      verified_size_tier_id: Number(verifiedSizeTierId.value),
    };
    if (String(verifiedWeightKg.value).trim() !== '') {
      payload.verified_weight_kg = Number(verifiedWeightKg.value);
    }
    if (loadNote.value.trim()) {
      payload.note = loadNote.value.trim();
    }
    const res = await riderStore.verifyJobLoad(jobId, payload);
    actionNotices.show({
      status: 'success',
      title: res.job?.load_verification?.approval_status === 'pending' ? 'Approval requested' : 'Load verified',
      message: res.message || 'Physical load recorded.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not verify load',
      message: err.serverMessage || err.message || 'Please check your input and try again.',
    });
  } finally {
    isVerifyingLoad.value = false;
  }
}

async function advanceStatus(targetStatus, note = null) {
  if (isUpdating.value) return;
  isUpdating.value = true;
  try {
    await riderStore.updateJobStatus(jobId, targetStatus, note);
    actionNotices.show({
      status: 'success',
      title: 'Status updated',
      message: `Job moved to ${targetStatus.replaceAll('_', ' ')}.`,
    });
    if (targetStatus === 'arrived') {
      photoType.value = 'delivery_proof';
    }
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not update status',
      message: err.serverMessage || err.message || 'Please try again.',
    });
  } finally {
    isUpdating.value = false;
  }
}

async function onPhotoSelected(event) {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file || isUploading.value) return;

  isUploading.value = true;
  try {
    await riderStore.uploadJobPhoto(jobId, photoType.value, file);
    actionNotices.show({
      status: 'success',
      title: 'Photo uploaded',
      message: 'Proof photo saved securely.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Upload failed',
      message: err.serverMessage || err.message || 'Could not upload photo.',
    });
  } finally {
    isUploading.value = false;
  }
}

async function submitPin() {
  if (isUpdating.value || isPinLocked.value) return;
  const pin = pinInput.value.trim();
  if (!/^\d{4}$/.test(pin)) {
    actionNotices.show({
      status: 'failure',
      title: 'Enter 4-digit PIN',
      message: 'Ask the receiver for the 4-digit delivery PIN.',
    });
    return;
  }

  isUpdating.value = true;
  try {
    await riderStore.verifyJobPin(jobId, pin);
    pinInput.value = '';
    actionNotices.show({
      status: 'success',
      title: 'Delivery confirmed',
      message: 'PIN verified and delivery completed.',
    });
  } catch (err) {
    await riderStore.fetchJob(jobId).catch(() => {});
    actionNotices.show({
      status: 'failure',
      title: 'PIN verification failed',
      message: err.serverMessage || err.message || 'Please check the PIN and try again.',
    });
  } finally {
    isUpdating.value = false;
  }
}

function openFailModal(status) {
  failStatus.value = status;
  failReason.value = '';
  showFailModal.value = true;
}

async function confirmFailure() {
  if (!failReason.value.trim()) return;
  await advanceStatus(failStatus.value, failReason.value.trim());
  showFailModal.value = false;
}

function handleVisibilityChange() {
  if (!document.hidden && !isOffline.value && job.value && !['completed', 'cancelled', 'refunded'].includes(job.value.status)) {
    riderStore.fetchJob(jobId).catch(() => {});
  }
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  document.addEventListener('visibilitychange', handleVisibilityChange);
  loadJob();
  pollingInterval = window.setInterval(() => {
    if (!document.hidden && !isOffline.value && job.value && !['delivered', 'completed', 'cancelled', 'refunded'].includes(job.value.status)) {
      riderStore.fetchJob(jobId).catch(() => {});
    }
  }, 15000);
});

onUnmounted(() => {
  if (pollingInterval) window.clearInterval(pollingInterval);
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
  document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
  <div class="screen-safe mx-auto max-w-lg bg-slate-50 px-4 pb-10 dark:bg-slate-950">
    <div class="flex items-center gap-3 py-4">
      <button
        type="button"
        class="flex h-10 w-10 items-center justify-center rounded-xl bg-white border border-slate-200 text-slate-700 dark:bg-slate-900 dark:border-slate-800 dark:text-slate-200"
        aria-label="Back to rider jobs"
        @click="router.push({ name: 'rider-home' })"
      >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </button>
      <div class="min-w-0">
        <h1 class="truncate text-lg font-bold text-slate-900 dark:text-slate-100">{{ job?.reference || 'Job Details' }}</h1>
        <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ job?.status?.replaceAll('_', ' ') }}</p>
      </div>
    </div>

    <OfflineState v-if="isOffline" class="mt-4" @retry="loadJob" />
    <LoadingState v-else-if="isLoading" class="mt-4" />
    <ErrorState v-else-if="errorMessage || !job" class="mt-4" :message="errorMessage || 'Job not found.'" @retry="loadJob" />

    <div v-else class="space-y-4">
      <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/60">
        <div class="flex items-center justify-between text-xs font-semibold text-emerald-800 dark:text-emerald-200">
          <span>Your earning</span>
          <span class="text-base font-extrabold">{{ riderStore.formatKoboToNaira(job.rider_earning_kobo ?? 0) }}</span>
        </div>
      </div>

      <!-- Pickup Details -->
      <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pickup Depot</h2>
        <div class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.depot?.name }}</div>
        <p class="text-xs text-slate-600 dark:text-slate-300">{{ job.depot?.address_text }}</p>
        <div class="pt-1 text-xs text-slate-600 dark:text-slate-300 space-y-1">
          <div><span class="font-semibold">Waybill:</span> {{ job.waybill_number }}</div>
          <div><span class="font-semibold">Goods:</span> {{ job.goods_description }}</div>
          <div><span class="font-semibold">Collector:</span> {{ job.collector_name }} ({{ job.collector_phone }})</div>
          <div v-if="job.collector_note"><span class="font-semibold">Note:</span> {{ job.collector_note }}</div>
        </div>
        <div v-if="job.collector_phone" class="flex gap-2 pt-2">
          <a :href="`tel:${job.collector_phone}`" class="flex-1 min-h-10 rounded-xl bg-slate-100 text-slate-800 text-xs font-bold flex items-center justify-center dark:bg-slate-800 dark:text-slate-100">Call Collector</a>
          <a :href="normalizeWhatsApp(job.collector_phone)" target="_blank" rel="noopener" class="flex-1 min-h-10 rounded-xl bg-emerald-50 text-emerald-800 text-xs font-bold flex items-center justify-center dark:bg-emerald-950 dark:text-emerald-200">WhatsApp</a>
        </div>
        <a
          v-if="depotDirectionsUrl"
          :href="depotDirectionsUrl"
          target="_blank"
          rel="noopener"
          class="mt-1 min-h-10 w-full rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 flex items-center justify-center gap-1.5 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        >
          Open in Google Maps
        </a>
      </section>

      <!-- Drop-off Details -->
      <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Drop-off</h2>
        <div class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.dropoff_landmark }}</div>
        <p class="text-xs text-slate-600 dark:text-slate-300">{{ job.dropoff_address }}</p>
        <div class="text-xs text-slate-600 dark:text-slate-300">
          <span class="font-semibold">Receiver:</span> {{ job.receiver_name }} ({{ job.receiver_phone }})
        </div>
        <div v-if="job.receiver_phone" class="flex gap-2 pt-2">
          <a :href="`tel:${job.receiver_phone}`" class="flex-1 min-h-10 rounded-xl bg-slate-100 text-slate-800 text-xs font-bold flex items-center justify-center dark:bg-slate-800 dark:text-slate-100">Call Receiver</a>
          <a :href="normalizeWhatsApp(job.receiver_phone)" target="_blank" rel="noopener" class="flex-1 min-h-10 rounded-xl bg-emerald-50 text-emerald-800 text-xs font-bold flex items-center justify-center dark:bg-emerald-950 dark:text-emerald-200">WhatsApp</a>
        </div>
        <a
          v-if="dropoffDirectionsUrl"
          :href="dropoffDirectionsUrl"
          target="_blank"
          rel="noopener"
          class="mt-1 min-h-10 w-full rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-800 flex items-center justify-center gap-1.5 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        >
          Open in Google Maps
        </a>
      </section>

      <!-- Customer Contact -->
      <section v-if="job.customer" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-2 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Customer</h2>
        <div class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.customer.name }}</div>
        <p v-if="job.customer.phone" class="text-xs text-slate-600 dark:text-slate-300">{{ job.customer.phone }}</p>
        <div v-if="job.customer.phone" class="flex gap-2 pt-1">
          <a :href="`tel:${job.customer.phone}`" class="flex-1 min-h-10 rounded-xl bg-slate-100 text-slate-800 text-xs font-bold flex items-center justify-center dark:bg-slate-800 dark:text-slate-100">Call Customer</a>
          <a :href="normalizeWhatsApp(job.customer.phone)" target="_blank" rel="noopener" class="flex-1 min-h-10 rounded-xl bg-emerald-50 text-emerald-800 text-xs font-bold flex items-center justify-center dark:bg-emerald-950 dark:text-emerald-200">WhatsApp</a>
        </div>
      </section>

      <!-- Proof Photos -->
      <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Proof Photos ({{ job.photos?.length || 0 }})</h2>
        <div v-if="job.photos?.length" class="grid grid-cols-3 gap-2">
          <a v-for="photo in job.photos" :key="photo.id" :href="photo.url" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
            <img :src="photo.url" :alt="photo.type" class="h-20 w-full object-cover">
            <span class="block truncate px-1 py-0.5 text-[10px] font-semibold text-slate-600 dark:text-slate-300">{{ photo.type.replaceAll('_', ' ') }}</span>
          </a>
        </div>
        <div class="flex items-center gap-2">
          <select
            v-model="photoType"
            class="min-h-11 flex-1 rounded-xl border border-slate-300 bg-white px-2.5 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
          >
            <option value="waybill">Waybill</option>
            <option value="goods_pickup">Goods pickup</option>
            <option value="delivery_proof">Delivery proof</option>
            <option value="issue">Issue report</option>
          </select>
          <label class="min-h-11 shrink-0 cursor-pointer rounded-xl bg-slate-900 px-4 text-xs font-bold text-white flex items-center justify-center dark:bg-slate-100 dark:text-slate-900">
            <span>{{ isUploading ? 'Uploading...' : 'Add Photo' }}</span>
            <input type="file" accept="image/*" capture="environment" class="hidden" :disabled="isUploading" @change="onPhotoSelected">
          </label>
        </div>
      </section>

      <!-- Step Actions -->
      <section class="space-y-3 pt-1">
        <button
          v-if="job.status === 'rider_assigned'"
          type="button"
          :disabled="isUpdating"
          class="min-h-12 w-full rounded-xl bg-emerald-700 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
          @click="advanceStatus('at_depot')"
        >
          Arrived at Depot
        </button>

        <template v-else-if="job.status === 'at_depot'">
          <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Verify Physical Load</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">
              Quoted size: <strong class="text-slate-800 dark:text-slate-100">{{ job.size_tier?.name || 'Standard' }}</strong>.
              If the actual load is a different tier, the customer must approve the updated fee before pickup.
            </p>

            <div
              v-if="loadApprovalStatus === 'pending'"
              role="status"
              class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-200"
            >
              Waiting for customer approval of revised total
              <strong>{{ riderStore.formatKoboToNaira(job.load_verification?.proposed_total_kobo ?? job.total_kobo) }}</strong>
              before pickup.
            </div>
            <div
              v-else-if="loadApprovalStatus === 'approved'"
              class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200"
            >
              Customer approved the updated size fee. You can proceed with pickup.
            </div>
            <div
              v-else-if="loadApprovalStatus === 'not_required'"
              class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200"
            >
              Load verified and matches the quoted fee.
            </div>
            <div
              v-else-if="loadApprovalStatus === 'rejected'"
              class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-200"
            >
              Customer declined the revised fee. Do not pick up this parcel.
            </div>

            <div v-if="sizeTiers.length" class="space-y-2.5">
              <div>
                <label for="rider-verified-size" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Verified size tier</label>
                <select
                  id="rider-verified-size"
                  v-model="verifiedSizeTierId"
                  class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
                  <option v-for="tier in sizeTiers" :key="tier.id" :value="String(tier.id)">
                    {{ tier.name }} · {{ riderStore.formatKoboToNaira(tier.fee_kobo) }}{{ tier.max_weight_kg ? ` (up to ${tier.max_weight_kg} kg)` : '' }}
                  </option>
                </select>
              </div>
              <div>
                <label for="rider-verified-weight" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Measured weight (kg, optional)</label>
                <input
                  id="rider-verified-weight"
                  v-model="verifiedWeightKg"
                  type="number"
                  step="0.1"
                  min="0.1"
                  placeholder="e.g. 12.5"
                  class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
              </div>
              <div>
                <label for="rider-load-note" class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Verification note (optional)</label>
                <input
                  id="rider-load-note"
                  v-model="loadNote"
                  type="text"
                  maxlength="500"
                  placeholder="Describe actual parcel size or condition"
                  class="mt-1 min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-xs text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
                >
              </div>
              <button
                type="button"
                :disabled="isVerifyingLoad || !verifiedSizeTierId"
                class="min-h-11 w-full rounded-xl bg-slate-900 text-xs font-bold text-white hover:bg-slate-800 disabled:opacity-50 dark:bg-slate-100 dark:text-slate-900"
                @click="submitLoadVerification"
              >
                {{ isVerifyingLoad ? 'Saving verification...' : 'Save Load Verification' }}
              </button>
            </div>
          </section>

          <p v-if="!hasPickupPhoto" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950/60 dark:text-amber-200">
            Upload a waybill or goods pickup photo above before marking as picked up.
          </p>
          <button
            type="button"
            :disabled="isUpdating || !hasPickupPhoto || isPickupBlockedByLoad"
            class="min-h-12 w-full rounded-xl bg-emerald-700 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-50"
            @click="advanceStatus('picked_up')"
          >
            Mark Picked Up
          </button>
          <button
            type="button"
            :disabled="isUpdating"
            class="min-h-12 w-full rounded-xl bg-rose-50 text-sm font-bold text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900"
            @click="openFailModal('failed_pickup')"
          >
            Report Failed Pickup
          </button>
        </template>

        <button
          v-else-if="job.status === 'picked_up'"
          type="button"
          :disabled="isUpdating"
          class="min-h-12 w-full rounded-xl bg-emerald-700 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
          @click="advanceStatus('in_transit')"
        >
          Start Transit
        </button>

        <button
          v-else-if="job.status === 'in_transit'"
          type="button"
          :disabled="isUpdating"
          class="min-h-12 w-full rounded-xl bg-emerald-700 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
          @click="advanceStatus('arrived')"
        >
          Arrived at Drop-off
        </button>

        <div v-else-if="job.status === 'arrived'" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Confirm Delivery with PIN</h2>
          <p v-if="isPinLocked" class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700 dark:bg-rose-950/60 dark:text-rose-200">
            PIN verification is locked after 3 failed attempts. Please contact operations support.
          </p>
          <template v-else>
            <p class="text-xs text-slate-500 dark:text-slate-400">
              Ask the receiver for their 4-digit PIN ({{ remainingPinAttempts }} attempt(s) remaining).
            </p>
            <input
              v-model="pinInput"
              type="text"
              inputmode="numeric"
              maxlength="4"
              placeholder="Enter 4-digit PIN"
              class="min-h-12 w-full rounded-xl border border-slate-300 bg-white px-4 text-center text-lg font-bold tracking-[0.4em] text-slate-900 focus:border-emerald-600 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
            >
            <button
              type="button"
              :disabled="isUpdating"
              class="min-h-12 w-full rounded-xl bg-emerald-700 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
              @click="submitPin"
            >
              Verify PIN &amp; Deliver
            </button>
          </template>
          <button
            type="button"
            :disabled="isUpdating"
            class="min-h-12 w-full rounded-xl bg-rose-50 text-sm font-bold text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-900"
            @click="openFailModal('failed_delivery')"
          >
            Report Failed Delivery
          </button>
        </div>
      </section>

      <!-- Status Timeline -->
      <section v-if="job.status_history?.length" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm space-y-3 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status Timeline</h2>
        <ol class="space-y-2.5">
          <li v-for="(entry, index) in job.status_history" :key="entry.id || index" class="flex items-start gap-2.5 text-xs">
            <span class="mt-1 h-2 w-2 shrink-0 rounded-full bg-emerald-600" aria-hidden="true" />
            <div class="min-w-0 flex-1">
              <div class="font-bold text-slate-900 dark:text-slate-100">{{ String(entry.to_status || '').replaceAll('_', ' ') }}</div>
              <p v-if="entry.note" class="text-slate-600 dark:text-slate-300">{{ entry.note }}</p>
              <p v-if="entry.created_at" class="text-[11px] text-slate-400">{{ new Date(entry.created_at).toLocaleString() }}</p>
            </div>
          </li>
        </ol>
      </section>
    </div>

    <!-- Failure Reason Modal -->
    <div v-if="showFailModal" class="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 p-4 sm:items-center">
      <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-xl space-y-3 dark:bg-slate-900">
        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">
          {{ failStatus === 'failed_pickup' ? 'Report Failed Pickup' : 'Report Failed Delivery' }}
        </h3>
        <textarea
          v-model="failReason"
          rows="3"
          placeholder="Explain clearly what happened..."
          class="w-full rounded-xl border border-slate-300 bg-white p-3 text-sm text-slate-900 focus:border-emerald-600 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        />
        <div class="flex gap-2">
          <button
            type="button"
            class="min-h-11 flex-1 rounded-xl border border-slate-200 text-xs font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200"
            @click="showFailModal = false"
          >
            Cancel
          </button>
          <button
            type="button"
            :disabled="!failReason.trim() || isUpdating"
            class="min-h-11 flex-1 rounded-xl bg-rose-700 text-xs font-bold text-white disabled:opacity-50"
            @click="confirmFailure"
          >
            Submit Report
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
