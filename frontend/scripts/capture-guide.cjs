/**
 * Captures the screenshots used in the user guide (public/help/media).
 *
 *   php artisan migrate:fresh --seed && php artisan serve      (in backend/)
 *   npm run build:laravel && node scripts/capture-guide.cjs    (in frontend/)
 *
 * Needs Playwright with Chromium. Numbered gold callouts are drawn on the
 * elements the guide text refers to.
 */
const { chromium } = require('playwright')
const { execSync } = require('child_process')
const path = require('path')

const BASE = process.env.APP_URL || 'http://127.0.0.1:8000'
const OUT = path.join(__dirname, '..', 'public', 'help', 'media')
const BACKEND = path.join(__dirname, '..', '..', 'backend')
const done = []

async function annotate(page, marks) {
  // Resolve with Playwright locators (supports :has-text), then draw fixed overlays.
  const boxes = []
  for (const [i, m] of marks.entries()) {
    const loc = page.locator(m.sel).first()
    const box = (await loc.count()) ? await loc.boundingBox() : null
    if (!box) { console.warn(`  (mark ${m.sel} not found)`); continue }
    boxes.push({ ...box, n: m.n ?? i + 1, pad: m.pad ?? 4 })
  }
  await page.evaluate((boxes) => {
    document.querySelectorAll('.__guide-mark').forEach((n) => n.remove())
    for (const r of boxes) {
      const ring = document.createElement('div')
      ring.className = '__guide-mark'
      Object.assign(ring.style, {
        position: 'fixed', left: r.x - r.pad + 'px', top: r.y - r.pad + 'px', width: r.width + r.pad * 2 + 'px', height: r.height + r.pad * 2 + 'px',
        border: '3px solid #f59e0b', borderRadius: '10px', zIndex: 99999, pointerEvents: 'none', boxShadow: '0 0 0 3px rgba(245,158,11,.25)',
      })
      const badge = document.createElement('div')
      badge.className = '__guide-mark'
      badge.textContent = r.n
      Object.assign(badge.style, {
        position: 'fixed', left: Math.max(2, r.x - r.pad - 12) + 'px', top: Math.max(2, r.y - r.pad - 12) + 'px', width: '26px', height: '26px', borderRadius: '50%',
        background: '#f59e0b', color: '#1e1b4b', font: '700 14px/26px Inter, system-ui, sans-serif', textAlign: 'center', zIndex: 100000,
        boxShadow: '0 1px 4px rgba(0,0,0,.35)', pointerEvents: 'none',
      })
      document.body.append(ring, badge)
    }
  }, boxes)
}
const clearMarks = (page) => page.evaluate(() => document.querySelectorAll('.__guide-mark').forEach((n) => n.remove()))

async function shot(page, name, { marks = [], el = null, full = false } = {}) {
  if (marks.length) await annotate(page, marks)
  const file = path.join(OUT, `${name}.jpg`)
  if (el) await page.locator(el).first().screenshot({ path: file, type: 'jpeg', quality: 82 })
  else await page.screenshot({ path: file, type: 'jpeg', quality: 82, fullPage: full })
  await clearMarks(page)
  done.push(name)
}

async function login(browser, email, viewport = { width: 1280, height: 800 }, scale = 1.5) {
  const ctx = await browser.newContext({ viewport, deviceScaleFactor: scale })
  const page = await ctx.newPage()
  await page.goto(`${BASE}/app/login`)
  await page.fill('input[autocomplete=username]', email)
  await page.fill('input[type=password]', 'password')
  await page.click('button:has-text("Sign in")')
  await page.waitForSelector('header >> text=Synced', { timeout: 90000 })
  await page.waitForTimeout(500)
  return { ctx, page }
}

// Options in reference dropdowns load asynchronously from IndexedDB: wait for the one we want.
async function pick(select, text) {
  const opt = select.locator('option', { hasText: text }).first()
  await opt.waitFor({ state: 'attached', timeout: 15000 })
  await select.selectOption(await opt.getAttribute('value'))
}
const nav = async (page, href) => { await page.click(`nav a[href="/app${href}"]`); await page.waitForTimeout(700) }
const tab = async (page, label) => { await page.click(`main button.tab:has-text("${label}")`); await page.waitForTimeout(500) }
const dialog = '[role=dialog]'
const closeDialog = async (page) => { await page.keyboard.press('Escape'); await page.waitForTimeout(250) }
async function setScope(page, name) {
  const sel = page.locator('header select')
  const opts = await sel.locator('option').allTextContents()
  const i = opts.findIndex((o) => o.trim().startsWith(name))
  await sel.selectOption({ index: i })
  await page.waitForTimeout(700)
}

