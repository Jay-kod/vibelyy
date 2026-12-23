<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../../stores/auth';
import { useNotificationsStore } from '../../stores/notifications';
import { useThemeStore } from '../../stores/theme';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const notificationsStore = useNotificationsStore();
const themeStore = useThemeStore();
const themeError = ref('');
let liveStatusInterval = null;
let isRefreshingLiveStatus = false;
const nextThemeMode = computed(() => ({
  Light: 'Night',
  Night: 'Device',
  Device: 'Light',
}[themeStore.mode]));
const themeButtonLabel = computed(() => (
  `Current appearance: ${themeStore.mode}. Switch to ${nextThemeMode.value}.`
));
const notificationButtonLabel = computed(() => {
  if (notificationsStore.error || notificationsStore.unreadCount === null) return 'Notification status unavailable. Open notifications to retry.';
  return notificationsStore.unreadCount
    ? `${notificationsStore.unreadCount} unread notification${notificationsStore.unreadCount === 1 ? '' : 's'}`
    : 'No unread notifications';
});
const isAccountPage = computed(() => ['account', 'account-section'].includes(route.name));

const pageSubtitle = computed(() => {
  if (route.name === 'account-section') {
    return ({
      profile: 'Personal details & photo',
      email: 'Email & sign-in',
      phone: 'Phone verification',
      identity: 'Identity verification',
      devices: 'Devices & sessions',
      locations: 'Locations & saved places',
      security: 'Security & notifications',
      refunds: 'Refund bank details',
    }[route.params.section] || 'Account details');
  }

  if (route.name === 'legal-page') {
    return route.params.page === 'privacy' ? 'Privacy policy' : 'Terms of service';
  }

  return ({
    home: 'Courier pickup & delivery in Keffi',
    deliveries: 'Your deliveries',
    'rider-home': 'Rider pickups & jobs',
    'rider-apply': 'Rider application',
    'rider-job-detail': 'Assigned delivery',
    account: 'Account details',
    notifications: 'Updates and alerts',
    settings: 'App preferences',
    'help-center': 'Help & contact',
  }[route.name] || 'Keffi Waybill Collection');
});

watch(() => authStore.isAuthenticated, (isAuthenticated) => {
  if (!isAuthenticated) {
    notificationsStore.clearNotifications();
  }
});

function openPage(name, params = {}) {
  router.push({ name, params });
}

function cycleTheme() {
  themeError.value = '';
  try {
    themeStore.cycleMode();
  } catch (error) {
    themeError.value = error.message || 'Could not change your appearance.';
  }
}

async function refreshLiveStatus() {
  if (!authStore.isAuthenticated || isRefreshingLiveStatus || document.hidden) return;
  isRefreshingLiveStatus = true;
  const [userResult] = await Promise.allSettled([
    authStore.fetchUser(),
    notificationsStore.fetchNotifications(),
  ]);
  if (userResult.status === 'rejected' && userResult.reason?.status === 401) {
    router.replace({ name: 'login' });
  }
  isRefreshingLiveStatus = false;
}

function refreshWhenVisible() {
  if (!document.hidden) refreshLiveStatus();
}

onMounted(() => {
  refreshLiveStatus();
  liveStatusInterval = window.setInterval(refreshLiveStatus, 30000);
  document.addEventListener('visibilitychange', refreshWhenVisible);
});

onUnmounted(() => {
  if (liveStatusInterval) window.clearInterval(liveStatusInterval);
  document.removeEventListener('visibilitychange', refreshWhenVisible);
});
</script>

