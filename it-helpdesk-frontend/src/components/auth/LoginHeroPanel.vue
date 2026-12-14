<template>
  <aside class="hero" aria-hidden="true">
    <div class="hero-top">
      <img src="/seg-logo-white.svg" alt="" class="h-8 w-auto" />
      <span class="hero-label">IT Ticketing System</span>
    </div>

    <div class="hero-stage" />

    <p class="hero-copy">{{ t('auth.heroTitle') }}</p>
  </aside>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<style scoped>
.hero {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  grid-template-rows: auto minmax(0, 1fr) auto;
  padding: 2.25rem 2.5rem 2.75rem;
  color: #fff;
  background:
    radial-gradient(ellipse at 50% 45%, #c4472826, transparent 66%),
    linear-gradient(160deg, #1c1917, #131110 55%, #1f0f0d);
  user-select: none;
}

.hero::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background-image:
    linear-gradient(to right, rgba(255, 255, 255, 0.045) 1px, transparent 1px),
    linear-gradient(to bottom, rgba(255, 255, 255, 0.045) 1px, transparent 1px);
  background-size: 56px 56px;
  -webkit-mask-image: radial-gradient(ellipse 75% 65% at center, #000 0%, transparent 100%);
  mask-image: radial-gradient(ellipse 75% 65% at center, #000 0%, transparent 100%);
}

.hero-top {
  display: flex;
  align-items: center;
  gap: 0.875rem;
}
.hero-label {
  padding-left: 0.875rem;
  border-left: 1px solid rgba(255, 255, 255, 0.2);
  font-size: 0.875rem;
  font-weight: 500;
  letter-spacing: 0.02em;
  color: #e0dcd8;
}

.hero-stage {
  margin: 3% -1.3%;
  background: url('@/assets/solar-factory.svg') center / contain no-repeat;
}

/* The SVG stays still unless the page explicitly opts into animation. */
@media (prefers-reduced-motion: no-preference) {
  .hero-stage { background-image: url('@/assets/solar-factory.svg#animate'); }
}

.hero-copy {
  font-size: clamp(1.25rem, 2.25vw, 1.625rem);
  line-height: 1.25;
  font-weight: 600;
  letter-spacing: -0.01em;
  white-space: nowrap;
}

.dark .hero {
  background:
    radial-gradient(ellipse at 48% 48%, #3278a53d, #2466a114 41%, transparent 69%),
    linear-gradient(160deg, #20334b, #101b2b 55%, #1c2137);
}
.dark .hero-label { color: var(--secondary); }

@media (max-height: 680px) {
  .hero { padding-block: 1.5rem; }
  .hero-stage { margin-block: 0.625rem; }
}
</style>
