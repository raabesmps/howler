import { afterEach, describe, expect, it, vi } from 'vitest'

/* A fake Web Audio context whose clock the test controls: enough for playVoice, which only wires nodes and reads currentTime. */
function fakeContext(clock: { now: number }): unknown {
  const node = () => ({ connect: vi.fn(), start: vi.fn(), stop: vi.fn(), fftSize: 0, gain: { value: 1, setTargetAtTime: vi.fn() }, getByteTimeDomainData: vi.fn() })
  return class {
    state = 'running'
    destination = {}
    get currentTime(): number { return clock.now }
    createBufferSource = node
    createAnalyser = node
    createGain = node
    resume = (): Promise<void> => Promise.resolve()
  }
}

describe('playVoice clock', () => {
  afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals(); vi.resetModules() })

  async function setup(clock: { now: number }) {
    vi.useFakeTimers()
    vi.stubGlobal('AudioContext', fakeContext(clock))
    const { playVoice } = await import('./engine')
    return playVoice({ duration: 4 } as AudioBuffer)
  }

  it('follows the audio clock while the audio runs', async () => {
    const clock = { now: 0 }
    const p = await setup(clock)
    clock.now = 2.58 // 2.5 s into the voice (it starts 0.08 s after the call)
    vi.advanceTimersByTime(2600)
    expect(p.time()).toBeCloseTo(2.5, 1)
  })

  it('still reaches the end when the audio clock never moves (suspended context, no sound device)', async () => {
    const clock = { now: 0 }
    const p = await setup(clock)
    expect(p.time()).toBeLessThan(0.1)
    vi.advanceTimersByTime(4000)
    expect(p.time()).toBeLessThan(p.duration) // not yet: the wall clock runs a little behind
    vi.advanceTimersByTime(2000)
    expect(p.time()).toBeGreaterThanOrEqual(p.duration) // and then it ends, instead of waiting forever
  })
})
