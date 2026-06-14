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
    ]
    static values = { citiesUrl: String, warehousesUrl: String }

    connect() {
        if (!window.$ || !$.fn.select2) {
            return
        }

        this.initCitySelect()
        this.initWarehouseSelect()
        this.refreshAvailability()
    }

    disconnect() {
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
    }

    warehouseChanged() {
        const warehouse = this.selected(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = warehouse ? warehouse.id : ''
        this.warehouseNameTarget.value = warehouse ? warehouse.text : ''
        this.typeTarget.value = this.toggleValue()
        this.compose()
    }

    typeChanged() {
        this.typeTarget.value = this.toggleValue()
        // Type filter changed: clear warehouse so the user re-picks from the filtered list.
        this.clearSelect(this.warehouseSelectTarget)
        this.warehouseRefTarget.value = ''
        this.warehouseNameTarget.value = ''
        this.compose()
    }

    // Enables city/warehouse only when a carrier is selected.
    refreshAvailability() {
        const enabled = this.carrierId() !== ''
        this.citySelectTarget.disabled = !enabled
        this.warehouseSelectTarget.disabled = !enabled || this.cityRefTarget.value === ''
    }

    showNotice(text) {
        if (this.hasNoticeTarget) {
            this.noticeTarget.textContent = text || ''
            this.noticeTarget.hidden = !text
        }
    }

    compose() {
        const parts = [this.cityNameTarget.value, this.warehouseNameTarget.value].filter((value) => value && value.trim() !== '')

        if (parts.length > 0) {
            this.addressTarget.value = parts.join(', ')
        }
    }

    measure() {
        let weight = 0
        let volume = 0
        let missing = false

        // The order settings card is associated to the form via the HTML form
        // attribute and may live outside <form>, so query rows document-wide
        // (there is a single order form per page).
        document.querySelectorAll('[data-order-form-target="row"]').forEach((row) => {
            const quantityInput = row.querySelector('[data-order-entry-target~="quantity"]')
            const quantity = quantityInput ? parseFloat(quantityInput.value) || 0 : 0
            if (quantity <= 0) {
                return
            }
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
            this.missingWarningTarget.hidden = !missing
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

    selected(select) {
        const data = $(select).select2('data')
        return data && data.length > 0 ? { id: data[0].id, text: data[0].text } : null
    }

    clearSelect(select) {
        $(select).val(null).trigger('change')
    }

    destroy(select) {
        if ($(select).hasClass('select2-hidden-accessible')) {
            $(select).select2('destroy')
        }
    }
}
