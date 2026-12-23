<script setup>
import { Capacitor } from '@capacitor/core';
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../services/api';
import { authService, isPrototypeVerificationSimulationEnabled } from '../services/auth';
import { enablePushNotifications, getPushNotificationPermission } from '../services/pushNotifications';
import { useActionNoticesStore } from '../stores/actionNotices';
import { useAuthStore } from '../stores/auth';
import LocationPicker from '../components/jobs/LocationPicker.vue';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';
import OfflineState from '../components/common/OfflineState.vue';

const route = useRoute();
const router = useRouter();
const actionNotices = useActionNoticesStore();
const authStore = useAuthStore();
const isVerificationSimulationEnabled = isPrototypeVerificationSimulationEnabled;
const sectionTitles = {
  profile: 'Personal details & photo',
  email: 'Email & sign-in',
  phone: 'Phone verification',
  identity: 'Identity verification',
  devices: 'Devices & sessions',
  locations: 'Locations & saved places',
  security: 'Security & notifications',
  refunds: 'Refund bank details',
};
const section = computed(() => route.params.section);
const title = computed(() => sectionTitles[section.value] || 'Account');
const isOffline = ref(!navigator.onLine);
const isLoading = ref(true);
const hasError = ref(false);
const errorMessage = ref('');
const formError = ref('');
const showFormErrorDetails = ref(false);
const successMessage = ref('');
const isSaving = ref(false);
const profile = reactive({ name: '', phone: '' });
const avatarFile = ref(null);
const identity = ref(null);
const isKycFormOpen = ref(false);
const identityConsent = ref(false);
const showFullIdentityConsent = ref(false);
const showKycStatusDialog = ref(false);
const kycUploadState = ref('idle');
const kycErrorSummary = ref('');
const kycTechnicalDetails = ref('');
const showAllIdentityMilestones = ref(true);
const kycDialogHeading = ref(null);
const identityHeading = ref(null);
const focusBeforeKycDialog = ref(null);
const devices = ref([]);
const places = ref([]);
const refundRequests = ref([]);
const refundForms = reactive({});
const demoCode = ref('');
const verificationCode = ref('');
const emailContactConsent = ref(false);
const identityForm = reactive({ id_type: 'nin', id_number: '', national_id: null });
const placeForm = reactive({ id: null, label: '', address: '', landmark: '', is_default: false });
const placePoint = ref(null);
const placePinConfirmed = ref(false);
const placeSaveError = ref('');
const notificationDeliveryUpdates = ref(true);
const pushPermission = ref({ supported: false, permission: 'unknown' });
const isEnablingPush = ref(false);
let kycProgressInterval = null;
let kycProgressRefreshing = false;

const formErrorSummary = computed(() => {
  if (formError.value.includes('failed before an HTTP response')) {
    return 'No response received. Check the server connection or browser access settings.';
  }
  const status = formError.value.match(/returned HTTP (\d+)/)?.[1];
  if (status) return `The request failed (HTTP ${status}).`;
  return formError.value.length > 120 ? 'We could not complete this request.' : formError.value;
});
const hasFormErrorDetails = computed(() => formError.value !== formErrorSummary.value);

const canShowOfflineData = computed(() => ['profile', 'email', 'phone', 'security'].includes(section.value) && !!authStore.user);
const hasPhone = computed(() => !!authStore.user?.phone);
const joinedDate = computed(() => {
  const date = authStore.user?.created_at ? new Date(authStore.user.created_at) : null;
  return date && !Number.isNaN(date.getTime())
    ? date.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })
    : 'Date unavailable';
});
const emailChangeAvailableAt = computed(() => {
  const value = authStore.user?.email_change_available_at;
  const date = value ? new Date(value) : null;
  return date && !Number.isNaN(date.getTime()) && date > new Date() ? date : null;
});
const emailChangeAvailableLabel = computed(() => emailChangeAvailableAt.value
  ?.toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' }) || '');
const canManageGoogleEmail = computed(() => (
  Capacitor.isNativePlatform()
  && !authStore.user?.google_id?.startsWith('pikit_local_test_customer_')
));
const canUseGoogleEmailActions = computed(() => (
  canManageGoogleEmail.value && emailContactConsent.value
));
const identityTimeline = computed(() => {
  if (!identity.value) return [];

  const isReviewed = ['approved', 'rejected'].includes(identity.value.status);
  const wasViewed = !!identity.value.reviewer_viewed_at;
  const progress = identity.value.security_check_progress || {
    checked_count: 0,
    total_count: 5,
    all_passed: false,
    on_hold: false,
  };
  const checksComplete = progress.all_passed;
  const decision = identity.value.status === 'approved'
    ? {
        label: 'Approved',
        description: 'Your identity has been verified. You can now request a delivery.',
      }
    : identity.value.status === 'rejected'
      ? {
          label: 'Needs changes',
          description: identity.value.review_note || 'Please update your identity submission and try again.',
        }
      : {
          label: 'Decision pending',
          description: checksComplete
            ? 'Security checks are complete. A final decision is pending.'
            : 'Your identity review is still in progress.',
        };

  return [
    {
      label: 'Submitted',
      description: 'Your identity documents were received securely.',
      date: identity.value.submitted_at,
      state: 'complete',
    },
    {
      label: 'Opened by an authorized reviewer',
      description: wasViewed
        ? 'Your submission was opened securely for review.'
        : 'This step updates when an authorized reviewer opens your submission.',
      date: identity.value.reviewer_viewed_at,
      state: wasViewed ? 'complete' : isReviewed ? 'complete' : 'current',
    },
    {
      label: progress.on_hold
        ? 'Review needs follow-up'
        : checksComplete
          ? 'Security checks complete'
          : wasViewed
            ? 'Security checks in progress'
            : 'Awaiting security checks',
      description: progress.on_hold
        ? 'Your review needs follow-up. We will update you when it resumes.'
        : checksComplete
          ? 'All review checks are complete. A decision is pending.'
          : progress.checked_count > 0
            ? `${progress.checked_count} of ${progress.total_count} review checks are complete.`
            : wasViewed
              ? 'An authorized reviewer has started the review.'
              : 'Your submission is waiting for an authorized reviewer.',
      state: isReviewed || checksComplete ? 'complete' : wasViewed ? 'current' : 'upcoming',
    },
    {
      ...decision,
      date: identity.value.reviewed_at,
      state: isReviewed ? 'complete' : checksComplete ? 'current' : 'upcoming',
    },
  ];
});
const visibleIdentityTimeline = computed(() => {
  if (showAllIdentityMilestones.value) return identityTimeline.value;

  const reversedTimeline = [...identityTimeline.value].reverse();
  const currentMilestone = reversedTimeline.find((milestone) => milestone.state === 'current');
  const latestCompletedMilestone = reversedTimeline.find((milestone) => milestone.state === 'complete');

  return [currentMilestone || latestCompletedMilestone || identityTimeline.value[0]].filter(Boolean);
});

watch(formError, () => {
  showFormErrorDetails.value = false;
});

watch([() => placeForm.label, () => placeForm.address, placePinConfirmed], () => {
  placeSaveError.value = '';
});

function formatKycTimestamp(value) {
  const date = value ? new Date(value) : null;
  return date && !Number.isNaN(date.getTime())
    ? date.toLocaleString(undefined, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
      })
    : '';
}