;(async () => {
  const browser = await chromium.launch()

  // ---------- Sign in & register (no account) ----------
  {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 800 }, deviceScaleFactor: 1.5 })
    const page = await ctx.newPage()
    await page.goto(`${BASE}/app/login`)
    await page.waitForSelector('text=Demo accounts')
    await shot(page, 'login', { marks: [{ sel: 'form.card' }, { sel: 'form.card .flex.justify-between' }, { sel: '.bg-white\\/10' }] })
    await page.click('text=Server settings')
    await shot(page, 'login-server', { el: 'form.card' })
    await page.click('text=New member? Register')
    await page.waitForSelector('text=Register as a member')
    await page.fill('input[required] >> nth=0', 'Rose')
    await shot(page, 'register', { el: 'form.card' })
    await ctx.close()
  }

  // ---------- Diocese administrator tour ----------
  {
    const { page } = await login(browser, 'diocese@church.test')
    await shot(page, 'dashboard', { marks: [{ sel: 'header select', n: 1 }, { sel: 'header button.badge', n: 2 }, { sel: 'header a[title="Help for this page"]', n: 3 }, { sel: 'main a[href="/app/pastoral"]', n: 4 }, { sel: 'main .grid.grid-cols-2', n: 5 }, { sel: 'main .lg\\:col-span-2', n: 6 }] })
    await shot(page, 'dashboard-full', { full: true })

    await nav(page, '/structure')
    await page.click('text=Expand all')
    await page.waitForTimeout(400)
    await shot(page, 'structure', { marks: [{ sel: 'main button:has-text("+ Add unit")', n: 1 }, { sel: 'main tbody tr:nth-child(3) td:last-child', n: 2 }, { sel: 'main tbody tr:nth-child(2) td:first-child button.font-medium', n: 3 }] })
    await page.locator('main tbody tr:nth-child(3) td:last-child button:has-text("+")').click()
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} input`).first().fill('St. Bakhita Outstation')
    await shot(page, 'structure-add', { el: dialog })
    await closeDialog(page)

    await setScope(page, 'Holy Family Cathedral Parish')
    await nav(page, '/members')
    await shot(page, 'members', { marks: [{ sel: 'main .flex.gap-6.border-b', n: 1 }, { sel: 'main .flex.flex-wrap.gap-2', n: 2 }, { sel: 'main button:has-text("Export CSV")', n: 3 }, { sel: 'main button:has-text("+ Member")', n: 4 }] })
    await page.click('main button:has-text("+ Member")')
    await page.waitForSelector(dialog)
    const d = page.locator(dialog)
    await d.locator('label:has-text("First name") + input').fill('Agnes')
    await d.locator('label:has-text("Surname") + input').fill('Wanjiru')
    await d.locator('label:has-text("Baptismal") + input').fill('Monica')
    await d.locator('label:has-text("Gender") + select').selectOption('female')
    await d.locator('label:has-text("Phone") + input').fill('+254 712 345678')
    await shot(page, 'member-form', { el: dialog })
    await closeDialog(page)
    await page.locator('main tbody tr').first().click()
    await page.waitForSelector('text=Sacraments')
    await shot(page, 'member-detail', { marks: [{ sel: 'main .card:nth-of-type(1) .flex.gap-2', n: 1 }, { sel: 'main .grid > .card:nth-child(2)', n: 2 }, { sel: 'main .grid > .card:nth-child(3)', n: 3 }] })
    await nav(page, '/members')
    await tab(page, 'Families')
    await shot(page, 'families')
    await page.locator('main a[href^="/app/families/"]').first().click()
    await page.waitForSelector('text=Relationship')
    await shot(page, 'family-detail')
    await nav(page, '/members')
    await tab(page, 'Small Christian Communities')
    await shot(page, 'sccs')

    await nav(page, '/groups')
    await shot(page, 'groups')
    await page.click('text=Catholic Youth - Holy Family Cathedral Parish')
    await page.waitForSelector('text=End term')
    await shot(page, 'group-detail', { marks: [{ sel: 'main .mt-5.grid', n: 1 }, { sel: 'main .flex.gap-6.overflow-x-auto', n: 2 }, { sel: 'main .card .mb-4.flex', n: 3 }] })
    await page.locator('main button:has-text("End term")').first().scrollIntoViewIfNeeded()
    await tab(page, 'Finances')
    await shot(page, 'group-finance')
    await tab(page, 'Projects')
    await shot(page, 'group-projects')

    await setScope(page, 'Catholic Diocese of St. Mary')
    await nav(page, '/finance')
    await shot(page, 'finance-overview', { marks: [{ sel: 'main .flex.flex-wrap.items-center.gap-2.text-sm', n: 1 }, { sel: 'main .grid.grid-cols-2.gap-3', n: 2 }, { sel: 'main table', n: 3 }, { sel: 'main button:has-text("Transfer")', n: 4 }] })
    await shot(page, 'finance-overview-full', { full: true })
    await setScope(page, 'Holy Family Cathedral Parish')
    await nav(page, '/finance')
    await tab(page, 'Accounts')
    await shot(page, 'finance-accounts')
    await tab(page, 'Transactions')
    await shot(page, 'finance-transactions')
    await page.click('main button:has-text("+ Transaction")')
    await page.waitForSelector(dialog)
    {
      const m = page.locator(dialog)
      await pick(m.locator('label:has-text("Account") + select'), 'Church Collections')
      await m.locator('label:has-text("Amount") + input').fill('18450')
      await pick(m.locator('label:has-text("Category") + select'), 'Sunday Offertory')
      await m.locator('label:has-text("Received from") + input').fill('2nd Mass collection')
      await m.locator('label:has-text("Description") + input').fill('Sunday collection - St. Kizito')
    }
    await shot(page, 'transaction-form', { el: dialog })
    await closeDialog(page)
    await page.click('main button:has-text("Transfer")')
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} input[type=number]`).fill('50000')
    await page.locator(`${dialog} label:has-text("Description") + input`).fill('Banking Sunday collections')
    await shot(page, 'transfer', { el: dialog })
    await closeDialog(page)
    await tab(page, 'Accounts')
    await page.click('main a:has-text("Parish Main Account")')
    await page.waitForSelector('text=Opening balance')
    await shot(page, 'account-statement', { marks: [{ sel: 'main .flex.gap-2.print\\:hidden', n: 1 }, { sel: 'main tbody tr:first-child', n: 2 }] })

    await nav(page, '/projects')
    await shot(page, 'projects')
    await page.click('text=New Parish Hall Construction')
    await page.waitForSelector('text=Funding gap')
    await shot(page, 'project-detail', { marks: [{ sel: 'main ol', n: 1 }, { sel: 'main .mt-5.grid', n: 2 }, { sel: 'main .mt-4.grid', n: 3 }, { sel: 'main .flex.gap-6.overflow-x-auto', n: 4 }] })
    for (const [t, n] of [['Budget', 'project-budget'], ['Milestones', 'project-milestones'], ['Funding', 'project-funding'], ['Expenses', 'project-expenses']]) {
      await tab(page, t)
      await shot(page, n)
    }
    await tab(page, 'Milestones')
    await page.locator('main button:has-text("+ Milestone")').click()
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} input`).first().fill('Plastering and painting')
    await shot(page, 'milestone-form', { el: dialog })
    await closeDialog(page)

    await nav(page, '/giving')
    await shot(page, 'giving', { marks: [{ sel: 'main .grid.grid-cols-3', n: 1 }, { sel: 'main .flex.gap-6.border-b', n: 2 }, { sel: 'main button:has-text("+ Campaign")', n: 3 }] })
    await tab(page, 'Donors')
    await shot(page, 'donors')
    await tab(page, 'Campaigns')
    await page.click('text=Parish Hall Harambee')
    await page.waitForSelector('text=Towards target')
    await shot(page, 'campaign', { marks: [{ sel: 'main .card .flex.gap-2', n: 1 }, { sel: 'main .mt-4.grid', n: 2 }] })
    await page.click('main button:has-text("+ Contribution")')
    await page.waitForSelector(dialog)
    {
      const m = page.locator(dialog)
      await pick(m.locator('label:has-text("Donor") + select').first(), 'Professionals')
      await m.locator('label:has-text("Amount") + input').fill('25000')
      await m.locator('label:has-text("Reference") + input').fill('SKL4H2J9QX')
    }
    await shot(page, 'contribution-form', { el: dialog })
    await closeDialog(page)
    await page.locator('main button:has-text("Receipt")').first().click()
    await page.waitForSelector('#receipt')
    await shot(page, 'receipt', { el: dialog })
    await closeDialog(page)
    await tab(page, 'Pledges')
    await shot(page, 'pledges')

    await nav(page, '/communications')
    await shot(page, 'announcements')
    await page.click('main button:has-text("+ Announcement")')
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} label:has-text("Title") + input`).fill('Parish fundraising dinner')
    await page.locator(`${dialog} textarea`).fill('Join us on Saturday at 6 pm in the Parish Hall. Tickets KES 1,000 from your SCC chairperson.')
    await shot(page, 'announcement-form', { el: dialog })
    await closeDialog(page)
    await tab(page, 'Calendar')
    await shot(page, 'events-calendar')
    await tab(page, 'Upcoming')
    await shot(page, 'events-upcoming')

    await nav(page, '/pastoral')
    await shot(page, 'pastoral', { marks: [{ sel: 'main .card.lg\\:col-span-3 .mb-3', n: 1 }, { sel: 'main .grid.grid-cols-7 button.border-brand-600', n: 2 }, { sel: 'main .card.lg\\:col-span-2', n: 3 }] })
    // a solemnity with readings
    await page.click('main .card.lg\\:col-span-3 button.btn-ghost >> nth=1')
    await page.waitForTimeout(400)
    await page.locator('main .grid.grid-cols-7 button', { hasText: 'Nativity' }).first().click()
    await page.waitForTimeout(300)
    await shot(page, 'pastoral-christmas', { el: 'main .card.lg\\:col-span-2' })
    await page.click('main button:has-text("Edit readings")')
    await page.waitForSelector(dialog)
    await shot(page, 'liturgy-form', { el: dialog })
    await closeDialog(page)

    await nav(page, '/users')
    await page.waitForSelector('main tbody tr')
    await shot(page, 'users')
    await page.click('main button:has-text("+ New user")')
    await page.waitForSelector(dialog)
    await page.fill('#nu-name', 'Mary Achieng')
    await page.fill('#nu-email', 'mary.achieng@church.test')
    await page.fill('#nu-pass', 'Welcome2026!')
    await shot(page, 'user-form', { el: dialog })
    await closeDialog(page)

    await nav(page, '/settings')
    await shot(page, 'settings')
    await page.context().close()
  }

  // ---------- Parish priest: bookings office ----------
  {
    const { page } = await login(browser, 'priest@church.test')
    await nav(page, '/bookings')
    await shot(page, 'bookings-queue', { marks: [{ sel: 'main .flex.gap-6.overflow-x-auto', n: 1 }, { sel: 'main .flex.flex-wrap.gap-1\\.5', n: 2 }, { sel: 'main tbody tr:first-child td:last-child', n: 3 }] })
    await page.locator('main tbody tr:first-child button:has-text("Approve")').click()
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} input[placeholder^="Fr."]`).fill('Fr. John Mwangi')
    await page.locator(`${dialog} textarea`).fill('Your Mass intention will be read at the 7:00 am Mass.')
    await shot(page, 'booking-approve', { el: dialog })
    await closeDialog(page)
    await tab(page, 'Services & time slots')
    await shot(page, 'bookings-setup')
    await page.locator('main button:has-text("+ Slot")').click()
    await page.waitForSelector(dialog)
    await shot(page, 'slot-form', { el: dialog })
    await closeDialog(page)
    await page.context().close()
  }

  // ---------- Group treasurer (office holder without a parish role) ----------
  {
    const { page } = await login(browser, 'youth.treasurer@church.test')
    await shot(page, 'official-dashboard')
    await nav(page, '/groups')
    await page.click('text=Catholic Youth - Holy Family Cathedral Parish')
    await page.waitForSelector('main button.tab:has-text("Finances")')
    await tab(page, 'Finances')
    await shot(page, 'official-finance')
    await page.context().close()
  }

  // ---------- Faithful on a phone ----------
  {
    const { page } = await login(browser, 'faithful@church.test', { width: 390, height: 844 }, 2)
    await shot(page, 'm-home')
    await page.click('header button[aria-label=Menu]')
    await page.waitForTimeout(300)
    await shot(page, 'm-menu')
    await page.goto(`${BASE}/app/bookings`)
    await page.waitForSelector('text=Mass Intention')
    await shot(page, 'm-services')
    await page.locator('button:has-text("Mass Intention")').click()
    await page.waitForTimeout(600)
    await page.locator('main input[type=date]').fill(new Date(Date.now() + 6 * 864e5).toISOString().slice(0, 10))
    await page.locator('main input[type=time]').fill('07:00')
    await page.locator('main textarea').fill('Thanksgiving for the gift of our grandchild')
    await page.locator('form:has-text("Send request")').scrollIntoViewIfNeeded()
    await shot(page, 'm-booking-form', { el: 'form:has-text("Send request")' })
    await page.click('button:has-text("Send request")')
    await page.waitForSelector('text=Request received')
    await shot(page, 'm-booking-sent')
    await closeDialog(page)
    await page.waitForSelector('header >> text=Synced', { timeout: 30000 })
    await page.click('main button.tab:has-text("My bookings")')
    await page.waitForTimeout(500)
    await shot(page, 'm-my-bookings')
    await page.goto(`${BASE}/app/pastoral`)
    await page.waitForSelector('text=Liturgical')
    await page.locator('main .card.lg\\:col-span-2').scrollIntoViewIfNeeded()
    await shot(page, 'm-readings')
    await page.context().close()
  }

  // ---------- Offline working, pending changes and a conflict ----------
  {
    const { ctx, page } = await login(browser, 'treasurer@church.test')
    await ctx.setOffline(true)
    await page.evaluate(() => window.dispatchEvent(new Event('offline')))
    await nav(page, '/finance')
    await tab(page, 'Transactions')
    await page.fill('main input[placeholder^="Search"]', 'Monthly payroll')
    await page.waitForTimeout(400)
    await page.locator('main tbody tr:first-child button:has-text("Edit")').click()
    await page.waitForSelector(dialog)
    await page.locator(`${dialog} label:has-text("Amount") + input`).fill('99000')
    await page.locator(`${dialog} button:has-text("Save")`).click()
    await page.waitForTimeout(500)
    await page.fill('main input[placeholder^="Search"]', '')
    await page.click('main button:has-text("+ Transaction")')
    await page.waitForSelector(dialog)
    {
      const m = page.locator(dialog)
      await pick(m.locator('label:has-text("Account") + select'), 'Church Collections')
      await m.locator('label:has-text("Amount") + input').fill('7300')
      await m.locator('label:has-text("Description") + input').fill('Outstation collection (entered offline)')
      await m.locator('button:has-text("Save")').click()
    }
    await page.waitForTimeout(500)
    await shot(page, 'offline-header', { el: 'header' })
    await shot(page, 'offline-transactions', { marks: [{ sel: 'header button.badge', n: 1 }, { sel: 'main tbody tr:first-child .badge', n: 2 }] })
    await nav(page, '/settings')
    await shot(page, 'offline-outbox', { marks: [{ sel: 'main .card:has-text("Changes waiting to upload")', n: 1 }] })

    // Someone edits the same payroll entry on the server meanwhile.
    const recId = await page.evaluate(() => new Promise((resolve) => {
      const req = indexedDB.open('ecclesia')
      req.onsuccess = () => {
        const all = req.result.transaction('outbox').objectStore('outbox').getAll()
        all.onsuccess = () => resolve(all.result.find((o) => o.data && o.data.amount === 99000).record_id)
      }
    }))
    execSync(`php artisan tinker --execute '$t = App\\Models\\Transaction::find("${recId}"); $t->amount = 101500; $t->save();'`, { cwd: BACKEND })

    await ctx.setOffline(false)
    await page.evaluate(() => window.dispatchEvent(new Event('online')))
    await page.waitForSelector('header >> text=need attention', { timeout: 30000 })
    await page.waitForTimeout(500)
    await shot(page, 'conflict', { marks: [{ sel: 'header button.badge', n: 1 }, { sel: 'main .card:has-text("Conflicts to review")', n: 2 }] })
    await ctx.close()
  }

  // ---------- Help itself ----------
  await browser.close()
  console.log(`Captured ${done.length} screenshots into ${OUT}`)
})().catch((e) => { console.error(e); process.exit(1) })
