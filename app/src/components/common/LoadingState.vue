<script setup>
defineProps({
  message: {
    type: String,
    default: 'Loading...'
  },
  variant: {
    type: String,
    default: 'content'
  }
});
</script>

<template>
  <div class="w-full space-y-4" role="status" aria-live="polite" aria-busy="true">
    <span class="sr-only">{{ message }}</span>

    <template v-if="variant === 'home'">
      <div class="flex items-center justify-between gap-3">
        <div class="loading-skeleton-block h-5 w-36 rounded-lg bg-slate-200 dark:bg-slate-800"></div>
        <div class="loading-skeleton-block h-8 w-20 rounded-full bg-slate-200 dark:bg-slate-800"></div>
      </div>
      <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0 flex-1 space-y-2">
            <div class="loading-skeleton-block h-3 w-24 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-5 w-40 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
          </div>
          <div class="loading-skeleton-block h-6 w-28 max-w-[45%] rounded-full bg-slate-200 dark:bg-slate-800"></div>
        </div>
        <div class="mt-4 space-y-3 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/80">
          <div class="loading-skeleton-block h-4 w-3/4 rounded bg-slate-200 dark:bg-slate-700"></div>
          <div class="loading-skeleton-block h-4 w-2/3 rounded bg-slate-200 dark:bg-slate-700"></div>
        </div>
        <div class="mt-4 flex justify-between border-t border-slate-100 pt-3 dark:border-slate-800">
          <div class="loading-skeleton-block h-4 w-24 rounded bg-slate-200 dark:bg-slate-800"></div>
          <div class="loading-skeleton-block h-4 w-20 rounded bg-slate-200 dark:bg-slate-800"></div>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'list'">
      <div v-for="item in 3" :key="item" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0 flex-1 space-y-2">
            <div class="loading-skeleton-block h-3 w-24 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-5 w-40 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
          </div>
          <div class="loading-skeleton-block h-6 w-24 max-w-[40%] rounded-full bg-slate-200 dark:bg-slate-800"></div>
        </div>
        <div class="mt-4 loading-skeleton-block h-3 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></div>
      </div>
    </template>

    <template v-else-if="variant === 'detail'">
      <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between">
          <div class="loading-skeleton-block h-4 w-20 rounded bg-slate-200 dark:bg-slate-800"></div>
          <div class="loading-skeleton-block h-6 w-28 rounded-full bg-slate-200 dark:bg-slate-800"></div>
        </div>
        <div class="mt-5 loading-skeleton-block h-6 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></div>
        <div class="mt-3 loading-skeleton-block h-4 w-full rounded bg-slate-200 dark:bg-slate-800"></div>
        <div class="mt-2 loading-skeleton-block h-4 w-3/4 rounded bg-slate-200 dark:bg-slate-800"></div>
      </div>
      <div class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="loading-skeleton-block h-5 w-36 rounded bg-slate-200 dark:bg-slate-800"></div>
        <div v-for="item in 3" :key="item" class="flex items-center gap-3">
          <div class="loading-skeleton-block h-8 w-8 shrink-0 rounded-full bg-slate-200 dark:bg-slate-800"></div>
          <div class="flex-1 space-y-2">
            <div class="loading-skeleton-block h-4 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-3 w-1/2 rounded bg-slate-200 dark:bg-slate-800"></div>
          </div>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'form'">
      <div class="space-y-5 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div v-for="item in 4" :key="item" class="space-y-2">
          <div class="loading-skeleton-block h-4 w-28 rounded bg-slate-200 dark:bg-slate-800"></div>
          <div class="loading-skeleton-block h-12 w-full rounded-xl bg-slate-100 dark:bg-slate-800"></div>
        </div>
        <div class="loading-skeleton-block h-40 w-full rounded-xl bg-slate-100 dark:bg-slate-800"></div>
      </div>
    </template>

    <template v-else-if="variant === 'account'">
      <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center gap-3">
          <div class="loading-skeleton-block h-14 w-14 shrink-0 rounded-full bg-slate-200 dark:bg-slate-800"></div>
          <div class="flex-1 space-y-2">
            <div class="loading-skeleton-block h-5 w-36 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-4 w-44 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
          </div>
        </div>
        <div class="mt-5 grid grid-cols-3 gap-2">
          <div v-for="item in 3" :key="item" class="loading-skeleton-block h-16 rounded-xl bg-slate-100 dark:bg-slate-800"></div>
        </div>
      </div>
      <div v-for="item in 4" :key="`group-${item}`" class="loading-skeleton-block h-16 rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"></div>
    </template>

    <template v-else-if="variant === 'profile'">
      <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center gap-3">
          <div class="loading-skeleton-block h-16 w-16 shrink-0 rounded-full bg-slate-200 dark:bg-slate-800"></div>
          <div class="flex-1 space-y-2">
            <div class="loading-skeleton-block h-5 w-36 max-w-full rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-4 w-24 rounded bg-slate-200 dark:bg-slate-800"></div>
          </div>
        </div>
        <div class="mt-6 space-y-5">
          <div v-for="item in 4" :key="item" class="space-y-2">
            <div class="loading-skeleton-block h-4 w-28 rounded bg-slate-200 dark:bg-slate-800"></div>
            <div class="loading-skeleton-block h-12 w-full rounded-xl bg-slate-100 dark:bg-slate-800"></div>
          </div>
        </div>
      </div>
    </template>

    <template v-else-if="variant === 'notifications'">
      <div v-for="item in 4" :key="item" class="flex gap-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="loading-skeleton-block h-10 w-10 shrink-0 rounded-xl bg-slate-200 dark:bg-slate-800"></div>
        <div class="flex-1 space-y-2">
          <div class="loading-skeleton-block h-4 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></div>
          <div class="loading-skeleton-block h-3 w-full rounded bg-slate-200 dark:bg-slate-800"></div>
          <div class="loading-skeleton-block h-3 w-1/3 rounded bg-slate-200 dark:bg-slate-800"></div>
        </div>
      </div>
    </template>

    <template v-else>
      <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="loading-skeleton-block h-6 w-2/3 rounded bg-slate-200 dark:bg-slate-800"></div>
        <div class="mt-5 space-y-3">
          <div v-for="item in 5" :key="item" class="space-y-2">
            <div class="loading-skeleton-block h-4 w-full rounded bg-slate-100 dark:bg-slate-800"></div>
            <div v-if="item % 2" class="loading-skeleton-block h-4 w-4/5 rounded bg-slate-100 dark:bg-slate-800"></div>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
