/*
 * The "hear an example" overlay as a tiny state machine, so the rules are testable without a browser:
 * idle -> loading (the voice is fetched and treated) -> screaming -> burning -> idle (back to the write screen).
 * Closing is allowed from anywhere and always lands on idle. An event that makes no sense in the current phase is ignored.
 */
export type ExamplePhase = 'idle' | 'loading' | 'screaming' | 'burning'
export type ExampleEvent = 'open' | 'ready' | 'screamed' | 'burned' | 'close'

const NEXT: Record<ExamplePhase, Partial<Record<ExampleEvent, ExamplePhase>>> = {
  idle: { open: 'loading' },
  loading: { ready: 'screaming', close: 'idle' },
  screaming: { screamed: 'burning', burned: 'idle', close: 'idle' },
  burning: { burned: 'idle', close: 'idle' },
}

export function nextPhase(phase: ExamplePhase, event: ExampleEvent): ExamplePhase {
  return NEXT[phase][event] ?? phase
}
