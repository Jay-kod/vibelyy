<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { useNotificationsStore } from '../stores/notifications';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const router = useRouter();
const authStore = useAuthStore();
const notificationsStore = useNotificationsStore();
const isOffline = ref(!navigator.onLine);
const hasLoaded = ref(false);
const hasLoadError = computed(() => !!notificationsStore.error && !hasLoaded.value);

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) refresh();
}

async function refresh() {
  hasLoaded.value = await notificationsStore.fetchNotifications();
}

async function openNotification(notification) {
  if (!notification.read_at) {
    const marked = await notificationsStore.markAsRead(notification.id);
    if (!marked) return;
  }

  if (notification.data?.job_id) {
    router.push({ name: authStore.isRider ? 'rider-job-detail' : 'job-detail', params: { id: notification.data.job_id } });
  } else if (notification.data?.section) {
    router.push({ name: 'account-section', params: { section: notification.data.section } });
  }
}

function formatDate(value) {
  if (!value) return '';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString();
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  refresh();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 dark:bg-slate-950">
    <main class="space-y-4 px-4 py-5">
      <header class="flex items-center justify-between gap-3">
        <div>
          <h1 class="text-lg font-bold text-slate-900 dark:text-slate-100">Notifications</h1>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            {{ notificationsStore.unreadCount === null ? 'Checking unread updates...' : `${notificationsStore.unreadCount} unread update${notificationsStore.unreadCount === 1 ? '' : 's'}` }}
          </p>
        </div>
        <button
          type="button"
          class="min-h-10 rounded-xl border border-slate-200 px-3 text-xs font-bold text-slate-700 transition-transform active:scale-95 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200"
          :disabled="!notificationsStore.unreadCount || isOffline"
          @click="notificationsStore.markAllAsRead()"
        >
          Mark all read
        </button>
      </header>

      <OfflineState
        v-if="isOffline && !notificationsStore.notifications.length"
        title="Notifications unavailable offline"
        message="Reconnect to load your latest updates."
        @retry="refresh"
      />
      <LoadingState v-else-if="notificationsStore.isLoading && !notificationsStore.notifications.length" message="Loading notifications..." variant="notifications" />
      <ErrorState
        v-else-if="hasLoadError"
        :message="notificationsStore.error"
        @retry="refresh"
      />
      <template v-else>
        <p v-if="isOffline" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
          Offline mode: showing saved notifications. Reading status cannot be changed until you reconnect.
        </p>
        <p v-if="notificationsStore.error" role="alert" class="rounded-xl bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700 dark:bg-rose-950/50 dark:text-rose-300">
          {{ notificationsStore.error }}
        </p>
        <EmptyState
          v-if="!notificationsStore.notifications.length"
          title="You're all caught up"
          description="Delivery and account updates will appear here."
        />
        <section v-else class="space-y-2" aria-label="Recent notifications">
          <button
            v-for="notification in notificationsStore.notifications"
            :key="notification.id"
            type="button"
            class="account-card-motion flex w-full items-start gap-3 rounded-2xl border px-4 py-4 text-left shadow-sm transition-colors"
            :class="notification.read_at
              ? 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900'
              : 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30'"
            :disabled="isOffline"
            @click="openNotification(notification)"
          >
            <span
              class="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full"
              :class="notification.read_at ? 'bg-slate-300 dark:bg-slate-600' : 'status-indicator-dot status-indicator-dot-attention'"
              aria-hidden="true"
            ></span>
            <span class="min-w-0 flex-1">
              <span class="block text-sm font-bold text-slate-900 dark:text-slate-100">{{ notification.title }}</span>
              <span class="mt-1 block text-xs leading-relaxed text-slate-600 dark:text-slate-300">{{ notification.body }}</span>
              <span class="mt-2 block text-[10px] text-slate-500 dark:text-slate-400">{{ formatDate(notification.created_at) }}</span>
            </span>
            <span v-if="notification.data?.job_id" class="text-[10px] font-bold text-emerald-700 dark:text-emerald-300">View</span>
          </button>
        </section>
      </template>
    </main>
  </div>
</template>
