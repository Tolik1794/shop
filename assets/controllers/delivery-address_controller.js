import { Controller } from '@hotwired/stimulus'

/*
 * Structured delivery address picker for the order form.
 *
 * Carrier -> city (AJAX search) -> warehouse/postomat (AJAX, filtered by the
 * order's total weight/volume computed from the entry rows). Selections are
 * written into hidden mapped fields (refs + name snapshots) and a readable
 * address is composed. Warehouse Select2 sends live cityRef/type/weight/volume.
 */
export default class extends Controller {
    static targets = [
        'carrier', 'type', 'cityRef', 'cityName', 'warehouseRef', 'warehouseName',
        'address', 'citySelect', 'warehouseSelect', 'typeToggle', 'missingWarning', 'notice',
        'structuredField', 'warehouseField', 'warehouseLabel', 'addressField', 'addressLabel', 'manualAction',
        'structuredAction', 'commentField', 'preview', 'previewCarrier', 'previewType', 'previewCity',
        'previewDestination', 'previewPayer', 'previewCod', 'previewEmpty', 'dimensionsWarning',
        'status', 'recipientPreview', 'payer', 'payerReadonly', 'codToggle', 'codDetails',
    ]
    static values = {
        citiesUrl: String,
        warehousesUrl: String,
        lookupFailed: String,
        warehousePlaceholderDisabled: String,
        warehousePlaceholderEnabled: String,
        initialType: String,
    }

    connect() {
        this.refreshMeasurements = this.refreshMeasurements.bind(this)
        this.refreshExternal = this.refreshExternal.bind(this)
        document.addEventListener('product-search:add', this.refreshMeasurements)
        document.addEventListener('order-entry:changed', this.refreshMeasurements)
        document.addEventListener('order-entry:remove', this.refreshMeasurements)
        document.addEventListener('input', this.refreshExternal)
        document.addEventListener('change', this.refreshExternal)

        if (window.$ && $.fn.select2) {
            this.initCitySelect()
            this.initWarehouseSelect()
        }

        this.syncInitialType()
        this.refreshAvailability()
        this.refreshMode()
        this.refreshRecipient()
        this.refreshPreview()
        this.refreshMeasurements()
    }

    disconnect() {
        document.removeEventListener('product-search:add', this.refreshMeasurements)
        document.removeEventListener('order-entry:changed', this.refreshMeasurements)
        document.removeEventListener('order-entry:remove', this.refreshMeasurements)
        document.removeEventListener('input', this.refreshExternal)
        document.removeEventListener('change', this.refreshExternal)

        if (window.$ && $.fn.select2) {
            this.destroy(this.citySelectTarget)
            this.destroy(this.warehouseSelectTarget)
        }
    }

    initCitySelect() {
        const self = this
        $(this.citySelectTarget).select2({
            width: '100%',
            allowClear: true,
            placeholder: this.citySelectTarget.dataset.placeholder || '',
            minimumInputLength: 2,
            ajax: {
                delay: 250,
                url: () => this.carrierUrl(this.citiesUrlValue),
                dataType: 'json',
                data: (params) => ({ q: params.term }),
                processResults: (data) => {
                    this.showNotice(data.notice)
                    return data
                },
                error: () => this.showNotice(this.lookupFailedValue),
            },
        }).on('select2:select', () => self.cityChanged()).on('select2:clear', () => self.cityChanged())
    }

    initWarehouseSelect() {
        const self = this
        $(this.warehouseSelectTarget).select2({
            width: '100%',
            allowClear: true,
            placeholder: this.warehouseSelectTarget.dataset.placeholder || '',
            minimumInputLength: 0,
            ajax: {
                delay: 250,
                url: () => this.carrierUrl(this.warehousesUrlValue),
                dataType: 'json',
                data: (params) => {
                    const measure = this.measure()
                    return {
                        q: params.term || '',
                        cityRef: this.cityRefTarget.value,
                        type: this.apiType(),
                        weight: measure.weight,
                        volume: measure.volume,
                    }
                },
                processResults: (data) => {
                    this.showNotice(data.notice)
                    return data
                },
                error: () => this.showNotice(this.lookupFailedValue),
            },
        }).on('select2:select', () => self.warehouseChanged()).on('select2:clear', () => self.warehouseChanged())
    }

