import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'
import { CRIT } from './helpers'

/*
 * "Hear an example": a fixed howler with a pre-made voice served as a static file. It must work with no backend at all,
 * never touch the API, be usable from the keyboard and give the write screen back exactly as it was.
 */

/** Counts the sounds the page starts (the example's voice is a Web Audio buffer), so the test can tell "played" from "muted". */
async function countSounds(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const w = window as unknown as { __started: number[] }
    w.__started = []
    const original = AudioBufferSourceNode.prototype.start
    AudioBufferSourceNode.prototype.start = function (this: AudioBufferSourceNode, ...args: [number?, number?, number?]) {
      // the 1-sample buffer is the iOS unlock, not a sound
      if ((this.buffer?.length ?? 0) > 100) w.__started.push(this.buffer!.duration)
      return original.apply(this, args)
    }
  })
}
const started = (page: Page): Promise<number[]> => page.evaluate(() => (window as unknown as { __started: number[] }).__started)

test.describe('hear an example', () => {
  test('plays without any backend: the voice, the words, the burn, and back to the untouched write screen', { tag: CRIT }, async ({ page }) => {
    const apiCalls: string[] = []
    await page.route('**/api/**', (route) => { apiCalls.push(route.request().url()); return route.abort() })
    await countSounds(page)
    await page.goto('/')
    await page.getByLabel(/recipient name/i).fill('Maria')
    await page.getByLabel(/your message/i).fill('what I was typing')

    await page.getByRole('button', { name: /hear an example/i }).click()
    const dialog = page.getByRole('dialog', { name: /hear an example/i })
    await expect(dialog).toBeVisible()
    await expect(dialog.getByText(/slice of cake/i)).toBeVisible({ timeout: 10_000 })
    await expect.poll(async () => (await started(page)).length, { timeout: 10_000 }).toBeGreaterThan(0)

    // it ends by itself and lands back on the write screen, with what was typed
    await expect(dialog).toHaveCount(0, { timeout: 45_000 })
    await expect(page.getByLabel(/your message/i)).toHaveValue('what I was typing')
    await expect(page.getByLabel(/recipient name/i)).toHaveValue('Maria')
    expect(apiCalls).toEqual([])
  })

  test('a frozen audio clock (no sound device, or the audio left suspended) cannot trap the person: the example still ends', { tag: CRIT }, async ({ page }) => {
    // What a CI runner without a sound card does, and what a suspended context does on a phone: currentTime never moves.
    await page.addInitScript(() => {
      Object.defineProperty(BaseAudioContext.prototype, 'currentTime', { get: () => 0, configurable: true })
    })
    await page.goto('/')
    await page.getByRole('button', { name: /hear an example/i }).click()
    await expect(page.getByRole('dialog', { name: /hear an example/i })).toBeVisible()
    await expect(page.getByRole('dialog', { name: /hear an example/i })).toHaveCount(0, { timeout: 45_000 })
  })

  test('keyboard and screen reader: the focus goes in, mute works, Escape closes and the focus comes back', { tag: CRIT }, async ({ page }) => {
    await countSounds(page)
    await page.goto('/')
    await page.getByLabel(/your message/i).fill('still here')
    const open = page.getByRole('button', { name: /hear an example/i })
    await open.focus()
    await page.keyboard.press('Enter')

    const dialog = page.getByRole('dialog')
    await expect(dialog.getByRole('button', { name: /close the example/i })).toBeFocused()
    const mute = dialog.getByRole('button', { name: 'Mute sound' })
    await mute.click()
    await expect(mute).toHaveAttribute('aria-pressed', 'true')
    // the write screen behind it cannot be reached while the example is open
    await expect(page.locator('main.compose')).toHaveAttribute('inert', '')

    await page.keyboard.press('Escape')
    await expect(dialog).toHaveCount(0)
    await expect(open).toBeFocused()
    await expect(page.getByLabel(/your message/i)).toHaveValue('still here')
    await expect(page.getByText('The example is over.')).toBeAttached()
  })

  test('the mute choice made inside the example is kept', async ({ page }) => {
    await countSounds(page)
    await page.goto('/')
    await page.getByRole('button', { name: /hear an example/i }).click()
    await page.getByRole('dialog').getByRole('button', { name: 'Mute sound' }).click()
    await expect(page.getByRole('dialog').getByText(/slice of cake/i)).toBeVisible({ timeout: 10_000 })
    // muting silences the output (the same switch as the real flow); what is checked is that the choice stays while it plays
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Mute sound' })).toHaveAttribute('aria-pressed', 'true')
    await page.getByRole('button', { name: /close the example/i }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  test('reduced motion: the words arrive and it ends without the fire', { tag: CRIT }, async ({ browser }) => {
    const context = await browser.newContext({ ...test.info().project.use, reducedMotion: 'reduce' })
    const page = await context.newPage()
    await page.goto('/')
    await page.getByRole('button', { name: /hear an example/i }).click()
    await expect(page.getByRole('dialog').getByText(/slice of cake/i)).toBeVisible({ timeout: 10_000 })
    await expect(page.locator('canvas')).toHaveCount(0)
    await expect(page.getByRole('dialog')).toHaveCount(0, { timeout: 30_000 })
    await context.close()
  })

  test('in Portuguese the example speaks Portuguese', async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('howler.lang', 'pt'))
    await page.goto('/')
    await page.getByRole('button', { name: /ouvir um exemplo/i }).click()
    await expect(page.getByRole('dialog').getByText(/pedaço do bolo/i)).toBeVisible({ timeout: 10_000 })
    await page.getByRole('button', { name: /fechar o exemplo/i }).click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  for (const theme of ['dark', 'light']) {
    for (const language of ['en', 'pt']) {
      test(`accessibility audit: the write screen with the example button and the example itself (${theme}, ${language})`, async ({ page }) => {
        await page.addInitScript(([th, lg]) => { localStorage.setItem('howler.theme', th!); localStorage.setItem('howler.lang', lg!) }, [theme, language])
        await page.goto('/')
        const audit = async (): Promise<void> => {
          // wait for every finite animation to end: axe measures the contrast of what is painted, so a fade in progress gives false results
          await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))))
          await page.evaluate(() => Promise.all(document.getAnimations().filter((a) => a.effect?.getComputedTiming().iterations !== Infinity).map((a) => a.finished.catch(() => undefined))))
          const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()
          const summary = results.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.map((n) => n.target.join(' ')).join(' | ')}`)
          expect(summary, summary.join('\n')).toEqual([])
        }
        await audit()
        await page.getByRole('button', { name: language === 'en' ? /hear an example/i : /ouvir um exemplo/i }).click()
        await expect(page.getByRole('dialog').locator('.scream')).toBeVisible({ timeout: 10_000 })
        await audit()
      })
    }
  }
})
