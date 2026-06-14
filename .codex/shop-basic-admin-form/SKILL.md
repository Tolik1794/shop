---
name: shop-basic-admin-form
description: Create or align basic Symfony admin CRUD forms in /Users/tolik/Develop/projects/shop using the supplier form pattern. Use for simple store-scoped dictionary/resource forms that need a FormType, new/edit controller flow, shared navbar page header, single card form body, shared form actions, translations, RBAC/store ownership checks, and focused verification.
---

# Shop Basic Admin Form

Create compact store-scoped admin forms by following the current supplier form pattern.

## Workflow

1. Read `AGENTS.md` and inspect the closest existing resource before editing.
2. Use the supplier implementation as the baseline:
   - `src/Controller/Admin/SupplierController.php`
   - `src/Form/Admin/Type/SupplierType.php`
   - `templates/admin/supplier/form.html.twig`
3. Read [references/checklist.md](references/checklist.md) before implementing a new form or aligning an existing one.
4. Preserve existing routes, form field names, selectors, permissions, validation, and save behavior.
5. Keep the change isolated. Do not generalize the pattern to unrelated forms unless explicitly requested.

## Required Form Shape

- Extend `admin/_store_components/layout.html.twig`.
- Render the navbar through `admin/_components/_navbar_header.html.twig`.
- Build `page_breadcrumb` with `admin/_components/_resource_breadcrumb.html.twig`.
- Use translated new/edit titles and the entity display name as edit subtitle.
- Render the form in one standard card for a basic resource.
- Show top-level form errors before fields.
- Render fields with `form_row`; use explicit rows only when ordering or layout requires it.
- Render actions through `admin/_components/_form_actions.html.twig`.
- End with `form_end(form, {'render_rest': false})`.

## Controller And Security

- Keep controllers HTTP-only; save through the existing manager.
- Scope entities to `{store_id}` and reject cross-store or archived records.
- Protect read and mutation routes with existing permission codes.
- For `new`, assign the current store before creating the form.
- For `edit`, verify ownership before form handling.
- Preserve `stayOrRedirect` behavior when the surrounding resource uses it.
- Do not add schema, permissions, routes, dependencies, or abstractions unless the task requires them.

## Verification

Run through Docker:

```bash
docker compose exec php php bin/console lint:twig templates/admin/<resource>/form.html.twig
docker compose exec php php bin/console lint:yaml translations/messages.en.yaml translations/messages.uk.yaml
docker compose exec php php bin/console debug:translation uk --domain=messages --only-missing
docker compose exec php vendor/bin/phpunit --filter <Resource>
```

Also run `git diff --check`. For CSS or JavaScript changes, run `yarn encore dev`.
