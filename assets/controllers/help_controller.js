import {Controller} from '@hotwired/stimulus'

// Shared in-memory cache of rendered help sections, keyed by endpoint URL.
const cache = new Map()

export default class extends Controller {
    static values = {url: String, title: String}

    async open() {
        const modalElement = document.getElementById('help-modal')
        if (!modalElement) {
            return
        }

        const body = modalElement.querySelector('.modal-body')
        const titleElement = modalElement.querySelector('.modal-title')
        const translations = window.adminTranslations || {}

        if (this.hasTitleValue && this.titleValue) {
            titleElement.textContent = this.titleValue
        }

        window.bootstrap.Modal.getOrCreateInstance(modalElement).show()

        if (cache.has(this.urlValue)) {
            body.innerHTML = cache.get(this.urlValue)
            return
        }

        body.innerHTML = '<div class="text-center text-muted py-4">' + (translations['common.loading'] || '') + '</div>'

        try {
            const response = await fetch(this.urlValue, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            if (!response.ok) {
                throw new Error('Request failed')
            }

            const html = await response.text()
            cache.set(this.urlValue, html)
            body.innerHTML = html
        } catch (error) {
            body.innerHTML = '<div class="text-danger">' + (translations['common.load_error'] || '') + '</div>'
        }
    }
}
