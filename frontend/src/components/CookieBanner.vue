<script setup lang="ts">
/*
 * The cookie notice (LGPD). It only exists when the build has analytics, and only shows where analytics could run:
 * on the write screen, until a choice is made, or anywhere when reopened from the footer link.
 * Accept and refuse are the same size, side by side; the details say who, what, for how long and how to change it.
 * It can be closed with the X without choosing: nothing is measured, nothing is stored as a choice, it asks again next visit.
 * It never covers the page: while it shows it publishes its height (--cookie-h) and the screens leave that room (styles/base.css).
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { analyticsEnabled } from '../analytics'
import { bannerShown, choose, consent, dismiss, dismissed, reopened } from '../consent'
import { t } from '../i18n'

const route = useRoute()
const details = ref(false)
const root = ref<HTMLElement | null>(null)

const visible = computed(() => analyticsEnabled && (reopened.value || (consent.value === null && !dismissed.value && route.name === 'compose')))

watch(visible, (v) => { bannerShown.value = v }, { immediate: true })

// reopened from the footer: bring the keyboard focus to the notice so it can be answered right away
watch(reopened, async (open) => {
  if (!open) return
  await nextTick()
  root.value?.querySelector<HTMLElement>('button')?.focus()
})

// keep the room it takes: the page above it shrinks by the same amount, so the notice never sits on top of a button
let observer: ResizeObserver | null = null
// on a wide screen the notice sits in the empty space beside the column, so it takes no room from the page
const wide = typeof window !== 'undefined' && typeof window.matchMedia === 'function' ? window.matchMedia('(min-width: 1000px)') : null
function publishHeight(px: number): void {
  if (px > 0 && !wide?.matches) document.documentElement.style.setProperty('--cookie-h', `${Math.ceil(px)}px`)
  else document.documentElement.style.removeProperty('--cookie-h')
}
watch(root, (el) => {
  observer?.disconnect()
  observer = null
  if (!el) { publishHeight(0); return }
  if (typeof ResizeObserver === 'undefined') { publishHeight(el.offsetHeight + 24); return }
  // the notice's own height plus the gap it keeps from the bottom edge
  observer = new ResizeObserver(() => publishHeight(el.offsetHeight + 24))
  observer.observe(el)
}, { flush: 'post' })
onBeforeUnmount(() => { observer?.disconnect(); publishHeight(0) })
</script>

<template>
  <Transition name="rise">
    <section v-if="visible" ref="root" class="cookies" role="region" :aria-label="t('cookieTitle')">
      <button class="x" type="button" :aria-label="t('cookieClose')" :title="t('cookieClose')" @click="dismiss">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" /></svg>
      </button>
      <p class="text">
        <strong class="title">{{ t('cookieTitle') }}</strong>
        {{ t('cookieShort') }}
        <button class="more" type="button" :aria-expanded="details" aria-controls="cookie-details" @click="details = !details">
          {{ details ? t('cookieLess') : t('cookieMore') }}
        </button>
      </p>
      <div v-show="details" id="cookie-details" class="details">
        <p>{{ t('cookieText') }}</p>
        <dl>
          <div><dt>{{ t('cookieWhoLabel') }}</dt><dd>{{ t('cookieWho') }}</dd></div>
          <div><dt>{{ t('cookieWhatLabel') }}</dt><dd>{{ t('cookieWhat') }}</dd></div>
          <div><dt>{{ t('cookieThirdLabel') }}</dt><dd>{{ t('cookieThird') }}</dd></div>
          <div><dt>{{ t('cookieKeptLabel') }}</dt><dd>{{ t('cookieKept') }}</dd></div>
          <div><dt>{{ t('cookieLocalLabel') }}</dt><dd>{{ t('cookieLocal') }}</dd></div>
          <div><dt>{{ t('cookieBasisLabel') }}</dt><dd>{{ t('cookieBasis') }}</dd></div>
        </dl>
      </div>

      <div class="actions">
        <button class="choice refuse" type="button" @click="choose('denied')">{{ t('cookieRefuse') }}</button>
        <button class="choice accept" type="button" @click="choose('granted')">{{ t('cookieAccept') }}</button>
      </div>
    </section>
  </Transition>
</template>

<style scoped>
.cookies {
  position: fixed; left: 50%; bottom: calc(var(--space-3) + env(safe-area-inset-bottom)); z-index: 40;
  width: min(100% - 2 * var(--space-3), 488px); transform: translateX(-50%);
  max-height: calc(100dvh - 2 * var(--space-3)); overflow-y: auto;
  padding: var(--space-3) var(--space-4) var(--space-3);
  background: var(--bg); color: var(--text); border: 1.5px solid var(--line); border-radius: var(--radius-m);
  box-shadow: 0 18px 40px -12px var(--shade);
}
.title { display: inline; margin-right: var(--space-1); font: 700 15px/1.3 var(--font-display); font-variation-settings: 'SOFT' 100, 'WONK' 1; }
.x { position: absolute; top: 0; right: 0; display: inline-flex; align-items: center; justify-content: center; width: 44px; height: 44px; background: none; border: 0; border-radius: 999px; color: var(--muted); }
.x:hover { color: var(--text); }
.text { padding-right: var(--space-5); font-size: 13px; line-height: 1.4; }
.more { display: inline; min-height: 24px; padding: 0 var(--space-1); background: none; border: 0; color: var(--muted); font-size: 13px; text-decoration: underline; }
.details { margin-top: var(--space-2); font-size: 13px; line-height: 1.4; }
.details dl { display: grid; gap: var(--space-2); margin: var(--space-2) 0 0; }
.details dt { font-weight: 600; }
.details dd { margin: 0; color: var(--muted); }
.actions { display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-2); margin-top: var(--space-2); }
/* the same size and weight: refusing is as easy as accepting */
.choice { min-height: 44px; padding: 0 var(--space-3); border-radius: var(--radius-s); font: 600 15px/1 var(--font-ui); border: 2px solid; }
.refuse { background: var(--text); color: var(--bg); border-color: var(--text); }
.accept { background: var(--ember-500); color: var(--ink-900); border-color: var(--ember-500); }

/* a wide screen has room beside the column: the notice goes there and covers nothing */
@media (min-width: 1000px) {
  .cookies { left: var(--space-5); bottom: var(--space-5); width: 360px; transform: none; }
}

.rise-enter-active, .rise-leave-active { transition: opacity var(--dur-base) var(--ease-out), transform var(--dur-base) var(--ease-out); }
.rise-enter-from, .rise-leave-to { opacity: 0; transform: translate(-50%, 16px); }
@media (min-width: 1000px) { .rise-enter-from, .rise-leave-to { transform: translateY(16px); } }
</style>
