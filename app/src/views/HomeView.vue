<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRouter } from 'vue-router';
import { useJobsStore } from '../stores/jobs';
import { useAuthStore } from '../stores/auth';
import { appContentImageUrl, loadAppContent } from '../services/appContent';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const jobsStore = useJobsStore();
const authStore = useAuthStore();

const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const hasError = ref(false);
const errorMessage = ref('');
const appContent = ref(null);
const appContentSource = ref('bundled');

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
}

function checkNetwork() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    loadDeliveries();
    loadCustomerContent();
  }
}

async function loadDeliveries() {
  isLoading.value = true;
  hasError.value = false;
  try {
    await jobsStore.fetchJobs();
  } catch (err) {
    hasError.value = true;
    errorMessage.value = err.message || 'Failed to load delivery status.';
  } finally {
    isLoading.value = false;
  }
}

function goToJobDetail(jobId) {
  router.push({ name: 'job-detail', params: { id: jobId } });
}

const deliveryRequests = computed(() => [...jobsStore.activeJobs].sort((a, b) => (
  Number(b.status === 'awaiting_payment') - Number(a.status === 'awaiting_payment')
)));
const pastJobs = computed(() => jobsStore.pastJobs);
const announcement = computed(() => {
  const content = appContent.value;
  const item = content?.home?.announcement;
  return content?.feature_flags?.home_announcements && item?.enabled ? item : null;
});

async function loadCustomerContent() {
  const result = await loadAppContent();
  appContent.value = result.content;
  appContentSource.value = result.source;
}

