import { defineStore } from 'pinia';
import { ref } from 'vue';
import { api } from '../services/api';

export const useNotificationsStore = defineStore('notifications', () => {
  const notifications = ref([]);
  const unreadCount = ref(null);
  const isLoading = ref(false);
  const error = ref('');

  async function fetchNotifications() {
    isLoading.value = true;
    error.value = '';
    try {
      const response = await api.get('/me/notifications');
      notifications.value = response.notifications;
      unreadCount.value = response.unread_count;
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not load notifications.';
      return false;
    } finally {
      isLoading.value = false;
    }
  }

  async function markAsRead(id) {
    error.value = '';
    try {
      const response = await api.patch(`/me/notifications/${encodeURIComponent(id)}/read`, {});
      notifications.value = notifications.value.map((notification) => (
        notification.id === id
          ? { ...notification, read_at: response.read_at }
          : notification
      ));
      if (unreadCount.value !== null) {
        unreadCount.value = Math.max(0, unreadCount.value - 1);
      }
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not mark this notification as read.';
      return false;
    }
  }

  async function markAllAsRead() {
    error.value = '';
    try {
      await api.post('/me/notifications/read-all', {});
      const readAt = new Date().toISOString();
      notifications.value = notifications.value.map((notification) => ({
        ...notification,
        read_at: notification.read_at || readAt,
      }));
      unreadCount.value = 0;
      return true;
    } catch (requestError) {
      error.value = requestError.message || 'Could not mark notifications as read.';
      return false;
    }
  }

  function clearNotifications() {
    notifications.value = [];
    unreadCount.value = null;
    error.value = '';
  }

  return {
    notifications,
    unreadCount,
    isLoading,
    error,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
    clearNotifications,
  };
});
