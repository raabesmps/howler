<script setup lang="ts">
/*
 * "Hear an example": a demonstration howler on top of the write screen (which stays mounted, so what was typed is untouched).
 * Fixed message, pre-made voice from a static file, the same envelope, words and burn as the real thing; no API call.
 * Close it with the button or Escape; it also closes by itself when the burn ends.
 */
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { lang, t } from '../i18n'
import { activeWord, splitWords, wordTimings } from '../lib/text'
import { prefersReducedMotion, sleep } from '../lib/shake'
import { playTear, playVoice, type VoicePlayback } from '../audio/engine'
import { loadExampleVoice } from '../example/voice'
import { nextPhase, type ExampleEvent, type ExamplePhase } from '../example/state'
import TalkingEnvelope from './TalkingEnvelope.vue'
import BurnStage from './BurnStage.vue'
import SoundToggle from './SoundToggle.vue'

const emit = defineEmits<{ close: [] }>()

const calm = prefersReducedMotion()
const phase = ref<ExamplePhase>('idle')
const message = t('exampleMessage')
const words = splitWords(message)
const active = ref(-1)
const talker = ref<InstanceType<typeof TalkingEnvelope> | null>(null)
const closeButton = ref<HTMLButtonElement | null>(null)
let playback: VoicePlayback | null = null
let alive = true

/** A function, so the type checker does not freeze `phase` at what it was before an await. */
const at = (p: ExamplePhase): boolean => phase.value === p

function send(event: ExampleEvent): void {
  phase.value = nextPhase(phase.value, event)
  if (phase.value === 'idle') emit('close')
}

async function run(): Promise<void> {
  send('open')
  const voice = await loadExampleVoice(lang.value)
  if (!alive || !at('loading')) return
  send('ready')
  await nextTick()
  try { playTear() } catch { /* sound is optional */ }

  // the voice drives the clock; without it (the file did not load) the words still light up, in silence
  let duration = Math.max(2, words.length * 0.42)
  let clock = (() => { const t0 = performance.now(); return () => (performance.now() - t0) / 1000 })()
  let level = (): number => 0.35 + Math.random() * 0.5
  if (voice) {
    playback = playVoice(voice)
    duration = playback.duration
    clock = () => playback!.time()
    level = () => playback!.level()
  }
  const starts = wordTimings(words, duration)
  await new Promise<void>((resolve) => {
    const frame = (): void => {
      if (!alive || !at('screaming')) { resolve(); return }
      const now = clock()
      active.value = activeWord(starts, now)
      talker.value?.drive(now < 0 || now > duration ? 0 : level())
      if (now >= duration) { resolve(); return }
      requestAnimationFrame(frame)
    }
    frame()
  })
  if (!alive || !at('screaming')) return
  active.value = words.length
  talker.value?.rest()
  await sleep(1200) // the letter stays where it is until the burn starts
  if (!alive || !at('screaming')) return
  if (calm) send('burned') // no fire for people who asked for less motion
  else send('screamed')
}

function onKey(e: KeyboardEvent): void {
  if (e.key === 'Escape') { e.preventDefault(); send('close') }
}

onMounted(() => {
  window.addEventListener('keydown', onKey)
  closeButton.value?.focus()
  void run()
})
onBeforeUnmount(() => {
  alive = false
  window.removeEventListener('keydown', onKey)
  playback?.stop()
})
</script>

<template>
  <div class="example" role="dialog" aria-modal="true" :aria-label="t('hearExample')">
    <button ref="closeButton" class="close" type="button" @click="send('close')">{{ t('closeExample') }}</button>
    <SoundToggle class="mute" />
    <p v-if="phase === 'loading'" class="loading" role="status">{{ t('opening') }}</p>
    <div v-else-if="phase === 'screaming'" class="scream">
      <TalkingEnvelope ref="talker" :words="words" :active="active" :calm="calm" />
      <p class="sr-only" role="status">{{ words.join(' ') }}</p>
    </div>
    <div v-else-if="phase === 'burning'" class="burning"><BurnStage @done="send('burned')" /></div>
  </div>
</template>

<style scoped>
/* like the real scream and burn: always dark, covering the whole window */
.example { position: fixed; inset: 0; z-index: 40; overflow: hidden; background: radial-gradient(340px 380px at 50% 72%, #3a1308 0%, transparent 100%), #0e0907; color: var(--paper-100); }
.scream, .burning { position: absolute; inset: 0; }
.burning { background: radial-gradient(340px 300px at 50% 45%, #1a0d08 0%, transparent 100%), #0c0807; }
.loading { position: absolute; inset: 0; display: grid; place-items: center; color: rgba(243, 234, 216, 0.6); }
.close, .mute { position: absolute; top: var(--space-4); z-index: 7; }
.close { left: max(var(--space-4), calc((100vw - 520px) / 2 + var(--space-4))); min-height: 48px; padding: 0 14px; border-radius: var(--radius-s); border: 1px solid rgba(243, 234, 216, 0.3); background: rgba(16, 14, 12, 0.6); color: var(--paper-100); font: 600 14px/1 var(--font-ui); }
.mute { right: max(var(--space-4), calc((100vw - 520px) / 2 + var(--space-4))); } /* both corners stay at the column's edges, not at the far edges of a wide window */
</style>
