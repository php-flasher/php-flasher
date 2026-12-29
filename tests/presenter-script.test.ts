import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const MAIN_SCRIPT = '/vendor/flasher/flasher.min.js'

const presenter = readFileSync(resolve(__dirname, '../src/Prime/Response/Presenter/HtmlPresenter.php'), 'utf8')
const [, template] = presenter.match(/<script type="text\/javascript"[^>]*>([\s\S]*?)<\/script>/) as RegExpMatchArray

function runBlock(message: string) {
    const script = template
        .replace('{$escapedMainScript}', JSON.stringify(MAIN_SCRIPT))
        .replace('{$jsonOptions}', JSON.stringify({ envelopes: [{ message }] }))
        .replace(/\{\$\w+\}/g, '')

    // eslint-disable-next-line no-new-func
    new Function(script)()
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
})
