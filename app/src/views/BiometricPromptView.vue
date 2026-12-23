<template>
  <div class="screen-safe bg-gray-50 text-gray-900 flex flex-col justify-between max-w-md mx-auto p-6 select-none dark:bg-gray-950 dark:text-gray-100">
    <!-- Header -->
    <div class="pt-8 text-center">
      <div class="w-20 h-20 mx-auto rounded-3xl bg-primary-50 flex items-center justify-center text-primary-500 mb-6 shadow-inner dark:bg-gray-800">
        <!-- Fingerprint icon -->
        <svg class="w-12 h-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 004.07 9m5.918 8.006A17.915 17.915 0 0112 19c.67 0 1.326-.05 1.967-.148" />
        </svg>
      </div>
      <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight dark:text-gray-100">Use fingerprint next time?</h1>
      <p class="text-xs text-gray-500 mt-2 max-w-xs mx-auto leading-relaxed dark:text-gray-400">
        Unlock Pikit instantly using your device's biometric sensor. You won't need to re-authenticate with Google each time.
      </p>
    </div>

    <!-- Security Note -->
    <div class="p-4 bg-white rounded-2xl border border-gray-100 shadow-sm text-left my-auto dark:bg-gray-900 dark:border-gray-800">
      <div class="flex items-start space-x-3">
        <svg class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
        </svg>
        <div>
          <h4 class="text-xs font-bold text-gray-900 dark:text-gray-100">Protected by Hardware Keystore</h4>
          <p class="text-[11px] text-gray-500 mt-0.5 leading-relaxed dark:text-gray-400">
            Your login token stays encrypted inside your phone. You can always change this later in Settings.
          </p>
        </div>
      </div>
    </div>

    <!-- Actions -->
    <div class="space-y-3 pb-2">
      <button
        @click="enableBiometric"
        :disabled="isLoading"
        class="w-full py-3.5 px-4 rounded-xl text-white font-bold text-sm bg-primary-500 hover:bg-primary-600 active:bg-primary-700 shadow-md shadow-primary-500/25 transition duration-150 flex items-center justify-center space-x-2"
      >
        <span>Enable Fingerprint</span>
      </button>

      <button
        @click="skipBiometric"
        :disabled="isLoading"
        class="w-full py-3.5 px-4 rounded-xl text-gray-600 font-bold text-sm bg-white hover:bg-gray-50 border border-gray-200 transition duration-150 dark:bg-gray-900 dark:hover:bg-gray-800 dark:border-gray-700 dark:text-gray-200"
      >
        <span>Not Now</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { authService } from '../services/auth';

const router = useRouter();
const authStore = useAuthStore();
const isLoading = ref(false);

async function enableBiometric() {
  isLoading.value = true;
  try {
    await authStore.enableBiometricLock();
  } catch (err) {
    console.warn('Biometric registration error or cancelled', err);
    authStore.setBiometricAsked(false);
  } finally {
    isLoading.value = false;
    router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
  }
}

function skipBiometric() {
  authStore.setBiometricAsked(false);
  router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
}
</script>
