import { api } from './api';

export const riderService = {
  getProfile() {
    return api.get('/rider/profile');
  },

  apply(formData) {
    return api.upload('/rider/apply', formData);
  },

  setAvailability(isAvailable) {
    return api.patch('/rider/availability', { is_available: Boolean(isAvailable) });
  },

  listJobs(scope = 'active') {
    const query = encodeURIComponent(scope);
    return api.get(`/rider/jobs?scope=${query}`);
  },

  getJob(jobId) {
    return api.get(`/rider/jobs/${jobId}`);
  },

  updateStatus(jobId, status, note = null) {
    const payload = { status };
    if (note && String(note).trim()) {
      payload.note = String(note).trim();
    }
    return api.post(`/rider/jobs/${jobId}/status`, payload);
  },

  uploadPhoto(jobId, type, file) {
    const formData = new FormData();
    formData.append('type', type);
    formData.append('photo', file);
    return api.upload(`/rider/jobs/${jobId}/photos`, formData);
  },

  verifyLoad(jobId, payload) {
    return api.post(`/rider/jobs/${jobId}/verify-load`, payload);
  },

  verifyPin(jobId, pin) {
    return api.post(`/rider/jobs/${jobId}/verify-pin`, { pin });
  },
};
