<script setup>
import { computed, ref } from 'vue';
import { useThemeStore } from '../stores/theme';

const themeStore = useThemeStore();
const errorMessage = ref('');
const nextMode = computed(() => ({
  Light: 'Night',
  Night: 'Device',
  Device: 'Light',
}[themeStore.mode]));
const appearanceDescription = computed(() => ({
  Light: 'A bright appearance, regardless of your device setting.',
  Night: 'A dark appearance, regardless of your device setting.',
  Device: 'Follows your device appearance and updates when it changes.',
}[themeStore.mode]));

function switchMode() {
  errorMessage.value = '';
  try {
    themeStore.cycleMode();
  } catch (error) {
    errorMessage.value = error.message || 'Could not change your appearance.';
  }
}
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 px-4 py-5 dark:bg-slate-950">
    <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Settings</h1>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Personalize how Pikit looks on this device.</p>

    <section class="mt-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
      <div class="flex items-start gap-3">
        <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364-.707-.707M6.343 6.343l-.707-.707m12.728 0-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
          </svg>
        </div>
        <div>
          <h2 class="text-base font-bold text-slate-900 dark:text-slate-100">Appearance</h2>
          <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ appearanceDescription }}</p>
        </div>
      </div>

      <div class="mt-5 flex items-center justify-between rounded-xl bg-slate-50 px-4 py-3 dark:bg-slate-800">
        <span class="text-sm font-medium text-slate-600 dark:text-slate-300">Current mode</span>
        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
          {{ themeStore.mode }}
        </span>
      </div>

      <button
        type="button"
        class="mt-4 min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:ring-offset-2 dark:focus:ring-offset-slate-900"
        @click="switchMode"
      >
        Switch to {{ nextMode }}
      </button>
      <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Modes cycle: Light → Night → Device.</p>
      <p v-if="errorMessage || themeStore.storageError" class="mt-3 text-xs font-medium text-rose-700 dark:text-rose-300" role="alert">
        {{ errorMessage || themeStore.storageError }}
      </p>
    </section>
  </div>
</template>
