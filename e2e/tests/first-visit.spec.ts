import { expect, test, type Page } from '@playwright/test'
import { createHowler, CRIT, linkFor } from './helpers'

/*
 * The first visit (issue #70): the first screen says what Howler is, nothing scrolls for no reason, small text is readable,
 * and the wide screen is part of the design. Screens are measured at the two sizes the audit used: a phone (390x844) and a laptop (1280x800).
 */
const PHONE = { width: 390, height: 844 }
const LAPTOP = { width: 1280, height: 800 }

/** Whether anything on the screen scrolls: the page itself, or the closed envelope's own scroll area. */
async function overflow(page: Page): Promise<{ page: number; closed: number }> {
  return page.evaluate(() => {
    const root = document.documentElement
    const closed = document.querySelector('.closed')
    return { page: root.scrollHeight - innerHeight, closed: closed ? closed.scrollHeight - closed.clientHeight : 0 }
  })
}

async function settled(page: Page): Promise<void> {
  // the cross-fade between screens is 160 ms: wait for it, so the measure is of the new screen alone
  await page.waitForTimeout(450)
}

async function expectFits(page: Page, what: string): Promise<void> {
  await settled(page)
  const o = await overflow(page)
  expect(o.page, `${what}: the page scrolls by ${o.page}px`).toBeLessThanOrEqual(1)
  expect(o.closed, `${what}: the envelope screen scrolls by ${o.closed}px`).toBeLessThanOrEqual(1)
}

test.describe('the first screen explains the product', { tag: CRIT }, () => {
  test('English: the pitch comes first, the rule is secondary under the buttons', async ({ page }) => {
    await page.goto('/')
    const pitch = page.getByRole('heading', { level: 1 })
    await expect(pitch).toHaveText("Write it. We scream it. It burns after it's heard.")
    const rule = page.getByText('The link works once. It expires in 7 days.')
    await expect(rule).toBeVisible()
    const [p, paper, seal, r] = await Promise.all([pitch.boundingBox(), page.locator('.paper').boundingBox(), page.getByRole('button', { name: 'Seal it' }).boundingBox(), rule.boundingBox()])
    expect(p!.y + p!.height, 'the pitch is above the paper').toBeLessThanOrEqual(paper!.y + 14) // the tape sticks out a little
    expect(r!.y, 'the rule is under the Seal button, not before the idea').toBeGreaterThan(seal!.y)
  })

  test('Portuguese: the fixed pitch', async ({ page }) => {
    await page.addInitScript(() => localStorage.setItem('howler.lang', 'pt'))
    await page.goto('/')
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Escreve. A gente grita. Queima depois de ouvir.')
    await expect(page.getByText('O link funciona uma vez. Expira em 7 dias.')).toBeVisible()
  })

  test('"Hear an example" is a real, visible button, not a small link', async ({ page }) => {
    await page.goto('/')
    const example = page.getByRole('button', { name: /hear an example/i })
    const box = (await example.boundingBox())!
    expect(box.height).toBeGreaterThanOrEqual(44)
    expect(box.width).toBeGreaterThan(200)
    const border = await example.evaluate((el) => getComputedStyle(el).borderTopWidth)
    expect(parseFloat(border)).toBeGreaterThanOrEqual(1.5) // an outlined button, which Seal it (the main action) stays above
    const seal = (await page.getByRole('button', { name: 'Seal it' }).boundingBox())!
    expect(box.y).toBeGreaterThan(seal.y)
  })

  test('"Scream back" says the reply is a new link, and only there', async ({ page, request }) => {
    await page.goto('/')
    await expect(page.getByText(/new link to send back/i)).toHaveCount(0)
    const token = await createHowler(request)
    await page.goto(linkFor(token))
    await page.getByRole('button', { name: /open the howler/i }).click({ force: true })
    await expect(page.getByRole('button', { name: 'Scream back' })).toBeVisible({ timeout: 60_000 })
    await page.getByRole('button', { name: 'Scream back' }).click()
    await expect(page.getByText("This makes a new link to send back. The reply won't go back on its own.")).toBeVisible()
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(/We scream it/)
  })
})