<template>
  <header class="sticky top-0 z-30 border-b border-emerald-100 bg-emerald-50 shadow-md shadow-emerald-950/10 dark:border-emerald-900 dark:bg-emerald-950 dark:shadow-black/30">
    <div class="mx-auto flex min-h-16 max-w-lg items-center gap-2 px-3 sm:justify-between sm:px-4">
      <div class="flex min-w-0 flex-1 items-center gap-2.5 sm:gap-3">
        <img src="/pikit-mark.svg" alt="" class="h-10 w-10 shrink-0">
        <div class="min-w-0">
          <p class="truncate text-sm font-bold leading-tight text-slate-900 dark:text-slate-100">Pikit</p>
          <p class="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ pageSubtitle }}</p>
        </div>
      </div>
      <div class="flex shrink-0 items-center gap-0.5 sm:gap-1">
        <button
          type="button"
          data-motion-control
          class="relative flex min-h-11 min-w-11 items-center justify-center rounded-xl text-slate-700 transition-transform hover:-translate-y-0.5 hover:bg-slate-100 active:scale-95 focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:text-slate-200 dark:hover:bg-slate-800"
          :aria-label="notificationButtonLabel"
          :title="notificationButtonLabel"
          @click="openPage('notifications')"
        >
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" />
          </svg>
          <span
            v-if="!notificationsStore.error && notificationsStore.unreadCount > 0"
            class="absolute right-0 top-0 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold leading-none text-white ring-2 ring-emerald-50 dark:ring-emerald-950"
            aria-hidden="true"
          >
            {{ notificationsStore.unreadCount > 99 ? '99+' : notificationsStore.unreadCount }}
          </span>
        </button>
        <button
          type="button"
          data-motion-control
          class="flex min-h-11 min-w-11 items-center justify-center rounded-xl text-slate-700 transition-transform hover:-translate-y-0.5 hover:bg-slate-100 active:scale-95 focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:text-slate-200 dark:hover:bg-slate-800"
          :aria-label="themeButtonLabel"
          :title="themeButtonLabel"
          @click="cycleTheme"
        >
          <svg v-if="themeStore.mode === 'Night'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.5 15.5A8.5 8.5 0 018.5 3.5 8.5 8.5 0 1018.5 19a8.4 8.4 0 002-3.5z" />
          </svg>
          <svg v-else-if="themeStore.mode === 'Device'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16a2 2 0 012 2v9a2 2 0 01-2 2h-6v2h3m-10 0h4m-2-2v2M6 8h12v7H6V8z" />
          </svg>
          <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v2m0 14v2m9-9h-2M5 12H3m15.364 6.364-1.414-1.414M7.05 7.05 5.636 5.636m12.728 0L16.95 7.05M7.05 16.95l-1.414 1.414M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
        </button>
      </div>
    </div>
    <p v-if="themeError || themeStore.storageError" class="mx-auto max-w-lg px-4 pb-2 text-xs font-medium text-rose-700 dark:text-rose-300" role="alert">
      {{ themeError || themeStore.storageError }}
    </p>
  </header>

  <nav
    class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 pb-[calc(0.5rem+env(safe-area-inset-bottom))] pt-2 shadow-[0_-8px_24px_rgba(15,23,42,0.06)] backdrop-blur dark:border-slate-800 dark:bg-slate-900/95"
    aria-label="Main navigation"
    data-hide-when-keyboard
  >
    <div v-if="authStore.isRider" class="mx-auto grid max-w-lg grid-cols-3 items-end px-2">
      <router-link
        :to="{ name: 'rider-home' }"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="['rider-home', 'rider-job-detail'].includes(route.name) ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="route.name === 'rider-home' ? 'page' : undefined"
      >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17a2 2 0 11-4 0 2 2 0 014 0zM19 17a2 2 0 11-4 0 2 2 0 014 0zM13 16V6a1 1 0 00-1-1H4a1 1 0 00-1 1v10a1 1 0 001 1h1m8-1a1 1 0 01-1 1H9m4-1V8a1 1 0 011-1h2.586a1 1 0 01.707.293l3.414 3.414a1 1 0 01.293.707V16a1 1 0 01-1 1h-1" />
        </svg>
        <span>Jobs</span>
      </router-link>

      <router-link
        :to="{ name: 'notifications' }"
        class="relative flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="route.name === 'notifications' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="route.name === 'notifications' ? 'page' : undefined"
      >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" />
        </svg>
        <span>Alerts</span>
      </router-link>

      <router-link
        :to="{ name: 'account' }"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="isAccountPage ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="isAccountPage ? 'page' : undefined"
      >
        <img
          v-if="authStore.user?.avatar_url"
          :src="authStore.user.avatar_url"
          alt=""
          aria-hidden="true"
          class="h-5 w-5 rounded-full object-cover"
        >
        <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0H5z" />
        </svg>
        <span>Account</span>
      </router-link>
    </div>

    <div v-else class="mx-auto grid max-w-lg grid-cols-4 items-end px-2">
      <router-link
        :to="{ name: 'home' }"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="route.name === 'home' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="route.name === 'home' ? 'page' : undefined"
      >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m3 10 9-7 9 7v9a2 2 0 01-2 2h-4v-7H9v7H5a2 2 0 01-2-2v-9z" />
        </svg>
        <span>Home</span>
      </router-link>

      <router-link
        :to="{ name: 'deliveries' }"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="route.name === 'deliveries' ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="route.name === 'deliveries' ? 'page' : undefined"
      >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
        </svg>
        <span>Deliveries</span>
      </router-link>

      <button
        type="button"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-bold text-emerald-700 dark:text-emerald-400"
        aria-label="Request a pickup"
        @click="openPage('create-job')"
      >
        <span class="-mt-5 flex h-11 w-11 items-center justify-center rounded-full bg-emerald-700 text-white shadow-lg ring-4 ring-white dark:ring-slate-900">
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v14m-7-7h14" />
          </svg>
        </span>
        <span>Request</span>
      </button>

      <router-link
        :to="{ name: 'account' }"
        class="flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl text-[10px] font-semibold"
        :class="isAccountPage ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-500 dark:text-slate-400'"
        :aria-current="isAccountPage ? 'page' : undefined"
      >
        <img
          v-if="authStore.user?.avatar_url"
          :src="authStore.user.avatar_url"
          alt=""
          aria-hidden="true"
          class="h-5 w-5 rounded-full object-cover"
        >
        <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0H5z" />
        </svg>
        <span>Account</span>
      </router-link>
    </div>
  </nav>

</template>
