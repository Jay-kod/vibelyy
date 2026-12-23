import { defineStore } from 'pinia';
import { jobsService } from '../services/jobs';

export const useJobsStore = defineStore('jobs', {
  state: () => ({
    depots: [],
    speedTiers: [],
    sizeTiers: [],
    activeJobs: [],
    pastJobs: [],
    jobDrafts: [],
    currentJob: null,
    currentQuote: null,
    isCalculatingQuote: false,
    isLoading: false,
    error: null,
  }),

  getters: {
    hasActiveJobs: (state) => state.activeJobs.length > 0,
    hasReferenceData: (state) => state.depots.length > 0 && state.speedTiers.length > 0,
  },

  actions: {
    formatKoboToNaira(kobo) {
      if (!kobo && kobo !== 0) return '₦0.00';
      return '₦' + (kobo / 100).toLocaleString('en-NG', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
    },

    async loadReferenceData() {
      if (this.hasReferenceData) return;

      this.isLoading = true;
      this.error = null;

      try {
        const [depotsRes, optionsRes] = await Promise.all([
          jobsService.getDepots(),
          jobsService.getOptions(),
        ]);

        this.depots = depotsRes.data || [];
        this.speedTiers = optionsRes.speed_tiers || [];
        this.sizeTiers = optionsRes.size_tiers || [];
      } catch (err) {
        this.error = err.message || 'Failed to load options.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async calculateQuote(payload) {
      this.isCalculatingQuote = true;
      this.error = null;

      try {
        const res = await jobsService.getQuote(payload);
        this.currentQuote = res;
        return res;
      } catch (err) {
        this.currentQuote = null;
        this.error = err.message;
        throw err;
      } finally {
        this.isCalculatingQuote = false;
      }
    },

    async fetchJobs() {
      this.isLoading = true;
      this.error = null;

      try {
        const res = await jobsService.getJobs();
        const allJobs = res.data || [];

        const activeStatuses = [
          'awaiting_payment',
          'paid',
          'rider_assigned',
          'at_depot',
          'picked_up',
          'in_transit',
          'arrived',
          'disputed',
        ];

        this.activeJobs = allJobs.filter((j) => activeStatuses.includes(j.status));
        this.pastJobs = allJobs.filter((j) => !activeStatuses.includes(j.status));

        return allJobs;
      } catch (err) {
        this.error = err.message || 'Failed to fetch deliveries.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async fetchJobDrafts() {
      const res = await jobsService.getJobDrafts();
      this.jobDrafts = res.data || [];
      return this.jobDrafts;
    },

    async createJobDraft(data = {}, creationKey = null) {
      const res = await jobsService.createJobDraft(data, creationKey);
      const draft = res.draft;
      const existingIndex = this.jobDrafts.findIndex((item) => item.id === draft.id);
      if (existingIndex >= 0) {
        this.jobDrafts[existingIndex] = draft;
      } else {
        this.jobDrafts.unshift(draft);
      }
      return draft;
    },

    async updateJobDraft(id, data) {
      const res = await jobsService.updateJobDraft(id, data);
      const draft = res.data?.id ? res.data : res;
      const index = this.jobDrafts.findIndex((item) => item.id === draft.id);
      if (index >= 0) this.jobDrafts[index] = draft;
      return draft;
    },

    async deleteJobDraft(id) {
      await jobsService.deleteJobDraft(id);
      this.jobDrafts = this.jobDrafts.filter((draft) => draft.id !== id);
    },

    async fetchJob(id) {
      this.isLoading = true;
      this.error = null;

      try {
        const res = await jobsService.getJob(id);
        this.currentJob = res.data || res;
        return this.currentJob;
      } catch (err) {
        this.error = err.message || 'Failed to load delivery details.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async createJob(payload) {
      this.isLoading = true;
      this.error = null;

      try {
        const res = await jobsService.createJob(payload);
        const createdJob = res.job;
        if (createdJob) {
          this.activeJobs.unshift(createdJob);
          this.currentJob = createdJob;
        }
        return res;
      } catch (err) {
        this.error = err.message || 'Failed to create delivery request.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async cancelJob(id, reason = null) {
      this.isLoading = true;
      this.error = null;

      try {
        const res = await jobsService.cancelJob(id, reason);
        if (res.job) {
          this.currentJob = res.job;
          this.activeJobs = this.activeJobs.filter((j) => j.id !== id);
          this.pastJobs.unshift(res.job);
        }
        return res;
      } catch (err) {
        this.error = err.message || 'Failed to cancel job.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async decideLoadApproval(id, decision, reason = null) {
      this.isLoading = true;
      this.error = null;

      try {
        const res = await jobsService.decideLoadApproval(id, decision, reason);
        if (res.job) {
          this.currentJob = res.job;
          if (decision === 'reject') {
            this.activeJobs = this.activeJobs.filter((j) => j.id !== id);
            this.pastJobs.unshift(res.job);
          }
        }
        return res;
      } catch (err) {
        this.error = err.message || 'Failed to submit your decision.';
        throw err;
      } finally {
        this.isLoading = false;
      }
    },

    async initializePayment(id) {
      return jobsService.initializePayment(id);
    },
  },
});
