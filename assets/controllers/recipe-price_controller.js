import {Controller} from '@hotwired/stimulus'

/**
 * "Recalculate from recipe" on the product price form: fetches the recipe-based
 * price calculation, fills the price field and renders the component breakdown.
 */
export default class extends Controller {
    static targets = ['button', 'breakdown', 'recipeName', 'rows', 'costBase', 'markupPercent', 'finalPrice', 'warning', 'error']
    static values = {
        url: String,
        priceInputId: String,
        currencySelectId: String,
        messages: Object,
    }

    calculate() {
        let url = this.urlValue
        let currencySelect = document.getElementById(this.currencySelectIdValue)

        if (currencySelect && currencySelect.value) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'currency_id=' + encodeURIComponent(currencySelect.value)
        }

        this.setLoading(true)
        this.hide(this.warningTarget)
        this.hide(this.errorTarget)

        fetch(url, {
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error('Request failed')
                }

                return response.json()
            })
            .then((data) => this.render(data))
            .catch(() => {
                this.hide(this.breakdownTarget)
                this.showMessage(this.errorTarget, this.messagesValue.failed)
            })
            .finally(() => this.setLoading(false))
    }

    render(data) {
        if (data.available === false) {
            this.hide(this.breakdownTarget)
            this.showMessage(
                this.errorTarget,
                data.reason === 'missing_exchange_rate' ? this.messagesValue.missingRate : this.messagesValue.failed,
            )

            return
        }

        this.recipeNameTarget.textContent = data.recipeName || ''
        this.renderRows(data.components || [])
        this.costBaseTarget.textContent = this.formatAmount(data.costBase, data.currency)
        this.markupPercentTarget.textContent = data.markupPercent !== null ? data.markupPercent + ' %' : '—'
        this.finalPriceTarget.textContent = this.formatAmount(data.price, data.currency)
        this.show(this.breakdownTarget)

        if (data.price !== null) {
            let priceInput = document.getElementById(this.priceInputIdValue)

            if (priceInput) {
                priceInput.value = data.price
                priceInput.dispatchEvent(new Event('change', {bubbles: true}))
            }

            return
        }

        if ((data.missingCosts || []).length > 0) {
            this.showMessage(this.warningTarget, this.messagesValue.missingCosts + ' ' + data.missingCosts.join(', '))
        } else if (data.markupPercent === null) {
            this.showMessage(this.warningTarget, this.messagesValue.missingMarkup)
        } else {
            this.showMessage(this.warningTarget, this.messagesValue.zeroCost)
        }
    }

    renderRows(components) {
        this.rowsTarget.textContent = ''

        components.forEach((component) => {
            let row = document.createElement('tr')

            if (!component.costKnown) {
                row.classList.add('table-warning')
            }

            let name = component.code ? component.name + ' (' + component.code + ')' : component.name

            row.appendChild(this.cell(name))
            row.appendChild(this.cell(component.quantity, true))
            row.appendChild(this.cell(component.unitCost !== null ? component.unitCost : '—', true))
            row.appendChild(this.cell(component.lineTotal !== null ? component.lineTotal : '—', true))

            this.rowsTarget.appendChild(row)
        })
    }

    cell(text, numeric) {
        let cell = document.createElement('td')

        cell.textContent = text

        if (numeric) {
            cell.classList.add('text-end')
        }

        return cell
    }

    formatAmount(amount, currency) {
        if (amount === null || amount === undefined) {
            return '—'
        }

        return currency ? amount + ' ' + currency : amount
    }

    setLoading(loading) {
        this.buttonTarget.disabled = loading
        this.buttonTarget.classList.toggle('disabled', loading)
    }

    showMessage(target, message) {
        target.textContent = message
        this.show(target)
    }

    show(element) {
        element.classList.remove('d-none')
    }

    hide(element) {
        element.classList.add('d-none')
    }
}