function syncProfile(user = authStore.user) {
  profile.name = user?.name || '';
  profile.phone = user?.phone || '';
  notificationDeliveryUpdates.value = user?.notification_preferences?.delivery_updates !== false;
  emailContactConsent.value = user?.email_contact_consented === true;
}

async function loadSection() {
  isOffline.value = !navigator.onLine;
  hasError.value = false;
  errorMessage.value = '';
  formError.value = '';
  successMessage.value = '';
  if (isOffline.value) {
    syncProfile();
    isLoading.value = false;
    return;
  }

  isLoading.value = true;
  try {
    if (['profile', 'email', 'phone', 'security'].includes(section.value)) {
      await authStore.fetchUser();
      syncProfile();
      if (section.value === 'security') {
        pushPermission.value = await getPushNotificationPermission();
      }
    } else if (section.value === 'identity') {
      identity.value = (await api.get('/me/kyc')).submission;
    } else if (section.value === 'devices') {
      devices.value = (await api.get('/me/devices')).devices;
    } else if (section.value === 'locations') {
      places.value = (await api.get('/me/places')).places;
    } else if (section.value === 'refunds') {
      refundRequests.value = (await api.get('/me/refund-details')).requests;
      for (const item of refundRequests.value) {
        refundForms[item.id] ||= { bank_name: '', account_name: '', account_number: '' };
      }
    }
  } catch (error) {
    hasError.value = true;
    errorMessage.value = error.message || `Could not load ${title.value.toLowerCase()}.`;
  } finally {
    isLoading.value = false;
    configureKycProgressPolling();
  }
}

function configureKycProgressPolling() {
  if (kycProgressInterval) {
    window.clearInterval(kycProgressInterval);
    kycProgressInterval = null;
  }

  if (section.value === 'identity' && identity.value?.status === 'pending' && navigator.onLine) {
    kycProgressInterval = window.setInterval(refreshKycProgress, 15000);
  }
}

async function refreshKycProgress() {
  if (section.value !== 'identity' || identity.value?.status !== 'pending' || isLoading.value || kycProgressRefreshing) return;

  kycProgressRefreshing = true;
  try {
    const response = await api.get('/me/kyc');
    identity.value = response.submission;
    formError.value = '';
    if (identity.value?.status !== 'pending') configureKycProgressPolling();
  } catch (error) {
    formError.value = error.message || 'Could not refresh identity review progress.';
  } finally {
    kycProgressRefreshing = false;
  }
}

function updateOnlineStatus() {
  isOffline.value = !navigator.onLine;
  if (!isOffline.value) {
    loadSection();
  } else {
    configureKycProgressPolling();
  }
}

async function saveProfile() {
  formError.value = '';
  successMessage.value = '';
  const updatedName = profile.name.trim();
  const updatedPhone = profile.phone.replace(/\s+/g, '');
  if (!updatedName) {
    formError.value = 'Enter your name.';
    return;
  }
  if (!/^\+[1-9]\d{7,14}$/.test(updatedPhone)) {
    formError.value = 'Enter a valid phone number in international format.';
    return;
  }

  isSaving.value = true;
  try {
    const response = await api.patch('/me', { name: updatedName, phone: updatedPhone });
    authStore.setUser(response.user);
    profile.phone = updatedPhone;
    successMessage.value = 'Your personal details were updated.';
  } catch (error) {
    formError.value = error.message || 'Could not save your profile.';
  } finally {
    isSaving.value = false;
  }
}

async function manageGoogleEmail(action) {
  formError.value = '';
  successMessage.value = '';
  isSaving.value = true;

  try {
    const idToken = await authService.getGoogleIdToken({ forceAccountSelection: true });
    const endpoint = action === 'change' ? '/me/email/change' : '/me/email/reverify';
    const response = await api.post(endpoint, { id_token: idToken });
    authStore.setUser(response.user);
    successMessage.value = response.message;
  } catch (error) {
    formError.value = error.message || 'Could not verify your Google email.';
  } finally {
    isSaving.value = false;
  }
}

async function updateEmailContactConsent(event) {
  const consented = event.target.checked;
  const previousConsent = emailContactConsent.value;
  formError.value = '';
  successMessage.value = '';
  emailContactConsent.value = consented;
  isSaving.value = true;

  try {
    const response = await api.patch('/me/email-consent', { consented });
    authStore.setUser(response.user);
    emailContactConsent.value = response.user.email_contact_consented === true;
    successMessage.value = response.message;
  } catch (error) {
    emailContactConsent.value = previousConsent;
    formError.value = error.message || 'Could not save your email consent.';
  } finally {
    isSaving.value = false;
  }
}

async function uploadAvatar(event) {
  const file = event.target.files?.[0];
  if (!file) return;
  formError.value = '';
  successMessage.value = '';
  const formData = new FormData();
  formData.append('avatar', file);
  isSaving.value = true;
  try {
    const response = await api.upload('/me/avatar', formData);
    authStore.setUser(response.user);
    successMessage.value = 'Profile photo updated.';
  } catch (error) {
    formError.value = error.message || 'Could not upload your profile photo.';
  } finally {
    isSaving.value = false;
    event.target.value = '';
  }
}

async function removeAvatar() {
  formError.value = '';
  successMessage.value = '';
  isSaving.value = true;
  try {
    const response = await api.delete('/me/avatar');
    authStore.setUser(response.user);
    successMessage.value = 'Profile photo removed.';
  } catch (error) {
    formError.value = error.message || 'Could not remove your profile photo.';
  } finally {
    isSaving.value = false;
  }
}

async function requestPhoneCode() {
  formError.value = '';
  successMessage.value = '';
  try {
    const response = await api.post('/me/phone-verification/demo-code', {});
    demoCode.value = response.demo_code || '';
    successMessage.value = response.message;
  } catch (error) {
    formError.value = error.message || 'Phone verification is unavailable.';
  }
}

async function verifyPhone() {
  formError.value = '';
  successMessage.value = '';
  if (!verificationCode.value.trim()) {
    formError.value = 'Enter the demo verification code.';
    return;
  }
  isSaving.value = true;
  try {
    const response = await api.post('/me/phone-verification/verify', { code: verificationCode.value.trim() });
    authStore.setUser(response.user);
    successMessage.value = response.message;
    verificationCode.value = '';
    demoCode.value = '';
  } catch (error) {
    formError.value = error.message || 'Could not verify this phone number.';
  } finally {
    isSaving.value = false;
  }
}

function handleIdentityFile(event) {
  identityForm.national_id = event.target.files?.[0] || null;
}

