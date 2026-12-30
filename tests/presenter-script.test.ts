import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const MAIN_SCRIPT = '/vendor/flasher/flasher.min.js'

const presenter = readFileSync(resolve(__dirname, '../src/Prime/Response/Presenter/HtmlPresenter.php'), 'utf8')
const [, template] = presenter.match(/<script type="text\/javascript"[^>]*>([\s\S]*?)<\/script>/) as RegExpMatchArray

function runBlock(message: string, options: object = {}, added: object[] = [], change = (script: string) => script) {
    const script = template
        .replace('{$escapedMainScript}', JSON.stringify(MAIN_SCRIPT))
        .replace('{$jsonOptions}', JSON.stringify({ envelopes: [{ message }], ...options }))
        .replace('{$replaceMe}', added.map((item) => `options.push(${JSON.stringify(item)});`).join('\n'))
        .replace(/\{\$\w+\}/g, '')

    // eslint-disable-next-line no-new-func
    new Function(change(script))()
}

function addMainScriptTag() {
    const tag = document.createElement('script')
    tag.setAttribute('src', MAIN_SCRIPT)
    document.head.appendChild(tag)
}

function finishLoading() {
    const render = vi.fn()
    ;(window as any).flasher = { render }
    document.querySelector(`script[src="${MAIN_SCRIPT}"]`)?.dispatchEvent(new Event('load'))

    return () => render.mock.calls.map(([options]) => options.envelopes[0].message)
}

describe('inline script of the HTML presenter', () => {
    beforeEach(() => {
        document.head.innerHTML = ''
        delete (window as any).flasher
    })

    afterEach(() => {
        document.head.innerHTML = ''
        delete (window as any).flasher
    })

    it('should wait for a main script tag that has not run yet', () => {
        addMainScriptTag()
        expect(() => runBlock('First')).not.toThrow()

        expect(finishLoading()()).toEqual(['First'])
    })

    it('should render every block once and in order, with a single main script tag', () => {
        runBlock('First')
        runBlock('Second')
        expect(document.querySelectorAll('script[src]')).toHaveLength(1)

        const rendered = finishLoading()
        expect(rendered()).toEqual(['First', 'Second'])

        document.querySelector('script[src]')?.dispatchEvent(new Event('load'))
        expect(rendered().filter((message: string) => message === 'Second')).toHaveLength(1)
    })

    it('should render at once when the main script is ready', () => {
        addMainScriptTag()
        const rendered = finishLoading()
        runBlock('First')

        expect(rendered()).toEqual(['First'])
    })

    it('should merge what the response adds to the block of the template', () => {
        const render = vi.fn()
        ;(window as any).flasher = { render }

        runBlock('First', {
            options: { 'theme.flasher': { timeout: 5000, position: 'top-right' }, 'toastr': [] },
            context: { csp_script_nonce: 'abc', csp_style_nonce: null },
        }, [{
            envelopes: [{ message: 'Second' }],
            options: { 'theme.flasher': { timeout: 1000 }, 'toastr': { closeButton: true } },
            context: { csp_script_nonce: 'abc', csp_style_nonce: 'def' },
        }])

        expect(render.mock.calls).toEqual([[{
            envelopes: [{ message: 'First' }, { message: 'Second' }],
            options: { 'theme.flasher': { timeout: 1000, position: 'top-right' }, 'toastr': { closeButton: true } },
            context: { csp_script_nonce: 'abc', csp_style_nonce: 'def' },
        }]])
    })

    describe('in the head of a page loaded without a reload, with Turbo there', () => {
        const runIn = (parent: HTMLElement, message: string, readyState = 'complete', className = 'flasher-js') => {
            const script = document.createElement('script')
            script.className = className
            parent.appendChild(script)
            Object.defineProperty(document, 'currentScript', { configurable: true, value: script })
            Object.defineProperty(document, 'readyState', { configurable: true, value: readyState })
            runBlock(message)
            delete (document as any).currentScript
            delete (document as any).readyState
            script.remove()
        }

        beforeEach(() => {
            ;(window as any).Turbo = {}
        })

        afterEach(() => {
            delete (window as any).Turbo
        })

        it.each(['turbo:render', 'livewire:navigated'])('should wait for the body of that page, until %s', (event) => {
            const rendered = finishLoading()
            runIn(document.head, 'Second')
            expect(rendered()).toEqual([])

            document.dispatchEvent(new CustomEvent(event))
            document.dispatchEvent(new CustomEvent('turbo:render'))
            document.dispatchEvent(new CustomEvent('livewire:navigated'))
            expect(rendered()).toEqual(['Second'])
        })

        it('should wait and then load the main script', () => {
            runIn(document.head, 'Second')
            expect(document.querySelectorAll('script[src]')).toHaveLength(0)

            document.dispatchEvent(new CustomEvent('turbo:render'))
            expect(finishLoading()()).toEqual(['Second'])
        })

        it('should not wait without Turbo', () => {
            delete (window as any).Turbo
            const rendered = finishLoading()
            runIn(document.head, 'First')

            expect(rendered()).toEqual(['First'])
        })

        it('should not wait for a navigation on the first page', () => {
            const rendered = finishLoading()
            runIn(document.head, 'First', 'loading')
            document.dispatchEvent(new Event('DOMContentLoaded'))

            expect(rendered()).toEqual(['First'])
        })

        it('should not wait in a part of a page that jQuery adds', () => {
            // jQuery runs a copy of the script, that it puts in the head without its class
            const rendered = finishLoading()
            runIn(document.head, 'First', 'complete', '')

            expect(rendered()).toEqual(['First'])
        })

        it('should not wait in the body', () => {
            const rendered = finishLoading()
            runIn(document.body, 'First')

            expect(rendered()).toEqual(['First'])
        })
    })

    it('should listen once when a navigation replaces the script of the page', () => {
        const render = vi.fn()
        ;(window as any).flasher = { render }

        for (const message of ['First', 'Second']) {
            document.body.innerHTML = '<script class="flasher-js"></script>'
            runBlock(message)
        }
        document.body.innerHTML = ''

        render.mockClear()
        document.dispatchEvent(new CustomEvent('flasher:render', { detail: { envelopes: [{ message: 'Third' }] } }))

        expect(render).toHaveBeenCalledTimes(1)
    })

    it('should leave no message in the page that Turbo keeps', () => {
        ;(window as any).flasher = { render: vi.fn() }
        document.body.innerHTML = '<main></main><div class="fl-wrapper"></div><script class="flasher-js"></script><script class="mine"></script>'
        runBlock('First')

        document.dispatchEvent(new Event('turbo:before-cache'))

        expect(document.body.innerHTML).toBe('<main></main><script class="mine"></script>')
        document.body.innerHTML = ''
    })

    it('should run when the spaces of the page are removed', () => {
        const rendered = finishLoading()
        runBlock('First', {}, [], (script) => script.replace(/\s+/g, ' '))

        expect(rendered()).toEqual(['First'])
    })
})
