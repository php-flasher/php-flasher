import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import jQuery from 'jquery'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import type { Envelope } from '@flasher/flasher/types'
import NotyPlugin from '@flasher/flasher-noty/noty'
import NotyfPlugin from '@flasher/flasher-notyf/notyf'
import SweetAlertPlugin from '@flasher/flasher-sweetalert/sweetalert'
import ToastrPlugin from '@flasher/flasher-toastr/toastr'

const presenter = readFileSync(resolve(__dirname, '../../src/Prime/Response/Presenter/HtmlPresenter.php'), 'utf8')
const [, listener] = presenter.match(/(document\.addEventListener\('livewire:navigating'[\s\S]*?\n\s+\}\);)/) as RegExpMatchArray

const envelope = (plugin: string, message: string): Envelope => ({ type: 'success', message, title: '', options: { timeout: false, html: message }, metadata: { plugin } })

describe('the page that Livewire keeps for the back button', () => {
    beforeAll(() => {
        Object.assign(window, { $: jQuery, jQuery, matchMedia: () => ({ matches: false, addEventListener: () => {} }), scrollTo: () => {} })
        // Nothing has a size here, and SweetAlert closes what is visible
        Object.defineProperty(HTMLElement.prototype, 'offsetWidth', { configurable: true, value: 1 })
        // eslint-disable-next-line no-new-func
        new Function(listener)()
    })

    afterAll(() => {
        delete (HTMLElement.prototype as any).offsetWidth
    })

    beforeEach(() => {
        // A timer of a library would end after the page of the tests is gone
        vi.useFakeTimers()
        document.body.innerHTML = '<main>Page</main>'
    })

    afterEach(() => {
        vi.clearAllTimers()
        vi.useRealTimers()
    })

    it.each([
        ['noty', () => new NotyPlugin()],
        ['notyf', () => new NotyfPlugin()],
        ['toastr', () => new ToastrPlugin()],
        ['sweetalert', () => new SweetAlertPlugin()],
    ])('should hold no notification of %s, and the next page shows its own', (name, create) => {
        const plugin = create()
        plugin.renderEnvelopes([envelope(name, 'First')])
        expect(document.body.textContent).toContain('First')

        // Livewire copies the page once this event is sent: a copy has no timer and no listener
        document.dispatchEvent(new CustomEvent('livewire:navigating'))
        expect(document.body.innerHTML).toBe('<main>Page</main>')

        document.body.replaceWith(document.createElement('body'))
        plugin.renderEnvelopes([envelope(name, 'Second')])
        expect(document.body.textContent).toContain('Second')
        expect(document.body.textContent).not.toContain('First')
    })

    it('should keep the containers of the application', () => {
        const html = '<div id="toast-container">Mine</div><div class="notyf">Mine</div><div class="noty_layout">Mine</div>'
        document.body.innerHTML = html

        document.dispatchEvent(new CustomEvent('livewire:navigating'))

        expect(document.body.innerHTML).toBe(html)
    })

    it('should not keep the layer that Noty puts over the page', () => {
        const first = envelope('noty', 'First')
        new NotyPlugin().renderEnvelopes([{ ...first, options: { ...first.options, modal: true } }])
        expect(document.querySelector('.noty_modal')).not.toBeNull()

        document.dispatchEvent(new CustomEvent('livewire:navigating'))

        expect(document.body.innerHTML).toBe('<main>Page</main>')
    })
})