test.describe('nothing scrolls for no reason', { tag: CRIT }, () => {
  for (const [name, size] of [['phone 390x844', PHONE], ['laptop 1280x800', LAPTOP]] as const) {
    for (const theme of ['dark', 'light']) {
      test(`${name}, ${theme}: write, sealed, closed envelope and not-found fit the window`, async ({ page, request }) => {
        await page.setViewportSize(size)
        await page.addInitScript((th) => localStorage.setItem('howler.theme', th), theme)
        const token = await createHowler(request)

        await page.goto('/')
        await expectFits(page, 'the write screen')
        await page.getByLabel(/your message/i).fill('x'.repeat(140)) // a full note must not push the screen either
        await expectFits(page, 'the write screen with a full note')

        await page.goto(`/#/sent/${token}?to=Ron`)
        await expectFits(page, 'the sealed screen')

        await page.goto(linkFor(token))
        await expect(page.getByRole('button', { name: /open the howler/i })).toBeVisible()
        await expectFits(page, 'the closed envelope')

        await page.goto('/#/h/doesnotexist')
        await expect(page.locator('.end')).toBeVisible()
        await expectFits(page, 'the end screen')
      })
    }
  }

  test('Portuguese, the longest texts: the write screen still fits on a phone', async ({ page }) => {
    await page.setViewportSize(PHONE)
    await page.addInitScript(() => localStorage.setItem('howler.lang', 'pt'))
    await page.goto('/')
    await expectFits(page, 'a tela de escrever')
  })

  test('the loud-sound warning is large and next to the seal, in view without scrolling', async ({ page, request }) => {
    await page.setViewportSize(PHONE)
    const token = await createHowler(request)
    await page.goto(linkFor(token))
    const warn = page.getByRole('note').filter({ hasText: /loud sound/i })
    await expect(warn).toHaveText(/Loud sound\. It can only be opened once\./)
    const size = await warn.evaluate((el) => parseFloat(getComputedStyle(el).fontSize))
    expect(size).toBeGreaterThanOrEqual(17)
    const [w, call, vh] = await Promise.all([warn.boundingBox(), page.getByText('Tap the seal.').boundingBox(), page.evaluate(() => innerHeight)])
    expect(w!.y + w!.height, 'in view').toBeLessThanOrEqual(vh)
    expect(w!.y - (call!.y + call!.height), 'right under "Tap the seal."').toBeLessThan(40)
  })
})

test.describe('the sealed screen', () => {
  test('says when it expires, and offers WhatsApp where there is no share sheet', async ({ page }) => {
    await page.addInitScript(() => { Object.defineProperty(navigator, 'share', { value: undefined, configurable: true }) })
    await page.goto('/#/sent/abc123abc123abc123abc1?to=Ron')
    await expect(page.getByText(/It expires in 7 days\. Opening it yourself will burn it\./)).toBeVisible()
    const wa = page.getByRole('link', { name: /whatsapp/i })
    const href = (await wa.getAttribute('href'))!
    expect(href.startsWith('https://wa.me/?text=')).toBe(true)
    expect(decodeURIComponent(href)).toContain('/#/h/abc123abc123abc123abc1')
    await expect(wa).toHaveAttribute('target', '_blank')
    await expect(wa).toHaveAttribute('rel', /noopener/)
    await expect(page.getByRole('button', { name: 'Copy link' })).toBeVisible()
  })

  test('with a share sheet, Share uses it and WhatsApp is not added to the row', async ({ page }) => {
    await page.addInitScript(() => {
      ;(window as unknown as { __shared: unknown[] }).__shared = []
      Object.defineProperty(navigator, 'share', { value: (d: unknown) => { (window as unknown as { __shared: unknown[] }).__shared.push(d); return Promise.resolve() }, configurable: true })
    })
    await page.goto('/#/sent/abc123abc123abc123abc1')
    await expect(page.getByRole('link', { name: /whatsapp/i })).toHaveCount(0)
    await page.getByRole('button', { name: 'Share' }).click()
    const shared = await page.evaluate(() => (window as unknown as { __shared: { url: string }[] }).__shared)
    expect(shared).toHaveLength(1)
    expect(shared[0].url).toContain('/#/h/abc123abc123abc123abc1')
  })
})

