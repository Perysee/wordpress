import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createRequire } from 'node:module'

const consentApi = createRequire(import.meta.url)('../assets/consent-api.js')

function page(win = {}) {
  const listeners = {}
  const doc = { addEventListener: (type, listener) => { listeners[type] = listener } }
  consentApi(win, doc)
  return { win, change: (detail) => listeners.wp_listen_for_consent_change({ detail }) }
}

test('the statistics consent of the consent tool is given to the tracker when the page loads', () => {
  assert.deepEqual(page({ wp_consent_type: 'optin', wp_has_consent: (category) => category === 'statistics' }).win.lueur, [['consent', true]])
  assert.deepEqual(page({ wp_consent_type: 'optin', wp_has_consent: () => false }).win.lueur, [['consent', false]])
  // The type the site sets through the filter of the API, when the consent tool sets none in the page.
  assert.deepEqual(page({ wp_fallback_consent_type: 'optin', wp_has_consent: () => true }).win.lueur, [['consent', true]])
})

test('without a consent tool setting the consent type, the yes of the API is not taken as consent', () => {
  assert.equal(page({ wp_has_consent: () => true }).win.lueur, undefined)
  assert.equal(page({ wp_consent_type: '', wp_has_consent: () => true }).win.lueur, undefined)
})

test('without the WP Consent API nothing is told, so the tracker keeps waiting', () => {
  assert.equal(page().win.lueur, undefined)
})

test('each change of the statistics category is given to the tracker, other categories are ignored', () => {
  const p = page({ wp_consent_type: 'optin', wp_has_consent: () => false })
  p.change({ marketing: 'allow' })
  p.change({ statistics: 'allow' })
  p.change({ statistics: 'deny' })
  assert.deepEqual(p.win.lueur, [['consent', false], ['consent', true], ['consent', false]])
})
