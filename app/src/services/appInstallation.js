import { Capacitor } from '@capacitor/core';
import appPackage from '../../package.json';
import { api } from './api';

const INSTALLATION_ID_KEY = 'pikit_installation_id';
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

function createInstallationId() {
  const cryptoApi = globalThis.crypto;
  if (!cryptoApi?.getRandomValues) {
    throw new Error('Secure random generation is unavailable for installation tracking.');
  }

  const bytes = cryptoApi.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

function getInstallationId() {
  const storedId = localStorage.getItem(INSTALLATION_ID_KEY);
  if (storedId && UUID_PATTERN.test(storedId)) {
    return storedId;
  }

  const installationId = createInstallationId();
  localStorage.setItem(INSTALLATION_ID_KEY, installationId);
  return installationId;
}

export function reportAppInstallation() {
  return api.post('/installations', {
    installation_id: getInstallationId(),
    platform: Capacitor.getPlatform(),
    app_version: appPackage.version,
  });
}
