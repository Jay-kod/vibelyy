import { createRouter, createWebHistory } from 'vue-router';
import { Capacitor } from '@capacitor/core';
import { useAuthStore } from '../stores/auth';
import { authService } from '../services/auth';

const routes = [
  {
    path: '/',
    name: 'home',
    component: () => import('../views/HomeView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/deliveries',
    name: 'deliveries',
    component: () => import('../views/DeliveriesView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/settings',
    name: 'settings',
    component: () => import('../views/SettingsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/notifications',
    name: 'notifications',
    component: () => import('../views/NotificationsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/onboarding',
    name: 'onboarding',
    component: () => import('../views/OnboardingView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('../views/LoginView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('../views/ResetPasswordView.vue'),
    meta: { guestOnly: true },
  },
  {
    path: '/profile-completion',
    name: 'profile-completion',
    component: () => import('../views/ProfileCompletionView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/account',
    name: 'account',
    component: () => import('../views/AccountView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/account/:section',
    name: 'account-section',
    component: () => import('../views/AccountDetailsView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/biometric-prompt',
    name: 'biometric-prompt',
    component: () => import('../views/BiometricPromptView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/help',
    name: 'help-center',
    component: () => import('../views/HelpView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/legal/:page(terms|privacy)',
    name: 'legal-page',
    component: () => import('../views/LegalView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/jobs/create',
    name: 'create-job',
    component: () => import('../views/CreateJobView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/jobs/:id',
    name: 'job-detail',
    component: () => import('../views/JobDetailView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/rider',
    name: 'rider-home',
    component: () => import('../views/RiderHomeView.vue'),
    meta: { requiresAuth: true, appShell: true, requiresRider: true },
  },
  {
    path: '/rider/apply',
    name: 'rider-apply',
    component: () => import('../views/RiderApplyView.vue'),
    meta: { requiresAuth: true, appShell: true },
  },
  {
    path: '/rider/jobs/:id',
    name: 'rider-job-detail',
    component: () => import('../views/RiderJobDetailView.vue'),
    meta: { requiresAuth: true, requiresRider: true },
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

const accountSections = new Set(['profile', 'email', 'phone', 'identity', 'devices', 'locations', 'security', 'refunds']);
let isAppInitialized = false;

function defaultHomeRoute(authStore) {
  return { name: authStore.isRider ? 'rider-home' : 'home' };
}

router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore();

  if (to.name === 'account-section' && !accountSections.has(to.params.section)) {
    return next({ name: 'account' });
  }

  // 1. Initial Launch Routing (runs once on cold start)
  if (!isAppInitialized) {
    isAppInitialized = true;

    // Rule 1: No onboarding_seen -> Intro slides
    if (!authStore.hasSeenOnboarding) {
      if (to.name !== 'onboarding') {
        return next({ name: 'onboarding' });
      }
      return next();
    }

    // Rule 2 & 3: Restore biometric Keystore token if not in sessionStorage
    if (!authStore.isAuthenticated && Capacitor.isNativePlatform() && authStore.isBiometricEnabled) {
      try {
        await authStore.restoreBiometricSession();
      } catch {
        authStore.logout();
        return next({ name: 'login' });
      }
    }

    if (authStore.isAuthenticated) {
      // If biometric is enabled, prompt fingerprint unlock
      if (authStore.isBiometricEnabled) {
        try {
          await authService.promptBiometricUnlock();
        } catch {
          // If biometric fails or cancelled, send to login
          authStore.logout();
          return next({ name: 'login' });
        }
      }

      // Confirm token is still valid via GET /me
      try {
        await authStore.fetchUser();

        // Check if profile is complete
        if (!authStore.isProfileComplete) {
          if (to.name !== 'profile-completion') {
            return next({ name: 'profile-completion' });
          }
          return next();
        }

        if (to.name === 'login' || to.name === 'onboarding') {
          return next(defaultHomeRoute(authStore));
        }
      } catch {
        // Token invalid or revoked
        authStore.logout();
        return next({ name: 'login' });
      }
    } else {
      // Rule 4: No token -> Login
      if (!['login', 'onboarding', 'reset-password'].includes(to.name)) {
        return next({ name: 'login' });
      }
    }
  }

  // Normal navigation guards
  if (to.meta.requiresAuth && !authStore.isAuthenticated) {
    return next({ name: 'login' });
  }

  if (to.meta.guestOnly && authStore.isAuthenticated) {
    return next(defaultHomeRoute(authStore));
  }

  if (to.meta.requiresRider && authStore.user && !authStore.isRider) {
    return next({ name: 'rider-apply' });
  }

  next();
});

export default router;
