import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { navigating, trackNavigation } from './router'

/** A route whose screen takes `ms` to arrive, like a lazy chunk on a slow connection. */
function slowRouter(ms: number) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: { template: '<div />' } },
      { path: '/slow', component: () => new Promise((resolve) => setTimeout(() => resolve({ template: '<div />' }), ms)) },
    ],
  })
  trackNavigation(router, 150)
  return router
}

beforeEach(() => { vi.useFakeTimers(); navigating.value = false })
afterEach(() => vi.useRealTimers())

describe('the screen-change indicator', () => {
  it('stays off for a quick change, so it never flashes', async () => {
    const router = slowRouter(50)
    await router.push('/')
    const go = router.push('/slow')
    await vi.advanceTimersByTimeAsync(60)
    await go
    expect(navigating.value).toBe(false)
  })

  it('comes on when the next screen takes longer than 150 ms, and goes off when it arrives', async () => {
    const router = slowRouter(600)
    await router.push('/')
    const go = router.push('/slow')
    await vi.advanceTimersByTimeAsync(200)
    expect(navigating.value).toBe(true)
    await vi.advanceTimersByTimeAsync(500)
    await go
    expect(navigating.value).toBe(false)
  })

  it('goes off when the screen fails to load', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/', component: { template: '<div />' } }, { path: '/broken', component: () => Promise.reject(new Error('chunk failed')) }],
    })
    trackNavigation(router, 10)
    await router.push('/')
    const go = router.push('/broken').catch(() => undefined)
    await vi.advanceTimersByTimeAsync(50)
    await go
    expect(navigating.value).toBe(false)
  })
})
