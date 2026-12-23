<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Capacitor } from '@capacitor/core';
import { useJobsStore } from '../stores/jobs';
import { useActionNoticesStore } from '../stores/actionNotices';
import LoadingState from '../components/common/LoadingState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const route = useRoute();
const router = useRouter();
const jobsStore = useJobsStore();
const actionNotices = useActionNoticesStore();

const jobId = Number(route.params.id);
const isLoading = ref(true);
const errorMessage = ref(null);
const isCancelling = ref(false);
const showCancelModal = ref(false);
const selectedCancelReason = ref('');
const customCancelReason = ref('');
const isPaying = ref(false);
const isCheckingPayment = ref(false);
const awaitingCheckoutReturn = ref(false);
const isDecidingLoad = ref(false);

const cancellationReasons = [
  'Changed my mind',
  'Sender rescheduled',
  'Incorrect address/details',
  'Recipient unavailable',
  'Other',
];

let pollingInterval = null;

async function loadJobData() {
  try {
    await jobsStore.fetchJob(jobId);
    errorMessage.value = null;
  } catch (err) {
    errorMessage.value = err.message || 'Could not load delivery details.';
  } finally {
    isLoading.value = false;
  }
}

function handleCheckoutReturn() {
  if (document.hidden) return;
  if (awaitingCheckoutReturn.value || job.value?.status === 'awaiting_payment') {
    refreshPaymentStatus(true);
  }
}

async function refreshPaymentStatus(silent = false) {
  if (isCheckingPayment.value) return;
  isCheckingPayment.value = true;
  try {
    const updated = await jobsStore.fetchJob(jobId);
    if (updated?.status && updated.status !== 'awaiting_payment') {
      awaitingCheckoutReturn.value = false;
      actionNotices.show({
        status: 'success',
        title: 'Payment confirmed',
        message: 'Your delivery request is now paid.',
      });
    } else if (!silent) {
      actionNotices.show({
        status: 'info',
        title: 'Still awaiting payment',
        message: 'No confirmed payment yet. If you just paid, give it a moment and check again.',
      });
    }
  } catch (err) {
    if (!silent) {
      actionNotices.show({
        status: 'failure',
        title: 'Could not check status',
        message: err.message || 'Please try again.',
      });
    }
  } finally {
    isCheckingPayment.value = false;
  }
}

onMounted(() => {
  loadJobData();
  window.addEventListener('focus', handleCheckoutReturn);
  document.addEventListener('visibilitychange', handleCheckoutReturn);
  // Poll every 12 seconds while viewing active delivery
  pollingInterval = setInterval(() => {
    if (job.value && !['delivered', 'completed', 'cancelled', 'refunded'].includes(job.value.status)) {
      jobsStore.fetchJob(jobId).catch(() => {});
    }
  }, 12000);
});

onUnmounted(() => {
  if (pollingInterval) clearInterval(pollingInterval);
  window.removeEventListener('focus', handleCheckoutReturn);
  document.removeEventListener('visibilitychange', handleCheckoutReturn);
});

const job = computed(() => jobsStore.currentJob);

const formattedTotal = computed(() => {
  if (!job.value) return '₦0.00';
  return jobsStore.formatKoboToNaira(job.value.total_kobo);
});

// Status badge styling per UI_GUIDELINES.md
const statusBadgeConfig = computed(() => {
  const status = job.value?.status;
  const config = {
    awaiting_payment: { bg: 'bg-amber-100', text: 'text-amber-800', label: 'Awaiting Payment' },
    paid: { bg: 'bg-blue-100', text: 'text-blue-800', label: 'Paid • Assigning Rider' },
    rider_assigned: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider Dispatched' },
    at_depot: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider at Depot' },
    picked_up: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'Waybill Picked Up' },
    in_transit: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'In Transit' },
    arrived: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Rider Arrived' },
    delivered: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Delivered' },
    completed: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Completed' },
    failed_pickup: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Pickup Issue' },
    failed_delivery: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Delivery Failed' },
    disputed: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Disputed' },
    cancelled: { bg: 'bg-slate-100', text: 'text-slate-700', label: 'Cancelled' },
    refunded: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Refunded' },
  };

  return config[status] || { bg: 'bg-slate-100', text: 'text-slate-800', label: status };
});