    carrierChanged() {
        this.clearSelect(this.citySelectTarget)
        this.cityRefTarget.value = ''
        this.cityNameTarget.value = ''
        this.clearSelect(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = ''
        this.warehouseNameTarget.value = ''
        this.refreshAvailability()
        this.compose()
        this.refreshPreview()
    }

    cityChanged() {
        const city = this.selected(this.citySelectTarget)
        this.cityRefTarget.value = city ? city.id : ''
        this.cityNameTarget.value = city ? city.text : ''
        // City changed: reset the warehouse choice.
        this.clearSelect(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = ''
        this.warehouseNameTarget.value = ''
        this.refreshAvailability()
        this.compose()
        this.refreshPreview()
    }

    warehouseChanged() {
        const warehouse = this.selected(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = warehouse ? warehouse.id : ''
        this.warehouseNameTarget.value = warehouse ? warehouse.text : ''
        this.typeTarget.value = this.toggleValue()
        this.compose()
        this.refreshPreview()
    }

    typeChanged() {
        this.typeTarget.value = this.toggleValue()
        this.clearWarehouse()
        if (this.isCourier()) {
            this.addressTarget.value = ''
        }
        this.refreshMode()
        this.refreshAvailability()
        this.compose()
        this.refreshPreview()
    }

    manualMode() {
        this.typeTarget.value = 'manual'
        this.clearStructuredSelection()
        this.showNotice('')
        this.refreshMode()
        this.refreshPreview()
        this.addressTarget.focus()
    }

    structuredMode() {
        this.typeTarget.value = 'warehouse'
        const warehouseToggle = this.typeToggleTargets.find((toggle) => toggle.value === 'warehouse')
        if (warehouseToggle) {
            warehouseToggle.checked = true
        }
        this.refreshMode()
        this.refreshAvailability()
        this.refreshPreview()
    }

    // Enables city/warehouse only when a carrier is selected.
    refreshAvailability() {
        const enabled = this.carrierId() !== '' && !this.isManual()
        const warehouseEnabled = enabled && this.cityRefTarget.value !== '' && !this.isCourier()
        this.citySelectTarget.disabled = !enabled
        this.warehouseSelectTarget.disabled = !warehouseEnabled
        this.updateWarehousePlaceholder(warehouseEnabled)
    }

    showNotice(text) {
        if (this.hasNoticeTarget) {
            this.noticeTarget.hidden = !text
        }
        this.refreshStatus()
    }

    compose() {
        if (this.isManual() || this.isCourier()) {
            return
        }

        const parts = [this.cityNameTarget.value, this.warehouseNameTarget.value].filter((value) => value && value.trim() !== '')

        this.addressTarget.value = parts.join(', ')
    }

    measure() {
        let weight = 0
        let volume = 0
        let missing = false
        let hasEntries = false

        // The order settings card is associated to the form via the HTML form
        // attribute and may live outside <form>, so query rows document-wide
        // (there is a single order form per page).
        document.querySelectorAll('[data-order-form-target="row"]').forEach((row) => {
            const quantityInput = row.querySelector('[data-order-entry-target~="quantity"]')
            const quantity = quantityInput ? parseFloat(quantityInput.value) || 0 : 0
            if (quantity <= 0) {
                return
            }
            hasEntries = true
            const rowWeight = parseFloat(row.dataset.weight)
            const rowVolume = parseFloat(row.dataset.volume)
            if (Number.isNaN(rowWeight) || Number.isNaN(rowVolume)) {
                missing = true
            }
            if (!Number.isNaN(rowWeight)) {
                weight += rowWeight * quantity
            }
            if (!Number.isNaN(rowVolume)) {
                volume += rowVolume * quantity
            }
        })

        if (this.hasMissingWarningTarget) {
            this.missingWarningTarget.hidden = !hasEntries || !missing
        }

        return { weight: weight > 0 ? weight.toFixed(3) : '', volume: volume > 0 ? volume.toFixed(3) : '' }
    }

    carrierId() {
        return this.hasCarrierTarget ? (this.carrierTarget.value || '') : ''
    }

    carrierUrl(template) {
        return template.replace('CARRIER_ID', this.carrierId())
    }

    toggleValue() {
        const checked = this.typeToggleTargets.find((radio) => radio.checked)
        return checked ? checked.value : 'warehouse'
    }

    // Maps the UI toggle to the carrier address API type filter.
    apiType() {
        return this.toggleValue() === 'postomat' ? 'postomat' : 'branch'
    }

    syncInitialType() {
        const value = this.typeTarget.value || this.initialTypeValue || this.toggleValue()
        this.typeTarget.value = value
        const toggle = this.typeToggleTargets.find((candidate) => candidate.value === value)
        if (toggle) {
            toggle.checked = true
        }
    }

    refreshMode() {
        const manual = this.isManual()
        const courier = this.isCourier()
        this.structuredFieldTargets.forEach((field) => {
            field.hidden = manual
        })
        this.warehouseFieldTarget.hidden = manual || courier
        this.addressFieldTarget.hidden = !manual && !courier
        if (this.hasCommentFieldTarget) {
            this.commentFieldTarget.hidden = !courier
        }
        this.manualActionTarget.hidden = manual
        this.structuredActionTarget.hidden = !manual
        this.warehouseLabelTarget.textContent = this.typeTarget.value === 'postomat'
            ? this.warehouseLabelTarget.dataset.postomatLabel
            : this.warehouseLabelTarget.dataset.warehouseLabel
        this.addressLabelTarget.textContent = courier
            ? this.addressLabelTarget.dataset.courierLabel
            : this.addressLabelTarget.dataset.manualLabel
    }

    refreshPreview() {
        const carrier = this.carrierId() !== '' && this.carrierTarget.selectedOptions.length > 0
            ? this.carrierTarget.selectedOptions[0].text.trim()
            : ''
        const type = this.typeLabel()
        const city = this.isManual() ? '' : this.cityNameTarget.value.trim()
        const destination = this.isManual()
            ? this.addressTarget.value.trim()
            : (this.isCourier() ? this.addressTarget.value : this.warehouseNameTarget.value).trim()
        const payer = this.payerLabel()
        const hasMainDeliveryData = carrier !== '' || city !== '' || destination !== ''

        this.previewCarrierTarget.textContent = carrier
        this.previewTypeTarget.textContent = type
        this.previewCityTarget.textContent = city
        this.previewDestinationTarget.textContent = destination
        if (this.hasPreviewPayerTarget) {
            this.previewPayerTarget.textContent = payer
        }
        if (this.hasPreviewCodTarget) {
            this.previewCodTarget.textContent = this.codEnabled()
                ? this.previewCodTarget.dataset.yesLabel
                : this.previewCodTarget.dataset.noLabel
        }
        if (this.hasPreviewEmptyTarget) {
            this.previewEmptyTarget.hidden = hasMainDeliveryData
        }
        this.previewValueTargets().forEach((target) => this.togglePreviewRow(target, hasMainDeliveryData))
        this.refreshCodDetails()
        this.refreshStatus()
    }

    addressChanged() {
        this.refreshPreview()
    }

    paymentChanged() {
        this.refreshPreview()
    }

    refreshMeasurements() {
        this.measure()
    }

    refreshExternal(event) {
        if (!event.target || !event.target.name) {
            return
        }

        if ([
            'order[customerPhone]',
            'order[customerName]',
            'order[customerLastName]',
        ].includes(event.target.name)) {
            this.refreshRecipient()
            return
        }

        if ([
            'order[deliveryPayerType]',
            'order[codEnabled]',
        ].includes(event.target.name)) {
            this.refreshPreview()
        }
    }

    refreshRecipient() {
        if (!this.hasRecipientPreviewTarget) {
            return
        }

        const phone = this.fieldValue('order[customerPhone]')
        const firstName = this.fieldValue('order[customerName]')
        const lastName = this.fieldValue('order[customerLastName]')
        const name = [firstName, lastName].filter((value) => value !== '').join(' ')
        const parts = [name, phone].filter((value) => value !== '')

        this.recipientPreviewTarget.textContent = parts.length > 0
            ? parts.join(' · ')
            : this.recipientPreviewTarget.dataset.emptyLabel
    }

    refreshStatus() {
        if (!this.hasStatusTarget) {
            return
        }

        const status = this.deliveryStatus()
        this.statusTarget.textContent = this.element.dataset[status.label]
        this.statusTarget.dataset.status = status.name
    }

    deliveryStatus() {
        if (this.element.dataset.deliveryAddressHasErrors === '1' || (this.hasNoticeTarget && !this.noticeTarget.hidden)) {
            return { name: 'error', label: 'statusError' }
        }

        if (this.deliveryComplete()) {
            return { name: 'complete', label: 'statusComplete' }
        }

        if (this.deliveryStarted()) {
            return { name: 'partial', label: 'statusPartial' }
        }

        return { name: 'empty', label: 'statusEmpty' }
    }

    deliveryComplete() {
        const destination = this.addressTarget.value.trim()

        if (this.isManual()) {
            return destination !== ''
        }

        if (this.isCourier()) {
            return this.carrierId() !== '' && this.cityNameTarget.value.trim() !== '' && destination !== ''
        }

        return this.carrierId() !== ''
            && this.cityNameTarget.value.trim() !== ''
            && this.warehouseNameTarget.value.trim() !== ''
    }

    deliveryStarted() {
        return this.carrierId() !== ''
            || this.cityNameTarget.value.trim() !== ''
            || this.warehouseNameTarget.value.trim() !== ''
            || this.addressTarget.value.trim() !== ''
            || this.codEnabled()
    }

    isManual() {
        return this.typeTarget.value === 'manual'
    }

    isCourier() {
        return this.typeTarget.value === 'courier'
    }

    typeLabel() {
        if (this.isManual()) {
            return this.addressLabelTarget.dataset.manualLabel
        }

        const toggle = this.typeToggleTargets.find((candidate) => candidate.value === this.typeTarget.value)
        const label = toggle ? document.querySelector(`label[for="${toggle.id}"]`) : null
        return label ? label.textContent.trim() : ''
    }

    previewValueTargets() {
        return [
            this.previewCarrierTarget,
            this.previewTypeTarget,
            this.previewCityTarget,
            this.previewDestinationTarget,
            this.hasPreviewPayerTarget ? this.previewPayerTarget : null,
            this.hasPreviewCodTarget ? this.previewCodTarget : null,
        ].filter((target) => target !== null)
    }

    togglePreviewRow(target, hasMainDeliveryData) {
        const row = target.closest('[data-delivery-preview-row]')
        if (!row) {
            target.hidden = target.textContent.trim() === ''
            return
        }

        const shouldShow = hasMainDeliveryData && target.textContent.trim() !== ''
        row.hidden = !shouldShow
    }

    payerLabel() {
        if (this.hasPayerTarget && this.payerTarget.selectedOptions.length > 0) {
            return this.payerTarget.selectedOptions[0].text.trim()
        }

        if (this.hasPayerReadonlyTarget) {
            return this.payerReadonlyTarget.value.trim()
        }

        return ''
    }

    codEnabled() {
        return this.hasCodToggleTarget && this.codToggleTarget.checked
    }

    refreshCodDetails() {
        if (this.hasCodDetailsTarget) {
            this.codDetailsTarget.hidden = !this.codEnabled()
        }
    }

    fieldValue(name) {
        const field = document.querySelector(`[name="${name}"]`)
        return field ? field.value.trim() : ''
    }

    clearStructuredSelection() {
        this.clearSelect(this.citySelectTarget)
        this.cityRefTarget.value = ''
        this.cityNameTarget.value = ''
        this.clearWarehouse()
    }

    clearWarehouse() {
        this.clearSelect(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = ''
        this.warehouseNameTarget.value = ''
    }

    updateWarehousePlaceholder(enabled) {
        const placeholder = enabled ? this.warehousePlaceholderEnabledValue : this.warehousePlaceholderDisabledValue
        this.warehouseSelectTarget.dataset.placeholder = placeholder

        if (window.$ && $(this.warehouseSelectTarget).data('select2')) {
            const renderedPlaceholder = $(this.warehouseSelectTarget).next('.select2').find('.select2-selection__placeholder')
            renderedPlaceholder.text(placeholder)
        }
    }

    selected(select) {
        const data = $(select).select2('data')
        return data && data.length > 0 ? { id: data[0].id, text: data[0].text } : null
    }

    clearSelect(select) {
        if (window.$ && $(select).data('select2')) {
            $(select).val(null).trigger('change')
        } else {
            select.value = ''
        }
    }

    destroy(select) {
        if ($(select).hasClass('select2-hidden-accessible')) {
            $(select).select2('destroy')
        }
    }
}
