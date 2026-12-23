import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';

function validateProductionConfig(apiBaseUrl) {
  if (!apiBaseUrl) {
    throw new Error('Production builds require VITE_API_BASE_URL, for example https://api.example.com/api/v1.');
  }

  if (apiBaseUrl === '/api/v1') {
    return;
  }

  let apiUrl;
  try {
    apiUrl = new URL(apiBaseUrl);
  } catch {
    throw new Error('VITE_API_BASE_URL must be an absolute HTTPS URL ending in /api/v1.');
  }

  const localHosts = new Set(['localhost', '127.0.0.1', '::1', '[::1]', '10.0.2.2']);
  const path = apiUrl.pathname.replace(/\/+$/, '');

  if (
    apiUrl.protocol !== 'https:'
    || localHosts.has(apiUrl.hostname.toLowerCase())
    || apiUrl.hostname.toLowerCase().endsWith('.localhost')
    || !path.endsWith('/api/v1')
    || apiUrl.username
    || apiUrl.password
    || apiUrl.search
    || apiUrl.hash
  ) {
    throw new Error('VITE_API_BASE_URL must be a public HTTPS URL ending in /api/v1 without credentials, query parameters, or fragments.');
  }
}

export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), 'VITE_');
  const apiBaseUrl = process.env.VITE_API_BASE_URL ?? env.VITE_API_BASE_URL;

  if (mode === 'production') {
    validateProductionConfig(apiBaseUrl);
  }

  return {
    plugins: [vue()],
    resolve: {
      alias: {
        '@': fileURLToPath(new URL('./src', import.meta.url))
      }
    },
    server: {
      port: 3000
    }
  };
});
