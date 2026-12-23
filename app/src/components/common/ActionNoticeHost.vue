<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useActionNoticesStore } from '../../stores/actionNotices';

const actionNotices = useActionNoticesStore();
const pendingNotice = computed(() => actionNotices.notices.find(notice => notice.status === 'pending') || null);
const toastNotices = computed(() => actionNotices.notices.filter(notice => notice.status !== 'pending'));
const prompt = ref(null);
const firstPromptButton = ref(null);

watch(() => pendingNotice.value?.id, async (id) => {
  if (!id) return;
  await nextTick();
  firstPromptButton.value?.focus();
});

function cardClasses(status) {
  return {
    pending: 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/90 dark:text-amber-100',
    running: 'border-sky-200 bg-sky-50 text-sky-950 dark:border-sky-900 dark:bg-sky-950/90 dark:text-sky-100',
    success: 'border-emerald-200 bg-emerald-50 text-emerald-950 dark:border-emerald-900 dark:bg-emerald-950/90 dark:text-emerald-100',
    failure: 'border-rose-200 bg-rose-50 text-rose-950 dark:border-rose-900 dark:bg-rose-950/90 dark:text-rose-100',
    warning: 'border-amber-200 bg-amber-50 text-amber-950 dark:border-amber-900 dark:bg-amber-950/90 dark:text-amber-100',
    info: 'border-blue-200 bg-blue-50 text-blue-950 dark:border-blue-900 dark:bg-blue-950/90 dark:text-blue-100',
    cancelled: 'border-slate-200 bg-slate-50 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100',
  }[status] || 'border-slate-200 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
}

function iconClasses(status) {
  return {
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
    running: 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-200',
    success: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200',
    failure: 'bg-rose-100 text-rose-800 dark:bg-rose-900 dark:text-rose-200',
    warning: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-200',
    info: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-200',
    cancelled: 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-200',
  }[status] || 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200';
}

function primaryButtonClasses(status) {
  return {
    pending: 'bg-amber-700 text-white hover:bg-amber-800 focus-visible:ring-amber-600',
    running: 'bg-sky-700 text-white hover:bg-sky-800 focus-visible:ring-sky-600',
    success: 'bg-emerald-700 text-white hover:bg-emerald-800 focus-visible:ring-emerald-600',
    failure: 'bg-rose-700 text-white hover:bg-rose-800 focus-visible:ring-rose-600',
    warning: 'bg-amber-700 text-white hover:bg-amber-800 focus-visible:ring-amber-600',
    info: 'bg-blue-700 text-white hover:bg-blue-800 focus-visible:ring-blue-600',
    cancelled: 'bg-slate-700 text-white hover:bg-slate-800 focus-visible:ring-slate-600',
  }[status] || 'bg-slate-800 text-white hover:bg-slate-900 focus-visible:ring-slate-600';
}

function handlePromptKeydown(event) {
  if (event.key === 'Escape') {
    event.preventDefault();
    actionNotices.runAction(pendingNotice.value.id, 'secondary');
    return;
  }

  if (event.key !== 'Tab') return;
  const buttons = prompt.value?.querySelectorAll('button:not(:disabled)');
  if (!buttons?.length) return;
  const first = buttons[0];
  const last = buttons[buttons.length - 1];

  if (event.shiftKey && document.activeElement === first) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
}

onBeforeUnmount(() => {
  if (pendingNotice.value) {
    actionNotices.runAction(pendingNotice.value.id, 'secondary');
  }
});
</script>

