---
name: shop-dynamic-collection-form
description: Create or align dynamic Symfony admin collection forms in /Users/tolik/Develop/projects/shop using the purchase form pattern. Use for create/edit pages with repeatable positions, CollectionType prototypes, Stimulus add/remove behavior, Select2 fields in new rows, compact row and total summaries, responsive collection layout, concurrency protection, and focused regression tests.
---

# Shop Dynamic Collection Form

Build collection-heavy admin forms by following the current purchase form pattern.

## Workflow

1. Read `AGENTS.md` and inspect the closest existing document workflow before editing.
2. Use the purchase implementation as the baseline:
   - `src/Form/Admin/Type/PurchaseType.php`
   - `src/Form/Admin/Type/PurchaseEntryType.php`
   - `src/Controller/Admin/PurchaseController.php`
   - `src/Manager/PurchaseManager.php`
   - `templates/admin/purchase/form.html.twig`
   - `templates/admin/purchase/_entry_row.html.twig`
   - `assets/controllers/purchase-form_controller.js`
   - `assets/controllers/helpers/collection-form.js`
   - `assets/theme/admin_kit/scss/3-components/_purchase-form.scss`
   - `tests/Controller/PurchaseIndexControllerTest.php`
3. Read [references/checklist.md](references/checklist.md) before implementing or aligning a dynamic collection form.
4. Confirm that the resource genuinely needs repeatable positions. Use `$shop-basic-admin-form` for simple single-record CRUD forms.
5. Preserve routes, form field names, selectors, permissions, validation, save behavior, and historical data.

## Required Architecture

- Define positions as a Symfony `CollectionType` with `allow_add`, `allow_delete`, and `by_reference: false`.
- Pass required parent context, such as store and AJAX URLs, through `entry_options`.
- Keep choices and submitted identifiers scoped to the current store.
- Use the same row partial for persisted positions and `form.<collection>.vars.prototype`.
- Reuse `_collection_card.html.twig`, `_collection_entry.html.twig`, and `_two_column_layout.html.twig`.
- Reuse `assets/controllers/helpers/collection-form.js` for connect, add, remove, empty state, and Select2 initialization.
- Keep calculation/display logic in a resource-specific Stimulus controller and authoritative business calculations in backend services or managers.
- Ensure entity add/remove methods synchronize both sides of the relation.
- Explicitly handle removed persisted positions when orphan removal or existing business rules do not do so.
- Preserve hidden version fields and stale-submit protection for versioned mutable documents.

## UI Rules

- Keep rows compact and readable; use stable field groups instead of dense grids.
- Initialize enhanced controls after adding a prototype row.
- Use row-scoped Stimulus lookups and explicit targets/actions.
- Hide heavy summaries and empty chrome until they provide useful information.
- Scope custom SCSS to the resource form and prefer container queries for constrained columns.
- Wire every new visible string through translations.

## Verification

Run relevant checks through Docker:

```bash
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates/admin/<resource>
docker compose exec php php bin/console debug:translation uk --domain=messages --only-missing
docker compose exec php vendor/bin/phpunit --filter <Resource>
docker compose exec php yarn encore dev
```

Also run `git diff --check`. Add focused tests for persisted rows, prototype rows, selectors, validation errors, submit behavior, and stale edits when applicable.
