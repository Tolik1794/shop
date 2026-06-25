import { Controller } from '@hotwired/stimulus'

/*
 * Structured delivery address picker for the order form.
 *
 * Carrier -> city (AJAX search) -> warehouse/postomat (AJAX, filtered by the
 * order's total weight/volume computed from the entry rows). Selections are
 * written into hidden mapped fields (refs + name snapshots) and a readable
 * address is composed. The visible city/warehouse controls are inline inputs so
 * operators can type directly into the field instead of a Select2 dropdown input.
 */
export default class extends Controller {
    static targets = [
        'carrier', 'type', 'cityRef', 'cityName', 'warehouseRef', 'warehouseName',
        'address', 'cityInput', 'cityResults', 'warehouseInput', 'warehouseResults', 'typeToggle',
        'missingWarning', 'notice', 'structuredField', 'warehouseField', 'warehouseLabel',
        'addressField', 'addressLabel', 'manualAction', 'structuredAction', 'commentField',
        'preview', 'previewCarrier', 'previewType', 'previewCity', 'previewDestination',
        'previewPayer', 'previewCod', 'previewEmpty', 'dimensionsWarning', 'status',
        'recipientPreview', 'payer', 'payerReadonly', 'codToggle', 'codDetails',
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
        this.closeResultsOnOutsideClick = this.closeResultsOnOutsideClick.bind(this)
        this.cityAbortController = null
        this.warehouseAbortController = null
        this.citySearchTimeout = null
        this.warehouseSearchTimeout = null
        document.addEventListener('product-search:add', this.refreshMeasurements)
        document.addEventListener('order-entry:changed', this.refreshMeasurements)
        document.addEventListener('order-entry:remove', this.refreshMeasurements)
        document.addEventListener('input', this.refreshExternal)
        document.addEventListener('change', this.refreshExternal)
        document.addEventListener('click', this.closeResultsOnOutsideClick)

        this.isInitializing = true
        this.syncInitialType()
        this.refreshAvailability()
        this.refreshMode()
        this.refreshRecipient()
        this.refreshPreview()
        this.refreshMeasurements()
        this.isInitializing = false
    }

    disconnect() {
        document.removeEventListener('product-search:add', this.refreshMeasurements)
        document.removeEventListener('order-entry:changed', this.refreshMeasurements)
        document.removeEventListener('order-entry:remove', this.refreshMeasurements)
        document.removeEventListener('input', this.refreshExternal)
        document.removeEventListener('change', this.refreshExternal)
        document.removeEventListener('click', this.closeResultsOnOutsideClick)
        this.abortCitySearch()
        this.abortWarehouseSearch()
        window.clearTimeout(this.citySearchTimeout)
        window.clearTimeout(this.warehouseSearchTimeout)
    }

    carrierChanged() {
        this.clearCity()
        this.clearWarehouse()
        this.refreshAvailability()
        this.compose()
        this.refreshPreview()
    }

    cityInputFocused() {
        if (this.cityInputTarget.disabled) {
            return
        }

        const query = this.cityInputTarget.value.trim()
        if (query.length >= 2) {
            this.searchCities(query)
        }
    }

    cityInputChanged() {
        if (this.cityInputTarget.value.trim() !== this.cityNameTarget.value.trim()) {
            this.cityRefTarget.value = ''
            this.cityNameTarget.value = ''
            this.clearWarehouse()
            this.refreshAvailability()
            this.compose()
            this.refreshPreview()
        }

        const query = this.cityInputTarget.value.trim()
        window.clearTimeout(this.citySearchTimeout)

        if (query.length < 2) {
            this.hideCityResults()
            return
        }

        this.citySearchTimeout = window.setTimeout(() => this.searchCities(query), 250)
    }

    cityInputKeydown(event) {
        this.handleResultsKeydown(event, this.cityResultsTarget)
    }

    warehouseInputFocused() {
        if (this.warehouseInputTarget.disabled) {
            return
        }

        this.searchWarehouses(this.warehouseInputTarget.value.trim())
    }

    warehouseInputChanged() {
        if (this.warehouseInputTarget.value.trim() !== this.warehouseNameTarget.value.trim()) {
            this.warehouseRefTarget.value = ''
            this.warehouseNameTarget.value = ''
            this.compose()
            this.refreshPreview()
        }

        window.clearTimeout(this.warehouseSearchTimeout)
        this.warehouseSearchTimeout = window.setTimeout(() => this.searchWarehouses(this.warehouseInputTarget.value.trim()), 250)
    }

    warehouseInputKeydown(event) {
        this.handleResultsKeydown(event, this.warehouseResultsTarget)
    }

