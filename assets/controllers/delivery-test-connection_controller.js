import { Controller } from '@hotwired/stimulus'

/**
 * Tests a carrier account connection via the delivery test-connection endpoint and reports
 * the result through the shared quick-action flash UI. Lives on the button itself so it
 * works after Turbo navigations without a DOM-ready guard.
 */
export default class extends Controller {
    static values = {
        url: String,
        testingLabel: String,
        failMessage: String,
        closeLabel: { type: String, default: 'Close' },
    }

    async test(event) {
        event.preventDefault()

        const button = this.element
        const original = button.innerHTML

        button.disabled = true
        button.innerHTML = this.testingLabelValue

        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                },
            })

            let data = {}
            try {
                data = await response.json()
            } catch (_) {
                data = {}
            }

            const message = data.message || this.failMessageValue
            const isSuccess = response.ok && data.ok === true

            this.showFlash(message, isSuccess ? 'success' : 'danger')
        } catch (_) {
            this.showFlash(this.failMessageValue, 'danger')
        } finally {
            button.disabled = false
            button.innerHTML = original
        }
    }

    showFlash(message, type) {
        let container = document.querySelector('.quick-action-flashes')

        if (!container) {
            container = document.createElement('div')
            container.className = 'position-fixed bottom-0 end-0 p-3 quick-action-flashes'
            container.style.cssText = 'z-index: 1080; max-width: min(420px, calc(100vw - 1rem));'
            document.body.appendChild(container)
        }

        const div = document.createElement('div')

        div.className = `alert alert-${type} alert-dismissible mb-2 quick-action-flash`
        div.setAttribute('role', 'alert')
        div.dataset.alertType = type
        div.innerHTML = `
            <button type="button" class="btn-close" aria-label="${this.escapeHtml(this.closeLabelValue)}" data-action="reload-card#dismissFlash"></button>
            <div class="alert-message">${this.escapeHtml(message)}</div>
        `
        container.prepend(div)

        div.dataset.dismissTimerId = window.setTimeout(() => {
            div.classList.add('quick-action-flash--dismiss')
            window.setTimeout(() => div.remove(), 260)
        }, 5000).toString()
    }

    escapeHtml(value) {
        const div = document.createElement('div')

        div.textContent = value

        return div.innerHTML
    }
}
