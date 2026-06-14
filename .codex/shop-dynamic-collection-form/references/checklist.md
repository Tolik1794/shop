# Dynamic Collection Form Checklist

## Decide Whether This Pattern Fits

Use this pattern for document or workflow forms that contain repeatable positions, such as purchase entries, production materials, order entries, or inventory document lines.

Do not use it for a small dictionary/resource form with only scalar fields. Use `$shop-basic-admin-form` instead.

## Files To Inspect

- Parent entity and position entity: relation ownership, cascade/orphan removal, store ownership, snapshots, status, and version fields.
- Parent and position FormTypes: options, validation, dynamic fields, Select2/AJAX fields, and precision rules.
- Controller and manager: create/edit flow, ownership, state restrictions, removed positions, concurrency, redirects, and errors.
- Twig form and row partial: prototype parity, shared components, selectors, errors, summary, and actions.
- Stimulus controller and shared collection helper.
- Scoped SCSS, translations, documentation, and focused controller/service tests.

## Backend Contract

Configure the parent collection explicitly:

```php
->add('entries', CollectionType::class, [
    'entry_type' => EntryType::class,
    'entry_options' => [
        'label' => false,
        'store' => $options['store'],
        'product_ajax_url' => $options['product_ajax_url'],
    ],
    'allow_add' => true,
    'allow_delete' => true,
    'by_reference' => false,
    'label' => false,
])
```

- Implement `addEntry()` and `removeEntry()` so both sides of the relation stay synchronized.
- Do not trust submitted IDs. Resolve products, warehouses, and other related records within the route store.
- For an AJAX choice field, preserve the currently selected persisted option in `choices`.
- Use form events only where fields genuinely depend on submitted or existing position data.
- Keep normalization and validation authoritative on the server.
- Capture and pass removed persisted positions to the manager when existing mapping does not remove them safely.
- Keep controllers HTTP-only and business preparation/calculation in managers or services.
- Preserve state restrictions, optimistic version fields, stale-submit rejection, and transaction/locking rules.
- Preserve historical snapshots and avoid recalculating old documents from current product data.

## Twig Contract

- Extend the current store admin layout and use the shared navbar header/breadcrumb pattern.
- Render top-level errors before the form body.
- Render existing positions and the prototype through the same resource row partial.
- Build the positions card with:
  - `templates/admin/_components/form/_collection_card.html.twig`
  - `templates/admin/_components/form/_collection_entry.html.twig`
  - `templates/admin/_components/form/_two_column_layout.html.twig` when a secondary column is useful
- Pass a stable `controller_name`, add/remove actions, entries markup, empty state, prototype, and optional summary.
- Mark persisted/new state from actual entity data, not the collection index.
- Render collection errors and row errors where the manager can associate them with the relevant fields.
- Explicitly render hidden `version` and `_token` fields before `form_end(..., {'render_rest': false})`.
- Use translated labels and messages.

## Stimulus Contract

Import and use `assets/controllers/helpers/collection-form.js`:

```js
import {
    addCollectionEntry,
    connectCollectionForm,
    initializeCollectionSelect2,
    removeCollectionEntry,
} from './helpers/collection-form'
```

- Call `connectCollectionForm(this)` in `connect()`.
- Let the shared helper own prototype index replacement, DOM insertion/removal, empty state, and Select2 setup.
- Implement one `initializeRow(row)` method and initialize enhanced fields inside that row.
- Keep one Select2 initialization method; do not duplicate or override it accidentally.
- Recalculate after connect, add, remove, and relevant field changes.
- Query position fields inside the current row rather than globally.
- Treat completely empty positions as empty in client summaries.
- Keep client summaries informational. Submit raw field values and recalculate authoritative totals on the backend.
- Preserve existing target/action names unless a coordinated change is required.

## Responsive UI And CSS

- Prefer a stable top-row plus numeric/detail-row layout for dense positions.
- Scope selectors under the resource form class, for example `.purchase-form`.
- Use container queries when the form sits in a constrained card or sidebar; viewport width alone is insufficient.
- Constrain Select2 and flex/grid children with `min-width: 0` where needed.
- Keep remove actions discoverable and keyboard-accessible.
- Do not render a heavy summary for an empty collection.
- Import any new SCSS component through the existing AdminKit SCSS entrypoint.

## Tests And Verification

Add focused tests for:

- New and edit form rendering.
- Existing persisted positions and the prototype/new position state.
- Add/remove actions and required Stimulus targets.
- Select2/AJAX wiring and preservation of selected values.
- Invalid row fields and collection-level errors.
- Successful creation, editing, and removal of persisted positions.
- Cross-store identifier rejection.
- Stale form submission for versioned documents.

Run:

```bash
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/admin/<resource>
docker compose exec php php bin/console lint:yaml translations/messages.en.yaml translations/messages.uk.yaml
docker compose exec php php bin/console debug:translation uk --domain=messages --only-missing
docker compose exec php vendor/bin/phpunit --filter <Resource>
docker compose exec php yarn encore dev
git diff --check
```

## Common Failure Modes

- Prototype markup differs from persisted-row markup.
- `by_reference: false` is missing, so entity add/remove methods are bypassed.
- Removing a persisted row only removes DOM markup and leaves the database row.
- An AJAX Select2 loses its selected persisted option on edit.
- Submitted related IDs are accepted without store scoping.
- Newly added rows do not initialize Select2 or recalculate summaries.
- Prototype indices or DOM IDs are duplicated.
- A summary counts a completely empty row.
- Business totals exist only in JavaScript.
- Viewport-only CSS breaks inside a narrow form column.
- Hidden version or CSRF fields are omitted with `render_rest: false`.
