<template>
  <div class="screen-safe bg-gray-50 text-gray-900 flex flex-col justify-between max-w-md mx-auto p-6 select-none dark:bg-gray-950 dark:text-gray-100">
    <!-- Top Step Header -->
    <div class="pt-6">
      <div class="flex items-center space-x-2 text-xs font-semibold text-primary-600 mb-2">
        <span class="w-5 h-5 rounded-full bg-primary-100 flex items-center justify-center text-primary-700 text-[10px]">1</span>
        <span>Profile Step</span>
      </div>
      <h1 class="text-2xl font-extrabold text-gray-900 tracking-tight dark:text-gray-100">What's your phone number?</h1>
      <p class="text-xs text-gray-500 mt-1 dark:text-gray-400">Riders use this to contact you when your goods are collected.</p>
    </div>

    <!-- Form Area -->
    <div class="my-auto py-6">
      <!-- User badge -->
      <div v-if="authStore.user" class="mb-6 p-3.5 bg-white rounded-xl border border-gray-100 flex items-center space-x-3 shadow-sm dark:bg-gray-900 dark:border-gray-800">
        <img
          v-if="authStore.user.avatar_url"
          :src="authStore.user.avatar_url"
          alt="Avatar"
          class="w-10 h-10 rounded-full border border-gray-100 object-cover dark:border-gray-700"
        />
        <div v-else class="w-10 h-10 rounded-full bg-primary-100 text-primary-700 font-bold flex items-center justify-center">
          {{ authStore.user.name?.charAt(0) || 'U' }}
        </div>
        <div>
          <p class="text-xs font-bold text-gray-900 dark:text-gray-100">{{ authStore.user.name }}</p>
          <p class="text-[11px] text-gray-500 dark:text-gray-400">{{ authStore.user.email }}</p>
        </div>
      </div>

      <!-- Phone Input -->
      <div class="space-y-4">
        <div>
          <label class="block text-xs font-bold text-gray-700 mb-1.5 dark:text-gray-300">Phone Number</label>
          <div class="relative">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-xs font-semibold text-gray-500 select-none dark:text-gray-400">
              +234
            </span>
            <input
              v-model="phone"
              type="tel"
              placeholder="801 234 5678"
              class="w-full pl-14 pr-4 py-3 bg-white border border-gray-200 rounded-xl text-sm font-semibold text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-transparent transition dark:bg-gray-900 dark:border-gray-700 dark:text-gray-100"
            />
          </div>
          <p v-if="phoneError" class="text-[11px] text-red-500 font-medium mt-1.5 dark:text-red-400">{{ phoneError }}</p>
        </div>
      </div>
    </div>

    <!-- Bottom Submit Button -->
    <div class="pb-2">
      <button
        @click="handleSubmit"
        :disabled="isLoading"
        class="w-full py-3.5 px-4 rounded-xl text-white font-bold text-sm bg-primary-500 hover:bg-primary-600 active:bg-primary-700 shadow-md shadow-primary-500/25 transition duration-150 flex items-center justify-center space-x-2 disabled:opacity-50 disabled:cursor-not-allowed"
      >
        <div v-if="isLoading" class="w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></div>
        <span>{{ isLoading ? 'Saving profile...' : 'Continue' }}</span>
      </button>
      <button
        v-if="showVerificationSimulation"
        type="button"
        :disabled="isLoading"
        class="mt-3 w-full py-3 px-4 rounded-xl text-xs font-bold text-amber-900 bg-amber-50 border border-amber-300 hover:bg-amber-100 active:bg-amber-200 disabled:opacity-50 disabled:cursor-not-allowed dark:text-amber-200 dark:bg-amber-950/40 dark:border-amber-900"
        @click="handleSimulate"
      >
        {{ isLoading ? 'Simulating...' : 'Simulate phone verification' }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { isPrototypeVerificationSimulationEnabled } from '../services/auth';

const router = useRouter();
const authStore = useAuthStore();
const phone = ref('');
const phoneError = ref('');
const isLoading = ref(false);
const showVerificationSimulation = isPrototypeVerificationSimulationEnabled;

function formatPhone() {
  const raw = phone.value.replace(/\s+/g, '');
  if (!raw) return null;

  let formatted = raw;
  if (!formatted.startsWith('+')) {
    if (formatted.startsWith('0')) {
      formatted = '+234' + formatted.substring(1);
    } else if (formatted.startsWith('234')) {
      formatted = '+' + formatted;
    } else {
      formatted = '+234' + formatted;
    }
  }

  return formatted.length >= 13 ? formatted : null;
}

async function handleSubmit() {
  phoneError.value = '';
  const formatted = formatPhone();
  if (!phone.value.replace(/\s+/g, '')) {
    phoneError.value = 'Please enter your phone number';
    return;
  }
  if (!formatted) {
    phoneError.value = 'Please enter a valid 10 or 11 digit phone number';
    return;
  }

  isLoading.value = true;
  try {
    await authStore.updateProfile(formatted);

    // After profile, offer fingerprint if not asked yet
    if (!authStore.isBiometricPromptCompleted) {
      router.replace({ name: 'biometric-prompt' });
    } else {
      router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (err) {
    phoneError.value = err.errors?.phone?.[0]
      || err.serverMessage
      || err.message
      || 'Failed to update phone number. Please try again.';
  } finally {
    isLoading.value = false;
  }
}

async function handleSimulate() {
  phoneError.value = '';
  const formatted = formatPhone();
  if (!phone.value.replace(/\s+/g, '')) {
    phoneError.value = 'Please enter your phone number';
    return;
  }
  if (!formatted) {
    phoneError.value = 'Please enter a valid 10 or 11 digit phone number';
    return;
  }

  isLoading.value = true;
  try {
    await authStore.simulatePhoneVerification(formatted);
    if (!authStore.isBiometricPromptCompleted) {
      router.replace({ name: 'biometric-prompt' });
    } else {
      router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (err) {
    phoneError.value = err.errors?.phone?.[0]
      || err.serverMessage
      || err.message
      || 'Failed to simulate phone verification. Please try again.';
  } finally {
    isLoading.value = false;
  }
}
</script>
