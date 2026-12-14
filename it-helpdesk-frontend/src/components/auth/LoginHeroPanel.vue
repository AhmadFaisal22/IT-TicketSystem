<template>
  <!-- Brand panel beside the sign-in form. Always dark, in both themes.
       Pure CSS: no images or scripts, and it stands still for people who
       ask their system for reduced motion. -->
  <aside class="hero" aria-hidden="true">
    <div class="hero-grid" />
    <div class="hero-glow" />

    <div class="hero-top">
      <img src="/seg-logo-white.svg" alt="" class="h-8 w-auto" />
      <span class="hero-label">IT Ticketing System</span>
    </div>

    <!-- Sun and orbits -->
    <div class="hero-stage">
      <div class="system">
        <div class="orbit orbit-5">
          <span class="dot dot-n dot-soft" />
        </div>
        <div class="orbit orbit-4 reverse">
          <span class="dot dot-n dot-amber" />
          <span class="dot dot-s dot-soft" />
        </div>
        <div class="orbit orbit-3 arc">
          <span class="dot dot-e dot-ember" />
        </div>
        <div class="orbit orbit-2 reverse">
          <span class="dot dot-n dot-white" />
          <span class="dot dot-w dot-amber" />
        </div>
        <div class="orbit orbit-1 arc">
          <span class="dot dot-s dot-ember" />
        </div>

        <div class="halo halo-3" />
        <div class="halo halo-2" />
        <div class="halo halo-1" />
        <div class="core" />
      </div>
    </div>

    <div class="hero-copy">
      <p class="hero-title">{{ t('auth.heroTitle') }}</p>
      <p class="hero-sub">{{ t('auth.heroSubtitle') }}</p>
    </div>
  </aside>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
</script>

<style scoped>
.hero {
  position: relative;
  overflow: hidden;
  min-height: 100vh;
  color: #fff;
  background: linear-gradient(160deg, #1c1917 0%, #131110 55%, #1f0f0d 100%);
  user-select: none;
}

/* Faint cell grid, like the face of a solar panel, fading out from the centre. */
.hero-grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(to right, rgba(255, 255, 255, 0.045) 1px, transparent 1px),
    linear-gradient(to bottom, rgba(255, 255, 255, 0.045) 1px, transparent 1px);
  background-size: 56px 56px;
  -webkit-mask-image: radial-gradient(ellipse 75% 65% at 50% 46%, #000 0%, transparent 100%);
  mask-image: radial-gradient(ellipse 75% 65% at 50% 46%, #000 0%, transparent 100%);
}

.hero-glow {
  position: absolute;
  inset: 0;
  background: radial-gradient(circle at 50% 46%, rgba(203, 58, 48, 0.3) 0%, rgba(184, 35, 28, 0.1) 32%, transparent 60%);
}

.hero-top {
  position: absolute;
  top: 2.25rem;
  left: 2.5rem;
  display: flex;
  align-items: center;
  gap: 0.875rem;
}
.hero-label {
  padding-left: 0.875rem;
  border-left: 1px solid rgba(255, 255, 255, 0.2);
  font-size: 0.8125rem;
  font-weight: 500;
  letter-spacing: 0.02em;
  color: rgba(255, 255, 255, 0.6);
}

.hero-stage {
  position: absolute;
  inset: 0 0 8% 0;
  display: flex;
  align-items: center;
  justify-content: center;
}
.system {
  position: relative;
  width: min(34rem, 80%, 66vh);
  aspect-ratio: 1;
}

/* ── Orbits ── */
.orbit {
  position: absolute;
  top: 50%;
  left: 50%;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.14);
  translate: -50% -50%;
  animation: spin linear infinite;
}
.orbit.reverse { animation-direction: reverse; }
/* A brighter stretch of the ring that sweeps round as it turns. */
.orbit.arc { border-top-color: rgba(228, 143, 134, 0.7); }

.orbit-1 { width: 30%;  height: 30%;  animation-duration: 14s; }
.orbit-2 { width: 47%;  height: 47%;  animation-duration: 24s; }
.orbit-3 { width: 64%;  height: 64%;  animation-duration: 36s; }
.orbit-4 { width: 82%;  height: 82%;  animation-duration: 52s; }
.orbit-5 { width: 100%; height: 100%; animation-duration: 80s; }

.dot {
  position: absolute;
  width: 8px;
  height: 8px;
  border-radius: 9999px;
  translate: -50% -50%;
}
.dot-n { top: 0;    left: 50%; }
.dot-s { top: 100%; left: 50%; }
.dot-e { top: 50%;  left: 100%; }
.dot-w { top: 50%;  left: 0; }

.dot-ember { background: #e48f86; box-shadow: 0 0 12px 2px rgba(217, 101, 90, 0.75); }
.dot-amber { background: #f6c065; box-shadow: 0 0 12px 2px rgba(246, 192, 101, 0.6); }
.dot-white { background: #fff;    box-shadow: 0 0 10px 2px rgba(255, 255, 255, 0.55); width: 6px; height: 6px; }
.dot-soft  { background: rgba(255, 255, 255, 0.55); width: 5px; height: 5px; }

/* ── Sun ── */
.core,
.halo {
  position: absolute;
  top: 50%;
  left: 50%;
  border-radius: 9999px;
  translate: -50% -50%;
}
.core {
  width: 11%;
  height: 11%;
  background: radial-gradient(circle at 38% 34%, #ffe2b0 0%, #f6a65a 34%, #cb3a30 78%, #9c1c16 100%);
  box-shadow: 0 0 36px 8px rgba(217, 101, 90, 0.55), 0 0 90px 24px rgba(184, 35, 28, 0.35);
}
.halo {
  background: radial-gradient(circle, rgba(217, 101, 90, 0.34) 0%, transparent 70%);
  animation: pulse 5s ease-in-out infinite;
}
.halo-1 { width: 20%; height: 20%; }
.halo-2 { width: 30%; height: 30%; animation-delay: -1.6s; opacity: 0.7; }
.halo-3 { width: 42%; height: 42%; animation-delay: -3.2s; opacity: 0.45; }

.hero-copy {
  position: absolute;
  left: 2.5rem;
  right: 2.5rem;
  bottom: 2.75rem;
  max-width: 30rem;
}
.hero-title {
  font-size: 1.625rem;
  line-height: 1.25;
  font-weight: 600;
  letter-spacing: -0.01em;
}
.hero-sub {
  margin-top: 0.5rem;
  font-size: 0.875rem;
  line-height: 1.6;
  color: rgba(255, 255, 255, 0.6);
}

.dark .hero {
  background: linear-gradient(160deg, #20334b, #101b2b 55%, #1c2137);
}
.dark .hero-label { color: var(--secondary); font-size: 0.875rem; }
.dark .hero-sub { color: var(--secondary); font-size: 1rem; }

@media (max-height: 600px) {
  .dark .hero-copy { bottom: 1.5rem; }
  .dark .hero-top { top: 1.5rem; }
  .dark .hero-stage { scale: 0.82; }
}

@keyframes spin {
  to { rotate: 360deg; }
}
@keyframes pulse {
  0%, 100% { scale: 0.92; }
  50%      { scale: 1.12; }
}

@media (prefers-reduced-motion: reduce) {
  .orbit,
  .halo { animation: none; }
}
</style>
