import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const source = readFileSync(resolve(__dirname, '../docs/_includes/flasher-studio.html'), 'utf8')
const [, script] = source.match(/<script>([\s\S]*)<\/script>/) as RegExpMatchArray
const markup = source.replace(/<script>[\s\S]*<\/script>/, '')

function bootStudio() {
    document.body.innerHTML = markup

    // Capture the boot handler instead of dispatching the event, so that studios
    // booted by earlier tests are not started again
    let boot: () => void = () => {}
    const addEventListener = document.addEventListener.bind(document)
    vi.spyOn(document, 'addEventListener').mockImplementation((type: string, listener: any, options?: any) => {
        if (type === 'DOMContentLoaded') {
            boot = listener
            return
        }
        addEventListener(type, listener, options)
    })

    // eslint-disable-next-line no-new-func
    new Function(script)()
    boot()
}

function setInput(id: string, value: string) {
    const input = document.getElementById(id) as HTMLInputElement
    input.value = value
    input.dispatchEvent(new Event('input'))
}

function setType(type: string) {
    (document.querySelector(`.type-button[data-type="${type}"]`) as HTMLButtonElement).click()
}

function setEscapeHtml(checked: boolean) {
    const checkbox = document.getElementById('escape-html-check') as HTMLInputElement
    checkbox.checked = checked
    checkbox.dispatchEvent(new Event('change'))
}

function generatedCode(tab: string): string {
    (document.querySelector(`[data-tab="${tab}"]`) as HTMLButtonElement).click()
    // The code is typed one character at a time
    vi.runAllTimers()

    return document.getElementById(`${tab}-code-panel`)?.textContent ?? ''
}

beforeEach(() => {
    vi.useFakeTimers()
    vi.spyOn(console, 'info').mockImplementation(() => {})
    bootStudio()
})

describe('docs studio "Escape HTML" option', () => {
    it('is checked by default', () => {
        expect((document.getElementById('escape-html-check') as HTMLInputElement).checked).toBe(true)
    })

    it.each([
        ['laravel', '->option(\'escapeHtml\', true)'],
        ['symfony', '->option(\'escapeHtml\', true)'],
        ['js', 'escapeHtml: true'],
    ])('enables escaping in the %s code while it is checked', (tab, expected) => {
        expect(generatedCode(tab)).toContain(expected)
    })

    it.each(['laravel', 'symfony', 'js'])('leaves the library default in the %s code when it is unchecked', (tab) => {
        setEscapeHtml(false)

        const code = generatedCode(tab)
        expect(code).toContain('success(')
        expect(code).not.toContain('escapeHtml')
    })

    it('enables escaping in the toastr code only while it is checked', () => {
        expect(generatedCode('toastr')).toContain('toastr.options.escapeHtml = true;')

        setEscapeHtml(false)
        expect(generatedCode('toastr')).not.toContain('escapeHtml')
    })

    it('uses the plain text title in the sweetalert code only while it is checked', () => {
        setInput('title-input', 'Order <b>saved</b>')
        expect(generatedCode('sweetalert')).toContain('titleText: \'Order <b>saved</b>\'')

        setEscapeHtml(false)
        const code = generatedCode('sweetalert')
        expect(code).toContain('title: \'Order <b>saved</b>\'')
        expect(code).not.toContain('titleText')
    })

    it('warns that noty cannot escape only while it is checked', () => {
        expect(generatedCode('noty')).toContain('Noty always renders HTML')

        setEscapeHtml(false)
        expect(generatedCode('noty')).not.toContain('Noty always renders HTML')
    })
})

describe('docs studio toastr code', () => {
    it.each(['success', 'error', 'info', 'warning'])('calls the %s method', (type) => {
        setType(type)
        // The panel also shows a static example, so look for a message it does not contain
        setInput('message-input', 'Custom message')

        expect(generatedCode('toastr')).toContain(`toastr.${type}('Custom message'`)
    })
})
