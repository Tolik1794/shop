import { Controller } from '@hotwired/stimulus';

/*
 * Bulk shipping declaration generation on the inventory document list.
 * Collects checked shipment rows and submits them to the bulk endpoint with
 * the selected carrier. A native form submit is used so the server redirect
 * and flash summary behave like the other quick actions (full reload).
 */
export default class extends Controller {
    static targets = ['checkbox', 'carrier', 'count', 'selectAll']
    static values = { url: String, token: String, scanSheetUrl: String, scanSheetToken: String, emptyMessage: String }

    connect() {
        this.updateSelection()
    }

    submit(event) {
        this.submitTo(event, this.urlValue, this.tokenValue)
    }

    // Groups the selected shipments' created waybills into a carrier scan sheet (register).
    scanSheet(event) {
        this.submitTo(event, this.scanSheetUrlValue, this.scanSheetTokenValue)
    }

    submitTo(event, url, token) {
        event.preventDefault()

        const ids = this.checkboxTargets.filter((checkbox) => checkbox.checked).map((checkbox) => checkbox.value)

        if (ids.length === 0) {
            window.alert(this.emptyMessageValue)
            return
        }

        const form = document.createElement('form')
        form.method = 'post'
        form.action = url
        form.appendChild(this.hiddenInput('_token', token))
        form.appendChild(this.hiddenInput('carrier', this.hasCarrierTarget ? this.carrierTarget.value : ''))
        ids.forEach((id) => form.appendChild(this.hiddenInput('documents[]', id)))

        document.body.appendChild(form)
        form.submit()
    }

    toggleAll(event) {
        this.checkboxTargets.forEach((checkbox) => {
            checkbox.checked = event.target.checked
        })

        this.updateSelection()
    }

    updateSelection() {
        const checkedCount = this.checkboxTargets.filter((checkbox) => checkbox.checked).length
        const totalCount = this.checkboxTargets.length

        if (this.hasCountTarget) {
            const labelTemplate = this.countTarget.dataset.label || '%count%'

            this.countTarget.textContent = labelTemplate.replace('__count__', checkedCount.toString()).replace('%count%', checkedCount.toString())
            this.countTarget.classList.toggle('d-none', checkedCount === 0)
        }

        if (this.hasSelectAllTarget) {
            this.selectAllTarget.checked = totalCount > 0 && checkedCount === totalCount
            this.selectAllTarget.indeterminate = checkedCount > 0 && checkedCount < totalCount
        }
    }

    // Prevents a checkbox click from triggering the row navigation handler.
    stop(event) {
        event.stopPropagation()
    }

    hiddenInput(name, value) {
        const input = document.createElement('input')
        input.type = 'hidden'
        input.name = name
        input.value = value
        return input
    }
}
