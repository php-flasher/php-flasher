import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const listeners: Record<string, [string, string, string[]]> = {
    theme: ['Laravel/EventListener/ThemeLivewireListener.php', 'flasher:theme:click', ['theme:click', 'theme:amazon:click']],
    noty: ['Noty/Laravel/LivewireListener.php', 'flasher:noty:click', ['noty:click']],
    notyf: ['Notyf/Laravel/LivewireListener.php', 'flasher:notyf:click', ['notyf:click']],
    sweetalert: ['SweetAlert/Laravel/LivewireListener.php', 'flasher:sweetalert:promise', ['sweetalert:event', 'sweetalert:confirmed']],
    toastr: ['Toastr/Laravel/LivewireListener.php', 'flasher:toastr:click', ['toastr:click']],
}

describe.each(Object.entries(listeners))('script of %s for Livewire', (_name, [file, event, names]) => {
    const source = readFileSync(resolve(__dirname, '../src', file), 'utf8')
    const [, script] = source.match(/<script type="text\/javascript" class="[\w-]+"%s>([\s\S]*?)<\/script>/) as RegExpMatchArray

    const dispatchToAll = vi.fn()
    const dispatchToOther = vi.fn()
    const dispatch = vi.fn()

    beforeEach(() => {
        vi.clearAllMocks()
        ;(window as any).Livewire = {
            all: () => [
                { id: 'c0', name: 'order', $wire: { dispatchSelf: dispatchToOther } },
                { id: 'c1', name: 'order', $wire: { dispatchSelf: dispatch } },
            ],
            dispatchTo: dispatchToAll,
        }
    })

    afterEach(() => {
        delete (window as any).Livewire
    })

    it('should run on a page that has no end of line', () => {
        // eslint-disable-next-line no-new-func
        expect(() => new Function(script.replace(/\s+/g, ' '))).not.toThrow()
    })

    it('should run the action once, in its component, when a navigation runs the script again', () => {
        for (let page = 0; page < 3; ++page) {
            // eslint-disable-next-line no-new-func
            new Function(script)()
        }

        const envelope = { context: { livewire: { id: 'c1' } }, metadata: { plugin: 'theme.amazon' } }
        window.dispatchEvent(new CustomEvent(event, { detail: { envelope, promise: { isConfirmed: true } } }))

        expect(dispatch.mock.calls.map(([name]) => name)).toEqual(names)
        expect(dispatch.mock.calls[0][1].payload.envelope).toBe(envelope)
        expect(dispatchToOther).not.toHaveBeenCalled()
        expect(dispatchToAll).not.toHaveBeenCalled()
    })
})
