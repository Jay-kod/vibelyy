<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { loadAppContent } from '../services/appContent';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const route = useRoute();
const router = useRouter();
const content = ref(null);
const loading = ref(true);
const error = ref('');
const offline = ref(!navigator.onLine);
const document = computed(() => content.value?.legal?.[route.params.page] || null);
const pageTitle = computed(() => route.params.page === 'privacy' ? 'Privacy policy' : 'Terms of service');

async function loadContent() {
  loading.value = true;
  error.value = '';
  offline.value = !navigator.onLine;
  try {
    const result = await loadAppContent();
    content.value = result.content;
    offline.value = offline.value || result.source !== 'remote';
  } catch (loadError) {
    error.value = loadError.message || 'Could not load this page.';
  } finally {
    loading.value = false;
  }
}

onMounted(loadContent);
</script>

<template>
  <main class="app-shell-page mx-auto max-w-lg bg-slate-50 px-4 py-5 dark:bg-slate-950">
    <header class="mb-5 flex items-center gap-3">
      <button type="button" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-slate-600 dark:text-slate-300" @click="router.back()">← Back</button>
      <div><p class="text-xs font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Pikit</p><h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">{{ document?.title || pageTitle }}</h1></div>
    </header>

    <div v-if="offline && !loading" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200" role="status">
      Offline — showing saved legal content.
    </div>
    <LoadingState v-if="loading" message="Loading legal information..." variant="content" />
    <ErrorState v-else-if="error" :message="error" @retry="loadContent" />
    <section v-else-if="content?.feature_flags?.legal_pages && document?.body" class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
      <h2 class="text-lg font-bold text-slate-900 dark:text-slate-100">{{ document.title }}</h2>
      <p class="mt-4 whitespace-pre-line text-sm leading-7 text-slate-700 dark:text-slate-300">{{ document.body }}</p>
    </section>
    <EmptyState v-else title="This page is not available" description="The legal information has not been published yet." />
  </main>
</template>
