<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useActionNoticesStore } from '../stores/actionNotices';
import { useNotificationsStore } from '../stores/notifications';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';
import appPackage from '../../package.json';

const router = useRouter();
const authStore = useAuthStore();
const actionNotices = useActionNoticesStore();
const notificationsStore = useNotificationsStore();
const appVersion = appPackage.version;
const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const hasError = ref(false);
const errorMessage = ref('');
const isDeactivating = ref(false);
let scrollObserver = null;

const kycLabel = computed(() => ({
  pending: 'In review',
  approved: 'Verified',
  rejected: 'Action needed',
}[authStore.user?.kyc_status] || 'Not started'));
const joinedDate = computed(() => {
  const date = authStore.user?.created_at ? new Date(authStore.user.created_at) : null;
  return date && !Number.isNaN(date.getTime())
    ? date.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })
    : 'Date unavailable';
});
const needsAction = computed(() => authStore.user?.account_needs_action === true);

const accountPages = [
  { section: 'profile', title: 'Personal details & photo', description: 'Update your name and profile picture.', status: null, icon: 'person' },
  { section: 'email', title: 'Email & sign-in', description: 'Check the email linked to your Google account.', status: () => authStore.user?.is_email_verified ? 'Verified' : 'Not verified', icon: 'mail' },
  { section: 'phone', title: 'Phone verification', description: 'Confirm the number used for delivery updates.', status: () => authStore.user?.is_phone_verified ? 'Verified' : 'Not verified', icon: 'phone' },
  { section: 'identity', title: 'Identity verification', description: 'Government ID approval is required before requesting a delivery.', status: () => kycLabel.value, icon: 'shield' },
  { section: 'devices', title: 'Devices & sessions', description: 'See and sign out of devices using your account.', status: null, icon: 'devices' },
  { section: 'security', title: 'Security & notifications', description: 'Lock this device and choose delivery alerts.', status: () => authStore.isBiometricEnabled ? 'Device lock on' : 'Device lock off', icon: 'settings' },
  { section: 'locations', title: 'Locations & saved places', description: 'Manage trusted delivery and drop-off locations.', status: null, icon: 'pin' },
  { section: 'refunds', title: 'Refund bank details', description: 'Respond to a bank-details request only when a refund needs it.', status: null, icon: 'bank' },
];

const accountGroups = computed(() => [
  {
    id: 'profile-verification',
    title: 'Profile & verification',
    description: 'Your personal details and verification status.',
    pages: accountPages.filter(page => ['profile', 'email', 'phone', 'identity'].includes(page.section)),
  },
  {
    id: 'security-devices',
    title: 'Security & devices',
    description: 'Manage sign-in sessions, device lock, and alerts.',
    pages: accountPages.filter(page => ['devices', 'security'].includes(page.section)),
  },
  {
    id: 'delivery-details',
    title: 'Delivery details',
    description: 'Saved places and refund requests.',
    pages: accountPages.filter(page => ['locations', 'refunds'].includes(page.section)),
  },
  {
    id: 'more',
    title: 'More',
    description: 'Appearance, notifications, and support.',
    pages: [
      authStore.isRider
        ? { name: 'rider-home', title: 'Rider portal', description: 'Manage availability and assigned pickups.', icon: 'devices' }
        : { name: 'rider-apply', title: 'Become a rider', description: 'Apply to collect and deliver goods with Pikit.', icon: 'devices' },
      { name: 'settings', title: 'Appearance settings', description: 'Choose Light, Night, or Device mode.', icon: 'settings' },
      { name: 'notifications', title: 'Notifications', description: 'Read delivery and account updates.', icon: 'notifications' },
      { name: 'help-center', title: 'Help & contact', description: 'Get assistance with your account or deliveries.', icon: 'help' },
      { name: 'legal-page', params: { page: 'terms' }, title: 'Terms of service', description: 'Review Pikit’s terms of service.', icon: 'document' },
      { name: 'legal-page', params: { page: 'privacy' }, title: 'Privacy policy', description: 'Learn how Pikit handles your information.', icon: 'privacy' },
    ],
  },
]);