// Status badge styling per UI_GUIDELINES.md
function getStatusBadge(status) {
  const map = {
    awaiting_payment: { bg: 'bg-amber-100', text: 'text-amber-800', label: 'Awaiting Payment' },
    paid: { bg: 'bg-blue-100', text: 'text-blue-800', label: 'Paid • Matching Rider' },
    rider_assigned: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'Rider Dispatched' },
    at_depot: { bg: 'bg-sky-100', text: 'text-sky-800', label: 'At Depot' },
    picked_up: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'Picked Up' },
    in_transit: { bg: 'bg-orange-100', text: 'text-orange-800', label: 'In Transit' },
    arrived: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Rider Outside' },
    delivered: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Delivered' },
    completed: { bg: 'bg-emerald-100', text: 'text-emerald-800', label: 'Completed' },
    failed_pickup: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Failed Pickup' },
    failed_delivery: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Failed Delivery' },
    disputed: { bg: 'bg-purple-100', text: 'text-purple-800', label: 'Disputed' },
    cancelled: { bg: 'bg-slate-100', text: 'text-slate-700', label: 'Cancelled' },
    refunded: { bg: 'bg-rose-100', text: 'text-rose-800', label: 'Refunded' },
  };
  return map[status] || { bg: 'bg-slate-100', text: 'text-slate-800', label: status };
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadDeliveries();
  loadCustomerContent();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 shadow-sm dark:bg-slate-950">
    <aside v-if="announcement" class="mx-4 mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/50 dark:text-emerald-100">
      <img v-if="announcement.image_url" :src="appContentImageUrl(announcement.image_url)" :alt="announcement.image_alt || ''" class="mb-3 max-h-40 w-full rounded-xl object-cover">
      <h2 class="text-sm font-bold">{{ announcement.title }}</h2>
      <p class="mt-1 text-xs leading-relaxed">{{ announcement.body }}</p>
      <p v-if="appContentSource !== 'remote'" class="mt-2 text-[11px] text-emerald-800">Showing saved content while offline.</p>
    </aside>

    <!-- Main Content Area -->
    <main class="px-4 py-5">
      <section class="mb-6 rounded-3xl border border-emerald-100 bg-gradient-to-br from-emerald-50 via-white to-white p-5 shadow-sm dark:border-emerald-900/70 dark:from-emerald-950/70 dark:via-slate-900 dark:to-slate-900">
        <p class="text-xs font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Welcome back</p>
        <h1 class="mt-1 text-2xl font-bold leading-tight text-slate-900 dark:text-slate-100">Hi, {{ authStore.user?.name?.trim().split(/\s+/)[0] || 'Pikit' }}</h1>
        <p class="mt-2 max-w-sm text-sm leading-relaxed text-slate-600 dark:text-slate-400">We collect your parcel from a supported pickup point in Keffi and bring it to your door.</p>
      </section>

      <!-- Offline State -->
      <OfflineState
        v-if="isOffline"
        @retry="checkNetwork"
      />

      <!-- Error State -->
      <ErrorState
        v-else-if="hasError"
        :message="errorMessage"
        @retry="loadDeliveries"
      />

      <!-- Loading State -->
      <LoadingState
        v-else-if="isLoading"
        message="Loading your deliveries..."
        variant="home"
      />

      <!-- Deliveries List / Empty State -->
      <div v-else class="space-y-5">
        <!-- Active Deliveries Section -->
        <section v-if="deliveryRequests.length > 0" class="space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Your delivery requests</h2>
              <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                {{ deliveryRequests.length }} {{ deliveryRequests.length === 1 ? 'request' : 'requests' }}
              </span>
            </div>
            <router-link :to="{ name: 'deliveries' }" class="inline-flex min-h-11 items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-400">
              View all
              <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6" />
              </svg>
            </router-link>
          </div>

          <div class="space-y-3">
            <router-link
              v-for="job in deliveryRequests"
              :key="job.id"
              :to="{ name: 'job-detail', params: { id: job.id } }"
              class="group block space-y-3 rounded-2xl border bg-white p-3 shadow-sm transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900"
              :class="job.status === 'awaiting_payment'
                ? 'border-amber-200 hover:border-amber-400 dark:border-amber-900 dark:hover:border-amber-700'
                : 'border-slate-200 hover:border-emerald-300 dark:border-slate-800 dark:hover:border-emerald-800'"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0 flex-1">
                  <p class="text-[11px] font-mono font-semibold tracking-wide text-slate-500 dark:text-slate-400">#{{ job.reference }}</p>
                  <h3 class="mt-1 break-words text-base font-bold leading-snug text-slate-900 dark:text-slate-100">{{ job.goods_description }}</h3>
                </div>
                <span
                  :class="[
                    'inline-flex max-w-[45%] shrink-0 justify-center rounded-full px-2 py-1 text-center text-[10px] font-bold uppercase tracking-wide',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>

              <div
                v-if="job.status === 'awaiting_payment'"
                class="flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-2 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100"
              >
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 4h.01M10.3 3.86 1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.7 3.86a2 2 0 00-3.4 0z" />
                </svg>
                <p class="text-xs font-semibold text-amber-900 dark:text-amber-100">Payment needed <span class="font-normal text-amber-800 dark:text-amber-200">· Complete checkout to confirm</span></p>
              </div>

              <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5 dark:bg-slate-800/80">
                <div class="min-w-0">
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Pickup</p>
                  <p class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ job.depot?.name || 'Keffi Depot' }}</p>
                </div>
                <svg class="h-4 w-4 text-emerald-700 dark:text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6" />
                </svg>
                <div class="min-w-0">
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Drop-off</p>
                  <p class="truncate text-xs font-semibold text-slate-800 dark:text-slate-200">{{ job.dropoff_address }}</p>
                  <p v-if="job.dropoff_landmark" class="truncate text-[10px] text-slate-500 dark:text-slate-400">{{ job.dropoff_landmark }}</p>
                </div>
              </div>

              <div v-if="job.waybill_number || job.speed_tier?.name || job.size_tier?.name" class="flex flex-wrap gap-1.5">
                <span v-if="job.speed_tier?.name" class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ job.speed_tier.name }}</span>
                <span v-if="job.size_tier?.name" class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ job.size_tier.name }} parcel</span>
                <span v-if="job.waybill_number" class="rounded-md bg-slate-100 px-2 py-1 text-[10px] font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">Waybill {{ job.waybill_number }}</span>
              </div>

              <div class="flex min-h-11 items-center justify-between gap-2 border-t border-slate-100 pt-2 dark:border-slate-800">
                <div class="min-w-0">
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Delivery total</p>
                  <p class="font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                    {{ jobsStore.formatKoboToNaira(job.total_kobo) }}
                  </p>
                </div>
                <span class="inline-flex shrink-0 items-center gap-1 text-xs font-bold text-emerald-800 group-hover:text-emerald-950 dark:text-emerald-300 dark:group-hover:text-emerald-200">
                  {{ job.status === 'awaiting_payment' ? 'Review' : 'Track' }}
                  <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-6-6 6 6-6 6" />
                  </svg>
                </span>
              </div>
            </router-link>
          </div>
        </section>

        <!-- Empty State if no current delivery requests -->
        <EmptyState
          v-if="!deliveryRequests.length"
          title="No delivery requests yet"
          description="When you're ready, request a pickup from a supported point in Keffi and we'll bring it to your door."
        />

        <!-- Past Deliveries History -->
        <section v-if="pastJobs.length > 0" class="space-y-3 pt-1">
          <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">Recent deliveries</h2>
          <div class="space-y-2">
            <div
              v-for="job in pastJobs"
              :key="job.id"
              @click="goToJobDetail(job.id)"
              class="bg-white rounded-xl p-3.5 border border-slate-200 shadow-xs flex items-center justify-between cursor-pointer hover:bg-slate-50 transition-colors dark:bg-slate-900 dark:border-slate-800 dark:hover:bg-slate-800"
            >
              <div>
                <div class="font-bold text-sm text-slate-900 dark:text-slate-100">{{ job.goods_description }}</div>
                <div class="text-xs text-slate-400 mt-0.5 dark:text-slate-500">
                  {{ job.depot?.name }} • {{ new Date(job.created_at).toLocaleDateString() }}
                </div>
              </div>
              <div class="flex items-center space-x-2">
                <span
                  :class="[
                    'px-2 py-0.5 rounded-md text-[11px] font-semibold uppercase',
                    getStatusBadge(job.status).bg,
                    getStatusBadge(job.status).text
                  ]"
                >
                  {{ getStatusBadge(job.status).label }}
                </span>
              </div>
            </div>
          </div>
        </section>

        <aside class="overflow-hidden rounded-2xl bg-gradient-to-br from-emerald-800 via-emerald-900 to-emerald-950 p-4 text-white shadow-md shadow-emerald-950/15">
          <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10 text-emerald-200 ring-1 ring-inset ring-white/10">
              <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
              </svg>
            </span>
            <div class="min-w-0">
              <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-emerald-200">The Pikit promise</p>
              <h3 class="mt-0.5 text-sm font-bold leading-snug">Your parcel, protected at every step</h3>
            </div>
          </div>

          <div class="mt-4 grid grid-cols-3 gap-2 border-t border-white/15 pt-3">
            <div class="flex min-w-0 flex-col gap-1.5 rounded-xl bg-white/[0.07] px-2.5 py-2">
              <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h3l1.5-2h7L17 7h3a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1V8a1 1 0 011-1zm8 10a4 4 0 100-8 4 4 0 000 8z" />
              </svg>
              <span class="text-[10px] font-semibold leading-tight text-emerald-50">Pickup photo</span>
            </div>
            <div class="flex min-w-0 flex-col gap-1.5 rounded-xl bg-white/[0.07] px-2.5 py-2">
              <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21s7-5.2 7-12a7 7 0 10-14 0c0 6.8 7 12 7 12z" /><circle cx="12" cy="9" r="2.2" stroke-width="1.8" />
              </svg>
              <span class="text-[10px] font-semibold leading-tight text-emerald-50">Rider tracking</span>
            </div>
            <div class="flex min-w-0 flex-col gap-1.5 rounded-xl bg-white/[0.07] px-2.5 py-2">
              <svg class="h-4 w-4 text-emerald-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4" />
              </svg>
              <span class="text-[10px] font-semibold leading-tight text-emerald-50">Private PIN</span>
            </div>
          </div>
        </aside>

      </div>
    </main>
  </div>
</template>
