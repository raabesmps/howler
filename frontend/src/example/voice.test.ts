import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const prepareVoice = vi.fn()
vi.mock('../audio/voice', () => ({ prepareVoice: (b: ArrayBuffer | null) => prepareVoice(b) }))

describe('the example voice', () => {
  const buffer = { duration: 6 } as AudioBuffer
  beforeEach(() => { vi.resetModules(); prepareVoice.mockReset() })
  afterEach(() => vi.unstubAllGlobals())

  it('fetches a static file once per language and reuses the treated voice', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, arrayBuffer: () => Promise.resolve(new ArrayBuffer(8)) })
    vi.stubGlobal('fetch', fetchMock)
    prepareVoice.mockResolvedValue(buffer)
    const { loadExampleVoice } = await import('./voice')

    expect(await loadExampleVoice('en')).toBe(buffer)
    expect(await loadExampleVoice('en')).toBe(buffer)
    expect(fetchMock).toHaveBeenCalledTimes(1)
    expect(fetchMock).toHaveBeenCalledWith('./example/example-en-v1.wav')

    await loadExampleVoice('pt')
    expect(fetchMock).toHaveBeenLastCalledWith('./example/example-pt-v1.wav')
  })

  it('never calls an API: only the static file', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: true, arrayBuffer: () => Promise.resolve(new ArrayBuffer(8)) })
    vi.stubGlobal('fetch', fetchMock)
    prepareVoice.mockResolvedValue(buffer)
    const { loadExampleVoice } = await import('./voice')
    await loadExampleVoice('en')
    for (const [url] of fetchMock.mock.calls) expect(String(url)).not.toContain('/api')
  })

  it('gives null on a failure and tries again next time', async () => {
    const fetchMock = vi.fn().mockResolvedValueOnce({ ok: false }).mockResolvedValue({ ok: true, arrayBuffer: () => Promise.resolve(new ArrayBuffer(8)) })
    vi.stubGlobal('fetch', fetchMock)
    prepareVoice.mockImplementation((b: ArrayBuffer | null) => Promise.resolve(b ? buffer : null))
    const { loadExampleVoice } = await import('./voice')

    expect(await loadExampleVoice('en')).toBeNull()
    expect(await loadExampleVoice('en')).toBe(buffer)
    expect(fetchMock).toHaveBeenCalledTimes(2)
  })
})
