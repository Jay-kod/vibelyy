<template>
  <div class="screen-safe mx-auto flex max-w-md flex-col justify-between bg-gray-50 p-6 text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    <div class="pt-8">
      <img src="/pikit-mark.svg" alt="Pikit" class="mb-5 h-14 w-14 rounded-2xl shadow-md shadow-emerald-900/15">
      <h1 class="text-2xl font-extrabold tracking-tight">Choose a new password</h1>
      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Use at least 12 characters for your Pikit account.</p>
    </div>

    <div class="my-auto py-8">
      <div v-if="isOffline" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
        You are offline. Reconnect before resetting your password.
      </div>
      <div v-if="errorMessage" class="mb-4 rounded-xl border border-red-100 bg-red-50 p-4 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">
        {{ errorMessage }}
      </div>

      <form novalidate class="space-y-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900" @submit.prevent="resetPassword">
        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Email address
          <input v-model="email" type="email" autocomplete="email" required readonly class="mt-1.5 min-h-12 w-full rounded-xl border border-gray-200 bg-gray-100 px-3.5 py-3 text-sm dark:border-gray-700 dark:bg-gray-800">
        </label>
        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          New password
          <PasswordInput
            id="reset-password"
            v-model="password"
            autocomplete="new-password"
            :required="true"
            :minlength="12"
            :maxlength="255"
            aria-label="New password"
            class="mt-1.5"
          />
          <span
            v-if="passwordConfirmation"
            class="mt-1.5 flex items-center gap-1.5 text-[11px]"
            :class="passwordsMatch ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'"
            role="status"
          >
            <svg v-if="passwordsMatch" class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true">
              <path d="m3.5 8 3 3 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
            <svg v-else class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" aria-hidden="true">
              <path d="M8 3v6m0 3h.01" stroke-width="2" stroke-linecap="round" />
            </svg>
            {{ passwordsMatch ? 'Passwords match.' : 'Passwords do not match.' }}
          </span>
        </label>
        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Confirm new password
          <PasswordInput
            id="reset-password-confirmation"
            v-model="passwordConfirmation"
            autocomplete="new-password"
            :required="true"
            :minlength="12"
            :maxlength="255"
            aria-label="Confirm new password"
            class="mt-1.5"
          />
        </label>
        <div class="rounded-xl bg-gray-50 p-3 dark:bg-gray-800" aria-live="polite">
          <div class="flex items-center justify-between gap-3 text-[11px] font-semibold">
            <span class="text-gray-600 dark:text-gray-300">Password strength</span>
            <span :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">{{ passwordStrength }}%</span>
          </div>
          <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
            <div class="h-full rounded-full" :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'bg-emerald-600' : 'bg-amber-500'" :style="{ width: `${passwordStrength}%` }"></div>
          </div>
          <p class="mt-2 text-[10px] leading-relaxed text-gray-500 dark:text-gray-400">
            {{ passwordStrength === 100 ? 'All requirements met. Your password is at 100%.' : passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'Strong enough to reset your password.' : `Reach ${PASSWORD_STRENGTH_THRESHOLD}% by meeting four of the five requirements.` }}
          </p>
          <ul class="mt-3 grid gap-2 text-[11px]" aria-label="Password requirements">
            <li v-for="requirement in passwordRequirements" :key="requirement.id" class="flex items-center gap-2" :class="requirement.met ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-500 dark:text-gray-400'">
              <span class="grid h-4 w-4 shrink-0 place-items-center rounded-full border" :class="requirement.met ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-900'" aria-hidden="true">
                <svg v-if="requirement.met" class="h-2.5 w-2.5" viewBox="0 0 16 16" fill="none" stroke="currentColor">
                  <path d="m3.5 8 3 3 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
              </span>
              <span>{{ requirement.label }}</span>
            </li>
          </ul>
        </div>
        <button type="submit" :disabled="isLoading || isOffline || !token || !email || password.length < 12 || passwordStrength < PASSWORD_STRENGTH_THRESHOLD || !passwordsMatch" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50">
          {{ isLoading ? 'Resetting...' : 'Reset password' }}
        </button>
      </form>
    </div>

    <RouterLink :to="{ name: 'login' }" class="pb-2 text-center text-xs font-semibold text-gray-600 dark:text-gray-300">Back to sign in</RouterLink>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authService } from '../services/auth';
import PasswordInput from '../components/common/PasswordInput.vue';
import { getPasswordRequirements, getPasswordStrength, PASSWORD_STRENGTH_THRESHOLD } from '../utils/passwordStrength';

const route = useRoute();
const router = useRouter();
const token = ref(String(route.query.token || ''));
const email = ref(String(route.query.email || ''));
const password = ref('');
const passwordConfirmation = ref('');
const isLoading = ref(false);
const isOffline = ref(!navigator.onLine);
const errorMessage = ref('');
const passwordStrength = computed(() => getPasswordStrength(password.value));
const passwordRequirements = computed(() => getPasswordRequirements(password.value));
const passwordsMatch = computed(() =>
  password.value.length > 0
  && passwordConfirmation.value.length > 0
  && password.value === passwordConfirmation.value
);

function updateOnlineState() {
  isOffline.value = !navigator.onLine;
}

onMounted(() => {
  window.addEventListener('online', updateOnlineState);
  window.addEventListener('offline', updateOnlineState);
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineState);
  window.removeEventListener('offline', updateOnlineState);
});

async function resetPassword() {
  isLoading.value = true;
  errorMessage.value = '';
  try {
    await authService.resetPassword({
      email: email.value,
      token: token.value,
      password: password.value,
      passwordConfirmation: passwordConfirmation.value,
    });
    await router.replace({ name: 'login', query: { reset: '1' } });
  } catch (error) {
    errorMessage.value = error.message || 'Could not reset your password.';
  } finally {
    isLoading.value = false;
  }
}
</script>
