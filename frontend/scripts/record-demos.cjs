/**
 * Records the short demonstration videos used in the user guide
 * (public/help/media/demo-*.mp4 plus a poster image for each).
 *
 *   php artisan migrate:fresh --seed && php artisan serve      (in backend/)
 *   npm run build:laravel && node scripts/record-demos.cjs     (in frontend/)
 *
 * Needs Playwright with Chromium and ffmpeg (libx264). Each demo signs in
 * off-camera, then records with a visible cursor and step captions.
 */
const { chromium } = require('playwright')
const { execFileSync } = require('child_process')
const fs = require('fs')
const os = require('os')
const path = require('path')

const BASE = process.env.APP_URL || 'http://127.0.0.1:8000'
const OUT = path.join(__dirname, '..', 'public', 'help', 'media')
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'ecclesia-demos-'))

// Visible cursor, click ripple and caption bar, injected into every page.
const OVERLAY = () => {
  const install = () => {
    if (document.getElementById('__cursor')) return
    const style = document.createElement('style')
    style.textContent = `
      #__cursor{position:fixed;left:0;top:0;width:22px;height:22px;z-index:2147483647;pointer-events:none;transition:transform .05s linear}
      #__cursor svg{filter:drop-shadow(0 1px 2px rgba(0,0,0,.45))}
      .__ripple{position:fixed;width:34px;height:34px;margin:-17px 0 0 -17px;border-radius:50%;border:3px solid #f59e0b;z-index:2147483646;pointer-events:none;animation:__rip .55s ease-out forwards}
      @keyframes __rip{from{transform:scale(.3);opacity:1}to{transform:scale(1.4);opacity:0}}
      #__caption{position:fixed;left:50%;bottom:22px;transform:translateX(-50%);max-width:88%;background:rgba(30,27,75,.94);color:#fff;
        font:600 17px/1.35 Inter,system-ui,sans-serif;padding:10px 18px;border-radius:12px;z-index:2147483645;pointer-events:none;
        box-shadow:0 6px 24px rgba(0,0,0,.3);border-left:5px solid #f59e0b}
      #__caption:empty{display:none}
      #__caption b{color:#fbbf24;font-weight:700;margin-right:8px}`
    document.head.append(style)
    const c = document.createElement('div')
    c.id = '__cursor'
    c.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24"><path d="M4 2l15 11-6.6 1.2 3.9 7.3-2.7 1.4-3.9-7.4L4 20z" fill="#fff" stroke="#111" stroke-width="1.5" stroke-linejoin="round"/></svg>'
    const cap = document.createElement('div')
    cap.id = '__caption'
    document.body.append(c, cap)
    window.addEventListener('mousemove', (e) => { c.style.transform = `translate(${e.clientX - 3}px, ${e.clientY - 2}px)` }, true)
    window.addEventListener('mousedown', (e) => {
      const r = document.createElement('div')
      r.className = '__ripple'
      r.style.left = e.clientX + 'px'
      r.style.top = e.clientY + 'px'
      document.body.append(r)
      setTimeout(() => r.remove(), 600)
    }, true)
    window.__caption = (step, text) => { cap.innerHTML = text ? `<b>${step}</b>${text}` : '' }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', install)
  else install()
}

async function signIn(browser, email, viewport) {
  const ctx = await browser.newContext({ viewport })
  const page = await ctx.newPage()
  await page.goto(`${BASE}/app/login`)
  await page.fill('input[autocomplete=username]', email)
  await page.fill('input[type=password]', 'password')
  await page.click('button:has-text("Sign in")')
  await page.waitForSelector('header >> text=Synced', { timeout: 90000 })
  const state = await ctx.storageState({ indexedDB: true })
  await ctx.close()
  return state
}

const ONLY = process.argv.slice(2)

async function record(browser, name, { email, viewport = { width: 1280, height: 800 }, start = '/' }, script) {
  if (ONLY.length && !ONLY.includes(name)) return
  const storageState = await signIn(browser, email, viewport)
  const dir = path.join(TMP, name)
  const ctx = await browser.newContext({ viewport, storageState, recordVideo: { dir, size: viewport } })
  await ctx.addInitScript(OVERLAY)
  const page = await ctx.newPage()
  const t0 = Date.now()
  await page.goto(`${BASE}/app${start}`)
  await page.waitForSelector('header >> text=Synced', { timeout: 60000 })
  await page.mouse.move(viewport.width / 2, viewport.height / 2)
  await page.waitForTimeout(600)
  const trim = (Date.now() - t0) / 1000
  const h = helpers(page)
  await script(page, h, ctx)
  await h.caption('', '')
  await page.waitForTimeout(800)
  const video = page.video()
  await ctx.close()
  const webm = await video.path()

  const mp4 = path.join(OUT, `${name}.mp4`)
  execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-ss', String(Math.max(0, trim - 0.2)), '-i', webm,
    '-vf', 'fps=25', '-c:v', 'libx264', '-preset', 'slow', '-crf', '26', '-pix_fmt', 'yuv420p', '-movflags', '+faststart', '-an', mp4])
  execFileSync('ffmpeg', ['-y', '-loglevel', 'error', '-sseof', '-1.2', '-i', mp4, '-frames:v', '1', '-q:v', '4', path.join(OUT, `${name}-poster.jpg`)])
  const kb = Math.round(fs.statSync(mp4).size / 1024)
  console.log(`${name}.mp4  ${kb} KB`)
}

