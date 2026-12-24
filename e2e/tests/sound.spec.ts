import { expect, test } from '@playwright/test'
import { createHowler, CRIT, linkFor } from './helpers'

test.describe('loud sound: the warning and the mute control', { tag: CRIT }, () => {
  test('the recipient is warned and can mute before anything plays', async ({ page, request }) => {
    const token = await createHowler(request)
    await page.goto(linkFor(token))

    await expect(page.getByText('Loud sound.')).toBeVisible()
    const toggle = page.getByRole('button', { name: 'Mute sound' })
    await expect(toggle).toHaveAttribute('aria-pressed', 'false')

    await toggle.click()
    await expect(toggle).toHaveAttribute('aria-pressed', 'true')
  })

  test('muted stays muted when the envelope screams, even with the browser voice', async ({ page, request }) => {
    // record what the browser voice is asked to do (the server voice is off in these runs)
    // Hooked on the prototype, not on window.speechSynthesis: WebKit hands the page a fresh speechSynthesis object after the
    // init script ran, so a patch on the instance silently disappears there.
    await page.addInitScript(() => {
      ;(window as unknown as { __spoken: number[] }).__spoken = []
      const proto = window.SpeechSynthesis?.prototype
      const original = proto?.speak
      if (proto && original) {
        proto.speak = function (this: SpeechSynthesis, u: SpeechSynthesisUtterance) {
          ;(window as unknown as { __spoken: number[] }).__spoken.push(u.volume)
          return original.call(this, u)
        }
      }
    })
    const token = await createHowler(request, 'QUIET PLEASE')
    await page.goto(linkFor(token))
    await page.getByRole('button', { name: 'Mute sound' }).click()
    await page.getByRole('button', { name: /open the howler/i }).click({ force: true })

    await expect(page.locator('.scream')).toBeVisible({ timeout: 20_000 })
    await expect(page.getByRole('button', { name: 'Mute sound' })).toHaveAttribute('aria-pressed', 'true')
    // the voice starts a moment after the screen appears (the letter rises first)
    const spoken = (): Promise<number[]> => page.evaluate(() => (window as unknown as { __spoken: number[] }).__spoken)
    await expect.poll(async () => (await spoken()).length, { timeout: 10_000 }).toBeGreaterThan(0)
    expect((await spoken()).every((v) => v === 0)).toBe(true)
  })

  test('the choice is remembered for the next howler on this device', async ({ page, request }) => {
    const first = await createHowler(request)
    await page.goto(linkFor(first))
    await page.getByRole('button', { name: 'Mute sound' }).click()

    const second = await createHowler(request)
    await page.goto(linkFor(second))
    await page.reload()
    await expect(page.getByRole('button', { name: 'Mute sound' })).toHaveAttribute('aria-pressed', 'true')
  })

  test('the mute control is also there while it screams, to stop it midway', async ({ page, request }) => {
    const token = await createHowler(request, 'LOUD LOUD LOUD LOUD LOUD LOUD')
    await page.goto(linkFor(token))
    await page.getByRole('button', { name: /open the howler/i }).click({ force: true })
    await expect(page.locator('.scream')).toBeVisible({ timeout: 20_000 })

    const toggle = page.getByRole('button', { name: 'Mute sound' })
    await toggle.click()
    await expect(toggle).toHaveAttribute('aria-pressed', 'true')
  })
})
