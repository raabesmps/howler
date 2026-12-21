import AxeBuilder from '@axe-core/playwright'
import { expect, test } from '@playwright/test'

/* Ready-made notes by occasion: a push for the blank page, never a replacement for what a person wrote. */
test.describe('suggestions by occasion', () => {
  test('tap one, edit it, seal it', async ({ page }) => {
    await page.goto('/')
    const message = page.getByLabel(/your message/i)
    const chips = page.locator('.suggestions .chip')
    await expect(chips).toHaveCount(3)

    await chips.first().click()
    const filled = await message.inputValue()
    expect(filled.length).toBeGreaterThan(20)
    expect(filled.length).toBeLessThanOrEqual(140)
    await expect(message).toBeFocused()
    await expect(page.getByText(`${filled.length} / 140`)).toBeVisible()

    await message.press('End')
    await message.pressSequentially(' NOW!')
    await expect(message).toHaveValue(`${filled} NOW!`.slice(0, 140))
    await page.getByRole('button', { name: 'Seal it' }).click()
    await expect(page.getByLabel('Your one-time link')).toBeVisible({ timeout: 30_000 })
  })

  test('they are offered only while the note is empty, and never replace what was written', async ({ page }) => {
    await page.goto('/')
    const message = page.getByLabel(/your message/i)
    const group = page.getByRole('group', { name: /not sure what to say/i })
    await expect(group).toBeVisible()

    await message.fill('my own words')
    await expect(group).toBeHidden()
    await expect(page.locator('.suggestions .chip').first()).not.toBeVisible()
    await expect(message).toHaveValue('my own words')

    await message.fill('')
    await expect(group).toBeVisible()
  })

  test('the layout does not jump when the first letter is typed', async ({ page }) => {
    await page.goto('/')
    const seal = page.getByRole('button', { name: 'Seal it' })
    const before = (await seal.boundingBox())!.y
    await page.getByLabel(/your message/i).fill('x')
    expect((await seal.boundingBox())!.y).toBe(before)
  })

  test('in Portuguese the suggestions are in Portuguese', async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('howler.lang', 'pt'))
    await page.goto('/')
    await expect(page.getByRole('group', { name: /sem ideia do que dizer/i })).toBeVisible()
    await page.locator('.suggestions .chip').first().click()
    const text = await page.getByLabel(/seu recado/i).inputValue()
    expect(text).toMatch(/[ÁÉÍÓÚÃÕÇ]|VOCÊ|EU|VEM|ACORDA|JANTAR|PARABÉNS|ANIVERSÁRIO/)
  })

  test('the chips are big enough to touch (44px) and reachable by keyboard', async ({ page }) => {
    await page.goto('/')
    for (const chip of await page.locator('.suggestions .chip').all()) expect((await chip.boundingBox())!.height).toBeGreaterThanOrEqual(44)
    await page.locator('.suggestions .chip').first().focus()
    await page.keyboard.press('Enter')
    await expect(page.getByLabel(/your message/i)).not.toHaveValue('')
  })

  for (const theme of ['dark', 'light']) {
    for (const language of ['en', 'pt']) {
      test(`accessibility audit with the suggestions (${theme}, ${language})`, async ({ page }) => {
        await page.addInitScript(([th, lg]) => { localStorage.setItem('howler.theme', th!); localStorage.setItem('howler.lang', lg!) }, [theme, language])
        await page.goto('/')
        await page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))))
        await page.evaluate(() => Promise.all(document.getAnimations().filter((a) => a.effect?.getComputedTiming().iterations !== Infinity).map((a) => a.finished.catch(() => undefined))))
        const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze()
        const summary = results.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.map((n) => n.target.join(' ')).join(' | ')}`)
        expect(summary, summary.join('\n')).toEqual([])
      })
    }
  }
})