const canCancel = computed(() => {
  if (!job.value) return false;
  return ['awaiting_payment', 'paid', 'rider_assigned', 'at_depot'].includes(job.value.status);
});

const pendingLoadApproval = computed(() => (
  job.value?.status === 'at_depot'
  && job.value?.load_verification?.approval_status === 'pending'
));

const formattedLoadDelta = computed(() => {
  const delta = Number(job.value?.load_verification?.adjustment_kobo || 0);
  const sign = delta > 0 ? '+' : (delta < 0 ? '-' : '');
  return `${sign}${jobsStore.formatKoboToNaira(Math.abs(delta))}`;
});

const formattedProposedTotal = computed(() => (
  jobsStore.formatKoboToNaira(job.value?.load_verification?.proposed_total_kobo ?? job.value?.total_kobo ?? 0)
));

async function handleLoadApproval(decision) {
  if (!job.value || isDecidingLoad.value) return;

  if (decision === 'reject') {
    const confirmed = await actionNotices.confirm({
      title: 'Decline & cancel delivery?',
      message: 'Declining the updated load fee will cancel this delivery request.',
      primaryLabel: 'Decline & Cancel',
      secondaryLabel: 'Keep reviewing',
    });
    if (!confirmed) return;
  }

  isDecidingLoad.value = true;
  try {
    const res = await jobsStore.decideLoadApproval(jobId, decision);
    actionNotices.show({
      status: 'success',
      title: decision === 'approve' ? 'Updated fee approved' : 'Delivery cancelled',
      message: res.message || 'Your decision has been saved.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not save decision',
      message: err.serverMessage || err.message || 'Please try again.',
    });
  } finally {
    isDecidingLoad.value = false;
  }
}

function openCancelModal() {
  selectedCancelReason.value = '';
  customCancelReason.value = '';
  showCancelModal.value = true;
}

function closeCancelModal() {
  showCancelModal.value = false;
  selectedCancelReason.value = '';
  customCancelReason.value = '';
}

function selectCancelReason(reason) {
  selectedCancelReason.value = reason;
  if (reason !== 'Other') customCancelReason.value = '';
}

async function handlePayNow() {
  if (!job.value || isPaying.value) return;
  isPaying.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Preparing payment',
    message: 'Connecting to checkout.',
    dismissible: false,
  });

  try {
    const res = await jobsStore.initializePayment(job.value.id);
    if (!res.authorization_url) {
      throw new Error('Checkout is not available right now. Please try again.');
    }
    if (Capacitor.isNativePlatform()) {
      awaitingCheckoutReturn.value = true;
      const opened = window.open(res.authorization_url, '_blank', 'noopener');
      if (!opened) {
        window.location.href = res.authorization_url;
      } else {
        actionNotices.update(noticeId, {
          status: 'success',
          title: 'Checkout opened',
          message: 'Complete payment in your browser, then return here to check status.',
        });
      }
    } else {
      actionNotices.update(noticeId, {
        status: 'success',
        title: 'Checkout ready',
        message: 'Opening secure payment.',
      });
      window.location.href = res.authorization_url;
    }
  } catch (err) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Payment could not start',
      message: err.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        handlePayNow();
      },
    });
  } finally {
    isPaying.value = false;
  }
}

async function confirmCancel() {
  if (isCancelling.value) return;
  isCancelling.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Cancelling delivery',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    const reason = selectedCancelReason.value === 'Other'
      ? customCancelReason.value.trim()
      : selectedCancelReason.value;
    await jobsStore.cancelJob(jobId, reason || null);
    closeCancelModal();
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Delivery cancelled',
      message: 'Your request has been cancelled.',
    });
  } catch (err) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not cancel delivery',
      message: err.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        confirmCancel();
      },
    });
  } finally {
    isCancelling.value = false;
  }
}

