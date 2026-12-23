import { SocialLogin } from '@capgo/capacitor-social-login';
import { NativeBiometric } from '@capgo/capacitor-native-biometric';
import { Capacitor } from '@capacitor/core';
import { api } from './api';

const SERVER_KEY = 'com.raven.pikit';
let googleInitializationPromise = null;

export const isLocalTestLoginEnabled =
  import.meta.env.DEV || import.meta.env.MODE === 'android-local';

export const isPrototypeVerificationSimulationEnabled =
  isLocalTestLoginEnabled
  || import.meta.env.VITE_ENABLE_PROTOTYPE_VERIFICATION_SIMULATION === 'true';

export const authService = {
  /**
   * Initialize social login provider
   */
  async init() {
    if (!Capacitor.isNativePlatform()) return;
    if (googleInitializationPromise) return googleInitializationPromise;

    googleInitializationPromise = (async () => {
      const config = await api.get('/google-auth-config', { cache: 'no-store' });
      const webClientId = config?.web_client_id;

      if (typeof webClientId !== 'string' || webClientId.trim() === '') {
        throw new Error('Google Sign-In is not configured. Ask an administrator to add the Web OAuth client ID.');
      }

      await SocialLogin.initialize({
        google: {
          webClientId: webClientId.trim(),
        },
      });
    })().catch((error) => {
      googleInitializationPromise = null;
      throw error;
    });

    return googleInitializationPromise;
  },

  /**
   * Perform Google Sign-In and exchange token with backend
   */
  async loginWithGoogle() {
    let idToken = null;

    if (Capacitor.isNativePlatform()) {
      idToken = await this.getGoogleIdToken();
    } else {
      // In web development / testing fallback
      const mockToken = prompt('Web dev test: Enter mock Google ID token or press OK for demo token:', 'mock_google_token_dev');
      idToken = mockToken || 'mock_google_token_dev';
    }

    if (!idToken) {
      throw new Error('Google sign-in was cancelled or returned no token.');
    }

    // Exchange with Laravel backend
    const response = await api.post('/auth/google', {
      id_token: idToken,
      device_name: Capacitor.getPlatform() || 'web',
    });

    return response;
  },

  async getGoogleIdToken({ forceAccountSelection = false } = {}) {
    if (!Capacitor.isNativePlatform()) {
      throw new Error('Google email verification is available in the Pikit Android or iOS app, not the browser preview.');
    }

    await this.init();
    const response = await SocialLogin.login({
      provider: 'google',
      options: {
        forcePrompt: forceAccountSelection,
        forceRefreshToken: forceAccountSelection,
      },
    });
    const idToken = response.result?.idToken;

    if (!idToken) {
      throw new Error('Google sign-in was cancelled or returned no token.');
    }

    return idToken;
  },

  async loginWithTestCustomer() {
    if (!isLocalTestLoginEnabled) {
      throw new Error('Test customer sign-in is available only in the local development build.');
    }

    return api.post('/auth/test-customer');
  },

  async loginWithEmail(email, password) {
    return api.post('/auth/email/login', {
      email,
      password,
      device_name: Capacitor.getPlatform() || 'web',
    });
  },

  async simulateEmailVerification(email, password) {
    if (!isPrototypeVerificationSimulationEnabled) {
      throw new Error('Simulated email verification is available only in the prototype test build.');
    }

    return api.post('/auth/email/simulate-verification', {
      email,
      password,
      device_name: Capacitor.getPlatform() || 'web',
    });
  },

  async registerCustomer({ name, email, password, passwordConfirmation }) {
    return api.post('/auth/register', {
      name,
      email,
      password,
      password_confirmation: passwordConfirmation,
    });
  },

  async resendEmailVerification(email) {
    return api.post('/auth/email/verification-notification', { email });
  },

  async requestPasswordReset(email) {
    return api.post('/auth/password/forgot', { email });
  },

  async simulatePhoneVerification(phone) {
    if (!isPrototypeVerificationSimulationEnabled) {
      throw new Error('Simulated phone verification is available only in the prototype test build.');
    }

    return api.post('/me/phone-verification/simulate', { phone });
  },

  async resetPassword({ email, token, password, passwordConfirmation }) {
    return api.post('/auth/password/reset', {
      email,
      token,
      password,
      password_confirmation: passwordConfirmation,
    });
  },

  /**
   * Check if device supports biometrics
   */
  async checkBiometricsAvailable() {
    if (!Capacitor.isNativePlatform()) return false;
    try {
      const res = await NativeBiometric.isAvailable();
      return !!res.isAvailable;
    } catch {
      return false;
    }
  },

  /**
   * Authenticate with fingerprint/biometrics
   */
  async promptBiometricUnlock() {
    if (!Capacitor.isNativePlatform()) return true;

    await NativeBiometric.verifyIdentity({
      reason: 'Confirm your fingerprint to unlock Pikit',
      title: 'Biometric Unlock',
      subtitle: 'Unlock with your fingerprint',
      description: 'Touch the fingerprint sensor to continue',
    });

    return true;
  },

  /**
   * Store token securely in Keystore/Keychain
   */
  async saveSecureToken(token) {
    if (Capacitor.isNativePlatform()) {
      await NativeBiometric.setCredentials({
        server: SERVER_KEY,
        username: 'pikit_auth_token',
        password: token,
      });
    }
  },

  /**
   * Retrieve token securely from Keystore/Keychain
   */
  async getSecureToken() {
    if (!Capacitor.isNativePlatform()) return null;
    try {
      const credentials = await NativeBiometric.getCredentials({
        server: SERVER_KEY,
      });
      return credentials?.password || null;
    } catch {
      return null;
    }
  },

  /**
   * Delete token from Keystore/Keychain
   */
  async clearSecureToken() {
    if (Capacitor.isNativePlatform()) {
      try {
        await NativeBiometric.deleteCredentials({
          server: SERVER_KEY,
        });
      } catch (e) {
        console.warn('Failed to delete biometric credentials', e);
      }
    }
  },
};