function getKycErrorSummary(error) {
  const status = Number(error?.status || 0);
  if (status === 0) return 'We could not confirm that your submission reached Pikit. Check your connection, then try again.';
  if (status === 401) return 'Your session may have expired. Sign in again before submitting.';
  if (status === 403) return 'Your account cannot submit identity verification right now. Contact support.';
  if (status === 413) return 'The server could not accept this file. Choose a smaller document and try again.';
  if (status === 422 && error.errors?.id_number) return 'Your NIN or BVN must contain exactly 11 digits.';
  if (status === 422 && error.errors?.national_id) return 'Choose a JPG, PNG, or PDF document within the listed size limit.';
  if (status === 422) return 'Some information needs correction. Check your details and document, then try again.';
  if (status === 429) return 'Too many attempts. Please wait before trying again.';
  if (status >= 500) return 'Pikit could not process the submission right now. Please try again later.';
  return 'We could not submit your documents. Review the technical details or contact support.';
}

function closeKycStatusDialog() {
  if (kycUploadState.value === 'uploading') return;
  showKycStatusDialog.value = false;
  nextTick(() => {
    if (focusBeforeKycDialog.value?.isConnected) {
      focusBeforeKycDialog.value.focus();
    } else {
      identityHeading.value?.focus();
    }
  });
}

async function submitIdentity() {
  formError.value = '';
  successMessage.value = '';
  if (!identityConsent.value) {
    formError.value = 'Confirm your consent before submitting.';
    return;
  }
  const idNumber = identityForm.id_number.trim();
  if (!/^[0-9]{11}$/.test(idNumber)) {
    formError.value = `Enter exactly 11 digits for your ${identityForm.id_type.toUpperCase()}.`;
    return;
  }
  if (!identityForm.national_id) {
    formError.value = 'Choose a photo or PDF of your National ID card.';
    return;
  }
  const formData = new FormData();
  formData.append('id_type', identityForm.id_type);
  formData.append('id_number', idNumber);
  formData.append('national_id', identityForm.national_id);
  formData.append('consent', '1');
  isSaving.value = true;
  focusBeforeKycDialog.value = document.activeElement;
  kycUploadState.value = 'uploading';
  kycErrorSummary.value = '';
  kycTechnicalDetails.value = '';
  showKycStatusDialog.value = true;
  await nextTick();
  kycDialogHeading.value?.focus();
  try {
    const response = await api.upload('/me/kyc', formData);
    identity.value = response.submission;
    configureKycProgressPolling();
    authStore.setUser({ ...authStore.user, kyc_status: response.submission.status });
    identityForm.id_number = '';
    identityForm.national_id = null;
    identityConsent.value = false;
    showFullIdentityConsent.value = false;
    isKycFormOpen.value = false;
    kycUploadState.value = 'submitted';
    successMessage.value = response.message;
  } catch (error) {
    kycUploadState.value = 'failed';
    kycErrorSummary.value = getKycErrorSummary(error);
    kycTechnicalDetails.value = error?.message || 'No technical details were provided.';
  } finally {
    isSaving.value = false;
  }
}

function openKycForm() {
  identityConsent.value = false;
  showFullIdentityConsent.value = false;
  isKycFormOpen.value = true;
}

function closeKycForm() {
  identityConsent.value = false;
  showFullIdentityConsent.value = false;
  isKycFormOpen.value = false;
}

async function revokeDevice(device) {
  formError.value = '';
  successMessage.value = '';
  const confirmed = await actionNotices.confirm({
    title: 'Sign out this device?',
    message: 'Continue with this action?',
    primaryLabel: 'Sign out',
    secondaryLabel: 'Cancel',
  });
  if (!confirmed) return;

  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Updating access',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    const response = await api.delete(`/me/devices/${device.id}`);
    if (response.current_session_revoked) {
      actionNotices.update(noticeId, {
        status: 'success',
        title: 'Device signed out',
        message: 'This session has ended.',
      });
      await authStore.logout();
      await router.replace({ name: 'login' });
      return;
    }
    devices.value = devices.value.filter(item => item.id !== device.id);
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Device signed out',
      message: 'The selected session has been ended.',
    });
  } catch (error) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not sign out this device',
      message: error.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        revokeDevice(device);
      },
    });
  }
}

function editPlace(place) {
  placeSaveError.value = '';
  placeForm.id = place.id;
  placeForm.label = place.label;
  placeForm.address = place.address;
  placeForm.landmark = place.landmark || '';
  placeForm.is_default = !!place.is_default;
  placePoint.value = { lat: Number(place.latitude), lng: Number(place.longitude) };
  placePinConfirmed.value = true;
}

function resetPlaceForm() {
  placeSaveError.value = '';
  placeForm.id = null;
  placeForm.label = '';
  placeForm.address = '';
  placeForm.landmark = '';
  placeForm.is_default = places.value.length === 0;
  placePoint.value = null;
  placePinConfirmed.value = false;
}

async function savePlace() {
  formError.value = '';
  successMessage.value = '';
  placeSaveError.value = '';
  if (!placeForm.label.trim() || !placeForm.address.trim()) {
    placeSaveError.value = !placeForm.label.trim()
      ? 'Enter a place name, such as Home or Work.'
      : 'Enter a street address. Confirming the map pin saves coordinates, but does not provide an address.';
    return;
  }
  if (!placePoint.value || !placePinConfirmed.value) {
    placeSaveError.value = 'Choose and confirm the exact place on the map.';
    return;
  }
  const payload = {
    label: placeForm.label.trim(),
    address: placeForm.address.trim(),
    landmark: placeForm.landmark.trim() || null,
    latitude: placePoint.value.lat,
    longitude: placePoint.value.lng,
    is_default: placeForm.is_default,
  };
  isSaving.value = true;
  try {
    if (placeForm.id) {
      await api.put(`/me/places/${placeForm.id}`, payload);
      successMessage.value = 'Saved place updated.';
    } else {
      await api.post('/me/places', payload);
      successMessage.value = 'Saved place added.';
    }
    places.value = (await api.get('/me/places')).places;
    resetPlaceForm();
  } catch (error) {
    placeSaveError.value = error.message || 'Could not save this place.';
  } finally {
    isSaving.value = false;
  }
}

async function removePlace(place) {
  formError.value = '';
  successMessage.value = '';
  const confirmed = await actionNotices.confirm({
    title: 'Remove saved place?',
    message: 'Are you sure you want to continue?',
    primaryLabel: 'Remove',
    secondaryLabel: 'Keep',
  });
  if (!confirmed) return;

  const noticeId = actionNotices.show({
    status: 'running',
    title: 'Updating saved places',
    message: 'Please wait.',
    dismissible: false,
  });

  try {
    await api.delete(`/me/places/${place.id}`);
    places.value = places.value.filter(item => item.id !== place.id);
    if (placeForm.id === place.id) resetPlaceForm();
    actionNotices.update(noticeId, {
      status: 'success',
      title: 'Saved place removed',
      message: 'The place is no longer saved.',
    });
  } catch (error) {
    actionNotices.update(noticeId, {
      status: 'failure',
      title: 'Could not remove saved place',
      message: error.message || 'Please try again.',
      primaryLabel: 'Try again',
      secondaryLabel: 'Dismiss',
      dismissible: true,
      onPrimary: () => {
        actionNotices.dismiss(noticeId);
        removePlace(place);
      },
    });
  }
}

