import { Controller } from '@hotwired/stimulus'

/*
 * Sending-point picker for carrier configuration.
 *
 * The persisted fields are carrier refs. Operators choose city/branch through
 * Select2 backed by the cached carrier directory; pickup-address refs remain a
 * manual value because they come from the sender cabinet, not the branch cache.
 */
export default class extends Controller {
    static targets = [
        'cityRef', 'citySelect', 'warehouseSelect', 'addressRef', 'type',
        'warehouseField', 'pickupField', 'notice',
    ]
    static values = {
        citiesUrl: String,
        warehousesUrl: String,
        lookupFailed: String,
        warehousePlaceholderDisabled: String,
        warehousePlaceholderEnabled: String,
    }

    connect() {
        if (window.$ && $.fn.select2) {
            this.initCitySelect()
            this.initWarehouseSelect()
        }

        this.refreshMode()
        this.refreshAvailability()
    }

    disconnect() {
        if (window.$ && $.fn.select2) {
            this.destroy(this.citySelectTarget)
            this.destroy(this.warehouseSelectTarget)
        }
    }

    initCitySelect() {
        $(this.citySelectTarget).select2({
            width: '100%',
            allowClear: true,
            placeholder: this.citySelectTarget.dataset.placeholder || '',
            minimumInputLength: 2,
            ajax: {
                delay: 250,
                url: this.citiesUrlValue,
                dataType: 'json',
                data: (params) => ({ q: params.term }),
                processResults: (data) => {
                    this.showNotice(data.notice)
                    return data
                },
                error: () => this.showNotice(this.lookupFailedValue),
            },
        }).on('select2:select', () => this.cityChanged()).on('select2:clear', () => this.cityChanged())
    }

    initWarehouseSelect() {
        $(this.warehouseSelectTarget).select2({
            width: '100%',
            allowClear: true,
            placeholder: this.warehouseSelectTarget.dataset.placeholder || '',
            minimumInputLength: 0,
            ajax: {
                delay: 250,
                url: this.warehousesUrlValue,
                dataType: 'json',
                data: (params) => ({
                    q: params.term || '',
                    cityRef: this.cityRefTarget.value,
                    type: 'branch',
                }),
                processResults: (data) => {
                    this.showNotice(data.notice)
                    return data
                },
                error: () => this.showNotice(this.lookupFailedValue),
            },
        }).on('select2:select', () => this.warehouseChanged()).on('select2:clear', () => this.warehouseChanged())
    }

    typeChanged() {
        this.clearAddressRef()
        this.refreshMode()
        this.refreshAvailability()
    }

    cityChanged() {
        const city = this.selected(this.citySelectTarget)
        this.cityRefTarget.value = city ? city.id : ''
        this.clearAddressRef()
        this.refreshAvailability()
    }

    warehouseChanged() {
        const warehouse = this.selected(this.warehouseSelectTarget)
        this.addressRefTarget.value = warehouse ? warehouse.id : ''
    }

    addressChanged() {
        this.clearSelect(this.warehouseSelectTarget)
    }

    refreshMode() {
        const pickup = this.isPickupAddress()
        this.warehouseFieldTarget.hidden = pickup
        this.pickupFieldTarget.hidden = !pickup
    }

    refreshAvailability() {
        const warehouseEnabled = !this.isPickupAddress() && this.cityRefTarget.value !== ''
        this.warehouseSelectTarget.disabled = !warehouseEnabled
        this.updateWarehousePlaceholder(warehouseEnabled)
    }

    isPickupAddress() {
        return this.typeTarget.value === 'pickup_address'
    }

    selected(select) {
        const data = $(select).select2('data')
        return data && data.length > 0 ? { id: data[0].id, text: data[0].text } : null
    }

    clearAddressRef() {
        this.addressRefTarget.value = ''
        this.clearSelect(this.warehouseSelectTarget)
    }

    clearSelect(select) {
        if (window.$ && $(select).data('select2')) {
            $(select).val(null).trigger('change')
        } else {
            select.value = ''
        }
    }

    updateWarehousePlaceholder(enabled) {
        const placeholder = enabled ? this.warehousePlaceholderEnabledValue : this.warehousePlaceholderDisabledValue
        this.warehouseSelectTarget.dataset.placeholder = placeholder

        if (window.$ && $(this.warehouseSelectTarget).data('select2')) {
            const renderedPlaceholder = $(this.warehouseSelectTarget).next('.select2').find('.select2-selection__placeholder')
            renderedPlaceholder.text(placeholder)
        }
    }

    showNotice(text) {
        if (!this.hasNoticeTarget) {
            return
        }

        this.noticeTarget.textContent = text || this.lookupFailedValue
        this.noticeTarget.hidden = !text
    }

    destroy(select) {
        if ($(select).hasClass('select2-hidden-accessible')) {
            $(select).select2('destroy')
        }
    }
}
