<script setup>
const letters = 'Pikit'.split('');
</script>

<template>
  <main class="pikit-splash" role="status" aria-live="polite" aria-label="Starting Pikit">
    <div class="pikit-splash__brand">
      <div class="pikit-splash__halo" aria-hidden="true">
        <svg class="pikit-splash__logo" viewBox="0 0 196 196" role="presentation">
          <rect width="196" height="196" rx="48" fill="#0b6f50" />
          <g fill="none" stroke="#ecfdf5" stroke-linecap="round" stroke-linejoin="round" stroke-width="7">
            <path d="m42 84 54-29 54 29-54 30-54-30Z" />
            <path d="M42 84v53l54 30 54-30V84" />
            <path d="M96 114v53" />
          </g>
          <path
            class="pikit-splash__route"
            d="M76 137c20 4 35-2 48-20"
            fill="none"
            stroke="#6ee7b7"
            stroke-dasharray="1 9"
            stroke-linecap="round"
            stroke-width="6"
          />
          <g class="pikit-splash__pin">
            <path d="M145 23c-18 0-32 14-32 32 0 24 32 54 32 54s32-30 32-54c0-18-14-32-32-32Z" fill="#ecfdf5" />
            <circle cx="145" cy="55" r="9" fill="#0b6f50" />
          </g>
        </svg>
      </div>
      <h1 class="pikit-splash__wordmark" aria-label="Pikit">
        <span
          v-for="(letter, index) in letters"
          :key="index"
          class="pikit-splash__letter"
          aria-hidden="true"
          :style="{ animationDelay: `${620 + index * 90}ms` }"
        >{{ letter }}</span>
      </h1>
    </div>

    <div class="pikit-splash__dots" aria-hidden="true">
      <span></span>
      <span></span>
      <span></span>
    </div>
    <span class="sr-only">Starting Pikit</span>
  </main>
</template>

<style scoped>
.pikit-splash {
  position: fixed;
  inset: 0;
  z-index: 1000;
  isolation: isolate;
  display: grid;
  overflow: hidden;
  place-items: center;
  background: linear-gradient(135deg, #d1fae5 0%, #ecfdf5 42%, #f8fffb 70%, #d1fae5 100%);
}

.pikit-splash::before {
  position: absolute;
  z-index: -1;
  inset: -45%;
  content: "";
  background: linear-gradient(112deg, transparent 43%, rgb(255 255 255 / 0.76) 49%, rgb(167 243 208 / 0.34) 52%, transparent 59%);
  transform: translateX(-55%) rotate(12deg);
  animation: pikit-splash-sweep 2.8s ease-in-out infinite;
}

.pikit-splash::after {
  position: absolute;
  z-index: -1;
  width: min(74vw, 300px);
  aspect-ratio: 1;
  border-radius: 50%;
  background: rgb(255 255 255 / 0.34);
  content: "";
  filter: blur(2px);
  animation: pikit-splash-ambient 3.6s ease-in-out infinite;
}

.pikit-splash__brand {
  display: flex;
  flex-direction: column;
  align-items: center;
  transform: translateY(-3vh);
}

.pikit-splash__halo {
  position: relative;
  display: grid;
  width: 180px;
  height: 180px;
  place-items: center;
}

.pikit-splash__halo::before,
.pikit-splash__halo::after {
  position: absolute;
  inset: 14px;
  border: 1px solid rgb(16 185 129 / 0.16);
  border-radius: 50%;
  content: "";
  transform: scale(0.78);
  opacity: 0;
  animation: pikit-splash-halo 2.8s ease-out infinite;
}

.pikit-splash__halo::after {
  animation-delay: 1.4s;
}

.pikit-splash__logo {
  z-index: 1;
  width: 124px;
  height: 124px;
  border-radius: 31px;
  box-shadow: 0 18px 38px rgb(6 78 59 / 0.18);
  opacity: 0;
  animation:
    pikit-splash-logo-arrive 720ms cubic-bezier(0.2, 0.8, 0.2, 1) 120ms forwards,
    pikit-splash-logo-breathe 3.8s ease-in-out 900ms infinite;
}

.pikit-splash__route {
  stroke-dashoffset: 22;
  animation: pikit-splash-route 850ms ease-out 520ms forwards;
}

.pikit-splash__pin {
  transform-box: fill-box;
  transform-origin: center;
  animation: pikit-splash-pin 650ms cubic-bezier(0.2, 0.9, 0.3, 1.2) 420ms both;
}

.pikit-splash__wordmark {
  display: flex;
  margin: 20px 0 0;
  font-size: clamp(42px, 12vw, 50px);
  font-weight: 800;
  letter-spacing: -0.06em;
  line-height: 1;
  opacity: 0;
  transform: translateY(9px);
  animation: pikit-splash-wordmark 520ms ease-out 420ms forwards;
}

.pikit-splash__letter {
  display: inline-block;
  color: #0b6f50;
  animation: pikit-splash-letter-color 520ms ease-out both;
}

.pikit-splash__dots {
  position: absolute;
  bottom: max(34px, env(safe-area-inset-bottom));
  display: flex;
  gap: 8px;
}

.pikit-splash__dots span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #0b6f50;
  animation: pikit-splash-dot 1.1s ease-in-out infinite;
}

.pikit-splash__dots span:nth-child(2) {
  animation-delay: 140ms;
}

.pikit-splash__dots span:nth-child(3) {
  animation-delay: 280ms;
}

@keyframes pikit-splash-sweep {
  0%, 12% { transform: translateX(-65%) rotate(12deg); }
  68%, 100% { transform: translateX(65%) rotate(12deg); }
}

@keyframes pikit-splash-ambient {
  0%, 100% { transform: scale(0.88); opacity: 0.48; }
  50% { transform: scale(1.08); opacity: 0.9; }
}

@keyframes pikit-splash-halo {
  0% { transform: scale(0.78); opacity: 0.52; }
  100% { transform: scale(1.2); opacity: 0; }
}

@keyframes pikit-splash-logo-arrive {
  from { opacity: 0; transform: translateY(20px) scale(0.84); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes pikit-splash-logo-breathe {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-3px); }
}

@keyframes pikit-splash-route {
  to { stroke-dashoffset: 0; }
}

@keyframes pikit-splash-pin {
  from { opacity: 0; transform: translateY(-9px) scale(0.72); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

@keyframes pikit-splash-wordmark {
  to { opacity: 1; transform: translateY(0); }
}

@keyframes pikit-splash-letter-color {
  from { color: #0b6f50; }
  to { color: #064e3b; }
}

@keyframes pikit-splash-dot {
  0%, 60%, 100% { opacity: 0.35; transform: scale(0.78); }
  30% { opacity: 1; transform: scale(1); }
}

@media (prefers-reduced-motion: reduce) {
  .pikit-splash,
  .pikit-splash::before,
  .pikit-splash::after,
  .pikit-splash__halo::before,
  .pikit-splash__halo::after,
  .pikit-splash__logo,
  .pikit-splash__route,
  .pikit-splash__pin,
  .pikit-splash__wordmark,
  .pikit-splash__letter,
  .pikit-splash__dots span {
    animation: none;
  }

  .pikit-splash__logo,
  .pikit-splash__wordmark {
    opacity: 1;
    transform: none;
  }

  .pikit-splash__route {
    stroke-dashoffset: 0;
  }

  .pikit-splash__letter {
    color: #064e3b;
  }
}
</style>
