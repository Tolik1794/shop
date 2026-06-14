# Basic Admin Form Checklist

## Decide Whether This Pattern Fits

Use this pattern for a small dictionary/resource form such as supplier, customer, warehouse, unit, or inventory reason.

Do not force it onto collection-heavy, two-column, workflow, document, payment, order, purchase, or production forms. Inspect their dedicated shared pattern instead.

## Files To Inspect

- Entity: mappings, status, soft-delete fields, store ownership, display method.
- Repository: store-scoped available query and archived filtering.
- Manager: save/soft-delete behavior.
- FormType: existing fields, validation, field types, enum choices.
- Controller: routes, permissions, store ownership checks, redirects.
- Form and index Twig: navbar title conventions and return URL.
- Translation catalogs and focused controller tests.

## Navbar Pattern

```twig
{% block title %}{{ entity.id ? 'admin.resource.title.edit'|trans : 'admin.resource.title.new'|trans }}{% endblock %}

{% block navbar_breadcrumb %}
    {% set page_breadcrumb %}
        {{ include('admin/_components/_resource_breadcrumb.html.twig', {
            section_label: 'Resources'|trans,
            section_url: path('app_admin_resource_index', {store_id: app.request.attributes.get('store_id')}),
            current_label: entity.id ? entity.name : 'admin.common.new'|trans
        }) }}
    {% endset %}
    {{ include('admin/_components/_navbar_header.html.twig', {
        title: entity.id ? 'admin.resource.title.edit'|trans : 'admin.resource.title.new'|trans,
        subtitle: entity.id ? entity.name : '',
        breadcrumb: page_breadcrumb
    }) }}
{% endblock %}
```

For persisted records, preserve list pagination/id context in the breadcrumb URL when the controller already provides it.

## Main Form Pattern

```twig
{% block main_content %}
    <main class="content">
        <div class="container-fluid p-0">
            {{ form_start(form) }}
            <div class="row">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">{{ entity.id ? entity.name : 'admin.common.new'|trans }}</h5>
                    </div>
                    <div class="card-body">
                        {% if form.vars.errors|length > 0 %}
                            <div class="form-error">{{ form_errors(form) }}</div>
                        {% endif %}
                        {% for name, widget in form %}
                            {{ form_row(widget) }}
                        {% endfor %}
                    </div>
                </div>
                {{ include('admin/_components/_form_actions.html.twig', {
                    cancel_url: path('app_admin_resource_index', {store_id: app.request.attributes.get('store_id')})
                }) }}
            </div>
            {{ form_end(form, {'render_rest': false}) }}
        </div>
    </main>
{% endblock %}
```

Add `select-two` stimulus wiring only when the form actually contains Select2 fields and follow an existing nearby example.

## Controller Invariants

- Class route includes `/admin/store/{store_id}/...`.
- Class has the read permission; `new`, `edit`, and delete/archive actions have the manage permission.
- Store is resolved from `store_id`.
- New entity receives the store before form creation.
- Edit/show/delete verify the entity belongs to the route store.
- Archived records are rejected when the resource uses soft-delete.
- Persistence goes through the resource manager.
- Save redirects preserve the established `stayOrRedirect` convention.

## Translation And Test Expectations

- Keep English keys as canonical source strings.
- Add Ukrainian values for every new visible key.
- Prefer `admin.<resource>.title.new` and `admin.<resource>.title.edit`.
- Add or update focused controller tests for authentication, list visibility, new/edit rendering, submit redirect, and ownership checks when behavior changes.
