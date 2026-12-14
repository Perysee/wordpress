import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'

const consent = createRequire(import.meta.url)('../assets/consent.js')

/** A page with the banner, a cookie jar that keeps name=value pairs, and the listeners of the document. */
function page({ cookie = '', protocol = 'https:', banner = true } = {}) {
  const jar = new Map(cookie ? cookie.split('; ').map((pair) => pair.split('=')) : [])
  const written = []
  const listeners = {}
  const events = []
  const element = { hidden: true, focused: 0, focus() { this.focused += 1 } }
  const doc = {
    body: {},
    activeElement: null,
    get cookie() { return [...jar].map(([name, value]) => `${name}=${value}`).join('; ') },
    set cookie(line) { written.push(line); const [pair] = line.split('; '); const [name, value] = pair.split('='); jar.set(name, value) },
    getElementById: (id) => (banner && id === 'perysee-consent' ? element : null),
    addEventListener: (type, listener) => { listeners[type] = listener },
    dispatchEvent: (event) => events.push(event),
  }
  const win = { location: { protocol }, CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init.detail } } }
  const click = (attributes) => {
    const target = {
      closest: (selector) => {
        const name = selector.slice(1, -1)
        return name in attributes ? { getAttribute: (attribute) => attributes[attribute] } : null
      },
    }
    let prevented = false
    listeners.click({ target, preventDefault: () => { prevented = true } })
    return prevented
  }
  return { doc, win, element, written, events, click, start: () => consent(win, doc) }
}

test('without a choice the banner opens, leaves the focus to the page and tells the tracker nothing', () => {
  const p = page()
  p.start()
  assert.equal(p.element.hidden, false)
  assert.equal(p.element.focused, 0)
  assert.equal(p.win.lueur, undefined)
})

test('a stored choice is given to the tracker on every page, without the banner', () => {
  for (const [stored, expected] of [['granted', true], ['denied', false]]) {
    const p = page({ cookie: `other=1; perysee_consent=${stored}` })
    p.start()
    assert.equal(p.element.hidden, true)
    assert.deepEqual(p.win.lueur, [['consent', expected]])
  }
})

test('accepting remembers the choice for six months, tells the tracker and closes the banner', () => {
  const p = page()
  const api = p.start()
  assert.equal(p.click({ 'data-perysee-consent': 'granted' }), true)
  assert.equal(api.get(), 'granted')
  assert.equal(p.written[0], 'perysee_consent=granted; Max-Age=15724800; Path=/; SameSite=Lax; Secure')
  assert.deepEqual(p.win.lueur, [['consent', true]])
  assert.equal(p.element.hidden, true)
  assert.equal(p.events[0].type, 'perysee:consent')
  assert.deepEqual(p.events[0].detail, { consent: 'granted' })
})

test('declining is as simple, and the cookie is not Secure over http', () => {
  const p = page({ protocol: 'http:' })
  p.start()
  p.click({ 'data-perysee-consent': 'denied' })
  assert.equal(p.written[0], 'perysee_consent=denied; Max-Age=15724800; Path=/; SameSite=Lax')
  assert.deepEqual(p.win.lueur, [['consent', false]])
})

test('a link reopens the banner, and a new choice replaces the old one', () => {
  const p = page({ cookie: 'perysee_consent=granted' })
  const api = p.start()
  assert.equal(p.click({ 'data-perysee-consent-open': '' }), true)
  assert.equal(p.element.hidden, false)
  assert.equal(p.element.focused, 1)
  p.click({ 'data-perysee-consent': 'denied' })
  assert.equal(api.get(), 'denied')
  assert.deepEqual(p.win.lueur, [['consent', true], ['consent', false]])
})

test('the choice also goes to the WP Consent API when the site has it', () => {
  const p = page()
  const calls = []
  p.win.wp_set_consent = (category, value) => calls.push([category, value])
  p.start()
  p.click({ 'data-perysee-consent': 'granted' })
  p.click({ 'data-perysee-consent': 'denied' })
  assert.deepEqual(calls, [['statistics', 'allow'], ['statistics', 'deny']])
})

test('an unknown value and other clicks change nothing', () => {
  const p = page()
  p.start()
  assert.equal(p.click({ 'data-perysee-consent': 'maybe' }), false)
  assert.equal(p.click({}), false)
  assert.equal(p.written.length, 0)
  assert.equal(p.element.hidden, false)
})

test('a page without the banner does not fail', () => {
  const p = page({ banner: false })
  assert.doesNotThrow(() => p.start())
})