const whatsappHelpLink = computed(() => {
  if (!job.value) return '#';
  const text = encodeURIComponent(`Hello Pikit Support, I need assistance with delivery #${job.value.reference}`);
  return `https://wa.me/2348000000000?text=${text}`;
});

const riderWhatsAppLink = computed(() => {
  if (!job.value?.rider?.phone) return '#';
  const cleanPhone = job.value.rider.phone.replace(/[^0-9]/g, '');
  const text = encodeURIComponent(`Hello, this is regarding delivery #${job.value.reference}`);
  return `https://wa.me/${cleanPhone}?text=${text}`;
});
</script>

<template>
  <div class="screen-safe bg-slate-50 pb-[calc(2rem+var(--sab))] dark:bg-slate-950 md:pb-[calc(7rem+var(--sab))]">
    <!-- Header -->
    <header class="sticky top-0 z-20 flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3.5 dark:border-slate-800 dark:bg-slate-900">
      <div class="flex min-w-0 flex-1 items-center gap-3">
        <button
          @click="router.push({ name: 'home' })"
          class="p-2 -ml-2 text-slate-600 hover:text-slate-900 rounded-lg active:bg-slate-100 min-h-[48px] min-w-[48px] flex items-center justify-center dark:text-slate-300 dark:hover:text-white dark:active:bg-slate-800"
          aria-label="Home"
        >
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
          </svg>
        </button>
        <div class="min-w-0 flex-1">
          <h1 class="truncate text-base font-bold text-slate-900 dark:text-slate-100">Delivery Details</h1>
          <p v-if="job" class="truncate text-xs font-mono text-slate-500 dark:text-slate-400">#{{ job.reference }}</p>
        </div>
      </div>

      <button
        @click="loadJobData"
        class="flex min-h-[48px] min-w-[48px] shrink-0 items-center justify-center rounded-lg p-2 text-slate-600 active:bg-slate-100 dark:text-slate-300 dark:active:bg-slate-800"
        aria-label="Refresh"
      >
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
      </button>
    </header>

    <!-- Loading State -->
    <div v-if="isLoading" class="p-8">
      <LoadingState message="Loading delivery progress..." variant="detail" />
    </div>

    <!-- Error State -->
    <div v-else-if="errorMessage" class="p-8">
      <ErrorState :message="errorMessage" @retry="loadJobData" />
    </div>

    <!-- Job Content -->
    <div v-else-if="job" class="p-4 space-y-5 max-w-lg mx-auto">
      <!-- Status Card -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-3 dark:bg-slate-900 dark:border-slate-800">
        <div class="flex items-center justify-between">
          <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">Status</span>
          <span
            :class="[
              'px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider',
              statusBadgeConfig.bg,
              statusBadgeConfig.text
            ]"
          >
            {{ statusBadgeConfig.label }}
          </span>
        </div>

        <div class="flex items-baseline justify-between pt-1">
          <div>
            <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ job.goods_description }}</h2>
            <p class="text-xs text-slate-500 mt-0.5 dark:text-slate-400">Waybill: {{ job.waybill_number || 'None provided' }}</p>
          </div>
          <span class="text-xl font-black text-slate-900 font-mono dark:text-slate-100">{{ formattedTotal }}</span>
        </div>
      </div>

      <!-- Delivery PIN Banner (Visible only to customer/admin) -->
      <div
        v-if="job.delivery_pin"
        class="bg-gradient-to-r from-emerald-800 to-emerald-950 text-white p-5 rounded-2xl shadow-md space-y-2 border border-emerald-700"
      >
        <div class="flex items-center justify-between">
          <span class="text-xs uppercase tracking-wider font-semibold text-emerald-200">Delivery Security PIN</span>
          <span class="text-xs bg-emerald-700/60 text-emerald-100 px-2.5 py-0.5 rounded-full font-medium">Keep Private</span>
        </div>
        <div class="flex items-center justify-between">
          <div class="text-3xl font-black tracking-widest font-mono text-emerald-100">
            {{ job.delivery_pin }}
          </div>
          <div class="text-xs text-emerald-200 max-w-[180px] text-right">
            Give this 4-digit PIN to the rider only after you inspect your package.
          </div>
        </div>
      </div>

      <!-- Assigned Rider Card -->
      <div v-if="job.rider" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3 dark:bg-slate-900 dark:border-slate-800">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">Assigned Rider</div>
        <div class="flex items-center justify-between">
          <div class="flex items-center space-x-3">
            <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center font-bold text-lg">
              {{ job.rider.name?.charAt(0) || 'R' }}
            </div>
            <div>
              <div class="font-bold text-slate-900 dark:text-slate-100">{{ job.rider.name }}</div>
              <div class="text-xs text-slate-500 dark:text-slate-400">{{ job.rider.phone }}</div>
            </div>
          </div>

          <div class="flex items-center space-x-2">
            <!-- Phone Call -->
            <a
              :href="`tel:${job.rider.phone}`"
              class="w-11 h-11 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl flex items-center justify-center active:scale-95 transition-all dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200"
              aria-label="Call Rider"
            >
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" />
              </svg>
            </a>

            <!-- WhatsApp -->
            <a
              :href="riderWhatsAppLink"
              target="_blank"
              class="w-11 h-11 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl flex items-center justify-center active:scale-95 transition-all"
              aria-label="WhatsApp Rider"
            >
              <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
              </svg>
            </a>
          </div>
        </div>
      </div>

      <!-- Proof Photos Preview -->
      <div v-if="job.photos && job.photos.length > 0" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3 dark:bg-slate-900 dark:border-slate-800">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">Proof Photos</div>
        <div class="grid grid-cols-2 gap-3">
          <div v-for="photo in job.photos" :key="photo.id" class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100 dark:border-slate-800 dark:bg-slate-800">
            <img :src="photo.url" alt="Delivery Photo" class="w-full h-32 object-cover" loading="lazy" />
            <div class="p-2 text-xs capitalize text-slate-600 bg-white font-medium text-center dark:text-slate-300 dark:bg-slate-900">
              {{ photo.type.replace('_', ' ') }}
            </div>
          </div>
        </div>
      </div>

      <!-- Delivery Route Information -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4 dark:bg-slate-900 dark:border-slate-800">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">Locations</div>

        <!-- Pickup -->
        <div class="flex items-start space-x-3">
          <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 flex items-center justify-center text-xs font-bold mt-0.5">
            A
          </div>
          <div class="flex-1">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Pickup Depot</div>
            <div class="font-bold text-slate-900 dark:text-slate-100">{{ job.depot?.name }}</div>
            <div class="text-xs text-slate-500 dark:text-slate-400">{{ job.depot?.address }}</div>
          </div>
        </div>

        <div class="border-l-2 border-dashed border-slate-200 ml-3 h-4 dark:border-slate-700"></div>

        <!-- Drop-off -->
        <div class="flex items-start space-x-3">
          <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-800 flex items-center justify-center text-xs font-bold mt-0.5">
            B
          </div>
          <div class="flex-1">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Drop-Off Location</div>
            <div class="font-bold text-slate-900 dark:text-slate-100">{{ job.dropoff_address }}</div>
            <div v-if="job.dropoff_landmark" class="text-xs text-slate-500 dark:text-slate-400">Landmark: {{ job.dropoff_landmark }}</div>
            <div class="text-xs text-slate-600 mt-1 dark:text-slate-300">Receiver: {{ job.receiver_name }} ({{ job.receiver_phone }})</div>
          </div>
        </div>
      </div>

      <!-- Status Timeline -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4 dark:bg-slate-900 dark:border-slate-800">
        <div class="text-xs font-semibold text-slate-500 uppercase tracking-wider dark:text-slate-400">Tracking Timeline</div>
        <div class="space-y-4">
          <div
            v-for="(history, index) in job.status_history"
            :key="history.id || index"
            class="flex items-start space-x-3"
          >
            <div class="w-3 h-3 rounded-full bg-emerald-600 ring-4 ring-emerald-50 mt-1 flex-shrink-0 dark:ring-emerald-950"></div>
            <div class="flex-1">
              <div class="font-semibold text-sm capitalize text-slate-900 dark:text-slate-100">
                {{ history.to_status.replace(/_/g, ' ') }}
              </div>
              <div v-if="history.note" class="text-xs text-slate-600 mt-0.5 dark:text-slate-300">{{ history.note }}</div>
              <div class="text-[11px] text-slate-400 mt-0.5 font-mono dark:text-slate-500">
                {{ new Date(history.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Action Buttons -->
      <div class="pt-2 space-y-3">
        <!-- Pending Load Verification Fee Approval -->
        <section
          v-if="pendingLoadApproval"
          class="rounded-2xl border border-amber-300 bg-amber-50 p-4 space-y-3 dark:border-amber-800 dark:bg-amber-950/60"
        >
          <div>
            <h2 class="text-sm font-bold text-amber-950 dark:text-amber-100">Load Fee Update — Approval Needed</h2>
            <p class="mt-1 text-xs text-amber-900 dark:text-amber-200">
              Your rider verified a different physical package size at the depot. Pickup is paused until you approve or decline.
            </p>
          </div>
          <div class="rounded-xl bg-white/80 p-3 text-xs space-y-1 text-slate-700 dark:bg-slate-900/70 dark:text-slate-200">
            <div><span class="font-semibold">Quoted size:</span> {{ job.size_tier?.name || 'Standard' }}</div>
            <div><span class="font-semibold">Verified size:</span> {{ job.verified_size_tier?.name || 'Updated tier' }}</div>
            <div v-if="job.load_verification?.verified_weight_kg != null">
              <span class="font-semibold">Measured weight:</span> {{ job.load_verification.verified_weight_kg }} kg
            </div>
            <div v-if="job.load_verification?.note">
              <span class="font-semibold">Rider note:</span> {{ job.load_verification.note }}
            </div>
            <div class="pt-1 border-t border-slate-200 dark:border-slate-700 flex justify-between">
              <span class="font-semibold">Fee change</span>
              <span class="font-bold">{{ formattedLoadDelta }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="font-bold">Proposed total</span>
              <span class="font-extrabold text-emerald-700 dark:text-emerald-300">{{ formattedProposedTotal }}</span>
            </div>
          </div>
          <button
            type="button"
            :disabled="isDecidingLoad"
            class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white hover:bg-emerald-800 disabled:opacity-60"
            @click="handleLoadApproval('approve')"
          >
            {{ isDecidingLoad ? 'Saving...' : `Approve Updated Fee (${formattedProposedTotal})` }}
          </button>
          <button
            type="button"
            :disabled="isDecidingLoad"
            class="min-h-11 w-full rounded-xl border border-rose-300 bg-white px-4 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-50 disabled:opacity-60 dark:border-rose-800 dark:bg-slate-900 dark:text-rose-300"
            @click="handleLoadApproval('reject')"
          >
            Decline &amp; Cancel Delivery
          </button>
        </section>

        <!-- Pay Now (If awaiting payment) -->
        <button
          v-if="job.status === 'awaiting_payment'"
          @click="handlePayNow"
          :disabled="isPaying"
          class="w-full bg-emerald-700 hover:bg-emerald-800 active:bg-emerald-900 text-white font-bold py-4 px-6 rounded-xl shadow-md transition-all min-h-[48px] flex items-center justify-center space-x-2"
        >
          <span v-if="!isPaying">Pay Now with Paystack ({{ formattedTotal }})</span>
          <span v-else>Opening checkout...</span>
        </button>

        <button
          v-if="job.status === 'awaiting_payment'"
          type="button"
          @click="refreshPaymentStatus(false)"
          :disabled="isCheckingPayment"
          class="w-full bg-white hover:bg-slate-50 active:bg-slate-100 border border-slate-200 text-slate-700 font-semibold py-3 px-6 rounded-xl transition-all min-h-[48px] dark:bg-slate-900 dark:hover:bg-slate-800 dark:border-slate-700 dark:text-slate-200"
        >
          {{ isCheckingPayment ? 'Checking payment status...' : 'Check payment status' }}
        </button>

        <!-- Cancel Job Button -->
        <button
          v-if="canCancel"
          @click="openCancelModal"
          class="w-full bg-slate-100 hover:bg-slate-200 active:bg-slate-300 text-slate-700 font-semibold py-3 px-6 rounded-xl transition-all min-h-[48px] dark:bg-slate-800 dark:hover:bg-slate-700 dark:active:bg-slate-600 dark:text-slate-200"
        >
          Cancel Delivery
        </button>
      </div>
    </div>

    <!-- Floating WhatsApp Help Button -->
    <a
      v-if="job"
      :href="whatsappHelpLink"
      target="_blank"
      class="relative ml-auto mt-4 flex w-fit items-center space-x-2 rounded-full bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white shadow-lg transition-transform active:scale-95 md:fixed md:bottom-[calc(1rem+var(--sab))] md:right-4 md:ml-0 md:mt-0"
    >
      <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24">
        <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.53 1.839.81 2.802.81 3.181 0 5.768-2.587 5.768-5.766.001-3.181-2.585-5.797-5.774-5.797zm8.386 5.766c-.003 4.629-3.766 8.391-8.39 8.391-1.42 0-2.766-.36-3.957-1.026l-4.42 1.157 1.182-4.306c-.732-1.258-1.12-2.712-1.12-4.216.003-4.63 3.766-8.392 8.39-8.392 4.628 0 8.392 3.763 8.395 8.392z"/>
      </svg>
      <span>Get Help</span>
    </a>

    <!-- Cancel Confirmation Modal -->
    <div
      v-if="showCancelModal"
      class="fixed inset-0 z-50 bg-black/50 flex items-end sm:items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-sm max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl p-5 space-y-4 dark:bg-slate-900">
        <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">Cancel Delivery Request?</h3>
        <p class="text-xs text-slate-600 dark:text-slate-300">
          Are you sure you want to cancel this delivery request? If you already paid, support will review it for refund.
        </p>

        <fieldset>
          <legend class="block text-xs font-medium text-slate-700 mb-2 dark:text-slate-300">Choose a reason (optional)</legend>
          <div class="max-h-48 overflow-y-auto overscroll-contain space-y-1 pr-1" role="group" aria-label="Cancellation reasons">
            <button
              v-for="reason in cancellationReasons"
              :key="reason"
              type="button"
              :aria-pressed="selectedCancelReason === reason"
              @click="selectCancelReason(reason)"
              class="w-full min-h-8 rounded-lg border px-3 py-1.5 text-left text-xs font-medium transition-colors"
              :class="selectedCancelReason === reason
                ? 'border-emerald-700 bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                : 'border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800'"
            >
              {{ reason }}
            </button>
          </div>
        </fieldset>

        <div v-if="selectedCancelReason === 'Other'">
          <label for="custom-cancel-reason" class="block text-xs font-medium text-slate-700 mb-1 dark:text-slate-300">Tell us why</label>
          <input
            id="custom-cancel-reason"
            v-model="customCancelReason"
            type="text"
            maxlength="500"
            placeholder="Write your reason"
            class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
          />
        </div>

        <div class="flex items-center space-x-3 pt-2">
          <button
            @click="closeCancelModal"
            class="flex-1 py-2.5 rounded-xl border border-slate-300 text-slate-700 text-sm font-semibold dark:border-slate-700 dark:text-slate-200"
          >
            Keep Order
          </button>
          <button
            @click="confirmCancel"
            :disabled="isCancelling"
            class="flex-1 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold disabled:opacity-60"
          >
            <span v-if="!isCancelling">Yes, Cancel</span>
            <span v-else>Cancelling...</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
