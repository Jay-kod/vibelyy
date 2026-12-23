<template>
  <div class="screen-safe bg-white text-slate-900 flex flex-col justify-between max-w-md mx-auto p-6 select-none dark:bg-slate-950 dark:text-slate-100">
    <!-- Header with Skip button -->
    <div class="flex justify-between items-center pt-2">
      <div class="flex items-center space-x-1.5">
        <img src="/pikit-mark.svg" alt="" class="h-6 w-6 shrink-0">
        <span class="text-sm font-bold text-gray-900 tracking-tight dark:text-gray-100">Pikit</span>
      </div>
      <button
        v-if="currentSlide < slides.length - 1"
        @click="finishOnboarding"
        class="text-xs font-semibold text-gray-400 hover:text-gray-600 px-2 py-1 rounded transition dark:text-gray-500 dark:hover:text-gray-300"
      >
        Skip
      </button>
    </div>

    <!-- Slide Content -->
    <div class="flex-1 flex flex-col items-center justify-center text-center px-4 my-8">
      <div class="w-40 h-40 mb-6 rounded-[2rem] bg-primary-50 flex items-center justify-center text-primary-500 shadow-sm ring-1 ring-emerald-900/5 overflow-hidden dark:bg-slate-800 dark:ring-white/10">
        <img
          v-if="slides[currentSlide]?.image_url && !failedImageSlides[slides[currentSlide].id]"
          :src="appContentImageUrl(slides[currentSlide].image_url)"
          :alt="slides[currentSlide].image_alt || ''"
          class="w-full h-full object-cover"
          @error="markImageFailed(slides[currentSlide].id)"
        >
        <svg v-else-if="slides[currentSlide]?.icon === 'depot'" class="w-12 h-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
        </svg>
        <svg v-else-if="slides[currentSlide]?.icon === 'price'" class="w-12 h-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <svg v-else class="w-12 h-12" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
        </svg>
      </div>

      <h2 class="text-xl font-bold text-gray-900 mb-2.5 tracking-tight dark:text-gray-100">
        {{ slides[currentSlide]?.title }}
      </h2>
      <p class="text-xs text-gray-500 leading-relaxed max-w-xs dark:text-gray-400">
        {{ slides[currentSlide]?.description }}
      </p>
    </div>

    <!-- Footer: Indicators + Primary Action -->
    <div class="space-y-6 pb-2">
      <!-- Dots -->
      <div class="flex justify-center items-center space-x-1.5">
        <span
          v-for="(_, idx) in slides"
          :key="idx"
          class="h-1.5 rounded-full transition-all duration-300"
          :class="currentSlide === idx ? 'w-6 bg-primary-500' : 'w-1.5 bg-gray-200 dark:bg-gray-700'"
        />
      </div>

      <!-- Action Button -->
      <button
        @click="nextSlide"
        class="w-full py-3.5 px-4 rounded-xl text-white font-bold text-sm bg-primary-500 hover:bg-primary-600 active:bg-primary-700 shadow-md shadow-primary-500/25 transition duration-150 flex items-center justify-center space-x-2"
      >
        <span>{{ currentSlide === slides.length - 1 ? 'Get Started' : 'Next' }}</span>
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
        </svg>
      </button>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import { appContentImageUrl, BUNDLED_APP_CONTENT, loadAppContent } from '../services/appContent';

const router = useRouter();
const authStore = useAuthStore();
const currentSlide = ref(0);
const failedImageSlides = ref({});

const slides = ref(BUNDLED_APP_CONTENT.onboarding.slides);

onMounted(async () => {
  const { content } = await loadAppContent();
  slides.value = content.onboarding.slides;
  failedImageSlides.value = {};
  currentSlide.value = Math.min(currentSlide.value, slides.value.length - 1);
});

function markImageFailed(slideId) {
  failedImageSlides.value = { ...failedImageSlides.value, [slideId]: true };
}

function nextSlide() {
  if (currentSlide.value < slides.length - 1) {
    currentSlide.value++;
  } else {
    finishOnboarding();
  }
}

function finishOnboarding() {
  authStore.setOnboardingSeen();
  router.replace({ name: 'login' });
}
</script>