function helpers(page) {
  const h = {
    async caption(step, text) { await page.evaluate(([s, t]) => window.__caption && window.__caption(s, t), [step, text]) },
    async moveTo(loc) {
      await loc.scrollIntoViewIfNeeded()
      const b = await loc.boundingBox()
      await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2, { steps: 22 })
      await page.waitForTimeout(180)
    },
    async click(loc) {
      loc = typeof loc === 'string' ? page.locator(loc).first() : loc
      await h.moveTo(loc)
      await page.mouse.down()
      await page.mouse.up()
      await page.waitForTimeout(550)
    },
    async type(loc, text) {
      loc = typeof loc === 'string' ? page.locator(loc).first() : loc
      await h.click(loc)
      await loc.pressSequentially(text, { delay: 45 })
      await page.waitForTimeout(250)
    },
    async choose(select, text) {
      select = typeof select === 'string' ? page.locator(select).first() : select
      const opt = select.locator('option', { hasText: text }).first()
      await opt.waitFor({ state: 'attached', timeout: 15000 })
      await h.moveTo(select)
      await select.selectOption(await opt.getAttribute('value'))
      await page.waitForTimeout(450)
    },
    pause: (ms = 1200) => page.waitForTimeout(ms),
  }
  return h
}

;(async () => {
  const browser = await chromium.launch()

  await record(browser, 'demo-register-member', { email: 'secretary@church.test', start: '/members' }, async (page, h) => {
    await h.caption('1', 'Open Membership and choose + Member')
    await h.click('main button:has-text("+ Member")')
    const d = page.locator('[role=dialog]')
    await h.caption('2', 'Enter the personal details')
    await h.type(d.locator('label:has-text("First name") + input'), 'Agnes')
    await h.type(d.locator('label:has-text("Surname") + input'), 'Wanjiru')
    await h.type(d.locator('label:has-text("Baptismal") + input'), 'Monica')
    await h.choose(d.locator('label:has-text("Gender") + select'), 'Female')
    await h.type(d.locator('label:has-text("Phone") + input'), '+254 712 345678')
    await h.caption('3', 'Choose her home church, SCC and family')
    await h.choose(d.locator('label:has-text("Home church") + select'), 'St. Kizito Outstation')
    await h.choose(d.locator('label:has-text("Small Christian Community") + select'), 'SCC')
    await h.caption('4', 'Record the sacraments received')
    await h.click(d.locator('label:has-text("Baptism date") + input'))
    await d.locator('label:has-text("Baptism date") + input').fill('2001-04-12')
    await h.caption('5', 'Save. The member page opens; a member number is assigned on sync')
    await h.click(d.locator('button:has-text("Save")'))
    await page.waitForSelector('text=Sacraments')
    await h.pause(1500)
    await h.caption('6', 'Add her to a group')
    await h.choose('main select:has(option:text("Add to group…"))', 'Catholic Women Association')
    await h.click('main button:has-text("Add")')
    await h.pause(1800)
  })

  await record(browser, 'demo-record-contribution', { email: 'treasurer@church.test', start: '/giving' }, async (page, h) => {
    await h.caption('1', 'Open the campaign in Giving & Donors')
    await h.click('text=Parish Hall Harambee')
    await page.waitForSelector('text=Towards target')
    await h.pause(800)
    await h.caption('2', 'Choose + Contribution')
    await h.click('main button:has-text("+ Contribution")')
    const d = page.locator('[role=dialog]')
    await h.caption('3', 'Pick the donor and the pledge being paid')
    await h.choose(d.locator('label:has-text("Donor") + select'), 'Kamau')
    await h.choose(d.locator('label:has-text("Against pledge") + select'), 'Pledge')
    await h.caption('4', 'Enter the amount and the M-Pesa code')
    await h.type(d.locator('label:has-text("Amount") + input'), '20000')
    await h.type(d.locator('label:has-text("Reference") + input'), 'SKL4H2J9QX')
    await h.caption('5', 'Save. The gift is posted to the Church Building Fund automatically')
    await h.click(d.locator('button:has-text("Save")'))
    await page.waitForSelector('header >> text=Synced', { timeout: 30000 })
    await h.pause(1200)
    await h.caption('6', 'Open the receipt for the donor')
    await h.click('main button:has-text("Receipt")')
    await h.pause(2200)
  })

  await record(browser, 'demo-offline-sync', { email: 'treasurer@church.test', start: '/finance' }, async (page, h, ctx) => {
    await h.caption('1', 'The connection drops: the status chip shows Offline')
    await ctx.setOffline(true)
    await page.evaluate(() => window.dispatchEvent(new Event('offline')))
    await h.moveTo(page.locator('header button.badge'))
    await h.pause(1500)
    await h.caption('2', 'Keep working: record the Sunday collection')
    await h.click('main button:has-text("+ Transaction")')
    const d = page.locator('[role=dialog]')
    await h.choose(d.locator('label:has-text("Account") + select'), 'Church Collections')
    await h.type(d.locator('label:has-text("Amount") + input'), '12400')
    await h.choose(d.locator('label:has-text("Category") + select'), 'Sunday Offertory')
    await h.type(d.locator('label:has-text("Description") + input'), 'St. Anne outstation collection')
    await h.click(d.locator('button:has-text("Save")'))
    await h.click('main button.tab:has-text("Transactions")')
    await h.caption('3', 'Saved on this device and marked Not synced')
    await h.moveTo(page.locator('main tbody tr:first-child .badge'))
    await h.pause(1800)
    await h.caption('4', 'When the connection returns, changes upload by themselves')
    await ctx.setOffline(false)
    await page.evaluate(() => window.dispatchEvent(new Event('online')))
    await page.waitForSelector('header >> text=Synced', { timeout: 30000 })
    await h.moveTo(page.locator('header button.badge'))
    await h.pause(2200)
  })

  await record(browser, 'demo-book-service', { email: 'faithful@church.test', viewport: { width: 390, height: 844 }, start: '/bookings' }, async (page, h) => {
    await h.caption('1', 'Choose a service')
    await h.click('main button:has-text("Mass Intention")')
    await h.pause(900)
    await h.caption('2', 'Pick a date and write the intention')
    await h.click('main input[type=date]')
    await page.locator('main input[type=date]').fill(new Date(Date.now() + 8 * 864e5).toISOString().slice(0, 10))
    await h.click('main input[type=time]')
    await page.locator('main input[type=time]').fill('07:00')
    await page.keyboard.press('Escape')
    await h.type('main textarea', 'Thanksgiving for our grandchild')
    await h.caption('3', 'Send the request')
    await h.click('main button:has-text("Send request")')
    await page.waitForSelector('text=Request received')
    await h.pause(1800)
    await page.keyboard.press('Escape')
    await h.caption('4', 'Follow its status under My bookings')
    await h.click('main button.tab:has-text("My bookings")')
    await h.pause(2200)
  })

  await record(browser, 'demo-approve-booking', { email: 'priest@church.test', start: '/bookings' }, async (page, h) => {
    await h.caption('1', 'New requests wait under Requests · pending')
    await h.pause(1200)
    await h.caption('2', 'Approve a request')
    await h.click('main tbody tr:first-child button:has-text("Approve")')
    const d = page.locator('[role=dialog]')
    await h.caption('3', 'Confirm the time, the celebrant and a note for the requester')
    await h.type(d.locator('input[placeholder^="Fr."]'), 'Fr. John Mwangi')
    await h.type(d.locator('textarea'), 'Your intention will be read at the 7:00 am Mass.')
    await h.click(d.locator('button:has-text("Confirm")'))
    await h.caption('4', 'Find it under approved; the requester sees the decision at their next sync')
    await h.click('main button:has-text("approved")')
    await h.pause(2200)
  })

  await record(browser, 'demo-project-progress', { email: 'priest@church.test', start: '/projects' }, async (page, h) => {
    await h.caption('1', 'Open a project')
    await h.click('text=New Parish Hall Construction')
    await page.waitForSelector('text=Funding gap')
    await h.pause(1200)
    await h.caption('2', 'Milestones drive the % complete')
    await h.click('main button.tab:has-text("Milestones")')
    await h.caption('3', 'Mark the walling milestone done')
    await h.click(page.locator('main .card', { hasText: 'Walling' }).locator('button:has-text("Mark done")'))
    await h.caption('4', 'Progress is recalculated as soon as the change syncs')
    await page.waitForSelector('header >> text=to upload', { timeout: 10000 }).catch(() => {})
    await page.waitForSelector('header >> text=Synced', { timeout: 30000 })
    await h.pause(800)
    await h.moveTo(page.locator('main [role=progressbar]').nth(2))
    await h.pause(2200)
  })

  await browser.close()
  fs.rmSync(TMP, { recursive: true, force: true })
})().catch((e) => { console.error(e); process.exit(1) })
