/*
 * One key per sealing attempt (ADR-009). The server remembers the answer to a key for ten minutes, so a retry of the same
 * attempt (the connection dropped after the server made the howler, or a second tap) gets the same link back and nothing is
 * created or paid twice. An edit is a different attempt: it gets a new key.
 */

/** A random key: 128 bits, URL-safe. `crypto.randomUUID` needs a secure context (https or localhost), so fall back to random bytes. */
export function newKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID()
  const bytes = new Uint8Array(16)
  crypto.getRandomValues(bytes)
  return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

export class SealAttempt {
  private key: string | null = null
  private payload = ''

  /** The key for this text and name: the same as last time when nothing was edited, a new one otherwise. */
  keyFor(message: string, recipient: string): string {
    const payload = `${message.trim()}\0${recipient.trim()}`
    if (this.key === null || payload !== this.payload) {
      this.key = newKey()
      this.payload = payload
    }
    return this.key
  }

  /** The howler was made and the person has the link: the next "Seal it" is a new attempt. */
  done(): void {
    this.key = null
  }
}