async function saveNotifications() {
  formError.value = '';
  successMessage.value = '';
  try {
    const response = await api.patch('/me/preferences', { delivery_updates: notificationDeliveryUpdates.value });
    authStore.setUser({ ...authStore.user, notification_preferences: response.notification_preferences });
    successMessage.value = 'Notification preference saved.';
  } catch (error) {
    formError.value = error.message || 'Could not save notification preferences.';
  }
}

async function enablePushAlerts() {
  formError.value = '';
  successMessage.value = '';
  isEnablingPush.value = true;

  try {
    const result = await enablePushNotifications();
    pushPermission.value = result;
    if (result.enabled) {
      successMessage.value = 'Push alerts are enabled for this device.';
    } else if (result.permission === 'denied') {
      formError.value = 'Notifications are blocked for Pikit. Enable them in your Android settings, then try again.';
    } else if (!result.supported) {
      formError.value = 'Push alerts are available in the Pikit Android app.';
    } else {
      formError.value = 'Push alerts were not enabled. Allow notifications and try again.';
    }
  } catch (error) {
    formError.value = error.message || 'Could not enable push alerts. Check your connection and try again.';
  } finally {
    isEnablingPush.value = false;
  }
}

async function setDeviceLock(enabled) {
  formError.value = '';
  successMessage.value = '';
  if (!enabled) {
    await authStore.disableBiometricLock();
    successMessage.value = 'Biometric lock is off on this device.';
    return;
  }

  try {
    await authStore.enableBiometricLock();
    successMessage.value = 'Biometric lock is on for this device only.';
  } catch (error) {
    formError.value = error.message || 'Could not enable biometric lock.';
  }
}

async function submitRefundDetails(item) {
  formError.value = '';
  successMessage.value = '';
  isSaving.value = true;
  try {
    await api.post(`/me/refund-details/${item.id}/submit`, refundForms[item.id]);
    item.status = 'submitted';
    item.submitted_at = new Date().toISOString();
    successMessage.value = 'Refund bank details submitted securely.';
  } catch (error) {
    formError.value = error.message || 'Could not submit refund bank details.';
  } finally {
    isSaving.value = false;
  }
}

function retry() {
  loadSection();
}

onMounted(() => {
  window.addEventListener('online', updateOnlineStatus);
  window.addEventListener('offline', updateOnlineStatus);
  loadSection();
});

onUnmounted(() => {
  window.removeEventListener('online', updateOnlineStatus);
  window.removeEventListener('offline', updateOnlineStatus);
  if (kycProgressInterval) window.clearInterval(kycProgressInterval);
});

watch(section, () => {
  identity.value = null;
  isKycFormOpen.value = false;
  identityConsent.value = false;
  showFullIdentityConsent.value = false;
  devices.value = [];
  places.value = [];
  refundRequests.value = [];
  resetPlaceForm();
  loadSection();
});
</script>

