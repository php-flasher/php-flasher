import { beforeEach, describe, expect, it } from 'vitest'
import type { Envelope } from '@flasher/flasher/types'
import NotyfPlugin from '@flasher/flasher-notyf/notyf'

const envelope = (message: string): Envelope => ({ type: 'success', message, title: '', options: {}, metadata: { plugin: 'notyf' } })

const messages = () => [...document.querySelectorAll('.notyf .notyf__message')].map((element) => element.textContent)

describe('notyf after a navigation', () => {
    beforeEach(() => {
        document.body.innerHTML = ''
    })

    it('should show the notifications of a page that replaced the body', () => {
        const plugin = new NotyfPlugin()
        plugin.renderOptions({ position: { x: 'left', y: 'top' } })
        plugin.renderEnvelopes([envelope('First')])
        expect(messages()).toEqual(['First'])

        // Turbo and Livewire keep the document, and give it the body of the next page
        document.body.replaceWith(document.createElement('body'))
        plugin.renderEnvelopes([envelope('Second')])

        expect(messages()).toEqual(['Second'])
        expect(document.querySelectorAll('.notyf')).toHaveLength(1)
        expect((document.querySelector('.notyf') as HTMLElement).style.alignItems).toBe('flex-start')
    })

    it('should use the options of the next page', () => {
        const plugin = new NotyfPlugin()
        plugin.renderOptions({ position: { x: 'left', y: 'top' } })
        document.body.replaceWith(document.createElement('body'))
        plugin.renderOptions({ position: { x: 'right', y: 'top' } })
        plugin.renderEnvelopes([envelope('Second')])

        expect(messages()).toEqual(['Second'])
        expect((document.querySelector('.notyf') as HTMLElement).style.alignItems).toBe('flex-end')
    })

    it('should keep its container on the same page', () => {
        const plugin = new NotyfPlugin()
        plugin.renderEnvelopes([envelope('First')])
        plugin.renderEnvelopes([envelope('Second')])

        expect(messages()).toEqual(['First', 'Second'])
        expect(document.querySelectorAll('.notyf')).toHaveLength(1)
    })
})