function openSection(section) {
  router.push({ name: 'account-section', params: { section } });
}

function openPage(page) {
  if (page.section) {
    openSection(page.section);
    return;
  }

  router.push({ name: page.name, params: page.params || {} });
}

async function signOut() {
  const confirmed = await actionNotices.confirm({
    title: 'Sign out?',
    message: 'Are you sure you want to continue?',
    primaryLabel: 'Sign out',
    secondaryLabel: 'Cancel',
  });
  if (!confirmed) return;

  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Signing out',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    await authStore.logout();
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Signed out',
      message: 'You have signed out.',
    });
    await router.replace({ name: 'login' });
  } catch (error) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not sign out',
      message: error.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        signOut();
      },
    });
  }
}

async function deactivateAccount() {
  if (isOffline.value || isDeactivating.value) return;
  const confirmed = await actionNotices.confirm({
    title: 'Deactivate account?',
    message: 'Are you sure you want to continue?',
    primaryLabel: 'Deactivate',
    secondaryLabel: 'Cancel',
  });
  if (!confirmed) return;

  isDeactivating.value = true;
  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Processing request',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    await authStore.deactivateAccount();
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Request complete',
      message: 'Your request has been completed.',
    });
    await router.replace({ name: 'login' });
  } catch (error) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not complete request',
      message: error.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        deactivateAccount();
      },
    });
  } finally {
    isDeactivating.value = false;
  }
}

function pageNeedsAction(section) {
  const user = authStore.user;
  if (!user) return false;

  return ({
    profile: !user.is_profile_complete,
    email: !user.is_email_verified,
    identity: user.kyc_status !== 'approved',
    refunds: user.open_refund_details_requests_count > 0,
  })[section] || false;
}

function groupNeedsAction(group) {
  if (group.id === 'more') return notificationsStore.unreadCount > 0;
  return group.pages.some(page => pageNeedsAction(page.section));
}

function groupActionLabel(group) {
  if (group.id === 'more') return `${notificationsStore.unreadCount} unread`;
  return 'Needs attention';
}

async function loadProfile() {
  isOffline.value = !navigator.onLine;
  hasError.value = false;
  errorMessage.value = '';
  if (isOffline.value) {
    isLoading.value = false;
    return;
  }

  isLoading.value = true;
  try {
    await authStore.fetchUser();
  } catch (error) {
    hasError.value = true;
    errorMessage.value = error.message || 'Failed to load your account.';
  } finally {
    isLoading.value = false;
    await nextTick();
    observeScrollCards();
  }
}

