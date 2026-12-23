<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { loadAppContent } from '../services/appContent';
import LoadingState from '../components/common/LoadingState.vue';
import EmptyState from '../components/common/EmptyState.vue';
import ErrorState from '../components/common/ErrorState.vue';

const router = useRouter();
const content = ref(null);
const loading = ref(true);
const error = ref('');
const offline = ref(!navigator.onLine);
const faqs = computed(() => content.value?.feature_flags?.help_center ? content.value.help.faqs : []);

async function loadContent() {
  loading.value = true;
  error.value = '';
  offline.value = !navigator.onLine;
  try {
    const result = await loadAppContent();
    content.value = result.content;
    offline.value = offline.value || result.source !== 'remote';
  } catch (loadError) {
    error.value = loadError.message || 'Could not load help content.';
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
      <div><p class="text-xs font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Pikit support</p><h1 class="text-xl font-bold text-slate-900 dark:text-slate-100">Help & contact</h1></div>
    </header>

    <div v-if="offline && !loading" class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-900 dark:bg-amber-950/50 dark:text-amber-200" role="status">
      Offline — showing saved help content.
    </div>
    <LoadingState v-if="loading" message="Loading help content..." variant="content" />
    <ErrorState v-else-if="error" :message="error" @retry="loadContent" />
    <template v-else>
      <section v-if="content?.feature_flags?.help_center && content.help.faqs.length" class="space-y-3">
        <article v-for="(faq, index) in content.help.faqs" :key="index" class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
          <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ faq.question }}</h2>
          <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ faq.answer }}</p>
        </article>
      </section>
      <EmptyState v-else title="Help articles are not available" description="Contact our support team using the details below." />

      <section v-if="content?.feature_flags?.help_center" class="mt-5 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Contact support</h2>
        <div class="mt-3 grid gap-2 text-sm">
          <a v-if="content.help.contact.phone" :href="`tel:${content.help.contact.phone}`" class="text-emerald-800 dark:text-emerald-300">Call {{ content.help.contact.phone }}</a>
          <a v-if="content.help.contact.email" :href="`mailto:${content.help.contact.email}`" class="text-emerald-800 dark:text-emerald-300">{{ content.help.contact.email }}</a>
          <a v-if="content.help.contact.whatsapp_url" :href="content.help.contact.whatsapp_url" target="_blank" rel="noreferrer" class="text-emerald-800 dark:text-emerald-300">Message us on WhatsApp</a>
          <p v-if="!content.help.contact.phone && !content.help.contact.email && !content.help.contact.whatsapp_url" class="text-slate-500 dark:text-slate-400">Contact details have not been added yet.</p>
        </div>
      </section>
      <button type="button" class="mt-4 w-full rounded-xl border border-slate-200 bg-white py-3 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200" @click="loadContent">Refresh help content</button>
    </template>
  </main>
</template>
