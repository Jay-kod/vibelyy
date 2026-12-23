import { defineStore } from 'pinia';

const THEME_STORAGE_KEY = 'pikit-theme-mode';
const THEME_MODES = ['Light', 'Night', 'Device'];

export const useThemeStore = defineStore('theme', {
  state: () => ({
    mode: 'Light',
    storageError: '',
    initialized: false,
  }),

  actions: {
    initialize() {
      if (this.initialized) {
        this.applyTheme();
        return;
      }

      try {
        const savedMode = localStorage.getItem(THEME_STORAGE_KEY);
        if (THEME_MODES.includes(savedMode)) {
          this.mode = savedMode;
        }
      } catch (error) {
        console.error('Could not read the saved appearance preference.', error);
        this.storageError = 'Your saved appearance could not be read. Light mode is active.';
      }

      const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');
      systemTheme.addEventListener('change', () => this.applyTheme());
      this.initialized = true;
      this.applyTheme();
    },

    setMode(mode) {
      if (!THEME_MODES.includes(mode)) {
        throw new Error('Choose Light, Night, or Device appearance.');
      }

      try {
        localStorage.setItem(THEME_STORAGE_KEY, mode);
      } catch (error) {
        console.error('Could not save the appearance preference.', error);
        this.storageError = 'Your appearance preference could not be saved.';
        throw new Error(this.storageError, { cause: error });
      }

      this.mode = mode;
      this.storageError = '';
      this.applyTheme();
    },

    cycleMode() {
      const currentIndex = THEME_MODES.indexOf(this.mode);
      const nextMode = THEME_MODES[(currentIndex + 1) % THEME_MODES.length];
      this.setMode(nextMode);
      return nextMode;
    },

    applyTheme() {
      const isDark = this.mode === 'Night'
        || (this.mode === 'Device' && window.matchMedia('(prefers-color-scheme: dark)').matches);

      document.documentElement.classList.toggle('dark', isDark);
    },
  },
});
