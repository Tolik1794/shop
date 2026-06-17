import { Controller } from '@hotwired/stimulus'

/*
 * Sender contact-person picker for carrier contact configuration.
 *
 * The persisted value is the carrier ContactPerson Ref (manual text input, kept as a
 * fallback). This controller loads the sender's registered contact persons from the carrier
 * API once and lets the operator pick one; the choice fills the Ref input and, when empty,
 * the name/phone inputs. When the sender Ref is missing or the API fails it shows a notice
 * and the manual input stays usable.
 */
export default class extends Controller {
    static targets = ['select', 'ref', 'name', 'phone', 'notice']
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
            option.dataset.name = item.name || ''
            option.dataset.phone = item.phone || ''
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
        if (!option) {
            return
        }

        if (this.hasRefTarget) {
            this.refTarget.value = option.value
        }

        if (option.value === '') {
            return
        }

        if (this.hasNameTarget && this.nameTarget.value === '' && option.dataset.name) {
            this.nameTarget.value = option.dataset.name
        }
        if (this.hasPhoneTarget && this.phoneTarget.value === '' && option.dataset.phone) {
            this.phoneTarget.value = option.dataset.phone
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