<template>
  <div class="app-shell-page mx-auto max-w-lg bg-slate-50 dark:bg-slate-950">
    <main class="space-y-4 px-4 py-5">
      <div class="flex items-center gap-3">
        <button type="button" class="flex h-10 w-10 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-700 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-200" aria-label="Back to account" @click="router.push({ name: 'account' })">
          <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
        </button>
        <div class="min-w-0 flex-1"><h1 ref="identityHeading" tabindex="-1" class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ title }}</h1><p class="text-xs text-slate-500 dark:text-slate-400">{{ section === 'identity' ? 'Verify your government ID to request deliveries.' : 'Manage your Pikit account securely.' }}</p></div>
        <span
          v-if="section === 'profile'"
          class="status-indicator-dot h-3 w-3 shrink-0 rounded-full"
          :class="authStore.user?.account_needs_action ? 'status-indicator-dot-attention' : 'status-indicator-dot-clear'"
          :aria-label="authStore.user?.account_needs_action ? 'Account action needed' : 'Account is up to date'"
          :title="authStore.user?.account_needs_action ? 'Account action needed' : 'Account is up to date'"
        ></span>
      </div>

      <OfflineState
        v-if="isOffline && !canShowOfflineData"
        title="This account page is offline"
        message="Reconnect to load or update this information."
        @retry="retry"
      />
      <LoadingState v-else-if="isLoading" message="Loading account information..." variant="profile" />
      <ErrorState v-else-if="hasError" :message="errorMessage" @retry="retry" />
      <EmptyState
        v-else-if="!authStore.user"
        title="Account unavailable"
        description="Sign in again to manage your account."
        action-label="Return to sign in"
        @action="router.replace({ name: 'login' })"
      />

      <template v-else>
        <p v-if="isOffline" role="status" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200">
          Offline mode: saved account information is visible, but changes cannot be saved.
        </p>
        <div v-if="formError" role="alert" class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200">
          <span class="min-w-0 flex-1">
            <span class="block font-semibold">{{ formErrorSummary }}</span>
            <button
              v-if="hasFormErrorDetails"
              type="button"
              class="mt-1 font-semibold underline underline-offset-2"
              :aria-expanded="showFormErrorDetails"
              aria-controls="form-error-details"
              @click="showFormErrorDetails = !showFormErrorDetails"
            >
              {{ showFormErrorDetails ? 'Hide details' : 'View details' }}
            </button>
            <span
              v-if="hasFormErrorDetails"
              v-show="showFormErrorDetails"
              id="form-error-details"
              class="mt-2 block break-words border-t border-rose-200 pt-2 font-normal dark:border-rose-900"
            >{{ formError }}</span>
          </span>
        </div>
        <p v-if="successMessage" role="status" class="rounded-xl bg-emerald-50 px-4 py-3 text-xs font-medium text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-300">{{ successMessage }}</p>

        <section v-if="section === 'profile'" class="space-y-5 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div class="flex items-center gap-4">
            <img v-if="authStore.user.avatar_url" :src="authStore.user.avatar_url" alt="" class="h-16 w-16 rounded-full border border-slate-200 object-cover dark:border-slate-700">
            <div v-else class="flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-xl font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">{{ profile.name.charAt(0).toUpperCase() || 'P' }}</div>
            <div class="flex-1">
              <p class="text-sm font-bold text-slate-900 dark:text-slate-100">Profile photo</p>
              <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, or WebP up to 5 MB.</p>
              <p class="mt-1 text-[10px] font-medium text-slate-500 dark:text-slate-400">Member since {{ joinedDate }}</p>
            </div>
            <label class="cursor-pointer rounded-xl border border-slate-200 px-3 py-2 text-xs font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200">
              Upload
              <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" :disabled="isSaving || isOffline" @change="uploadAvatar">
            </label>
          </div>
          <button v-if="authStore.user.avatar_url" type="button" class="text-xs font-semibold text-rose-700 dark:text-rose-300" :disabled="isSaving || isOffline" @click="removeAvatar">Remove photo</button>
          <form class="space-y-4" @submit.prevent="saveProfile">
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Full name
              <input v-model="profile.name" type="text" autocomplete="name" maxlength="255" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
            </label>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Phone number
              <input v-model="profile.phone" type="tel" autocomplete="tel" inputmode="tel" placeholder="+2348012345678" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-emerald-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100">
              <span class="mt-1 block font-normal text-slate-500 dark:text-slate-400">Changing this number resets its verification status.</span>
            </label>
            <button type="submit" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="isSaving || isOffline">{{ isSaving ? 'Saving…' : 'Save personal details' }}</button>
          </form>
        </section>

        <section v-else-if="section === 'email'" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div class="flex items-center justify-between gap-3 border-b border-slate-100 bg-slate-50/80 p-4 dark:border-slate-800 dark:bg-slate-800/50">
            <div class="flex min-w-0 items-center gap-3">
              <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-slate-600 shadow-sm dark:bg-slate-900 dark:text-slate-300">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 7l8.1 5.4a1.6 1.6 0 001.8 0L21 7M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                </svg>
              </span>
              <div class="min-w-0">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Sign-in email</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Used for sign-in and account notices</p>
              </div>
            </div>
            <span
              class="shrink-0 rounded-full px-2.5 py-1 text-[10px] font-bold"
              :class="authStore.user.is_email_verified ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'"
            >
              {{ authStore.user.is_email_verified ? 'Verified' : 'Not verified' }}
            </span>
          </div>

          <div class="space-y-3 p-4">
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              Account email
              <span class="relative mt-1.5 block">
                <input
                  :value="authStore.user.email"
                  type="email"
                  readonly
                  aria-label="Sign-in email (read-only)"
                  class="w-full rounded-xl border border-slate-200 bg-slate-50 py-3 pl-3.5 pr-10 text-sm font-medium text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                >
                <svg class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4m-2 0h12a2 2 0 012 2v6a2 2 0 01-2 2H6a2 2 0 01-2-2v-6a2 2 0 012-2z" />
                </svg>
              </span>
            </label>

            <div
              class="flex items-start gap-2.5 rounded-xl px-3 py-2.5"
              :class="authStore.user.is_email_verified
                ? 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200'
                : 'bg-amber-50 text-amber-950 dark:bg-amber-950/40 dark:text-amber-200'"
              role="status"
            >
              <svg v-if="authStore.user.is_email_verified" class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
              </svg>
              <svg v-else class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 4h.01M10.3 3.86 1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.7 3.86a2 2 0 00-3.4 0z" />
              </svg>
              <p class="text-xs leading-relaxed">
                {{ authStore.user.is_email_verified ? 'Your sign-in email has been verified.' : 'Your sign-in email has not been verified.' }}
              </p>
            </div>

            <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">
              Reverify this Google email anytime or switch to another verified Google email. Different email changes are limited to once every six months.
            </p>

            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800">
              <input
                type="checkbox"
                class="mt-0.5 h-4 w-4 shrink-0 accent-emerald-700"
                :checked="emailContactConsent"
                :disabled="isSaving || isOffline"
                @change="updateEmailContactConsent"
              >
              <span class="text-xs leading-relaxed text-slate-700 dark:text-slate-200">
                I consent to using this email for essential Pikit account, delivery, and payment service communications. This does not include marketing.
              </span>
            </label>

            <div class="grid gap-2 sm:grid-cols-2">
              <button
                type="button"
                class="min-h-11 rounded-xl border border-emerald-700 px-3 py-2 text-xs font-bold text-emerald-800 disabled:cursor-not-allowed disabled:opacity-50 dark:text-emerald-300"
                :disabled="isSaving || isOffline || !canUseGoogleEmailActions"
                :aria-describedby="!canManageGoogleEmail ? 'google-email-action-notice' : !emailContactConsent ? 'email-contact-consent' : undefined"
                @click="manageGoogleEmail('reverify')"
              >
                {{ isSaving ? 'Verifying…' : 'Reverify this email' }}
              </button>
              <button
                type="button"
                class="min-h-11 rounded-xl bg-emerald-700 px-3 py-2 text-xs font-bold text-white disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="isSaving || isOffline || !canUseGoogleEmailActions || !!emailChangeAvailableAt"
                :aria-describedby="!canManageGoogleEmail ? 'google-email-action-notice' : !emailContactConsent ? 'email-contact-consent' : undefined"
                @click="manageGoogleEmail('change')"
              >
                {{ isSaving ? 'Verifying…' : 'Use a different Google email' }}
              </button>
            </div>

            <p
              v-if="emailChangeAvailableAt"
              class="rounded-xl bg-amber-50 px-3 py-2.5 text-xs leading-relaxed text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
              role="status"
            >
              You can change to a different email again after {{ emailChangeAvailableLabel }}. You can still reverify this email anytime.
            </p>
            <p
              v-if="!canManageGoogleEmail"
              id="google-email-action-notice"
              class="rounded-xl bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-600 dark:bg-slate-800 dark:text-slate-300"
              role="status"
            >
              Google email verification requires a real Google account in the installed Pikit app. It is not available for the browser preview or local test account.
            </p>
            <p
              id="email-contact-consent"
              v-else-if="!emailContactConsent"
              class="rounded-xl bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-600 dark:bg-slate-800 dark:text-slate-300"
              role="status"
            >
              Give consent above to enable email reverification and changes.
            </p>
          </div>
        </section>

        <section v-else-if="section === 'phone'" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
          <div class="flex items-start justify-between gap-3"><div><h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Phone number</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ authStore.user.phone || 'Add a number in Personal details first.' }}</p></div><span class="rounded-full px-3 py-1 text-[10px] font-bold" :class="authStore.user.is_phone_verified ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300'">{{ authStore.user.is_phone_verified ? 'Verified' : 'Not verified' }}</span></div>
          <div v-if="isVerificationSimulationEnabled" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            Prototype test only: this fixed code sends no SMS and is not real phone verification.
          </div>
          <p v-else-if="!authStore.user.is_phone_verified" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            Phone SMS verification is not configured in this release. Your number is not verified yet.
          </p>
          <button v-if="isVerificationSimulationEnabled && !authStore.user.is_phone_verified" type="button" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="isOffline || !hasPhone" @click="requestPhoneCode">Show prototype demo code</button>
          <div v-if="isVerificationSimulationEnabled && demoCode" class="space-y-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
            <p class="text-xs font-bold text-amber-800 dark:text-amber-200">PROTOTYPE DEMO CODE — {{ demoCode }}</p>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Enter demo code<input v-model="verificationCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-900"></label>
            <button type="button" class="min-h-11 w-full rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white dark:bg-slate-100 dark:text-slate-900" :disabled="isSaving" @click="verifyPhone">{{ isSaving ? 'Verifying…' : 'Verify demo code' }}</button>
          </div>
        </section>

        <section v-else-if="section === 'identity'" class="space-y-4">
          <article v-if="identity" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center justify-between gap-3">
              <div class="flex min-w-0 items-center gap-3">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm4 5h6m-6 4h6m-6 4h3" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </span>
                <div class="min-w-0">
                  <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Current submission</h2>
                  <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ identity.id_type?.toUpperCase() }} ending {{ identity.id_last_four }}</p>
                </div>
              </div>
              <span class="shrink-0 rounded-full px-3 py-1.5 text-[10px] font-bold" :class="identity.status === 'approved' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300' : identity.status === 'rejected' ? 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300' : 'bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200'">{{ identity.status === 'pending' ? 'In review' : identity.status === 'rejected' ? 'Needs changes' : 'Approved' }}</span>
            </div>
            <p v-if="identity.review_note" class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 text-xs leading-relaxed text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ identity.review_note }}</p>
          </article>
          <article v-else class="rounded-2xl border border-dashed border-slate-300 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-start gap-3">
              <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M5 4h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm4 5h6m-6 4h6" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
              </span>
              <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">No submission yet</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Submit your NIN or BVN and a clear National ID photo or PDF to begin verification.</p>
              </div>
            </div>
          </article>
          <article v-if="identity" class="rounded-2xl border border-slate-200 bg-gradient-to-br from-slate-50 via-white to-emerald-50/40 p-4 dark:border-slate-700 dark:from-slate-800 dark:via-slate-800 dark:to-emerald-950/20">
            <button type="button" class="flex min-h-14 w-full items-center justify-between gap-3 rounded-xl border border-emerald-100 bg-white px-3.5 py-3 text-left shadow-sm transition hover:border-emerald-300 hover:bg-emerald-50/50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-600 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-emerald-800 dark:hover:bg-slate-900" :aria-label="showAllIdentityMilestones ? 'Collapse verification progress' : 'Expand verification progress'" :aria-expanded="showAllIdentityMilestones" aria-controls="identity-verification-milestones" @click="showAllIdentityMilestones = !showAllIdentityMilestones">
              <span class="flex min-w-0 items-center gap-3">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
                  <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01" stroke-width="2" stroke-linecap="round" /></svg>
                </span>
                <span class="min-w-0">
                  <span class="block text-xs font-bold text-slate-800 dark:text-slate-100">Verification progress</span>
                  <span class="mt-0.5 block text-[10px] text-slate-500 dark:text-slate-400">{{ showAllIdentityMilestones ? 'All milestones' : 'Current step only' }}</span>
                </span>
              </span>
              <span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
                <svg class="h-4 w-4 transition-transform duration-200" :class="showAllIdentityMilestones ? 'rotate-180' : ''" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.22 7.47a.75.75 0 0 1 1.06 0L10 11.19l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 8.53a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
              </span>
            </button>
            <ol id="identity-verification-milestones" aria-label="Identity verification progress" class="mt-4 space-y-4 border-t border-slate-200/80 pt-4 dark:border-slate-700">
              <li v-for="(milestone, index) in visibleIdentityTimeline" :key="milestone.label" class="relative flex gap-3">
                <span v-if="index < visibleIdentityTimeline.length - 1" aria-hidden="true" class="absolute left-[9px] top-5 h-[calc(100%+1rem)] w-px bg-slate-200 dark:bg-slate-700"></span>
                <span aria-hidden="true" class="relative z-10 grid h-5 w-5 shrink-0 place-items-center rounded-full ring-4" :class="milestone.state === 'complete' ? 'bg-emerald-600 ring-emerald-100 dark:ring-emerald-950' : milestone.state === 'current' ? 'bg-amber-500 ring-amber-100 dark:ring-amber-950' : 'bg-slate-300 ring-slate-100 dark:bg-slate-600 dark:ring-slate-700'">
                  <svg v-if="milestone.state === 'complete'" class="h-3 w-3 text-white" viewBox="0 0 16 16" fill="none" stroke="currentColor"><path d="m3.5 8 3 3 6-6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
                  <span v-else-if="milestone.state === 'current'" class="h-2 w-2 rounded-full bg-white"></span>
                  <span v-else class="h-1.5 w-1.5 rounded-full bg-slate-500 dark:bg-slate-300"></span>
                </span>
                <div class="min-w-0 flex-1">
                  <p class="text-xs font-semibold" :class="milestone.state === 'current' ? 'text-amber-900 dark:text-amber-200' : 'text-slate-800 dark:text-slate-100'">{{ milestone.label }}</p>
                  <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500 dark:text-slate-400">{{ milestone.description }}</p>
                  <p v-if="milestone.date" class="mt-0.5 text-[10px] text-slate-500 dark:text-slate-400">{{ formatKycTimestamp(milestone.date) }}</p>
                </div>
              </li>
            </ol>
          </article>
          <button v-if="!['pending', 'approved'].includes(identity?.status) && !isKycFormOpen" type="button" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white" @click="openKycForm">{{ identity?.status === 'rejected' ? 'Resubmit identity documents' : 'Start KYC' }}</button>
          <form v-if="!['pending', 'approved'].includes(identity?.status) && isKycFormOpen" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="submitIdentity">
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Identifier type<select v-model="identityForm.id_type" class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800"><option value="nin">NIN</option><option value="bvn">BVN</option></select></label>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">{{ identityForm.id_type.toUpperCase() }}<input v-model="identityForm.id_number" type="text" inputmode="numeric" autocomplete="off" maxlength="11" minlength="11" pattern="[0-9]{11}" title="Enter exactly 11 digits" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800"><span class="mt-1 block font-normal text-slate-500">Enter exactly 11 digits. Visible while you type. Stored encrypted; after submission, you see only the last four digits. Only an administrator can review your document.</span></label>
            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
              National ID document
              <span class="relative mt-2 flex min-h-24 items-center gap-3 rounded-2xl border border-dashed border-emerald-300 bg-emerald-50/60 p-4 transition focus-within:ring-2 focus-within:ring-emerald-600 dark:border-emerald-900 dark:bg-emerald-950/30">
                <input type="file" accept="image/jpeg,image/png,application/pdf" required aria-describedby="national-id-help" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" :disabled="isSaving || isOffline" @change="handleIdentityFile">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-200" aria-hidden="true">
                  <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 16V4m0 0L7 9m5-5 5 5M5 14v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
                </span>
                <span class="min-w-0 flex-1">
                  <span class="block font-bold text-slate-800 dark:text-slate-100">{{ identityForm.national_id ? 'Document selected' : 'Tap to choose a file' }}</span>
                  <span class="mt-1 block truncate font-normal text-slate-500 dark:text-slate-400">{{ identityForm.national_id?.name || 'JPG, PNG, or PDF · Up to 10 MB' }}</span>
                </span>
                <span class="shrink-0 rounded-lg border border-emerald-200 bg-white px-3 py-2 text-[11px] font-bold text-emerald-800 dark:border-emerald-800 dark:bg-slate-900 dark:text-emerald-200">{{ identityForm.national_id ? 'Replace' : 'Browse' }}</span>
              </span>
              <span id="national-id-help" class="mt-1.5 block font-normal text-slate-500 dark:text-slate-400">Choose a clear photo or PDF of your ID. Maximum file size: 10 MB.</span>
            </label>
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800">
              <div class="flex items-start gap-3">
                <input id="identity-consent" v-model="identityConsent" type="checkbox" required class="mt-1 h-4 w-4 shrink-0 accent-emerald-700" :disabled="isSaving || isOffline">
                <label for="identity-consent" class="min-w-0 flex-1 text-xs leading-relaxed text-slate-700 dark:text-slate-200">I consent to my ID information being used to verify my account.</label>
                <button type="button" class="min-h-10 shrink-0 rounded-lg px-2 text-[11px] font-bold text-emerald-800 underline underline-offset-2 dark:text-emerald-300" :aria-expanded="showFullIdentityConsent" aria-controls="identity-consent-details" @click="showFullIdentityConsent = !showFullIdentityConsent">{{ showFullIdentityConsent ? 'Hide' : 'View full' }}</button>
              </div>
              <div id="identity-consent-details" v-show="showFullIdentityConsent" class="mt-3 border-t border-slate-200 pt-3 text-xs leading-relaxed text-slate-600 dark:border-slate-700 dark:text-slate-300">
                <p>I consent to Pikit collecting and securely storing my NIN/BVN and ID document and allowing authorized administrators to review them to verify my account.</p>
                <RouterLink :to="{ name: 'legal-page', params: { page: 'privacy' } }" class="mt-2 inline-block font-semibold text-emerald-700 underline dark:text-emerald-300">Read the Privacy Policy</RouterLink>
              </div>
            </div>
            <button type="submit" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="isSaving || isOffline || !identityConsent">{{ isSaving ? 'Submitting…' : 'Submit for manual review' }}</button>
            <button type="button" class="w-full py-2 text-xs font-semibold text-slate-600 dark:text-slate-300" @click="closeKycForm">Cancel</button>
          </form>
          <aside v-if="identity?.status !== 'approved'" class="flex items-start gap-2.5 rounded-xl border border-emerald-100 bg-emerald-50/70 px-3.5 py-3 text-xs leading-relaxed text-emerald-900 dark:border-emerald-900/70 dark:bg-emerald-950/30 dark:text-emerald-200">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8.75-3a.75.75 0 0 1 1.5 0v.5a.75.75 0 0 1-1.5 0V7Zm0 3a.75.75 0 0 1 1.5 0v3a.75.75 0 0 1-1.5 0v-3Z" clip-rule="evenodd" /></svg>
            <p><span class="font-bold">Required for deliveries.</span> Identity approval is needed before requesting a delivery. Phone verification is not required for this step.</p>
          </aside>
        </section>

        <section v-else-if="section === 'devices'" class="space-y-3">
          <p class="rounded-xl border border-slate-200 bg-white p-4 text-xs leading-relaxed text-slate-600 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-300">These are sign-in sessions, separate from push notification devices. Revoking a session signs that device out.</p>
          <div v-if="devices.length" class="space-y-2">
            <article v-for="device in devices" :key="device.id" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
              <div class="flex items-start justify-between gap-3"><div><h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ device.name || 'Unknown device' }} <span v-if="device.is_current" class="text-emerald-700 dark:text-emerald-300">(this device)</span></h2><p class="mt-1 text-xs text-slate-500">Signed in {{ device.created_at ? new Date(device.created_at).toLocaleString() : '—' }}</p><p class="mt-1 text-xs text-slate-500">Last used {{ device.last_used_at ? new Date(device.last_used_at).toLocaleString() : '—' }}</p></div><button type="button" class="text-xs font-bold text-rose-700 dark:text-rose-300" @click="revokeDevice(device)">Sign out</button></div>
            </article>
          </div>
          <EmptyState v-else title="No active sessions found" description="Your current sign-in session will appear here." />
        </section>

        <section v-else-if="section === 'locations'" class="space-y-4">
          <form novalidate class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900" @submit.prevent="savePlace">
            <div>
              <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ placeForm.id ? 'Edit saved place' : 'Add a saved place' }}</h2>
              <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Add an address and pin the exact entrance on the map.</p>
            </div>

            <div class="space-y-3">
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Place name
                <input v-model="placeForm.label" type="text" maxlength="80" required placeholder="Home, work..." class="mt-1.5 min-h-12 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800">
              </label>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                Nearby landmark <span class="font-normal text-slate-500">(optional)</span>
                <input v-model="placeForm.landmark" type="text" maxlength="255" placeholder="Shop, junction, or nearby building" class="mt-1.5 min-h-12 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800">
              </label>
            </div>

            <div class="space-y-2 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
              <div>
                <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Find and pin your address</h3>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Search for and select your address, then adjust the pin to your entrance.</p>
              </div>
              <LocationPicker
                v-model="placePoint"
                v-model:confirmed="placePinConfirmed"
                v-model:address="placeForm.address"
                :center="{ lat: 8.8471, lng: 7.8731 }"
                address-search
                simple
              />
            </div>

            <label class="flex min-h-11 items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300">
              <input v-model="placeForm.is_default" type="checkbox" class="h-4 w-4 accent-emerald-700">
              Use as my default delivery address
            </label>
            <p v-if="!placePinConfirmed" class="text-xs text-slate-500 dark:text-slate-400">Confirm the map pin to enable saving.</p>
            <p v-if="placeSaveError" role="alert" class="break-words rounded-xl border border-rose-200 bg-rose-50 px-3 py-2.5 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/50 dark:text-rose-200">
              {{ placeSaveError }}
            </p>
            <div class="flex gap-2">
              <button v-if="placeForm.id" type="button" class="min-h-12 flex-1 rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold text-slate-700 dark:border-slate-700 dark:text-slate-200" @click="resetPlaceForm">Cancel edit</button>
              <button type="submit" class="min-h-12 flex-1 rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="isSaving || isOffline || !placePinConfirmed">{{ isSaving ? 'Saving…' : placeForm.id ? 'Save changes' : 'Save place' }}</button>
            </div>
          </form>

          <section v-if="places.length" class="space-y-2" aria-labelledby="saved-places-heading">
            <h2 id="saved-places-heading" class="text-sm font-bold text-slate-900 dark:text-slate-100">Saved places</h2>
            <article v-for="place in places" :key="place.id" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0 flex-1">
                  <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ place.label }}</h3>
                    <span v-if="place.is_default" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">Default</span>
                  </div>
                  <p class="mt-1 break-words text-xs text-slate-600 dark:text-slate-300">{{ place.address }}</p>
                  <p v-if="place.landmark" class="mt-1 break-words text-xs text-slate-500 dark:text-slate-400">{{ place.landmark }}</p>
                  <p class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">{{ Number(place.latitude).toFixed(6) }}, {{ Number(place.longitude).toFixed(6) }}</p>
                </div>
                <div class="flex shrink-0 flex-col gap-1">
                  <button type="button" class="min-h-12 rounded-lg border border-emerald-200 px-3 text-xs font-bold text-emerald-800 dark:border-emerald-800 dark:text-emerald-300" @click="editPlace(place)">Edit</button>
                  <button type="button" class="min-h-12 rounded-lg px-3 text-xs font-bold text-rose-700 dark:text-rose-300" @click="removePlace(place)">Remove</button>
                </div>
              </div>
            </article>
          </section>
          <EmptyState v-else title="No saved places" description="Your saved address will appear here after you add it." />
        </section>

        <section v-else-if="section === 'security'" class="space-y-4">
          <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Lock this device</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">Biometric unlock protects this device only. It does not sign out or lock your other devices.</p>
            <div class="mt-4 flex items-center justify-between gap-3"><span class="text-sm font-semibold text-slate-700 dark:text-slate-200">{{ authStore.isBiometricEnabled ? 'Biometric lock is on' : 'Biometric lock is off' }}</span><button type="button" class="rounded-xl px-4 py-2 text-xs font-bold text-white" :class="authStore.isBiometricEnabled ? 'bg-rose-700' : 'bg-emerald-700'" :disabled="isOffline" @click="setDeviceLock(!authStore.isBiometricEnabled)">{{ authStore.isBiometricEnabled ? 'Turn off' : 'Turn on' }}</button></div>
          </article>
          <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Delivery notifications</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Choose whether Pikit sends delivery status updates.</p>
            <label class="mt-4 flex items-center justify-between gap-3"><span class="text-sm font-semibold text-slate-700 dark:text-slate-200">Delivery updates</span><input v-model="notificationDeliveryUpdates" type="checkbox" class="h-5 w-5 accent-emerald-700" :disabled="isOffline"></label>
            <button type="button" class="mt-4 min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2 text-sm font-bold text-white disabled:opacity-50" :disabled="isOffline" @click="saveNotifications">Save preference</button>
          </article>
          <article class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Push alerts</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
              {{ pushPermission.permission === 'granted' ? 'Notifications are allowed on this device.' : 'Get important delivery and account updates on this device.' }}
            </p>
            <button type="button" class="mt-4 min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2 text-sm font-bold text-white disabled:opacity-50" :disabled="isOffline || isEnablingPush" @click="enablePushAlerts">
              {{ isEnablingPush ? 'Enabling…' : pushPermission.permission === 'granted' ? 'Refresh push setup' : 'Enable push alerts' }}
            </button>
          </article>
        </section>

        <section v-else-if="section === 'refunds'" class="space-y-3">
          <article v-for="item in refundRequests" :key="item.id" class="space-y-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-start justify-between gap-3"><div><h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Refund · {{ item.job_reference || `#${item.refund_id}` }}</h2><p class="mt-1 text-xs text-slate-500">{{ item.request_note || 'The operations team requested bank details for this refund.' }}</p></div><span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-bold capitalize text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ item.status }}</span></div>
            <form v-if="item.status === 'requested'" class="space-y-3 border-t border-slate-100 pt-4 dark:border-slate-800" @submit.prevent="submitRefundDetails(item)">
              <p class="text-[11px] font-semibold text-amber-700 dark:text-amber-300">Submit only through this secure account page. Details are encrypted at rest.</p>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Bank name<input v-model="refundForms[item.id].bank_name" type="text" maxlength="120" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Account name<input v-model="refundForms[item.id].account_name" type="text" maxlength="120" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
              <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300">Account number<input v-model="refundForms[item.id].account_number" type="text" inputmode="numeric" autocomplete="off" maxlength="20" required class="mt-1.5 w-full rounded-xl border border-slate-200 bg-white px-3.5 py-3 text-sm dark:border-slate-700 dark:bg-slate-800"></label>
              <button type="submit" class="min-h-12 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white disabled:opacity-50" :disabled="isSaving || isOffline">{{ isSaving ? 'Submitting…' : 'Submit bank details' }}</button>
            </form>
            <p v-else-if="item.status === 'submitted'" class="text-xs text-emerald-700 dark:text-emerald-300">Bank details submitted securely. You can contact support if you need to update them.</p>
          </article>
          <EmptyState v-if="refundRequests.length === 0" title="No refund details requested" description="For your privacy, bank details are collected only when a refund needs a bank transfer." />
        </section>
      </template>
    </main>
    <div
      v-if="showKycStatusDialog"
      class="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/60 p-4"
      @click.self="closeKycStatusDialog"
      @keydown.esc.prevent="closeKycStatusDialog"
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="kyc-status-title"
        class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-700 dark:bg-slate-900"
      >
        <div v-if="kycUploadState === 'uploading'" role="status" aria-live="polite" aria-busy="true" class="text-center">
          <svg class="mx-auto h-9 w-9 animate-spin text-emerald-700 dark:text-emerald-300" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.373 0 0 5.373 0 12h4z" />
          </svg>
          <h2 id="kyc-status-title" ref="kycDialogHeading" tabindex="-1" class="mt-4 text-base font-bold text-slate-900 dark:text-slate-100">Submitting your documents</h2>
          <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">Your ID is being sent to Pikit for review. Please wait and keep this screen open.</p>
        </div>

        <div v-else-if="kycUploadState === 'submitted'" role="status" aria-live="polite" class="text-center">
          <span class="mx-auto grid h-11 w-11 place-items-center rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="m5 12 4 4L19 6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <h2 id="kyc-status-title" ref="kycDialogHeading" tabindex="-1" class="mt-4 text-base font-bold text-slate-900 dark:text-slate-100">Documents submitted</h2>
          <p class="mt-2 text-sm leading-relaxed text-slate-600 dark:text-slate-300">We received your ID. It is now waiting for manual review. We’ll update your account when the review is complete.</p>
          <button type="button" class="mt-5 min-h-11 w-full rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-bold text-white" @click="closeKycStatusDialog">Done</button>
        </div>

        <div v-else role="alert" aria-live="assertive">
          <span class="grid h-10 w-10 place-items-center rounded-full bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300" aria-hidden="true">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"><path d="M12 8v4m0 4h.01M10.3 3.9 1.8 18.6A1.6 1.6 0 0 0 3.2 21h17.6a1.6 1.6 0 0 0 1.4-2.4L13.7 3.9a2 2 0 0 0-3.4 0Z" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
          </span>
          <h2 id="kyc-status-title" ref="kycDialogHeading" tabindex="-1" class="mt-3 text-base font-bold text-slate-900 dark:text-slate-100">We couldn’t submit your ID</h2>
          <p class="mt-2 text-sm leading-relaxed text-slate-700 dark:text-slate-300">{{ kycErrorSummary }}</p>
          <details v-if="kycTechnicalDetails" class="mt-3 rounded-xl bg-slate-50 p-3 text-xs dark:bg-slate-800">
            <summary class="cursor-pointer font-semibold text-slate-700 dark:text-slate-200">Technical details for support</summary>
            <p class="mt-2 break-words leading-relaxed text-slate-600 dark:text-slate-300">{{ kycTechnicalDetails }}</p>
          </details>
          <button type="button" class="mt-5 min-h-11 w-full rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-800 dark:border-slate-600 dark:text-slate-100" @click="closeKycStatusDialog">Back to form</button>
        </div>
      </section>
    </div>
  </div>
</template>