function observeScrollCards() {
  scrollObserver?.disconnect();
  const targets = document.querySelectorAll('[data-scroll-reveal]');
  if (!('IntersectionObserver' in window)) return;

  scrollObserver = new IntersectionObserver((entries, observer) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.remove('account-reveal-pending');
        entry.target.classList.add('account-reveal-visible');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08 });

  targets.forEach((target) => {
    target.classList.remove('account-reveal-visible');
    target.classList.add('account-reveal-pending');
    scrollObserver.observe(target);
  });
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) loadProfile();
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadProfile();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
  scrollObserver?.disconnect();
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 dark:bg-slate-950">
    <main class="space-y-4 px-4 py-5">
      <OfflineState
        v-if="isOffline && !authStore.user"
        title="Account unavailable offline"
        message="Reconnect to load your account details."
        @retry="loadProfile"
      />
      <LoadingState v-else-if="isLoading" message="Loading your account..." variant="account" />
      <ErrorState v-else-if="hasError" :message="errorMessage" @retry="loadProfile" />
      <EmptyState
        v-else-if="!authStore.user"
        title="Account details unavailable"
        description="Sign in again to view your account."
        action-label="Return to sign in"
        @action="router.replace({ name: 'login' })"
      />

      <template v-else>
        <div v-if="isOffline" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
          You are offline. Saved account information is shown; account changes need a connection.
        </div>

        <section data-scroll-reveal class="account-card-motion overflow-hidden rounded-3xl border border-emerald-100 bg-white shadow-md dark:border-emerald-900/60 dark:bg-slate-900">
          <div class="bg-gradient-to-br from-emerald-50 via-white to-slate-50 p-4 dark:from-emerald-950/40 dark:via-slate-900 dark:to-slate-900 sm:p-5">
            <div class="flex items-center gap-4">
              <img
                v-if="authStore.user.avatar_url"
                :src="authStore.user.avatar_url"
                alt=""
                class="h-16 w-16 shrink-0 rounded-2xl border-2 border-white object-cover shadow-md dark:border-slate-700 sm:h-20 sm:w-20"
              >
              <div v-else class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl bg-emerald-800 text-white shadow-md dark:bg-emerald-300 dark:text-emerald-950 sm:h-20 sm:w-20" aria-hidden="true">
                <svg class="h-8 w-8 sm:h-10 sm:w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                  <circle cx="12" cy="8" r="3.5" stroke-width="1.8" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 20a7 7 0 0114 0" />
                </svg>
              </div>
              <div class="min-w-0 flex-1">
                <h1 class="break-words text-lg font-bold leading-tight text-slate-950 dark:text-white">{{ authStore.user.name || 'Your account' }}</h1>
                <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ authStore.user.email }}</p>
              </div>
            </div>
          </div>

          <div class="border-t border-slate-100 p-4 dark:border-slate-800">
            <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
              <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 3v3m8-3v3M4 9h16M6 5h12a2 2 0 012 2v12H4V7a2 2 0 012-2z" />
              </svg>
              <span>Member since {{ joinedDate }}</span>
            </div>
            <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">App version {{ appVersion }}</p>
            <div class="mt-4 flex w-full flex-nowrap items-center justify-between gap-2">
              <span
                class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[9px] font-bold"
                :class="needsAction ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'"
              >
                <span class="status-indicator-dot h-1.5 w-1.5 rounded-full" :class="needsAction ? 'status-indicator-dot-attention' : 'status-indicator-dot-clear'" aria-hidden="true"></span>
                {{ needsAction ? 'Action needed' : 'All set' }}
              </span>
              <button
                type="button"
                class="account-card-motion inline-flex min-h-9 shrink-0 items-center gap-0.5 whitespace-nowrap rounded-md bg-emerald-800 px-2 py-1 text-[10px] font-bold text-white shadow-sm transition hover:bg-emerald-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 focus-visible:ring-offset-2 dark:bg-emerald-300 dark:text-emerald-950 dark:hover:bg-emerald-200"
                @click="openSection('profile')"
              >
                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 20h9M16.5 3.5a2.1 2.1 0 013 3L8 18l-4 1 1-4 11.5-11.5z" />
                </svg>
                Edit profile
              </button>
            </div>

            <div class="mt-4 rounded-2xl border border-slate-100 bg-slate-50/80 p-3 dark:border-slate-800 dark:bg-slate-800/50">
              <div class="mb-3">
                <h2 class="text-xs font-bold text-slate-800 dark:text-slate-100">Verification status</h2>
                <p class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">Quick access to your email, phone, and identity checks.</p>
              </div>
              <div class="grid grid-cols-3 gap-2">
                <button
                  type="button"
                  class="min-h-14 min-w-0 rounded-xl border border-white bg-white p-2 text-left shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-800 dark:hover:bg-emerald-950/40"
                  @click="openSection('email')"
                >
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Email</p>
                  <p class="mt-1 truncate text-xs font-bold" :class="authStore.user.is_email_verified ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                    {{ authStore.user.is_email_verified ? 'Verified' : 'Review' }}
                  </p>
                </button>
                <button
                  type="button"
                  class="min-h-14 min-w-0 rounded-xl border border-white bg-white p-2 text-left shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-800 dark:hover:bg-emerald-950/40"
                  @click="openSection('phone')"
                >
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Phone</p>
                  <p class="mt-1 truncate text-xs font-bold" :class="authStore.user.is_phone_verified ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
                    {{ authStore.user.is_phone_verified ? 'Verified' : 'Verify' }}
                  </p>
                </button>
                <button
                  type="button"
                  class="min-h-14 min-w-0 rounded-xl border border-white bg-white p-2 text-left shadow-sm transition hover:border-emerald-200 hover:bg-emerald-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-800 dark:hover:bg-emerald-950/40"
                  @click="openSection('identity')"
                >
                  <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Identity</p>
                  <p class="mt-1 truncate text-xs font-bold" :class="authStore.user.kyc_status === 'approved' ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">{{ kycLabel }}</p>
                </button>
              </div>
            </div>
          </div>
        </section>

        <section data-scroll-reveal class="space-y-3" aria-labelledby="account-settings-heading">
          <div class="px-1">
            <h2 id="account-settings-heading" class="text-sm font-bold text-slate-900 dark:text-slate-100">Manage your account</h2>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Open a section to update your details and preferences.</p>
          </div>
          <details
            v-for="group in accountGroups"
            :key="group.id"
            class="group account-card-motion overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900"
          >
            <summary class="flex min-h-16 cursor-pointer list-none items-center gap-3 px-4 py-3 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-emerald-600 [&::-webkit-details-marker]:hidden">
              <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300" aria-hidden="true">
                <svg v-if="group.id === 'profile-verification'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0M19 3l2 1v2c0 2-1.1 3.3-2.5 4" /></svg>
                <svg v-else-if="group.id === 'security-devices'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4" /></svg>
                <svg v-else-if="group.id === 'delivery-details'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1114 0z" /><circle cx="12" cy="10" r="2" /></svg>
                <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16M4 12h16M4 17h16" /><circle cx="8" cy="7" r="1" fill="currentColor" /><circle cx="16" cy="12" r="1" fill="currentColor" /><circle cx="10" cy="17" r="1" fill="currentColor" /></svg>
              </span>
              <span class="min-w-0 flex-1">
                <span class="block text-sm font-bold text-slate-900 dark:text-slate-100">{{ group.title }}</span>
                <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">{{ group.description }}</span>
              </span>
              <span
                v-if="groupNeedsAction(group)"
                class="shrink-0 rounded-full bg-rose-50 px-2 py-1 text-[9px] font-bold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300"
              >{{ groupActionLabel(group) }}</span>
              <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6" />
              </svg>
            </summary>
            <div class="space-y-1 border-t border-slate-100 px-3 py-2 dark:border-slate-800">
              <button
                v-for="page in group.pages"
                :key="page.section || `${page.name}-${page.params?.page || ''}`"
                type="button"
                class="account-card-motion flex min-h-14 w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition hover:bg-slate-50 dark:hover:bg-slate-800"
                @click="openPage(page)"
              >
                <span
                  class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                  aria-hidden="true"
                >
                  <svg v-if="page.icon === 'person'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21a7 7 0 0114 0H5z" /></svg>
                  <svg v-else-if="page.icon === 'mail'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7l9 6 9-6M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z" /></svg>
                  <svg v-else-if="page.icon === 'phone'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3h4l2 5-3 2a15 15 0 006 6l2-3 5 2v4a2 2 0 01-2 2A16 16 0 013 5a2 2 0 012-2z" /></svg>
                  <svg v-else-if="page.icon === 'shield'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l8 3v5c0 5-3.4 8.5-8 10-4.6-1.5-8-5-8-10V6l8-3z" /></svg>
                  <svg v-else-if="page.icon === 'devices'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5h16v11H4zM8 20h8m-4-4v4m9-7h2v5h-2z" /></svg>
                  <svg v-else-if="page.icon === 'pin'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1114 0z" /><circle cx="12" cy="10" r="2" /></svg>
                  <svg v-else-if="page.icon === 'bank'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9l9-6 9 6M5 10v8m5-8v8m4-8v8m5-8v8M3 21h18M2 18h20" /></svg>
                  <svg v-else-if="page.icon === 'notifications'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4.5-5.8V4a1.5 1.5 0 00-3 0v1.2A6 6 0 006 11v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0" /></svg>
                  <svg v-else-if="page.icon === 'help'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.25 9a3.75 3.75 0 117.12 1.68c-.57 1.11-1.87 1.57-2.62 2.46-.38.45-.5.83-.5 1.36M12 17.25h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                  <svg v-else-if="page.icon === 'privacy'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l7 3v5c0 4.5-2.9 8.5-7 10-4.1-1.5-7-5.5-7-10V6l7-3zm-2 6h3a2 2 0 010 4h-3V9zm0 4v3h3" /></svg>
                  <svg v-else-if="page.icon === 'document'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4h7l4 4v12H7a2 2 0 01-2-2V6a2 2 0 012-2zm7 0v5h5M9 13h6m-6 4h6" /></svg>
                  <svg v-else class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8a4 4 0 100 8 4 4 0 000-8zm8 4a8 8 0 01-.1 1.3l1.5 1.2-1.5 2.6-1.8-.7a8 8 0 01-2.2 1.3l-.3 1.9h-3l-.3-1.9a8 8 0 01-2.2-1.3l-1.8.7-1.5-2.6 1.5-1.2a8 8 0 010-2.6L6.8 9.5l1.5-2.6 1.8.7a8 8 0 012.2-1.3l.3-1.9h3l.3 1.9a8 8 0 012.2 1.3l1.8-.7 1.5 2.6-1.5 1.2A8 8 0 0120 12z" /></svg>
                </span>
                <span class="min-w-0 flex-1">
                  <span
                    class="block text-sm font-semibold text-slate-800 dark:text-slate-100"
                  >{{ page.title }}</span>
                  <span
                    class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400"
                  >{{ page.description }}</span>
                </span>
                <span
                  v-if="page.section && ['profile', 'email', 'phone', 'identity', 'refunds'].includes(page.section) && pageNeedsAction(page.section)"
                  class="status-indicator-dot h-2.5 w-2.5 shrink-0 rounded-full"
                  aria-label="Action needed"
                ></span>
                <span v-else-if="page.name === 'notifications' && notificationsStore.unreadCount > 0" class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-700 dark:bg-rose-950 dark:text-rose-300">
                  {{ notificationsStore.unreadCount }}
                </span>
                <span v-else-if="page.status" class="max-w-24 truncate rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ page.status() }}</span>
                <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6" /></svg>
              </button>
            </div>
          </details>
        </section>

        <section data-scroll-reveal class="space-y-3" aria-labelledby="account-actions-heading">
          <div class="px-1">
            <h2 id="account-actions-heading" class="text-sm font-bold text-slate-900 dark:text-slate-100">Account actions</h2>
            <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Manage access to your account on this device.</p>
          </div>
          <button
            type="button"
            class="flex min-h-14 w-full items-center gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800"
            @click="signOut"
          >
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200" aria-hidden="true">
              <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" /></svg>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-slate-800 dark:text-slate-100">Sign out</span>
              <span class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400">Sign out of this account on this device.</span>
            </span>
            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6" /></svg>
          </button>
        </section>

        <section v-if="authStore.user.role === 'customer'" data-scroll-reveal class="space-y-2 rounded-2xl border border-rose-100 bg-rose-50/50 p-4 dark:border-rose-900/60 dark:bg-rose-950/20" aria-labelledby="account-deactivation-heading">
          <h2 id="account-deactivation-heading" class="text-sm font-bold text-rose-900 dark:text-rose-200">Deactivate account</h2>
          <button
            type="button"
            class="flex min-h-12 w-full items-center gap-3 rounded-xl border border-rose-200 bg-white px-3 py-2.5 text-left transition hover:bg-rose-50 disabled:cursor-not-allowed disabled:opacity-60 dark:border-rose-900 dark:bg-slate-900 dark:hover:bg-rose-950/40"
            :disabled="isOffline || isDeactivating"
            @click="deactivateAccount"
          >
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300" aria-hidden="true">
              <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M10 11v6m4-6v6M5 7l1 13h12l1-13M9 7V4h6v3" /></svg>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-semibold text-rose-800 dark:text-rose-200">{{ isDeactivating ? 'Deactivating…' : 'Deactivate account' }}</span>
            </span>
          </button>
        </section>
      </template>
    </main>
  </div>
</template>
