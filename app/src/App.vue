<template>
  <div class="min-h-screen bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <AppNavigation v-if="route.meta.appShell" />
    <div :class="{ 'app-shell-content': route.meta.appShell }">
      <router-view />
    </div>
    <ActionNoticeHost />
    <Transition name="pikit-splash-fade">
      <SplashIntro v-if="showSplashIntro" />
    </Transition>
  </div>
</template>

<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AppNavigation from './components/navigation/AppNavigation.vue';
import ActionNoticeHost from './components/common/ActionNoticeHost.vue';
import SplashIntro from './components/common/SplashIntro.vue';
import { reportAppInstallation } from './services/appInstallation';
import { initializePushNotifications } from './services/pushNotifications';
import { useAuthStore } from './stores/auth';
import { useNotificationsStore } from './stores/notifications';
import { useThemeStore } from './stores/theme';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const notificationsStore = useNotificationsStore();
const showSplashIntro = ref(true);
useThemeStore().initialize();
const editableControlSelector = 'input:not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="hidden"]), textarea, select, [contenteditable]:not([contenteditable="false"]), gmp-place-autocomplete';
let focusScrollTimeout = null;
let focusOutTimeout = null;
let viewportHeightAtRest = window.visualViewport?.height || window.innerHeight;
let keyboardViewportShrunk = false;

function isEditableControl(target) {
  return target instanceof HTMLElement && target.matches(editableControlSelector);
}

function scrollFocusedControlIntoView(behavior = 'auto') {
  const control = document.activeElement;
  if (!isEditableControl(control)) return;

  const viewport = window.visualViewport;
  const viewportTop = viewport?.offsetTop || 0;
  const viewportBottom = viewportTop + (viewport?.height || window.innerHeight);
  const stickyHeader = document.querySelector('header.sticky');
  const headerBottom = stickyHeader?.getBoundingClientRect().bottom || viewportTop;
  const visibleTop = Math.max(viewportTop + 12, headerBottom + 12);
  const visibleBottom = viewportBottom - 32;
  const bounds = control.getBoundingClientRect();

  let scrollBy = 0;
  if (bounds.height > visibleBottom - visibleTop || bounds.top < visibleTop) {
    scrollBy = bounds.top - visibleTop;
  } else if (bounds.bottom > visibleBottom) {
    scrollBy = bounds.bottom - visibleBottom;
  }

  if (scrollBy) {
    window.scrollBy({ top: scrollBy, behavior });
  }
}

function handleEditableFocus(event) {
  if (!isEditableControl(event.target)) return;

  window.clearTimeout(focusOutTimeout);
  viewportHeightAtRest = Math.max(viewportHeightAtRest, window.visualViewport?.height || window.innerHeight);
  document.documentElement.classList.add('pikit-keyboard-open');
  window.requestAnimationFrame(() => scrollFocusedControlIntoView('smooth'));
  focusScrollTimeout = window.setTimeout(() => scrollFocusedControlIntoView('auto'), 300);
}

function handleEditableBlur() {
  window.clearTimeout(focusScrollTimeout);
  focusOutTimeout = window.setTimeout(() => {
    if (!isEditableControl(document.activeElement)) {
      document.documentElement.classList.remove('pikit-keyboard-open');
    }
  }, 100);
}

function handleKeyboardViewportResize() {
  const currentHeight = window.visualViewport?.height || window.innerHeight;
  const controlIsFocused = isEditableControl(document.activeElement);

  if (controlIsFocused && currentHeight < viewportHeightAtRest - 120) {
    keyboardViewportShrunk = true;
    document.documentElement.classList.add('pikit-keyboard-open');
  } else if (keyboardViewportShrunk && currentHeight >= viewportHeightAtRest - 80) {
    keyboardViewportShrunk = false;
    viewportHeightAtRest = currentHeight;
    document.documentElement.classList.remove('pikit-keyboard-open');
  } else if (!controlIsFocused && !keyboardViewportShrunk) {
    viewportHeightAtRest = currentHeight;
    document.documentElement.classList.remove('pikit-keyboard-open');
  }

  if (document.documentElement.classList.contains('pikit-keyboard-open')) {
    window.requestAnimationFrame(() => scrollFocusedControlIntoView('auto'));
  }
}

async function openPushNotification(data) {
  await router.isReady();
  if (data.job_id) {
    await router.push({ name: authStore.isRider ? 'rider-job-detail' : 'job-detail', params: { id: data.job_id } });
  } else if (data.section) {
    await router.push({ name: 'account-section', params: { section: data.section } });
  } else {
    await router.push({ name: 'notifications' });
  }

  if (data.notification_id) {
    await notificationsStore.markAsRead(data.notification_id);
  }
}

watch(() => authStore.isAuthenticated, (isAuthenticated) => {
  if (!isAuthenticated) return;

  initializePushNotifications({
    onNotificationReceived: () => {
      notificationsStore.fetchNotifications();
    },
    onNotificationAction: (data) => {
      openPushNotification(data).catch((error) => {
        console.error('Could not open the selected push notification.', error);
      });
    },
    onRegistrationError: (error) => {
      console.error('Could not register this device for push notifications.', error);
    },
  }).catch((error) => {
    console.error('Could not initialize push notifications.', error);
  });
}, { immediate: true });

function reportInstallation() {
  reportAppInstallation().catch((error) => {
    console.error('Could not report this app installation to the API.', error);
  });
}

onMounted(async () => {
  document.addEventListener('focusin', handleEditableFocus);
  document.addEventListener('focusout', handleEditableBlur);
  window.addEventListener('resize', handleKeyboardViewportResize);
  window.visualViewport?.addEventListener('resize', handleKeyboardViewportResize);
  reportInstallation();
  window.addEventListener('online', reportInstallation);

  try {
    await router.isReady();
  } catch (error) {
    console.error('Initial navigation failed while the splash intro was showing.', error);
  }

  showSplashIntro.value = false;
});

onUnmounted(() => {
  document.removeEventListener('focusin', handleEditableFocus);
  document.removeEventListener('focusout', handleEditableBlur);
  window.removeEventListener('resize', handleKeyboardViewportResize);
  window.visualViewport?.removeEventListener('resize', handleKeyboardViewportResize);
  window.removeEventListener('online', reportInstallation);
  window.clearTimeout(focusScrollTimeout);
  window.clearTimeout(focusOutTimeout);
  document.documentElement.classList.remove('pikit-keyboard-open');
});
</script>

<style>
.pikit-splash-fade-leave-active {
  will-change: opacity;
  transition: opacity 320ms cubic-bezier(0.22, 1, 0.36, 1);
}

.pikit-splash-fade-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .pikit-splash-fade-leave-active {
    transition: none;
  }
}
</style>
