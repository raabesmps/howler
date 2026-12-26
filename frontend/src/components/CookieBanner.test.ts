import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'

const Blank = { template: '<div />' }

/** The banner reads the GTM id when its module loads, so each test imports a fresh copy with the id set. */
async function setup(path = '/') {
  vi.resetModules()
  vi.stubEnv('VITE_GTM_ID', 'GTM-TEST123')
  const { default: CookieBanner } = await import('./CookieBanner.vue')
  const consentModule = await import('../consent')
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'compose', component: Blank },
      { path: '/h/:token', name: 'open', component: Blank },
    ],
  })
  await router.push(path)
  const wrapper = mount(CookieBanner, { global: { plugins: [router] } })
  return { wrapper, ...consentModule }
}

beforeEach(() => { localStorage.clear(); sessionStorage.clear() })
afterEach(() => vi.unstubAllEnvs())

describe('the cookie notice', () => {
  it('shows on the write screen until a choice, with refuse and accept side by side', async () => {
    const { wrapper } = await setup()
    expect(wrapper.find('[role="region"]').exists()).toBe(true)
    const buttons = wrapper.findAll('.actions button')
    expect(buttons.map((b) => b.text())).toEqual(['Refuse', 'Accept'])
    expect(buttons.every((b) => b.classes('choice'))).toBe(true) // the same size and weight
  })

  it('never shows on a screen with a token, unless reopened', async () => {
    const { wrapper, reopenConsent } = await setup('/h/abc')
    expect(wrapper.find('[role="region"]').exists()).toBe(false)
    reopenConsent()
    await wrapper.vm.$nextTick()
    expect(wrapper.find('[role="region"]').exists()).toBe(true)
  })

  it('refusing stores the choice and closes it', async () => {
    const { wrapper, consent } = await setup()
    await wrapper.findAll('.actions button')[0].trigger('click')
    expect(consent.value).toBe('denied')
    expect(wrapper.find('[role="region"]').exists()).toBe(false)
  })

  it('explains who, what, who receives it, for how long and the legal basis', async () => {
    const { wrapper } = await setup()
    await wrapper.find('.more').trigger('click')
    const text = wrapper.find('#cookie-details').text()
    for (const piece of ['Raabe', 'Google', '_ga', '2 years', 'LGPD']) expect(text).toContain(piece)
  })

  it('closes with the X without choosing: no choice is stored, nothing is accepted, and it stays closed for the visit', async () => {
    const { wrapper, consent, dismissed } = await setup()
    const x = wrapper.find('button.x')
    expect(x.exists()).toBe(true)
    expect(x.attributes('aria-label')).toBe('Close without choosing')
    await x.trigger('click')
    expect(wrapper.find('[role="region"]').exists()).toBe(false)
    expect(consent.value).toBeNull() // no consent was given
    expect(localStorage.getItem('howler.consent')).toBeNull() // and none was stored
    expect(dismissed.value).toBe(true)
    expect(sessionStorage.getItem('howler.consent.dismissed')).toBe('1')
  })

  it('stays closed after the X when the screen is shown again, and the footer link still reopens it', async () => {
    const first = await setup()
    await first.wrapper.find('button.x').trigger('click')
    const again = await setup() // a new module copy reads the same session storage
    expect(again.wrapper.find('[role="region"]').exists()).toBe(false)
    again.reopenConsent()
    await again.wrapper.vm.$nextTick()
    expect(again.wrapper.find('[role="region"]').exists()).toBe(true)
  })

  it('shows the short text first and the full text under "Details"', async () => {
    const { wrapper } = await setup()
    expect(wrapper.find('.text').text()).toContain('Optional Google Analytics cookies')
    expect(wrapper.find('#cookie-details').attributes('style')).toContain('display: none')
    await wrapper.find('.more').trigger('click')
    expect(wrapper.find('#cookie-details').attributes('style') ?? '').not.toContain('display: none')
    expect(wrapper.find('#cookie-details').text()).toContain('With your permission')
  })
})
