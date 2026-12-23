import { Capacitor } from '@capacitor/core';
import { PushNotifications } from '@capacitor/push-notifications';
import { api } from './api';

const TOKEN_STORAGE_KEY = 'pikit_push_token';
const REGISTRATION_TIMEOUT_MS = 20000;

let listenersPromise = null;
let callbacks = {};
let registrationWaiter = null;

function settleRegistration(method, value) {
  if (!registrationWaiter) return;

  const waiter = registrationWaiter;
  registrationWaiter = null;
  window.clearTimeout(waiter.timeoutId);
  waiter[method](value);
}

function notifyRegistrationError(error) {
  if (registrationWaiter) {
    settleRegistration('reject', error);
    return;
  }

  callbacks.onRegistrationError?.(error);
}

async function saveRegistrationToken(token) {
  localStorage.setItem(TOKEN_STORAGE_KEY, token);

  try {
    await api.post('/devices', {
      token,
      platform: Capacitor.getPlatform(),
    });
    settleRegistration('resolve', true);
  } catch (error) {
    notifyRegistrationError(error);
  }
}

async function addPushListeners() {
  if (listenersPromise) return listenersPromise;

  listenersPromise = Promise.all([
    PushNotifications.addListener('registration', ({ value }) => {
      saveRegistrationToken(value).catch(notifyRegistrationError);
    }),
    PushNotifications.addListener('registrationError', ({ error }) => {
      notifyRegistrationError(new Error(error || 'Push notification registration failed.'));
    }),
    PushNotifications.addListener('pushNotificationReceived', (notification) => {
      callbacks.onNotificationReceived?.(notification);
    }),
    PushNotifications.addListener('pushNotificationActionPerformed', (action) => {
      callbacks.onNotificationAction?.(action.notification?.data || {});
    }),
  ]).catch((error) => {
    listenersPromise = null;
    throw error;
  });

  return listenersPromise;
}

async function registerDevice() {
  return new Promise((resolve, reject) => {
    const timeoutId = window.setTimeout(() => {
      settleRegistration('reject', new Error('Push registration timed out. Check the Firebase app configuration and try again.'));
    }, REGISTRATION_TIMEOUT_MS);

    registrationWaiter = { resolve, reject, timeoutId };
    PushNotifications.register().catch((error) => {
      settleRegistration('reject', error);
    });
  });
}

export async function getPushNotificationPermission() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, permission: 'unsupported' };
  }

  const permission = await PushNotifications.checkPermissions();
  return { supported: true, permission: permission.receive };
}

export async function initializePushNotifications(handlers = {}) {
  callbacks = handlers;
  const permission = await getPushNotificationPermission();

  if (!permission.supported || permission.permission !== 'granted') {
    return permission;
  }

  await addPushListeners();
  await registerDevice();

  return { ...permission, registered: true };
}

export async function enablePushNotifications() {
  if (!Capacitor.isNativePlatform()) {
    return { supported: false, enabled: false, permission: 'unsupported' };
  }

  await addPushListeners();
  let permission = await PushNotifications.checkPermissions();

  if (permission.receive !== 'granted') {
    permission = await PushNotifications.requestPermissions();
  }

  if (permission.receive !== 'granted') {
    return { supported: true, enabled: false, permission: permission.receive };
  }

  await registerDevice();
  return { supported: true, enabled: true, permission: permission.receive };
}

export async function unregisterPushNotifications() {
  const token = localStorage.getItem(TOKEN_STORAGE_KEY);
  if (!token) return;

  let failure = null;

  try {
    await api.delete('/devices', { body: JSON.stringify({ token }) });
  } catch (error) {
    failure = error;
  }

  if (Capacitor.isNativePlatform()) {
    try {
      await PushNotifications.unregister();
    } catch (error) {
      failure ||= error;
    }
  }

  localStorage.removeItem(TOKEN_STORAGE_KEY);

  if (failure) throw failure;
}
