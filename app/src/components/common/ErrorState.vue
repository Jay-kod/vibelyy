<template>
  <div class="flex flex-col items-center justify-center p-8 text-center min-h-[220px]">
    <div class="w-14 h-14 bg-red-50 text-red-500 rounded-full flex items-center justify-center mb-4 dark:bg-red-950/50 dark:text-red-300">
      <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
      </svg>
    </div>
    <h3 class="text-base font-semibold text-gray-800 mb-1 dark:text-gray-100">{{ title || 'Something went wrong' }}</h3>
    <p class="text-xs text-gray-500 max-w-xs mb-4 dark:text-gray-400">{{ message || 'An error occurred while loading this screen.' }}</p>
    <button
      v-if="showRetry"
      @click="$emit('retry')"
      class="inline-flex items-center px-4 py-2 text-sm font-medium rounded-lg text-white bg-primary-500 hover:bg-primary-600 active:bg-primary-700 transition"
    >
      {{ retryLabel || 'Try Again' }}
    </button>
  </div>
</template>

<script setup>
defineProps({
  title: {
    type: String,
    default: 'Something went wrong'
  },
  message: {
    type: String,
    default: ''
  },
  showRetry: {
    type: Boolean,
    default: true
  },
  retryLabel: {
    type: String,
    default: 'Try Again'
  }
});

defineEmits(['retry']);
</script>
