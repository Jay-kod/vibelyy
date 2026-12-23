import { request } from './api';

export const jobsService = {
  /**
   * Fetch active pickup depots in Keffi.
   */
  async getDepots() {
    return request('/depots');
  },

  /**
   * Fetch speed and size tiers with pricing rates.
   */
  async getOptions() {
    return request('/options');
  },

  /**
   * Get an instant itemized price quote for delivery parameters.
   */
  async getQuote(data) {
    return request('/quotes', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  /**
   * List jobs for the authenticated user.
   */
  async getJobs(params = {}) {
    const query = new URLSearchParams(params).toString();
    return request(`/jobs${query ? `?${query}` : ''}`);
  },

  /**
   * List the authenticated user's saved request drafts.
   */
  async getJobDrafts() {
    return request('/job-drafts');
  },

  /**
   * Create a new request draft.
   */
  async createJobDraft(data = {}, creationKey = null) {
    return request('/job-drafts', {
      method: 'POST',
      body: JSON.stringify({
        data,
        ...(creationKey ? { creation_key: creationKey } : {}),
      }),
    });
  },

  /**
   * Save the latest request form values to a draft.
   */
  async updateJobDraft(id, data) {
    return request(`/job-drafts/${id}`, {
      method: 'PATCH',
      body: JSON.stringify({ data }),
    });
  },

  /**
   * Delete a saved request draft.
   */
  async deleteJobDraft(id) {
    return request(`/job-drafts/${id}`, {
      method: 'DELETE',
    });
  },

  /**
   * Get full details of a specific job (timeline, rider, PIN, photos).
   */
  async getJob(id) {
    return request(`/jobs/${id}`);
  },

  /**
   * Create a new waybill pickup and delivery request.
   */
  async createJob(jobData) {
    return request('/jobs', {
      method: 'POST',
      body: JSON.stringify(jobData),
    });
  },

  /**
   * Cancel an active job request before pickup.
   */
  async cancelJob(id, reason = null) {
    return request(`/jobs/${id}/cancel`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    });
  },

  /**
   * Approve or decline a rider-verified load size/weight fee adjustment.
   */
  async decideLoadApproval(id, decision, reason = null) {
    const payload = { decision };
    if (reason && String(reason).trim()) {
      payload.reason = String(reason).trim();
    }
    return request(`/jobs/${id}/load-approval`, {
      method: 'POST',
      body: JSON.stringify(payload),
    });
  },

  /**
   * Initialize Paystack payment for an awaiting_payment job.
   */
  async initializePayment(id) {
    return request(`/jobs/${id}/pay`, {
      method: 'POST',
    });
  },
};
