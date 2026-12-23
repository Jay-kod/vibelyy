import { defineStore } from 'pinia';
import { ref } from 'vue';
import { riderService } from '../services/rider';

export const useRiderStore = defineStore('rider', () => {
  const profile = ref(null);
  const applied = ref(false);
  const stats = ref({
    active_jobs_count: 0,
    completed_jobs_count: 0,
    total_earned_kobo: 0,
    paid_out_kobo: 0,
    pending_payout_kobo: 0,
  });
  const jobs = ref([]);
  const currentJob = ref(null);
  const isLoading = ref(false);
  const error = ref(null);

  function formatKoboToNaira(kobo) {
    const naira = (Number(kobo) || 0) / 100;
    return `₦${naira.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  }

  async function fetchProfile() {
    isLoading.value = true;
    error.value = null;
    try {
      const res = await riderService.getProfile();
      applied.value = !!res.applied;
      profile.value = res.rider || null;
      if (res.stats && typeof res.stats === 'object') {
        stats.value = {
          active_jobs_count: Number(res.stats.active_jobs_count) || 0,
          completed_jobs_count: Number(res.stats.completed_jobs_count) || 0,
          total_earned_kobo: Number(res.stats.total_earned_kobo) || 0,
          paid_out_kobo: Number(res.stats.paid_out_kobo) || 0,
          pending_payout_kobo: Number(res.stats.pending_payout_kobo) || 0,
        };
      }
      return res;
    } catch (err) {
      error.value = err.message || 'Could not load rider profile.';
      throw err;
    } finally {
      isLoading.value = false;
    }
  }

  async function apply(formData) {
    isLoading.value = true;
    error.value = null;
    try {
      const res = await riderService.apply(formData);
      applied.value = true;
      profile.value = res.rider || null;
      return res;
    } catch (err) {
      error.value = err.message || 'Could not submit rider application.';
      throw err;
    } finally {
      isLoading.value = false;
    }
  }

  async function toggleAvailability(isAvailable) {
    const res = await riderService.setAvailability(isAvailable);
    if (profile.value) {
      profile.value = { ...profile.value, is_available: !!res.is_available };
    }
    return res;
  }

  async function fetchJobs(scope = 'active') {
    isLoading.value = true;
    error.value = null;
    try {
      const res = await riderService.listJobs(scope);
      jobs.value = Array.isArray(res.data) ? res.data : [];
      return jobs.value;
    } catch (err) {
      error.value = err.message || 'Could not load assigned jobs.';
      throw err;
    } finally {
      isLoading.value = false;
    }
  }

  async function fetchJob(jobId) {
    isLoading.value = true;
    error.value = null;
    try {
      const res = await riderService.getJob(jobId);
      currentJob.value = res.data || null;
      return currentJob.value;
    } catch (err) {
      error.value = err.message || 'Could not load job details.';
      throw err;
    } finally {
      isLoading.value = false;
    }
  }

  async function updateJobStatus(jobId, status, note = null) {
    const res = await riderService.updateStatus(jobId, status, note);
    if (res.job) {
      currentJob.value = res.job;
    }
    return res;
  }

  async function uploadJobPhoto(jobId, type, file) {
    const res = await riderService.uploadPhoto(jobId, type, file);
    if (res.photo && currentJob.value && currentJob.value.id === Number(jobId)) {
      const existing = Array.isArray(currentJob.value.photos) ? currentJob.value.photos : [];
      currentJob.value = { ...currentJob.value, photos: [...existing, res.photo] };
    }
    return res;
  }

  async function verifyJobLoad(jobId, payload) {
    const res = await riderService.verifyLoad(jobId, payload);
    if (res.job) {
      currentJob.value = res.job;
    }
    return res;
  }

  async function verifyJobPin(jobId, pin) {
    const res = await riderService.verifyPin(jobId, pin);
    if (res.job) {
      currentJob.value = res.job;
    }
    return res;
  }

  return {
    profile,
    applied,
    stats,
    jobs,
    currentJob,
    isLoading,
    error,
    formatKoboToNaira,
    fetchProfile,
    apply,
    toggleAvailability,
    fetchJobs,
    fetchJob,
    updateJobStatus,
    uploadJobPhoto,
    verifyJobLoad,
    verifyJobPin,
  };
});
