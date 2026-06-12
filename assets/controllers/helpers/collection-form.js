export function connectCollectionForm(controller) {
    controller.nextIndex = controller.rowTargets.length
    controller.rowTargets.forEach((row) => controller.initializeRow(row))
    toggleCollectionEmptyState(controller)
}

export function addCollectionEntry(controller) {
    const template = controller.prototypeTarget.innerHTML.replace(/__name__/g, controller.nextIndex++)
    const wrapper = document.createElement('div')
    wrapper.innerHTML = template.trim()
    const row = wrapper.firstElementChild

    controller.entriesTarget.appendChild(row)
    controller.initializeRow(row)
    toggleCollectionEmptyState(controller)

    return row
}

export function removeCollectionEntry(controller, event) {
    event.preventDefault()
    event.currentTarget.closest('[data-collection-form-entry], .collection-form-entry').remove()
    toggleCollectionEmptyState(controller)
}

export function toggleCollectionEmptyState(controller) {
    if (controller.hasEmptyStateTarget) {
        controller.emptyStateTarget.classList.toggle('d-none', controller.rowTargets.length > 0)
    }
}

export function initializeCollectionSelect2(select, includePagination = false) {
    if (!window.$ || !window.$.fn || !window.$.fn.select2 || window.$(select).hasClass('select2-hidden-accessible')) {
        return
    }

    const ajaxUrl = select.dataset.select2AjaxUrl
    const minimumInputLength = select.dataset.select2MinimumInputLength || 3
    const isRequired = select.hasAttribute('required')
    const isMultiple = select.hasAttribute('multiple')
    const options = {
        class: 'form-control',
        allowClear: !isRequired || isMultiple,
        closeOnSelect: !isMultiple,
    }

    if (ajaxUrl) {
        options.minimumInputLength = minimumInputLength
        options.ajax = {
            url: ajaxUrl,
            dataType: 'json',
            delay: 250,
            data: function (params) {
                const query = {q: params.term}

                if (includePagination) {
                    query.page = params.page || 1
                    query.limit = 20
                }

                return query
            },
            processResults: function (data) {
                return data
            },
        }
    }

    window.$(select)
        .select2(options)
        .on('select2:select select2:clear', function () {
            select.dispatchEvent(new Event('change', {bubbles: true}))
        })
}