<template>
  <Transition name="action-prompt">
    <div
      v-if="pendingNotice"
      class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-950/50 p-4"
    >
      <article
        ref="prompt"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="`action-notice-title-${pendingNotice.id}`"
        :aria-describedby="`action-notice-message-${pendingNotice.id}`"
        class="w-full max-w-sm rounded-2xl border p-5 shadow-2xl"
        :class="cardClasses(pendingNotice.status)"
        @keydown="handlePromptKeydown"
      >
        <div class="flex items-start gap-3">
          <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" :class="iconClasses(pendingNotice.status)" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <div class="min-w-0 flex-1">
            <h2 :id="`action-notice-title-${pendingNotice.id}`" class="text-sm font-bold">{{ pendingNotice.title }}</h2>
            <p :id="`action-notice-message-${pendingNotice.id}`" class="mt-1 text-xs leading-relaxed opacity-80">{{ pendingNotice.message }}</p>
          </div>
        </div>
        <div class="mt-5 flex flex-row-reverse gap-2">
          <button
            type="button"
            class="min-h-11 flex-1 rounded-xl px-4 py-2.5 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
            :class="primaryButtonClasses(pendingNotice.status)"
            @click="actionNotices.runAction(pendingNotice.id, 'primary')"
          >{{ pendingNotice.primaryLabel }}</button>
          <button
            ref="firstPromptButton"
            type="button"
            class="min-h-11 flex-1 rounded-xl border border-current/20 bg-white/70 px-4 py-2.5 text-sm font-semibold text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900/70 dark:text-slate-100"
            @click="actionNotices.runAction(pendingNotice.id, 'secondary')"
          >{{ pendingNotice.secondaryLabel }}</button>
        </div>
      </article>
    </div>
  </Transition>

  <div class="pointer-events-none fixed inset-x-0 top-[calc(env(safe-area-inset-top)+4.5rem)] z-[120] mx-auto max-h-[calc(100dvh-7rem)] w-full max-w-lg overflow-y-auto px-4">
    <TransitionGroup name="action-toast" tag="div" class="flex flex-col gap-3">
      <article
        v-for="notice in toastNotices"
        :key="notice.id"
        :role="notice.status === 'failure' ? 'alert' : 'status'"
        :aria-live="notice.status === 'failure' ? 'assertive' : 'polite'"
        aria-atomic="true"
        class="pointer-events-auto rounded-2xl border p-4 shadow-xl backdrop-blur"
        :class="cardClasses(notice.status)"
      >
        <div class="flex items-start gap-3">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl" :class="iconClasses(notice.status)" aria-hidden="true">
            <svg v-if="notice.status === 'running'" class="h-5 w-5 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" /><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.4 0 0 5.4 0 12h4z" /></svg>
            <svg v-else-if="notice.status === 'success'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <svg v-else-if="notice.status === 'failure' || notice.status === 'warning' || notice.status === 'pending'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 8v4m0 4h.01M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <div class="min-w-0 flex-1">
            <p class="text-sm font-bold">{{ notice.title }}</p>
            <p class="mt-1 text-xs leading-relaxed opacity-80">{{ notice.message }}</p>
          </div>
          <button
            v-if="notice.dismissible"
            type="button"
            class="-mr-1 -mt-1 grid h-8 w-8 shrink-0 place-items-center rounded-lg opacity-70 transition hover:bg-black/5 hover:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:hover:bg-white/10"
            aria-label="Dismiss notification"
            @click="actionNotices.dismiss(notice.id)"
          >
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M4.22 4.22a.75.75 0 0 1 1.06 0L10 8.94l4.72-4.72a.75.75 0 1 1 1.06 1.06L11.06 10l4.72 4.72a.75.75 0 1 1-1.06 1.06L10 11.06l-4.72 4.72a.75.75 0 1 1-1.06-1.06L8.94 10 4.22 5.28a.75.75 0 0 1 0-1.06Z" /></svg>
          </button>
        </div>
        <div v-if="notice.primaryLabel || notice.secondaryLabel" class="mt-3 flex justify-end gap-2">
          <button
            v-if="notice.secondaryLabel"
            type="button"
            class="min-h-9 rounded-lg border border-current/20 bg-white/60 px-3 py-1.5 text-xs font-semibold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:bg-slate-900/50"
            @click="actionNotices.runAction(notice.id, 'secondary')"
          >{{ notice.secondaryLabel }}</button>
          <button
            v-if="notice.primaryLabel"
            type="button"
            class="min-h-9 rounded-lg px-3 py-1.5 text-xs font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2"
            :class="primaryButtonClasses(notice.status)"
            @click="actionNotices.runAction(notice.id, 'primary')"
          >{{ notice.primaryLabel }}</button>
        </div>
      </article>
    </TransitionGroup>
  </div>
</template>

<style scoped>
.action-prompt-enter-active,
.action-prompt-leave-active,
.action-toast-enter-active,
.action-toast-leave-active,
.action-toast-move {
  transition: opacity 180ms ease, transform 180ms ease;
}

.action-prompt-enter-from,
.action-prompt-leave-to,
.action-toast-enter-from,
.action-toast-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

.action-toast-leave-active {
  position: absolute;
  right: 1rem;
  left: 1rem;
}

@media (prefers-reduced-motion: reduce) {
  .action-prompt-enter-active,
  .action-prompt-leave-active,
  .action-toast-enter-active,
  .action-toast-leave-active,
  .action-toast-move {
    transition: none;
  }
}
</style>
