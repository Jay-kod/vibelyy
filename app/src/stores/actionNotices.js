import { defineStore } from 'pinia';
import { ref } from 'vue';

const AUTO_DISMISS_STATUSES = new Set(['success', 'info', 'cancelled']);
const AUTO_DISMISS_DURATION = 4500;

let nextNoticeId = 0;

export const useActionNoticesStore = defineStore('actionNotices', () => {
  const notices = ref([]);
  const timers = new Map();
  const handlers = new Map();

  function clearTimer(id) {
    const timer = timers.get(id);
    if (timer) {
      clearTimeout(timer);
      timers.delete(id);
    }
  }

  function dismiss(id) {
    clearTimer(id);
    notices.value = notices.value.filter(notice => notice.id !== id);
    handlers.delete(id);
  }

  function scheduleDismiss(notice) {
    clearTimer(notice.id);
    if (notice.duration > 0) {
      timers.set(notice.id, setTimeout(() => dismiss(notice.id), notice.duration));
    }
  }

  function addNotice(options, customHandlers = {}) {
    const id = ++nextNoticeId;
    const status = options.status || 'info';
    const hasActions = !!(options.primaryLabel || options.secondaryLabel);
    const duration = options.duration ?? (
      AUTO_DISMISS_STATUSES.has(status) && !hasActions ? AUTO_DISMISS_DURATION : 0
    );
    const notice = {
      id,
      status,
      title: options.title || '',
      message: options.message || '',
      primaryLabel: options.primaryLabel || '',
      secondaryLabel: options.secondaryLabel || '',
      dismissible: options.dismissible ?? !['pending', 'running'].includes(status),
      duration,
    };

    notices.value.push(notice);
    handlers.set(id, {
      primary: customHandlers.primary || options.onPrimary,
      secondary: customHandlers.secondary || options.onSecondary,
    });
    scheduleDismiss(notice);

    return id;
  }

  function show(options) {
    return addNotice(options);
  }

  function confirm(options) {
    return new Promise((resolve) => {
      let id;
      let settled = false;
      const settle = (accepted) => {
        if (settled) return;
        settled = true;
        resolve(accepted);
        dismiss(id);
      };

      id = addNotice({
        status: 'pending',
        title: options.title || 'Confirm action',
        message: options.message || 'Would you like to continue?',
        primaryLabel: options.primaryLabel || 'Continue',
        secondaryLabel: options.secondaryLabel || 'Cancel',
        dismissible: false,
        duration: 0,
      }, {
        primary: () => settle(true),
        secondary: () => settle(false),
      });
    });
  }

  function update(id, changes) {
    const notice = notices.value.find(item => item.id === id);
    if (!notice) return false;

    clearTimer(id);
    const { onPrimary, onSecondary, ...displayChanges } = changes;
    const previousStatus = notice.status;
    Object.assign(notice, displayChanges);

    if ('onPrimary' in changes || 'onSecondary' in changes) {
      const currentHandlers = handlers.get(id) || {};
      if ('onPrimary' in changes) currentHandlers.primary = onPrimary;
      if ('onSecondary' in changes) currentHandlers.secondary = onSecondary;
      handlers.set(id, currentHandlers);
    }

    if (!('duration' in changes) && previousStatus !== notice.status) {
      const hasActions = !!(notice.primaryLabel || notice.secondaryLabel);
      notice.duration = AUTO_DISMISS_STATUSES.has(notice.status) && !hasActions
        ? AUTO_DISMISS_DURATION
        : 0;
    }
    scheduleDismiss(notice);

    return true;
  }

  async function runAction(id, action) {
    const handler = handlers.get(id)?.[action];
    if (!handler) {
      dismiss(id);
      return;
    }

    try {
      await handler();
    } catch (error) {
      update(id, {
        status: 'failure',
        title: 'Action could not be completed',
        message: error?.message || 'Please try again.',
        primaryLabel: '',
        secondaryLabel: 'Dismiss',
        dismissible: true,
        duration: 0,
        onPrimary: null,
        onSecondary: null,
      });
    }
  }

  return {
    notices,
    show,
    confirm,
    update,
    dismiss,
    runAction,
  };
});
