import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { Capacitor } from '@capacitor/core';
import { api } from '../services/api';
import { authService } from '../services/auth';
import { unregisterPushNotifications } from '../services/pushNotifications';

export const useAuthStore = defineStore('auth', () => {
  const token = ref(localStorage.getItem('pikit_token') || sessionStorage.getItem('pikit_token') || null);
  const user = ref(null);
  const isBiometricEnabled = ref(localStorage.getItem('pikit_biometric') === 'true');
  const hasSeenOnboarding = ref(localStorage.getItem('pikit_onboarding_seen') === 'true');
  const isBiometricPromptCompleted = ref(localStorage.getItem('pikit_biometric_asked') === 'true');

  const isAuthenticated = computed(() => !!token.value);
  const isProfileComplete = computed(() => !!user.value?.profile_completed_at);
  const isRider = computed(() => user.value?.role === 'rider');
  const isAdmin = computed(() => user.value?.role === 'admin');

  function setToken(newToken, rememberMe = false) {
    token.value = newToken;
    localStorage.removeItem('pikit_token');
    sessionStorage.removeItem('pikit_token');

    if (newToken) {
      if (Capacitor.isNativePlatform() && isBiometricEnabled.value) {
        // Keep token out of plain localStorage when biometric lock is active.
        sessionStorage.setItem('pikit_token', newToken);
        authService.saveSecureToken(newToken).catch(() => {});
        return;
      }

      const storage = rememberMe ? localStorage : sessionStorage;
      storage.setItem('pikit_token', newToken);
    }
  }

  function setUser(userData) {
    user.value = userData;
  }

  function setOnboardingSeen() {
    hasSeenOnboarding.value = true;
    localStorage.setItem('pikit_onboarding_seen', 'true');
  }

  function setBiometricAsked(enabled = false) {
    isBiometricPromptCompleted.value = true;
    localStorage.setItem('pikit_biometric_asked', 'true');
    isBiometricEnabled.value = enabled;
    localStorage.setItem('pikit_biometric', enabled ? 'true' : 'false');
  }

  async function enableBiometricLock() {
    const isAvailable = await authService.checkBiometricsAvailable();
    if (isAvailable) {
      await authService.promptBiometricUnlock();
      if (token.value) {
        await authService.saveSecureToken(token.value);
        localStorage.removeItem('pikit_token');
        sessionStorage.setItem('pikit_token', token.value);
      }
      setBiometricAsked(true);
      return true;
    }

    if (!Capacitor.isNativePlatform()) {
      setBiometricAsked(true);
      return true;
    }

    throw new Error('A device biometric authenticator is not available. Enable one in your device settings first.');
  }

  async function disableBiometricLock() {
    setBiometricAsked(false);
    await authService.clearSecureToken();
    if (token.value) {
      localStorage.setItem('pikit_token', token.value);
    }
  }

  async function restoreBiometricSession() {
    if (!Capacitor.isNativePlatform() || !isBiometricEnabled.value) return false;
    await authService.promptBiometricUnlock();
    const stored = await authService.getSecureToken();
    if (!stored) return false;
    token.value = stored;
    localStorage.removeItem('pikit_token');
    sessionStorage.setItem('pikit_token', stored);
    return true;
  }

  async function fetchUser() {
    if (!token.value) return null;
    try {
      const res = await api.get('/me');
      user.value = res.data;
      return user.value;
    } catch (err) {
      if (err.status === 401) {
        logout();
      }
      throw err;
    }
  }

  async function loginWithGoogle(rememberMe = false) {
    const res = await authService.loginWithGoogle();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function loginWithEmail(email, password, rememberMe = false) {
    const res = await authService.loginWithEmail(email, password);
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function simulateEmailVerification(email, password, rememberMe = false) {
    const res = await authService.simulateEmailVerification(email, password);
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function loginWithTestCustomer(rememberMe = false) {
    const res = await authService.loginWithTestCustomer();
    setToken(res.token, rememberMe);
    setUser(res.user);
    return res;
  }

  async function updateProfile(phone, name = null) {
    const payload = { phone };
    if (name) payload.name = name;

    const res = await api.patch('/me', payload);
    setUser(res.user);
    return res;
  }

  async function simulatePhoneVerification(phone) {
    const res = await authService.simulatePhoneVerification(phone);
    setUser(res.user);
    return res;
  }

  async function logout() {
    try {
      await unregisterPushNotifications();
    } catch (error) {
      console.error('Could not unregister push notifications before sign-out.', error);
    }

    try {
      if (token.value) {
        await api.post('/auth/logout').catch(() => {});
      }
    } finally {
      await clearLocalAuth();
    }
  }

  async function deactivateAccount() {
    try {
      await unregisterPushNotifications();
    } catch (error) {
      console.error('Could not unregister push notifications before account deactivation.', error);
    }

    await api.delete('/me');
    await clearLocalAuth();
  }

  async function clearLocalAuth() {
    setToken(null);
    setUser(null);
    await authService.clearSecureToken();
  }

  return {
    token,
    user,
    isBiometricEnabled,
    hasSeenOnboarding,
    isBiometricPromptCompleted,
    isAuthenticated,
    isProfileComplete,
    isRider,
    isAdmin,
    setToken,
    setUser,
    setOnboardingSeen,
    setBiometricAsked,
    enableBiometricLock,
    disableBiometricLock,
    restoreBiometricSession,
    fetchUser,
    loginWithGoogle,
    loginWithEmail,
    simulateEmailVerification,
    loginWithTestCustomer,
    updateProfile,
    simulatePhoneVerification,
    logout,
    deactivateAccount,
  };
});