    selectCity(event) {
        const button = event.currentTarget
        this.cityRefTarget.value = button.dataset.ref || ''
        this.cityNameTarget.value = button.dataset.text || ''
        this.cityInputTarget.value = this.cityNameTarget.value
        this.clearWarehouse()
        this.hideCityResults()
        this.refreshAvailability()
        this.compose()
        this.refreshPreview()
        if (!this.warehouseInputTarget.disabled) {
            this.warehouseInputTarget.focus()
        }
    }

    selectWarehouse(event) {
        const button = event.currentTarget
        this.warehouseRefTarget.value = button.dataset.ref || ''
        this.warehouseNameTarget.value = button.dataset.text || ''
        this.warehouseInputTarget.value = this.warehouseNameTarget.value
        this.typeTarget.value = this.toggleValue()
        this.hideWarehouseResults()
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

    refreshAvailability() {
        const enabled = this.carrierId() !== '' && !this.isManual()
        const warehouseEnabled = enabled && this.cityRefTarget.value !== '' && !this.isCourier()
        this.cityInputTarget.disabled = !enabled
        this.warehouseInputTarget.disabled = !warehouseEnabled
        this.updateWarehousePlaceholder(warehouseEnabled)
        if (!enabled) {
            this.hideCityResults()
        }
        if (!warehouseEnabled) {
            this.hideWarehouseResults()
        }
    }

    searchCities(query) {
        if (this.carrierId() === '') {
            return
        }

        this.abortCitySearch()
        this.renderState(this.cityResultsTarget, this.searchingLabel())
        this.cityAbortController = new AbortController()

        const url = new URL(this.carrierUrl(this.citiesUrlValue), window.location.origin)
        url.searchParams.set('q', query)

        fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: this.cityAbortController.signal,
        })
            .then((response) => response.json())
            .then((data) => {
                this.showNotice(data.notice)
                this.renderResults(this.cityResultsTarget, data.results || [], 'selectCity')
            })
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    this.showNotice(this.lookupFailedValue)
                    this.renderState(this.cityResultsTarget, this.loadErrorLabel())
                }
            })
    }

    searchWarehouses(query) {
        if (this.carrierId() === '' || this.cityRefTarget.value === '') {
            return
        }

        this.abortWarehouseSearch()
        this.renderState(this.warehouseResultsTarget, this.searchingLabel())
        this.warehouseAbortController = new AbortController()
        const measure = this.measure()
        const url = new URL(this.carrierUrl(this.warehousesUrlValue), window.location.origin)
        url.searchParams.set('q', query || '')
        url.searchParams.set('cityRef', this.cityRefTarget.value)
        url.searchParams.set('type', this.apiType())
        if (measure.weight !== '') {
            url.searchParams.set('weight', measure.weight)
        }
        if (measure.volume !== '') {
            url.searchParams.set('volume', measure.volume)
        }
        // Tell the server when a dimension is incomplete so it can block limited points
        // instead of comparing against an understated total.
        url.searchParams.set('weightComplete', measure.weightComplete ? '1' : '0')
        url.searchParams.set('volumeComplete', measure.volumeComplete ? '1' : '0')

        fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: this.warehouseAbortController.signal,
        })
            .then((response) => response.json())
            .then((data) => {
                this.showNotice(data.notice)
                this.renderResults(this.warehouseResultsTarget, data.results || [], 'selectWarehouse')
            })
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    this.showNotice(this.lookupFailedValue)
                    this.renderState(this.warehouseResultsTarget, this.loadErrorLabel())
                }
            })
    }

    renderResults(target, results, actionName) {
        target.innerHTML = ''
        target.hidden = false

        if (results.length === 0) {
            this.renderState(target, this.noResultsLabel())
            return
        }

        results.forEach((result) => {
            const button = document.createElement('button')
            button.type = 'button'
            button.className = 'order-delivery-combobox__option'
            button.dataset.ref = result.id || ''
            button.dataset.text = result.text || ''
            button.textContent = result.text || ''
            button.disabled = Boolean(result.disabled)
            button.dataset.action = `delivery-address#${actionName}`
            target.appendChild(button)
        })
    }

    renderState(target, label) {
        target.innerHTML = ''
        target.hidden = false
        const state = document.createElement('div')
        state.className = 'order-delivery-combobox__state'
        state.textContent = label
        target.appendChild(state)
    }

    handleResultsKeydown(event, resultsTarget) {
        if (event.key === 'Escape') {
            resultsTarget.hidden = true
            return
        }

        if (event.key !== 'Enter' || resultsTarget.hidden) {
            return
        }

        const option = Array.from(resultsTarget.querySelectorAll('button:not(:disabled)'))[0]
        if (!option) {
            return
        }

        event.preventDefault()
        option.click()
    }

    closeResultsOnOutsideClick(event) {
        if (!this.element.contains(event.target)) {
            this.hideCityResults()
            this.hideWarehouseResults()
            return
        }

        if (!this.cityInputTarget.contains(event.target) && !this.cityResultsTarget.contains(event.target)) {
            this.hideCityResults()
        }
        if (!this.warehouseInputTarget.contains(event.target) && !this.warehouseResultsTarget.contains(event.target)) {
            this.hideWarehouseResults()
        }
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
        let weightMissing = false
        let volumeMissing = false
        let hasEntries = false

        document.querySelectorAll('[data-order-form-target="row"]').forEach((row) => {
            const quantityInput = row.querySelector('[data-order-entry-target~="quantity"]')
            const quantity = quantityInput ? parseFloat(quantityInput.value) || 0 : 0
            if (quantity <= 0) {
                return
            }
            hasEntries = true
            const rowWeight = parseFloat(row.dataset.weight)
            const rowVolume = parseFloat(row.dataset.volume)
            if (Number.isNaN(rowWeight)) {
                weightMissing = true
            } else {
                weight += rowWeight * quantity
            }
            if (Number.isNaN(rowVolume)) {
                volumeMissing = true
            } else {
                volume += rowVolume * quantity
            }
        })

        if (this.hasMissingWarningTarget) {
            this.missingWarningTarget.hidden = !hasEntries || (!weightMissing && !volumeMissing)
        }

        return {
            weight: weight > 0 ? weight.toFixed(3) : '',
            volume: volume > 0 ? volume.toFixed(3) : '',
            // A dimension is complete only when every priced row carries that measurement;
            // otherwise the total is understated and limited points must be blocked server-side.
            weightComplete: !weightMissing,
            volumeComplete: !volumeMissing,
        }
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
        this.toggleCodChip()
        if (this.hasPreviewEmptyTarget) {
            this.previewEmptyTarget.hidden = hasMainDeliveryData
        }
        this.previewValueTargets().forEach((target) => this.togglePreviewRow(target, hasMainDeliveryData))
        this.refreshCodDetails()
        this.refreshStatus()
        this.notifyDeliveryChanged()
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
            return this.carrierId() !== '' && this.cityRefTarget.value !== '' && destination !== ''
        }

        return this.carrierId() !== ''
            && this.cityRefTarget.value !== ''
            && this.warehouseRefTarget.value !== ''
    }

    deliveryStarted() {
        return this.carrierId() !== ''
            || this.cityInputTarget.value.trim() !== ''
            || this.warehouseInputTarget.value.trim() !== ''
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

    toggleCodChip() {
        this.element.querySelectorAll('[data-delivery-cod-chip]').forEach((target) => {
            target.hidden = !this.codEnabled()
        })
    }

    notifyDeliveryChanged() {
        if (this.isInitializing) {
            return
        }

        this.element.dispatchEvent(new CustomEvent('order-delivery:changed', {bubbles: true}))
    }

    fieldValue(name) {
        const field = document.querySelector(`[name="${name}"]`)
        return field ? field.value.trim() : ''
    }

    clearStructuredSelection() {
        this.clearCity()
        this.clearWarehouse()
    }

    clearCity() {
        this.abortCitySearch()
        this.hideCityResults()
        this.cityInputTarget.value = ''
        this.cityRefTarget.value = ''
        this.cityNameTarget.value = ''
    }

    clearWarehouse() {
        this.abortWarehouseSearch()
        this.hideWarehouseResults()
        this.warehouseInputTarget.value = ''
        this.warehouseRefTarget.value = ''
        this.warehouseNameTarget.value = ''
    }

    updateWarehousePlaceholder(enabled) {
        this.warehouseInputTarget.placeholder = enabled
            ? this.warehousePlaceholderEnabledValue
            : this.warehousePlaceholderDisabledValue
    }

    hideCityResults() {
        if (this.hasCityResultsTarget) {
            this.cityResultsTarget.hidden = true
        }
    }

    hideWarehouseResults() {
        if (this.hasWarehouseResultsTarget) {
            this.warehouseResultsTarget.hidden = true
        }
    }

    abortCitySearch() {
        if (this.cityAbortController) {
            this.cityAbortController.abort()
            this.cityAbortController = null
        }
    }

    abortWarehouseSearch() {
        if (this.warehouseAbortController) {
            this.warehouseAbortController.abort()
            this.warehouseAbortController = null
        }
    }

    searchingLabel() {
        return this.element.dataset.searchingLabel || 'Searching...'
    }

    noResultsLabel() {
        return this.element.dataset.noResultsLabel || 'No results found.'
    }

    loadErrorLabel() {
        return this.element.dataset.loadErrorLabel || this.lookupFailedValue
    }
}
