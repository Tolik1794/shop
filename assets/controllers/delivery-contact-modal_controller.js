import {Controller} from '@hotwired/stimulus'

export default class extends Controller {
    static targets = ['select', 'form', 'title', 'errors']
    static values = {newUrl: String, editUrl: String}

    newContact() {
        this.prepareForm(this.newUrlValue, {})
        this.titleTarget.textContent = this.titleTarget.dataset.newTitle || this.titleTarget.textContent
        this.show()
    }

    async editContact() {
        const id = this.selectTarget.value
        if (!id) {
            return
        }

        const url = this.editUrlValue.replace('__id__', id)
        const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
        if (!response.ok) {
            return
        }

        this.prepareForm(url, await response.json())
        this.titleTarget.textContent = this.titleTarget.dataset.editTitle || this.titleTarget.textContent
        this.show()
    }

    async submitContact(event) {
        event.preventDefault()
        this.showErrors([])
        const response = await fetch(this.formTarget.action, {
            method: 'POST',
            body: new FormData(this.formTarget),
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
        })
        const data = await response.json()
        if (!response.ok) {
            this.showErrors(data.errors || [])
            return
        }

        let option = this.selectTarget.querySelector(`option[value="${data.id}"]`)
        if (!option) {
            option = new Option(data.name, data.id, true, true)
            this.selectTarget.add(option)
        } else {
            option.textContent = data.name
            option.selected = true
        }
        this.selectTarget.dispatchEvent(new Event('change', {bubbles: true}))
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('delivery-contact-modal')).hide()
    }

    prepareForm(url, values) {
        this.formTarget.reset()
        this.formTarget.action = url
        this.showErrors([])
        this.setValue('name', values.name)
        this.setValue('contactName', values.contactName)
        this.setValue('phone', values.phone)
        this.setValue('email', values.email)
        this.setValue('status', values.status)
    }

    setValue(field, value) {
        if (typeof value === 'undefined') {
            return
        }

        const input = this.formTarget.querySelector(`[name$="[${field}]"]`)
        if (input) {
            input.value = value || ''
        }
    }

    showErrors(errors) {
        this.errorsTarget.classList.toggle('d-none', errors.length === 0)
        this.errorsTarget.textContent = errors.join(' ')
    }

    show() {
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('delivery-contact-modal')).show()
    }
}