test.describe('small text is readable (WCAG AA, 4.5:1)', () => {
  /** The contrast of an element's text (or a pseudo-element's) against what is behind it, alpha included. */
  async function contrast(page: Page, selector: string, pseudo: string | null = null): Promise<number> {
    return page.evaluate(([sel, ps]) => {
      const parse = (c: string): number[] => (c.match(/[\d.]+/g) ?? []).map(Number)
      const over = (fg: number[], bg: number[]): number[] => { const a = fg[3] ?? 1; return [0, 1, 2].map((i) => fg[i] * a + bg[i] * (1 - a)) }
      const lum = (c: number[]): number => { const [r, g, b] = c.map((v) => { const s = v / 255; return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4 }); return 0.2126 * r + 0.7152 * g + 0.0722 * b }
      let el = document.querySelector(sel) as Element
      const fg = parse(getComputedStyle(el, ps).color)
      let bg = [255, 255, 255]
      const stack: number[][] = []
      for (let n: Element | null = el; n; n = n.parentElement) { const c = parse(getComputedStyle(n).backgroundColor); if ((c[3] ?? 1) > 0) stack.push(c) ; if ((c[3] ?? 1) === 1) break }
      for (const c of stack.reverse()) bg = over(c, bg)
      const f = over(fg, bg)
      const [a, b] = [lum(f), lum(bg)]
      return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
    }, [selector, pseudo] as const)
  }

  for (const theme of ['dark', 'light']) {
    test(`${theme} theme: placeholders, the disabled Seal it, the rule and the loud-sound note`, async ({ page }) => {
      await page.addInitScript((th) => localStorage.setItem('howler.theme', th), theme)
      await page.goto('/')
      await settledForColor(page)
      expect(await contrast(page, 'textarea', '::placeholder'), 'message placeholder').toBeGreaterThanOrEqual(4.5)
      expect(await contrast(page, '.to input', '::placeholder'), 'recipient placeholder').toBeGreaterThanOrEqual(4.5)
      expect(await contrast(page, '.btn:disabled'), 'Seal it, not ready').toBeGreaterThanOrEqual(4.5)
      expect(await contrast(page, '.rule'), 'the rule under the buttons').toBeGreaterThanOrEqual(4.5)
      expect(await contrast(page, '.example small'), 'Loud sound next to the example').toBeGreaterThanOrEqual(4.5)
      expect(await contrast(page, '.meta span:first-child'), 'Written to be screamed').toBeGreaterThanOrEqual(4.5)
    })

    test(`${theme} theme: "Copied" on the sealed screen`, async ({ page, context }) => {
      await context.grantPermissions(['clipboard-read', 'clipboard-write'])
      await page.addInitScript((th) => localStorage.setItem('howler.theme', th), theme)
      await page.goto('/#/sent/abc123abc123abc123abc1')
      await page.getByRole('button', { name: /copy link/i }).click()
      await expect(page.getByRole('button', { name: 'Copied' })).toBeVisible()
      await page.waitForTimeout(400) // the button's colours transition for 120 ms
      expect(await contrast(page, '.act.done'), 'Copied').toBeGreaterThanOrEqual(4.5)
    })
  }

  async function settledForColor(page: Page): Promise<void> {
    await page.waitForTimeout(500) // the screen fades in; colours are read once it is fully there
  }
})

test.describe('a wide window', () => {
  test('the example\'s Close and Mute stay at the column\'s edges, not at the far corners of the window', async ({ page }) => {
    await page.setViewportSize(LAPTOP)
    await page.goto('/')
    await page.getByRole('button', { name: /hear an example/i }).click()
    const dialog = page.getByRole('dialog')
    const close = (await dialog.getByRole('button', { name: /close the example/i }).boundingBox())!
    const mute = (await dialog.getByRole('button', { name: 'Mute sound' }).boundingBox())!
    const column = { left: (LAPTOP.width - 520) / 2, right: (LAPTOP.width + 520) / 2 }
    expect(close.x).toBeGreaterThanOrEqual(column.left)
    expect(mute.x + mute.width).toBeLessThanOrEqual(column.right)
  })

  test('the column is edged and the page around it has its own background, not a flat void', async ({ page }) => {
    await page.setViewportSize(LAPTOP)
    await page.goto('/')
    const [edge, bodyBg] = await Promise.all([
      page.locator('#app').evaluate((el) => getComputedStyle(el).borderLeftWidth),
      page.evaluate(() => getComputedStyle(document.body).backgroundImage),
    ])
    expect(parseFloat(edge)).toBe(1)
    expect(bodyBg).toContain('radial-gradient')
  })

  test('on a phone the column has no edge (it is the whole screen)', async ({ page }) => {
    await page.setViewportSize(PHONE)
    await page.goto('/')
    expect(await page.locator('#app').evaluate((el) => getComputedStyle(el).borderLeftWidth)).toBe('0px')
  })
})
