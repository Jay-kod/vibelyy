<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import LoadingState from '../components/common/LoadingState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const errorMessage = ref('');
const jobs = computed(() => [...jobsStore.activeJobs, ...jobsStore.pastJobs]
  .sort((a, b) => new Date(b.created_at) - new Date(a.created_at)));

const statusBadges = {
  awaiting_payment: ['bg-amber-100', 'text-amber-800', 'Awaiting payment'],
  paid: ['bg-blue-100', 'text-blue-800', 'Matching rider'],
  rider_assigned: ['bg-sky-100', 'text-sky-800', 'Rider dispatched'],
  at_depot: ['bg-sky-100', 'text-sky-800', 'At depot'],
  picked_up: ['bg-orange-100', 'text-orange-800', 'Picked up'],
  in_transit: ['bg-orange-100', 'text-orange-800', 'In transit'],
  arrived: ['bg-purple-100', 'text-purple-800', 'Rider arrived'],
  delivered: ['bg-emerald-100', 'text-emerald-800', 'Delivered'],
  completed: ['bg-emerald-100', 'text-emerald-800', 'Completed'],
  failed_pickup: ['bg-rose-100', 'text-rose-800', 'Pickup failed'],
  failed_delivery: ['bg-rose-100', 'text-rose-800', 'Delivery failed'],
  disputed: ['bg-purple-100', 'text-purple-800', 'Disputed'],
  cancelled: ['bg-slate-100', 'text-slate-700', 'Cancelled'],
  refunded: ['bg-rose-100', 'text-rose-800', 'Refunded'],
};

function statusBadge(status) {
  return statusBadges[status] || ['bg-slate-100', 'text-slate-700', status.replace(/_/g, ' ')];
}

async function loadDeliveries() {
  isOffline.value = !navigator.onLine;
  errorMessage.value = '';

  if (isOffline.value) {
    isLoading.value = false;
    return;
  }

  isLoading.value = true;
  try {
    await jobsStore.fetchJobs();
  } catch (error) {
    errorMessage.value = error.message || 'Failed to load your deliveries.';
  } finally {
    isLoading.value = false;
  }
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    loadDeliveries();
  }
}

function openJob(job) {
  router.push({ name: 'job-detail', params: { id: job.id } });
}

function requestPickup() {
  router.push({ name: 'create-job' });
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadDeliveries();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 px-4 py-5 dark:bg-slate-950">
    <div class="mb-5 flex items-end justify-between">
      <div>
        <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Your deliveries</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Track current and past pickup requests.</p>
      </div>
      <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
        {{ jobs.length }}
      </span>
    </div>

    <div v-if="isOffline && jobs.length" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200" role="status">
      Offline — showing saved deliveries.
    </div>
    <OfflineState
      v-if="isOffline && !jobs.length && !isLoading"
      title="Deliveries unavailable offline"
      message="Reconnect to load your delivery history."
      @retry="loadDeliveries"
    />
    <LoadingState v-else-if="isLoading" message="Loading your deliveries..." variant="list" />
    <ErrorState v-else-if="errorMessage" :message="errorMessage" @retry="loadDeliveries" />
    <EmptyState
      v-else-if="!jobs.length"
      title="No deliveries yet"
      description="Request a pickup when goods are ready at a depot or motor park."
      action-label="Request a pickup"
      @action="requestPickup"
    />

    <div v-else class="space-y-3">
      <button
        v-for="job in jobs"
        :key="job.id"
        type="button"
        class="w-full rounded-2xl border border-slate-200 bg-white p-4 text-left shadow-sm transition hover:border-emerald-300 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-emerald-800"
        @click="openJob(job)"
      >
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="truncate text-xs font-mono font-bold text-slate-500 dark:text-slate-400">#{{ job.reference }}</p>
            <h2 class="mt-1 truncate text-base font-bold text-slate-900 dark:text-slate-100">{{ job.goods_description }}</h2>
          </div>
          <span :class="['shrink-0 rounded-full px-2.5 py-1 text-[10px] font-bold uppercase', ...statusBadge(job.status).slice(0, 2)]">
            {{ statusBadge(job.status)[2] }}
          </span>
        </div>
        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Depot: {{ job.depot?.name || 'Keffi Depot' }}</p>
        <div class="mt-3 flex items-center justify-between border-t border-slate-100 pt-3 text-xs dark:border-slate-800">
          <span class="truncate pr-3 text-slate-500 dark:text-slate-400">To: {{ job.dropoff_address }}</span>
          <span class="shrink-0 font-mono text-sm font-bold text-slate-900 dark:text-slate-100">{{ jobsStore.formatKoboToNaira(job.total_kobo) }}</span>
        </div>
      </button>
    </div>
  </div>
</template>
