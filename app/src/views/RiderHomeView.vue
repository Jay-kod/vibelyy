<script setup>
import { onMounted, onUnmounted, ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { useRiderStore } from '../stores/rider';
import { useActionNoticesStore } from '../stores/actionNotices';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const riderStore = useRiderStore();
const actionNotices = useActionNoticesStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const isRefreshing = ref(false);
const errorMessage = ref('');
const activeScope = ref('active');
const isTogglingAvailability = ref(false);

const isAvailable = computed(() => !!riderStore.profile?.is_available);
const isSuspended = computed(() => riderStore.profile?.status === 'suspended');
let pollingInterval = null;

const statusLabels = {
  rider_assigned: ['bg-sky-100 text-sky-800', 'Assigned'],
  at_depot: ['bg-sky-100 text-sky-800', 'At depot'],
  picked_up: ['bg-orange-100 text-orange-800', 'Picked up'],
  in_transit: ['bg-orange-100 text-orange-800', 'In transit'],
  arrived: ['bg-purple-100 text-purple-800', 'Arrived'],
  delivered: ['bg-emerald-100 text-emerald-800', 'Delivered'],
  completed: ['bg-emerald-100 text-emerald-800', 'Completed'],
  failed_pickup: ['bg-rose-100 text-rose-800', 'Failed pickup'],
  failed_delivery: ['bg-rose-100 text-rose-800', 'Failed delivery'],
  cancelled: ['bg-slate-100 text-slate-700', 'Cancelled'],
};

function badge(status) {
  return statusLabels[status] || ['bg-slate-100 text-slate-800', status];
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

async function loadDashboard(silent = false) {
  if (silent) {
    if (isRefreshing.value || isOffline.value || document.hidden) return;
    isRefreshing.value = true;
  } else {
    isLoading.value = true;
    errorMessage.value = '';
  }

  try {
    await Promise.all([
      riderStore.fetchProfile(),
      riderStore.fetchJobs(activeScope.value),
    ]);
    errorMessage.value = '';
  } catch (err) {
    if (!silent) {
      errorMessage.value = err.message || 'Could not load your rider dashboard.';
    }
  } finally {
    isLoading.value = false;
    isRefreshing.value = false;
  }
}

function handleVisibilityChange() {
  if (!document.hidden && !isOffline.value) {
    loadDashboard(true);
  }
}

async function switchScope(scope) {
  if (activeScope.value === scope) return;
  activeScope.value = scope;
  isLoading.value = true;
  errorMessage.value = '';
  try {
    await riderStore.fetchJobs(scope);
  } catch (err) {
    errorMessage.value = err.message || 'Could not load jobs.';
  } finally {
    isLoading.value = false;
  }
}

async function toggleAvailability() {
  if (isTogglingAvailability.value) return;
  isTogglingAvailability.value = true;
  try {
    const next = !isAvailable.value;
    await riderStore.toggleAvailability(next);
    actionNotices.show({
      status: 'success',
      title: next ? 'You are online' : 'You are offline',
      message: next ? 'Operations can assign pickups to you.' : 'You will not receive new assignments.',
    });
  } catch (err) {
    actionNotices.show({
      status: 'failure',
      title: 'Could not update status',
      message: err.serverMessage || err.message || 'Please try again.',
    });
  } finally {
    isTogglingAvailability.value = false;
  }
}

function openJob(id) {
  router.push({ name: 'rider-job-detail', params: { id } });
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  document.addEventListener('visibilitychange', handleVisibilityChange);
  loadDashboard();
  pollingInterval = window.setInterval(() => loadDashboard(true), 15000);
});

onUnmounted(() => {
  if (pollingInterval) window.clearInterval(pollingInterval);
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
  document.removeEventListener('visibilitychange', handleVisibilityChange);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 px-4 py-5 dark:bg-slate-950">
    <div class="flex items-center justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Rider Jobs</h1>
        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Assigned pickups and delivery history</p>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <button
          type="button"
          :disabled="isRefreshing || isLoading || isOffline"
          class="flex h-11 w-11 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-700 disabled:opacity-50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200"
          aria-label="Refresh jobs"
          title="Refresh jobs"
          @click="loadDashboard(true)"
        >
          <svg class="h-4 w-4" :class="{ 'animate-spin': isRefreshing }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h5M20 20v-5h-5M5.64 18.36A9 9 0 0019 12m-1.64-6.36A9 9 0 005 12" />
          </svg>
        </button>
        <button
          type="button"
          :disabled="isTogglingAvailability || isOffline || isSuspended"
          class="min-h-11 shrink-0 rounded-full px-4 py-2 text-xs font-bold transition disabled:opacity-60"
          :class="isAvailable ? 'bg-emerald-700 text-white' : 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200'"
          @click="toggleAvailability"
        >
          {{ isAvailable ? 'Online' : 'Offline' }}
        </button>
      </div>
    </div>

    <p
      v-if="isSuspended"
      role="alert"
      class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-medium text-rose-800 dark:border-rose-900 dark:bg-rose-950/60 dark:text-rose-200"
    >
      Your rider account is suspended. Contact Pikit operations before taking or updating jobs.
    </p>
    <p
      v-else-if="!isLoading && !isAvailable"
      role="status"
      class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs font-medium text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200"
    >
      You are offline. Go online to receive assignments from operations.
    </p>

    <section
      v-if="!isLoading && !isOffline && !errorMessage"
      class="mt-4 grid grid-cols-2 gap-2.5"
      aria-label="Earnings summary"
    >
      <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-3.5 dark:border-emerald-900 dark:bg-emerald-950/50">
        <p class="text-[11px] font-semibold text-emerald-800 dark:text-emerald-200">Pending payout</p>
        <p class="mt-1 text-base font-extrabold text-emerald-900 dark:text-emerald-100">
          {{ riderStore.formatKoboToNaira(riderStore.stats.pending_payout_kobo) }}
        </p>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-3.5 dark:border-slate-800 dark:bg-slate-900">
        <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Paid out</p>
        <p class="mt-1 text-base font-extrabold text-slate-900 dark:text-slate-100">
          {{ riderStore.formatKoboToNaira(riderStore.stats.paid_out_kobo) }}
        </p>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 flex items-center justify-between dark:border-slate-800 dark:bg-slate-900">
        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Active jobs</span>
        <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ riderStore.stats.active_jobs_count }}</span>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white px-3.5 py-2.5 flex items-center justify-between dark:border-slate-800 dark:bg-slate-900">
        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Completed</span>
        <span class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ riderStore.stats.completed_jobs_count }}</span>
      </div>
    </section>

    <div class="mt-4 grid grid-cols-2 gap-2 rounded-xl bg-slate-200/70 p-1 dark:bg-slate-900">
      <button
        type="button"
        class="min-h-10 rounded-lg text-xs font-bold transition"
        :class="activeScope === 'active' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-slate-100' : 'text-slate-600 dark:text-slate-400'"
        @click="switchScope('active')"
      >
        Active
      </button>
      <button
        type="button"
        class="min-h-10 rounded-lg text-xs font-bold transition"
        :class="activeScope === 'completed' ? 'bg-white text-slate-900 shadow-sm dark:bg-slate-800 dark:text-slate-100' : 'text-slate-600 dark:text-slate-400'"
        @click="switchScope('completed')"
      >
        Completed
      </button>
    </div>

    <OfflineState v-if="isOffline" class="mt-6" @retry="loadDashboard" />
    <LoadingState v-else-if="isLoading" class="mt-6" />
    <ErrorState v-else-if="errorMessage" class="mt-6" :message="errorMessage" @retry="loadDashboard" />
    <EmptyState
      v-else-if="riderStore.jobs.length === 0"
      class="mt-6"
      :title="activeScope === 'active' ? 'No active jobs' : 'No completed jobs yet'"
      :description="activeScope === 'active' ? 'Stay online to receive your next assigned depot pickup.' : 'Finished deliveries and closed jobs will appear here.'"
    />

    <div v-else class="mt-4 space-y-3">
      <button
        v-for="job in riderStore.jobs"
        :key="job.id"
        type="button"
        class="w-full rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition active:scale-[0.99] dark:border-slate-800 dark:bg-slate-900"
        @click="openJob(job.id)"
      >
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ job.reference }}</div>
            <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ job.depot?.name || 'Depot' }}</div>
          </div>
          <span class="shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold" :class="badge(job.status)[0]">
            {{ badge(job.status)[1] }}
          </span>
        </div>

        <p class="mt-2 truncate text-xs text-slate-600 dark:text-slate-300">
          Drop-off: {{ job.dropoff_landmark || job.dropoff_address }}
        </p>

        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-2 text-xs dark:border-slate-800">
          <span class="text-slate-500 dark:text-slate-400">Your earning</span>
          <span class="font-bold text-emerald-700 dark:text-emerald-400">
            {{ riderStore.formatKoboToNaira(job.rider_earning_kobo ?? 0) }}
          </span>
        </div>
      </button>
    </div>
  </div>
</template>
