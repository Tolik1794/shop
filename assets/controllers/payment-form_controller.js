import {Controller} from '@hotwired/stimulus'

export default class extends Controller {
    static targets = [
        'documentType',
        'orderGroup',
        'purchaseGroup',
        'order',
        'purchase',
        'direction',
        'amount',
        'currency',
        'currencyHint',
    ]

    static values = {initialAmount: String}

    connect() {
        this.directionChosen = this.directionTarget.value !== ''
        this.suggestedAmount = this.initialAmountValue === this.amountTarget.value && this.initialAmountValue !== ''
            ? this.initialAmountValue
            : null
        this.suggestedCurrency = this.currencyTarget.value
        this.toggle()
        this.bindDocumentDefaults()
    }

    disconnect() {
        this.unbindDocumentDefaults()
    }

    toggle() {
        const documentType = this.selectedDocumentType()

        this.toggleGroup(this.orderGroupTarget, documentType === 'order')
        this.toggleGroup(this.purchaseGroupTarget, documentType === 'purchase')
        this.toggleSelect(this.orderTarget, documentType === 'order')
        this.toggleSelect(this.purchaseTarget, documentType === 'purchase')
    }

    selectedDocumentType() {
        const selectedTarget = this.documentTypeTargets.find((target) => target.checked)

        if (selectedTarget) {
            return selectedTarget.value
        }

        if (this.hasOrderTarget && this.orderTarget.value) {
            return 'order'
        }

        if (this.hasPurchaseTarget && this.purchaseTarget.value) {
            return 'purchase'
        }

        return null
    }

    toggleGroup(group, visible) {
        group.classList.toggle('d-none', !visible)
    }

    toggleSelect(select, enabled) {
        select.disabled = !enabled

        if (enabled) {
            return
        }

        if (window.$ && window.$(select).data('select2')) {
            window.$(select).val(null).trigger('change')

            return
        }

        select.value = ''
    }

    bindDocumentDefaults() {
        if (!window.$) {
            return
        }

        if (this.hasOrderTarget) {
            window.$(this.orderTarget).on('select2:select.payment-form', (event) => {
                this.applyDocumentDefaults(event.params.data.paymentDefaults)
            })
        }

        if (this.hasPurchaseTarget) {
            window.$(this.purchaseTarget).on('select2:select.payment-form', (event) => {
                this.applyDocumentDefaults(event.params.data.paymentDefaults)
            })
        }
    }

    unbindDocumentDefaults() {
        if (!window.$) {
            return
        }

        if (this.hasOrderTarget) {
            window.$(this.orderTarget).off('.payment-form')
        }

        if (this.hasPurchaseTarget) {
            window.$(this.purchaseTarget).off('.payment-form')
        }
    }

    applyDocumentDefaults(defaults) {
        this.documentDefaults = defaults
        if (!defaults) {
            return
        }

        if (!this.directionChosen) {
            this.setSelectValue(this.directionTarget, defaults.direction)
        }

        this.setSelectValue(this.currencyTarget, defaults.currency)
        this.updateSuggestedAmount()
    }

    selectDirection() {
        this.directionChosen = true
        this.updateSuggestedAmount()
    }

    editAmount() {
        this.suggestedAmount = null
        this.currencyHintTarget.classList.add('d-none')
    }

    changeCurrency() {
        if (this.currencyTarget.value === this.suggestedCurrency || !this.suggestedAmount
            || this.amountTarget.value !== this.suggestedAmount || !this.selectedDocumentType()) {
            return
        }

        this.amountTarget.value = ''
        this.suggestedAmount = null
        this.currencyHintTarget.classList.remove('d-none')
    }

    updateSuggestedAmount() {
        const document = this.selectedDocumentType() === 'order' ? this.orderTarget : this.purchaseTarget
        if (!document.value || !this.documentDefaults || this.currencyTarget.value !== this.documentDefaults.currency) {
            return
        }

        if (this.amountTarget.value !== '' && this.amountTarget.value !== this.suggestedAmount) {
            return
        }

        this.suggestedAmount = this.directionTarget.value === this.documentDefaults.direction
            ? this.documentDefaults.amount || ''
            : ''
        this.amountTarget.value = this.suggestedAmount
        this.suggestedCurrency = this.currencyTarget.value
        this.currencyHintTarget.classList.add('d-none')
    }

    setSelectValue(select, value) {
        if (!value) {
            return
        }

        select.value = value

        if (window.$ && window.$(select).data('select2')) {
            window.$(select).trigger('change.select2')
        }
    }
}
