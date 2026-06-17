import { Controller } from '@hotwired/stimulus'

/*
 * Sender-counterparty picker for carrier account configuration.
 *
 * The persisted value is the carrier sender counterparty Ref (manual text input, kept as a
 * fallback). This controller loads the account's sender counterparties from the carrier API
 * once and lets the operator pick one; the choice fills the Ref input. The list needs the
 * stored API key, so it only works on a saved account; otherwise a notice is shown and the
 * manual input stays usable.
 */
export default class extends Controller {
    static targets = ['select', 'ref', 'notice']
    static values = { url: String }

    connect() {
        this.controller = null
        this.load()
    }

    disconnect() {
        if (this.controller) {
            this.controller.abort()
        }
    }

    load() {
        if (!this.hasSelectTarget || !this.urlValue) {
            return
        }

        if (this.controller) {
            this.controller.abort()
        }
        this.controller = new AbortController()

        fetch(this.urlValue, { signal: this.controller.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((response) => response.json())
            .then((data) => this.render(data))
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    this.showNotice(this.selectTarget.dataset.lookupFailed || '')
                }
            })
    }

    render(data) {
        const results = (data && data.results) || []
        const current = this.hasRefTarget ? this.refTarget.value : ''

        while (this.selectTarget.options.length > 0) {
            this.selectTarget.remove(0)
        }

        const placeholder = document.createElement('option')
        placeholder.value = ''
        placeholder.textContent = this.selectTarget.dataset.placeholder || ''
        this.selectTarget.add(placeholder)

        let matched = false
        results.forEach((item) => {
            const option = document.createElement('option')
            option.value = item.id
            option.textContent = item.text
            if (item.id === current) {
                option.selected = true
                matched = true
            }
            this.selectTarget.add(option)
        })

        // Keep an unsynced saved Ref visible so it is not silently lost.
        if (current && !matched) {
            const option = document.createElement('option')
            option.value = current
            option.textContent = current
            option.selected = true
            this.selectTarget.add(option)
        }

        this.showNotice(results.length === 0 ? (data && data.notice) : '')
    }

    change() {
        const option = this.selectTarget.options[this.selectTarget.selectedIndex]
        if (option && this.hasRefTarget) {
            this.refTarget.value = option.value
        }
    }

    showNotice(text) {
        if (!this.hasNoticeTarget) {
            return
        }

        this.noticeTarget.textContent = text || ''
        this.noticeTarget.hidden = !text
    }
}
