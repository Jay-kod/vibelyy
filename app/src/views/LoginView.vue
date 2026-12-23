<template>
  <div class="screen-safe mx-auto flex max-w-md flex-col justify-between bg-gray-50 p-6 text-gray-900 dark:bg-gray-950 dark:text-gray-100">
    <div class="pt-8">
      <img src="/pikit-mark.svg" alt="Pikit" class="mb-5 h-14 w-14 rounded-2xl shadow-md shadow-emerald-900/15">
      <h1 class="text-2xl font-extrabold tracking-tight text-gray-900 dark:text-gray-100">
        {{ mode === 'register' ? 'Create your Pikit account' : mode === 'forgot' ? 'Reset your password' : 'Sign in to Pikit' }}
      </h1>
      <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
        {{ mode === 'register' ? 'Use your email and a password. We will verify your address.' : mode === 'forgot' ? 'Enter your email and we will send a secure reset link.' : 'Use your email or continue with Google.' }}
      </p>
    </div>

    <div class="my-auto py-6">
      <div v-if="isOffline" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" role="status">
        You are offline. Reconnect to sign in or create an account.
      </div>

      <div v-if="successMessage" class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs leading-relaxed text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200" role="status">
        {{ successMessage }}
      </div>

      <div v-if="errorMessage" class="mb-4 rounded-xl border border-red-100 bg-red-50 p-4 text-xs leading-relaxed text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300" role="alert">
        {{ errorMessage }}
      </div>
      <button v-if="canResendVerification" type="button" class="mb-4 w-full rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2.5 text-xs font-bold text-emerald-800 disabled:opacity-50 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300" :disabled="isLoading" @click="handleResendVerification">
        {{ loadingAction === 'resend' ? 'Sending...' : 'Resend verification email' }}
      </button>
      <button v-if="canResendVerification && showVerificationSimulation" type="button" class="mb-4 w-full rounded-xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs font-bold text-amber-900 disabled:opacity-50 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" :disabled="isLoading" @click="handleSimulateVerification">
        {{ loadingAction === 'simulate' ? 'Simulating...' : 'Simulate verification (test account)' }}
      </button>

      <form novalidate class="space-y-4 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900" @submit.prevent="handleEmailSubmit">
        <label v-if="mode === 'register'" class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Full name
          <input v-model="form.name" type="text" autocomplete="name" required maxlength="255" class="mt-1.5 min-h-12 w-full rounded-xl border border-gray-200 bg-white px-3.5 py-3 text-sm dark:border-gray-700 dark:bg-gray-800">
        </label>

        <label class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Email address
          <input v-model="form.email" type="email" autocomplete="email" required maxlength="254" class="mt-1.5 min-h-12 w-full rounded-xl border border-gray-200 bg-white px-3.5 py-3 text-sm dark:border-gray-700 dark:bg-gray-800">
        </label>

        <label v-if="mode !== 'forgot'" class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Password
          <PasswordInput
            id="login-password"
            v-model="form.password"
            :autocomplete="mode === 'register' ? 'new-password' : 'current-password'"
            :required="true"
            :minlength="mode === 'register' ? 12 : undefined"
            :maxlength="255"
            aria-label="Password"
            class="mt-1.5"
          />
          <span v-if="mode === 'register'" class="mt-1 block font-normal text-gray-500 dark:text-gray-400">Use at least 12 characters with lowercase, uppercase, a number, and a symbol.</span>
        </label>

        <label v-if="mode === 'register'" class="block text-xs font-semibold text-gray-700 dark:text-gray-300">
          Confirm password
          <PasswordInput
            id="login-password-confirmation"
            v-model="form.passwordConfirmation"
            autocomplete="new-password"
            :required="true"
            :minlength="12"
            :maxlength="255"
            aria-label="Confirm password"
            class="mt-1.5"
          />
          <span
            v-if="form.passwordConfirmation"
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

        <label v-if="mode === 'login'" class="flex cursor-pointer items-center gap-3 text-xs font-semibold text-gray-700 dark:text-gray-300">
          <input v-model="rememberMe" type="checkbox" class="h-4 w-4 shrink-0 accent-emerald-700" :disabled="isLoading">
          Remember me on this browser
        </label>

        <div v-if="mode === 'register'" class="rounded-xl bg-gray-50 p-3 dark:bg-gray-800" aria-live="polite">
          <div class="flex items-center justify-between gap-3 text-[11px] font-semibold">
            <span class="text-gray-600 dark:text-gray-300">Password strength</span>
            <span :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'">
              {{ passwordStrength }}%
            </span>
          </div>
          <div class="mt-2 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
            <div class="h-full rounded-full transition-all" :class="passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'bg-emerald-600' : 'bg-amber-500'" :style="{ width: `${passwordStrength}%` }"></div>
          </div>
          <p class="mt-2 text-[10px] leading-relaxed text-gray-500 dark:text-gray-400">
            {{ passwordStrength === 100 ? 'All requirements met. Your password is at 100%.' : passwordStrength >= PASSWORD_STRENGTH_THRESHOLD ? 'Strong enough to create your account.' : `Reach ${PASSWORD_STRENGTH_THRESHOLD}% by meeting four of the five requirements.` }}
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

        <div v-if="mode === 'register'" class="flex items-start gap-3 rounded-xl border border-gray-200 bg-white p-3 text-xs leading-relaxed text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
          <input id="registration-consent" v-model="registrationConsent" type="checkbox" required class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer accent-emerald-700" :disabled="isLoading">
          <span class="relative min-w-0 flex-1">
            <label
              for="registration-consent"
              :class="showFullRegistrationConsent ? '' : 'block pr-16'"
              :style="showFullRegistrationConsent ? {} : {
                display: '-webkit-box',
                WebkitLineClamp: 2,
                WebkitBoxOrient: 'vertical',
                overflow: 'hidden',
              }"
            >
              I consent to Pikit creating my account and using this email for essential account, delivery, and payment service communications. This does not include marketing.
            </label>
            <button
              type="button"
              class="font-bold text-emerald-800 underline underline-offset-2 dark:text-emerald-300"
              :class="showFullRegistrationConsent ? 'mt-1 block' : 'absolute bottom-0 right-0'"
              :aria-expanded="showFullRegistrationConsent"
              @click.stop="showFullRegistrationConsent = !showFullRegistrationConsent"
            >
              {{ showFullRegistrationConsent ? 'Read less' : 'Read more' }}
            </button>
          </span>
        </div>

        <button type="submit" :disabled="isLoading || isOffline || (mode === 'register' && (form.password.length < 12 || passwordStrength < PASSWORD_STRENGTH_THRESHOLD || !passwordsMatch || !registrationConsent))" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50">
          {{ loadingAction === 'email' ? 'Signing in...' : loadingAction === 'register' ? 'Creating account...' : loadingAction === 'forgot' ? 'Sending link...' : mode === 'register' ? 'Create account' : mode === 'forgot' ? 'Send reset link' : 'Sign in with email' }}
        </button>
      </form>

      <div v-if="mode === 'login'" class="mt-4 flex items-center justify-between gap-3 text-xs">
        <button type="button" class="font-semibold text-emerald-800 dark:text-emerald-300" :disabled="isLoading" @click="switchMode('register')">Create account</button>
        <button type="button" class="font-semibold text-gray-600 dark:text-gray-300" :disabled="isLoading" @click="switchMode('forgot')">Forgot password?</button>
      </div>
      <button v-else type="button" class="mt-4 w-full py-2 text-xs font-semibold text-gray-600 dark:text-gray-300" :disabled="isLoading" @click="switchMode('login')">
        Back to sign in
      </button>

      <div v-if="mode === 'login'" class="mt-5">
        <div class="flex items-center gap-3">
          <span class="h-px flex-1 bg-gray-200 dark:bg-gray-800"></span>
          <span class="text-[10px] font-semibold uppercase tracking-wide text-gray-400">or</span>
          <span class="h-px flex-1 bg-gray-200 dark:bg-gray-800"></span>
        </div>

        <button type="button" :disabled="isLoading || isOffline" class="mt-4 flex min-h-12 w-full items-center justify-center gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm font-bold text-gray-800 shadow-sm disabled:cursor-not-allowed disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100" @click="handleGoogleSignIn">
          <svg v-if="loadingAction !== 'google'" class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
            <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z" />
            <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z" />
          </svg>
          <span>{{ loadingAction === 'google' ? 'Signing in...' : 'Continue with Google' }}</span>
        </button>

        <button v-if="showTestLogin" type="button" :disabled="isLoading || isOffline" class="mt-3 min-h-12 w-full rounded-xl bg-emerald-900 px-4 py-3 text-sm font-bold text-white disabled:cursor-not-allowed disabled:opacity-50" @click="handleTestLogin">
          {{ loadingAction === 'test' ? 'Signing in...' : 'Continue with test account' }}
        </button>
        <p v-if="showTestLogin" class="mt-2 text-center text-[11px] text-gray-500 dark:text-gray-400">customer@pikit.test · local testing only</p>
      </div>
    </div>

    <p class="px-4 pb-2 text-center text-[11px] leading-normal text-gray-400 dark:text-gray-500">
      By continuing, you agree to Pikit's Terms of Service and Privacy Policy.
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authService, isLocalTestLoginEnabled, isPrototypeVerificationSimulationEnabled } from '../services/auth';
import { useAuthStore } from '../stores/auth';
import PasswordInput from '../components/common/PasswordInput.vue';
import { getPasswordRequirements, getPasswordStrength, PASSWORD_STRENGTH_THRESHOLD } from '../utils/passwordStrength';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const showTestLogin = isLocalTestLoginEnabled;
const showVerificationSimulation = isPrototypeVerificationSimulationEnabled;
const mode = ref('login');
const isLoading = ref(false);
const loadingAction = ref(null);
const isOffline = ref(!navigator.onLine);
const errorMessage = ref('');
const canResendVerification = ref(false);
const rememberMe = ref(false);
const registrationConsent = ref(false);
const showFullRegistrationConsent = ref(false);
const successMessage = ref(route.query.verified === '1' ? 'Your email has been verified. You can now sign in.' : route.query.reset === '1' ? 'Your password has been reset. You can now sign in.' : '');
const form = reactive({
  name: '',
  email: '',
  password: '',
  passwordConfirmation: '',
});
const passwordStrength = computed(() => getPasswordStrength(form.password));
const passwordRequirements = computed(() => getPasswordRequirements(form.password));
const passwordsMatch = computed(() =>
  form.password.length > 0
  && form.passwordConfirmation.length > 0
  && form.password === form.passwordConfirmation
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

function switchMode(nextMode) {
  mode.value = nextMode;
  errorMessage.value = '';
  canResendVerification.value = false;
  successMessage.value = '';
  registrationConsent.value = false;
  showFullRegistrationConsent.value = false;
  form.password = '';
  form.passwordConfirmation = '';
}

async function handleEmailSubmit() {
  errorMessage.value = '';
  canResendVerification.value = false;
  successMessage.value = '';

  if (mode.value === 'register') {
    isLoading.value = true;
    loadingAction.value = 'register';
    try {
      const response = await authService.registerCustomer({
        name: form.name,
        email: form.email,
        password: form.password,
        passwordConfirmation: form.passwordConfirmation,
      });
      mode.value = 'login';
      errorMessage.value = '';
      form.password = '';
      form.passwordConfirmation = '';
      successMessage.value = response.message;
      canResendVerification.value = true;
    } catch (error) {
      errorMessage.value = error.message || 'Could not create your account.';
    } finally {
      isLoading.value = false;
      loadingAction.value = null;
    }
    return;
  }

  if (mode.value === 'forgot') {
    isLoading.value = true;
    loadingAction.value = 'forgot';
    try {
      const response = await authService.requestPasswordReset(form.email);
      successMessage.value = response.message;
    } catch (error) {
      errorMessage.value = error.message || 'Could not send a reset link.';
    } finally {
      isLoading.value = false;
      loadingAction.value = null;
    }
    return;
  }

  await signIn(() => authStore.loginWithEmail(form.email, form.password, rememberMe.value), 'email');
}

async function handleResendVerification() {
  isLoading.value = true;
  loadingAction.value = 'resend';
  errorMessage.value = '';
  successMessage.value = '';
  try {
    const response = await authService.resendEmailVerification(form.email);
    successMessage.value = response.message;
    canResendVerification.value = false;
  } catch (error) {
    errorMessage.value = error.message || 'Could not resend the verification email.';
  } finally {
    isLoading.value = false;
    loadingAction.value = null;
  }
}

async function handleSimulateVerification() {
  await signIn(
    () => authStore.simulateEmailVerification(form.email, form.password, rememberMe.value),
    'simulate'
  );
}

async function handleGoogleSignIn() {
  await signIn(() => authStore.loginWithGoogle(rememberMe.value), 'google');
}

async function handleTestLogin() {
  await signIn(() => authStore.loginWithTestCustomer(rememberMe.value), 'test');
}

async function signIn(authenticate, method) {
  isLoading.value = true;
  loadingAction.value = method;
  errorMessage.value = '';
  canResendVerification.value = false;
  successMessage.value = '';

  try {
    const result = await authenticate();
    if (!result.is_profile_complete) {
      await router.replace({ name: 'profile-completion' });
    } else if (!authStore.isBiometricPromptCompleted) {
      await router.replace({ name: 'biometric-prompt' });
    } else {
      await router.replace({ name: authStore.isRider ? 'rider-home' : 'home' });
    }
  } catch (error) {
    errorMessage.value = error.errors?.email?.[0]
      || error.serverMessage
      || error.message
      || 'Unable to sign in. Please try again.';
    canResendVerification.value = method === 'email'
      && (error.errors?.email?.some((message) => message.includes('Verify your email')) || error.message?.includes('Verify your email'));
  } finally {
    isLoading.value = false;
    loadingAction.value = null;
  }
}
</script>
