<script setup lang="ts">
import AppControls from './components/AppControls.vue'
import CookieBanner from './components/CookieBanner.vue'
import { navigating } from './router'
import { t } from './i18n'
</script>

<template>
  <!-- a screen change that takes a moment: the tap was heard -->
  <div v-if="navigating" class="progress" role="progressbar" :aria-label="t('loadingScreen')" />
  <AppControls />
  <RouterView v-slot="{ Component, route }">
    <Transition name="fade" mode="out-in">
      <component :is="Component" :key="route.fullPath" />
    </Transition>
  </RouterView>
  <CookieBanner />
</template>

<style scoped>
.progress { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 60; overflow: hidden; background: transparent; }
.progress::after { content: ''; position: absolute; inset: 0 auto 0 0; width: 40%; background: var(--ember-500); animation: slide 900ms var(--ease-out) infinite; }
@keyframes slide { from { transform: translateX(-100%); } to { transform: translateX(260%); } }
</style>
