import {Controller} from '@hotwired/stimulus'
import {
    addCollectionEntry,
    connectCollectionForm,
    initializeCollectionSelect2,
    removeCollectionEntry,
} from './helpers/collection-form'

export default class extends Controller {
    static targets = ['prototype', 'entries', 'row', 'emptyState', 'summaryEntryCount', 'summaryEmpty', 'summaryContent']

    connect() {
        connectCollectionForm(this)
        this.updateSummary()
    }

    addEntry() {
        addCollectionEntry(this)
        this.updateSummary()
    }

    removeEntry(event) {
        removeCollectionEntry(this, event)
        this.updateSummary()
    }

    initializeRow(row) {
        row.querySelectorAll('select.select2').forEach((select) => this.initializeSelect2(select))
    }

    initializeSelect2(select) {
        initializeCollectionSelect2(select, true)
    }

    updateSummary() {
        const entryCount = this.rowTargets.filter((row) => {
            const material = row.querySelector('select[name$="[material]"]')

            return Boolean(material?.value)
        }).length

        if (this.hasSummaryEntryCountTarget) {
            this.summaryEntryCountTarget.textContent = entryCount
        }
        if (this.hasSummaryEmptyTarget) {
            this.summaryEmptyTarget.classList.toggle('d-none', entryCount > 0)
        }
        if (this.hasSummaryContentTarget) {
            this.summaryContentTarget.classList.toggle('d-none', entryCount === 0)
        }
    }
}
