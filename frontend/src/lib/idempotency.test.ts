import { afterEach, describe, expect, it, vi } from 'vitest'
import { SealAttempt, newKey } from './idempotency'

describe('the key of a sealing attempt', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('is the same on a retry of the same text and name', () => {
    const attempt = new SealAttempt()
    const first = attempt.keyFor('HOW DARE YOU', 'Ana')
    expect(attempt.keyFor('HOW DARE YOU', 'Ana')).toBe(first)
    expect(attempt.keyFor('  HOW DARE YOU ', ' Ana ')).toBe(first) // what the server sees is trimmed
  })

  it('changes when the text or the name is edited', () => {
    const attempt = new SealAttempt()
    const first = attempt.keyFor('HOW DARE YOU', 'Ana')
    const edited = attempt.keyFor('HOW DARE YOU!', 'Ana')
    expect(edited).not.toBe(first)
    expect(attempt.keyFor('HOW DARE YOU!', 'Bia')).not.toBe(edited)
  })

  it('changes after the howler was made', () => {
    const attempt = new SealAttempt()
    const first = attempt.keyFor('Hi', '')
    attempt.done()
    expect(attempt.keyFor('Hi', '')).not.toBe(first)
  })

  it('is long enough for the server (16 to 80 URL-safe characters) and random', () => {
    const keys = new Set(Array.from({ length: 50 }, () => newKey()))
    expect(keys.size).toBe(50)
    for (const k of keys) expect(k).toMatch(/^[A-Za-z0-9_-]{16,80}$/)
  })

  it('still works where crypto.randomUUID does not exist (a page that is not a secure context)', () => {
    vi.stubGlobal('crypto', { getRandomValues: (a: Uint8Array) => { a.fill(171); return a } })
    expect(newKey()).toMatch(/^[A-Za-z0-9_-]{16,80}$/)
  })
})
