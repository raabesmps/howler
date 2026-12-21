import { describe, expect, it } from 'vitest'
import { nextPhase, type ExampleEvent, type ExamplePhase } from './state'

describe('the example state machine', () => {
  it('goes through loading, screaming and burning, then back to idle', () => {
    let p: ExamplePhase = 'idle'
    for (const [event, expected] of [['open', 'loading'], ['ready', 'screaming'], ['screamed', 'burning'], ['burned', 'idle']] as [ExampleEvent, ExamplePhase][]) {
      p = nextPhase(p, event)
      expect(p).toBe(expected)
    }
  })

  it('skips the burn when the scream ends with "burned" (reduced motion)', () => {
    expect(nextPhase('screaming', 'burned')).toBe('idle')
  })

  it('can be closed from every phase, and always lands on idle', () => {
    for (const p of ['loading', 'screaming', 'burning'] as ExamplePhase[]) expect(nextPhase(p, 'close')).toBe('idle')
  })

  it('ignores events that make no sense in the current phase', () => {
    expect(nextPhase('idle', 'ready')).toBe('idle')
    expect(nextPhase('idle', 'close')).toBe('idle')
    expect(nextPhase('loading', 'burned')).toBe('loading')
    expect(nextPhase('burning', 'ready')).toBe('burning')
  })
})
