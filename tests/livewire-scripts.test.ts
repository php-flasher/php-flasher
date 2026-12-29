import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const listeners = {
    theme: ['Laravel/EventListener/ThemeLivewireListener.php', 'flasher:theme:click'],
    noty: ['Noty/Laravel/LivewireListener.php', 'flasher:noty:click'],
    notyf: ['Notyf/Laravel/LivewireListener.php', 'flasher:notyf:click'],
    sweetalert: ['SweetAlert/Laravel/LivewireListener.php', 'flasher:sweetalert:promise'],
    toastr: ['Toastr/Laravel/LivewireListener.php', 'flasher:toastr:click'],
}

describe.each(Object.entries(listeners))('script of %s for Livewire', (_name, [file, event]) => {
    const source = readFileSync(resolve(__dirname, '../src', file), 'utf8')
    const [, script] = source.match(/<script type="text\/javascript" class="[\w-]+"%s>([\s\S]*?)<\/script>/) as RegExpMatchArray

    const dispatchTo = vi.fn()

    beforeEach(() => {
        dispatchTo.mockClear()
        ;(window as any).Livewire = { all: () => [{ id: 'c1', name: 'orders' }], dispatchTo }
    })

    afterEach(() => {
        delete (window as any).Livewire
    })

    it('should run the action once when a navigation runs the script again', () => {
        for (let page = 0; page < 3; ++page) {
            // eslint-disable-next-line no-new-func
            new Function(script)()
        }

        const envelope = { context: { livewire: { id: 'c1' } }, metadata: {} }
        window.dispatchEvent(new CustomEvent(event, { detail: { envelope, promise: { isConfirmed: true } } }))

        const names = dispatchTo.mock.calls.map(([, name]) => name)
        expect(names.length).toBeGreaterThan(0)
        expect(names).toEqual([...new Set(names)])
    })
})
