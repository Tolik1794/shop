# Project instructions

## Project overview

- Project runs on Docker.
- Project uses Symfony 7.4. Verify exact installed Symfony component versions from `composer.json` and `composer.lock` before relying on version-specific APIs.
- This is a Symfony shop/admin project with products, warehouses, stock, orders, forms, admin UI, AJAX endpoints, Twig templates, Doctrine entities, fixtures, and frontend assets built with Encore.

## Fast path for future work

- Start by reading the controller/form/service/template/repository that owns the behavior being changed.
- If the change touches admin access, buttons, menu items, AJAX routes, or business actions, apply the RBAC rules below before editing.
- If the change touches database structure, update Doctrine mapping, a new migration, and the matching `src/Uml/database/` diagram in the same task.
- If visible UI text changes, keep English source strings and add Ukrainian translations.
- If business behavior changes, update relevant docs, especially `docs/admin-user-guide.md` and nearby service docs.
- Prefer the existing project pattern over introducing a new abstraction.

## Required workflow

For any code change:

1. Inspect the relevant files first.
2. Explain the likely root cause or implementation target.
3. Propose a small, isolated plan before editing.
4. Edit only the required files.
5. Preserve existing behavior unless the task explicitly asks to change it.
6. After editing, show a summary and list changed files.
7. Suggest verification commands.

Do not rewrite large parts of the project unless explicitly asked.
Do not mix unrelated refactoring with the requested fix.
Do not reformat unrelated files.

## Documentation, i18n, and UML sync rules

- For any database structure change, always update the matching `src/Uml/database/` PlantUML source files in the same task.
- When editing `src/Uml/database/`, keep the split logical by bounded context. Do not add schema elements to random files only because it is faster.
- After any `src/Uml/` change, regenerate the matching `.svg` files with the local PlantUML toolchain, not through Docker. Prefer `/opt/homebrew/bin/plantuml -tsvg ...` when available.
- When adding a new service, add or update the relevant service documentation in the appropriate local documentation location, such as a nearby module `README.md`, `docs/services/`, or `src/Uml/services/`.
- When changing business logic or adding functionality, update all relevant documentation in the same task: architecture/business docs, service docs, UML implementation diagrams, and user-facing documentation.
- User-facing behavior changes must be reflected in user documentation, currently including `docs/admin-user-guide.md` when the admin workflow changes.
- Any new or changed visible UI text must be wired through Symfony Translation and include Ukrainian translations in `translations/messages.uk.yaml` while keeping English source strings as the baseline.
- After translation changes, run or suggest `php bin/console debug:translation uk --domain=messages --only-missing` inside Docker and resolve missing messages.

## Protected files and directories

Do not edit:

- `.env`
- `.env.local`
- `.env.*.local`
- production configs
- `config/packages/prod/`
- secrets
- keys
- dumps
- `vendor/`
- `node_modules/`
- `var/cache/`
- `var/log/`
- `public/build/`
- already committed or already executed Doctrine migrations

Do not change Composer dependencies unless explicitly requested.
Do not run `composer update` unless explicitly requested.
Do not change lock files unless dependency changes were explicitly requested.

## Docker rules

- Always run project commands through Docker.
- If a required tool is missing inside the container, do not install it silently.
- Explain why it is needed and suggest adding it to the Docker image or project dependencies if it will be used repeatedly.
- After editing styles or JavaScript, run or suggest running `yarn encore dev` inside Docker to recompile assets.
- Do not run destructive Docker, database, or filesystem commands.

## Isolated AI agent sandbox

This project has a hard-isolated agent environment (`./docker/agent/agent-shell.sh`, image `shop-agent`).
All agent tooling and local state live under `docker/agent/` (including `docker/agent/.agent-sandbox/`).
Human setup details: `docker/agent/README.md`. Soft ignore files (`.aiignore`) are not a security boundary.

### How to detect sandbox mode

You are in the agent sandbox when:

- Working directory is `/workspace`, or
- `AGENTS.md` is readable but `.env`, `.git`, `vendor/`, and `docker-compose.yml` are missing.

In sandbox mode, follow this section in addition to all other project rules.

### What you can see and edit (allowlist)

Live **read-write** mounts (edits persist on the host):

- `src/`, `templates/`, `tests/`, `assets/`
- `migrations/`, `translations/`, `docs/`
- `public/images/`

Staged **copies** at start (readable; edits inside the container do **not** reliably persist to the host project root):

- Root meta files such as `AGENTS.md`, `CLAUDE.md`, `README.md`, `PROJECT_OVERVIEW.md`
- `composer.json`, `composer.lock`, `package.json`, `yarn.lock`, `webpack.config.js`, `phpunit.xml.dist`, `symfony.lock`, `.aiignore`
- `bin/console` and a snapshot of `config/` **without** secrets (`packages/`, `routes/`, selected config files only)

Agent-local state (gitignored on host, under `docker/agent/.agent-sandbox/`):

- `/home/agent`, `/workspace/.claude`, `/workspace/.codex`, `/workspace/.tmp`

### What you must assume is invisible (deny)

Do not expect, open, or ask to mount:

- `.env`, `.env.*`, `.env.local`, `.env.prod*`
- `config/secrets/`, keys, dumps, production secrets
- `.git/` (no history, blame, commit, or push from sandbox)
- `vendor/`, `node_modules/`, `var/`
- `docker/`, `docker-compose*.yml`, `docker-compose.prod.yml`
- `public/uploads/`, `public/media/`
- Docker socket (`/var/run/docker.sock`)
- Host home, SSH keys, or other projects

Missing paths are intentional isolation, not a broken workspace. Do not try to bypass isolation (installing tools to reach host Docker, probing for secrets, recreating `.env` from guesses).

### Runtime and network limits

- No access to project Postgres, Redis, or the `shop_php` / `shop_nginx` containers.
- No PHP application runtime, no Composer vendor autoload, no Node modules in sandbox by default.
- Outbound HTTPS may work for model APIs; do not use the network to exfiltrate project data.
- You cannot run `docker compose exec php …` from inside the sandbox.

### How to work in sandbox

1. Treat `/workspace` as a limited source tree. Prefer reading and editing allowlisted **live** paths listed above.
2. Do not invent secrets, `DATABASE_URL`, or production config. If a task needs env or DB, stop and tell the human to run checks on the host/dev stack.
3. Do not create fake `.env`, fake `vendor/`, or empty directories named like missing files.
4. Do not run `composer install`, `yarn install`, or package updates unless the human explicitly asks and provides a non-sandbox environment for it.
5. Prefer small diffs in `src/`, `templates/`, `tests/`, `assets/`, `translations/`, `docs/` as required by the task.
6. Migrations: only **new** migration files when the task requires schema change; never edit already committed/executed migrations (same rule as outside sandbox).
7. After changes, summarize files touched and **suggest** verification commands for the human to run on the host (see below). Do not claim tests passed if you could not run them.

### Verification from sandbox

Inside sandbox you typically **cannot** run full Symfony/PHPUnit checks. Suggest host-side commands instead (human or host agent runs them via project Docker):

```bash
docker compose exec php php bin/console lint:container
docker compose exec php php bin/console lint:twig templates
docker compose exec php php bin/console doctrine:schema:validate
docker compose exec php vendor/bin/phpunit
docker compose exec php yarn encore dev
```

If you only changed translations, also suggest:

```bash
docker compose exec php php bin/console debug:translation uk --domain=messages --only-missing
```

Never run destructive DB commands (`doctrine:migrations:migrate` without dry-run, drops, fixtures reload) unless the human explicitly approves on the host.

### Host vs sandbox responsibility

| Concern | Sandbox agent | Host / `shop_php` |
|---|---|---|
| Read/edit application code | Yes (allowlist) | Yes |
| See `.env` / secrets | No | Yes (dev only) |
| `vendor/bin/phpunit`, `bin/console` | No (suggest only) | Yes |
| Git history / commit / push | No | Yes, if human asks |
| Network to project DB | No | Yes |

### Extending visible files

Do not mount extra secrets. If a task needs another **editable** host path, the human must add a **directory** `:rw` bind in `docker/agent/docker-compose.yml` (or place the file under an already mounted rw tree). Do not use single-file Docker binds for new root files (Docker Desktop may create a directory with that name). Details: `docker/agent/README.md`.

## General coding rules

- Prefer small, isolated changes.
- Follow the existing code style in the modified file.
- Do not apply modern Symfony patterns blindly to legacy or older parts of the project.
- Do not invent or assume existing classes, methods, services, routes, environment variables, database fields, translation keys, selectors, or config values.
- New classes, services, routes, config values, or database fields may be added only when the task requires it and after explaining why.
- Do not change public APIs unless explicitly requested.
- Do not remove comments that explain business logic.
- Do not rename routes, services, form field names, JS selectors, data attributes, translation keys, templates, or database columns without explicit approval.
- Prefer typed properties and strict types if the file already follows this style.
- Use constructor dependency injection where appropriate.
- Prefer services over static helpers in the modern Symfony application.

## Architecture direction

This project should follow a practical layered Symfony architecture:

- Controllers handle HTTP only.
- Forms handle input structure and basic validation.
- Managers handle business operations on entities.
- UseCase/Handler classes may be used for complex business flows.
- Services handle reusable technical/application logic.
- Repositories contain query logic only.
- Entities contain simple domain behavior and state.
- Twig renders data and should not contain business logic.

For complex flows such as order status changes, procurement, stock corrections, stock movements, and currency calculations, prefer a dedicated Manager or UseCase/Handler instead of putting logic into controllers, repositories, forms, or Twig.

## Backend architecture rules

- Keep controllers thin.
- Controllers should orchestrate request handling only.
- Put business logic into managers or services.
- Managers should handle business operations on entities: create, update, delete, change status, save files together with an entity, or perform a business action.
- Services should handle reusable technical or application logic: filters, uploads, access checks, transformations, integrations.
- Repositories should contain query logic, not business decisions.
- Use Doctrine repositories and query builders consistently with the existing project style.
- Preserve existing validation and form behavior.
- Forms should preserve existing field names, options, constraints, and data mapping unless explicitly changed.
- Twig templates should not contain business logic.
- Use Symfony conventions for configuration, routing, services, and events.

## Doctrine rules

- Inspect existing entity mappings before changing queries or entities.
- Do not create migrations automatically.
- Never edit existing committed or already executed Doctrine migrations.
- If a schema change is required, propose a new migration and explain the data-safety impact.
- Do not run `doctrine:migrations:migrate` without explicit approval.
- Prefer `doctrine:migrations:migrate --dry-run` when verification is needed.
- Do not assume nullable or non-nullable fields without checking mapping or schema.
- Avoid N+1 queries.
- Use joins carefully and only when needed.
- Do not change fetch modes globally unless explicitly requested.
- Do not add eager loading without checking performance impact.
- If optimizing performance, explain the tradeoff between fewer queries and heavier joins.
- Preserve historical business data.

## Business data rules

- Do not physically delete business-critical history.
- Orders, payments, procurement documents, stock movements, posted documents, and exchange rates used in documents should preserve historical data.
- Prefer statuses, reversals, corrections, inactive flags, or soft delete where appropriate.
- For orders and procurement items, preserve price/name/currency snapshots where applicable.
- Do not calculate historical document totals from current product prices.

## Concurrency and simultaneous writes

- This project has explicit protection against concurrent edits. Before changing order, purchase, production, payment, inventory, reservation, or stock mutation flows, inspect `src/Service/Concurrency/ConcurrencyGuard.php` and `src/Exception/ConcurrencyConflictException.php`.
- Mutable business entities use optimistic `version` fields. Current versioned entities include `Order`, `Purchase`, `ProductionOrder`, `InventoryDocument`, `Payment`, `WarehouseStock`, and `WarehouseStockBatch`.
- Admin edit forms for versioned entities must include an unmapped hidden `version` field and controllers must reject stale submits through `ConcurrencyFormTrait`/`ConcurrencyGuard::assertSubmittedVersion()`.
- State-changing business operations must run inside `EntityManagerInterface::wrapInTransaction()` and lock persisted rows with `ConcurrencyGuard::lock()` or `ConcurrencyGuard::lockAll()` before changing state.
- `ConcurrencyGuard::lock()` requires an active transaction. Do not call it before `wrapInTransaction()` or from read-only code paths.
- Use row locks for actions that change status, post/cancel/reverse inventory documents, reserve/release/consume stock, consume FIFO batches, record/reverse payments, or create draft shipment/receipt documents.
- Lock multiple existing rows in deterministic order with `lockAll()` to reduce deadlock risk. Do not manually loop and lock mixed entity lists in arbitrary order.
- Convert lock conflicts and optimistic lock failures to `ConcurrencyConflictException` and return a user-safe conflict response, usually HTTP 409 for admin actions.
- Do not bypass managers/services with direct controller mutations for protected flows. Keep status changes, stock posting, reservations, and payment recalculation in the existing manager/service layer where locks and transactions are enforced.
- When adding a new mutable document or stock-like entity, add a `#[ORM\Version]` integer column, create a new migration, update `src/Uml/database/`, and add stale form protection if the entity has an edit form.
- Database constraints are part of the concurrency safety net. Do not remove stock non-negative constraints or `reserved <= on_hand` / `remaining <= initial` constraints without replacing them with an equally strong invariant.
- Tests for protected flows should cover repeated/double actions where practical: duplicate shipment/receipt draft creation, repeated status button clicks, stale form submit, stock over-reservation, and FIFO batch consumption.

## Admin and AJAX rules

- Before changing an admin AJAX endpoint, inspect the related controller, route, JavaScript caller, Twig template, and CSS if relevant.
- Preserve existing response shape unless explicitly asked to change it.
- Do not change JSON keys, status codes, HTML fragment structure, or selector-dependent markup without approval.
- Be careful with AJAX race conditions, aborting previous requests, loading indicators, debounced input, Select2, checkbox-triggered searches, and repeated requests.
- Preserve existing DOM selectors unless a change is required.

## JavaScript rules

- Check the existing JavaScript style before changing code.
- Avoid introducing modern JS syntax if the surrounding code is old and may not be transpiled.
- Do not change global event handlers unless required.
- Preserve existing DOM selectors, data attributes, and event names unless explicitly approved.
- If changing UI behavior, check related templates and CSS.

## CSS / UI rules

- Preserve existing layout and class names where possible.
- Do not introduce large CSS rewrites for small UI fixes.
- Be careful with Select2 styling and browser-specific issues.
- Do not rely on unsupported CSS features if the target browsers may not support them.
- When adding styles, scope them narrowly.
- Do not edit generated assets in `public/build/`.

## Security rules

- Do not weaken access control, voters, roles, CSRF protection, validation, or authentication behavior.
- When adding admin actions, check permissions and CSRF protection where applicable.
- Do not expose internal paths, secrets, stack traces, debug data, or sensitive data to users.
- Do not log sensitive data.

### RBAC and permission rules

- Authorization is permission-based. Do not add new business decisions based on `ROLE_*`, `RoleEnum`, role hierarchy, or `UserManager::hasRole()`.
- Permission codes are stable strings such as `dashboard.view`, `dashboard.financial`, `order.edit`, `warehouse_stock.manage`, `rbac.manage`, `tax.view`, `tax.income.manage`, `tax.reports.manage`, and `tax.settings.manage`.
- Main RBAC files to inspect before access changes: `src/Security/PermissionCatalog.php`, `src/Security/PermissionChecker.php`, `src/Security/Voter/PermissionVoter.php`, `src/Security/Voter/StoreVoter.php`, `src/Security/Voter/UserVoter.php`, and `src/EventSubscriber/AdminStoreAccessSubscriber.php`.
- Resolution order is fixed: individual deny, individual allow, group permissions, then `system.all`; an exact individual deny still blocks `system.all`.
- Groups are global. Concrete store access still depends on store assignment unless the user has an all-store permission such as `store.view_all`.
- Protect read pages with `*.view` permissions and mutating actions with narrow action permissions such as `order.create`, `order.cancel`, `inventory_document.post`, or `payment.reverse`.
- Use subject-aware checks for object decisions: `is_granted('store.edit', store)` or `denyAccessUnlessGranted(StoreVoter::EDIT, $store)`.
- Twig should only show/hide UI with `is_granted('permission.code')`; controllers/services must still enforce the permission.
- Service-level business checks should use `PermissionChecker`; do not duplicate permission rules in Twig, repositories, managers, or ad hoc conditionals.
- When adding a new functional area or business action, add its permission to `PermissionCatalog`, assign default groups, update fixtures/migrations when seed data changes, and update docs/UML if the permission model or DB structure changes.
- Keep `users.roles` only as legacy compatibility data for existing users/tests.
- After RBAC changes, run or suggest at minimum: `php bin/console lint:container`, `php bin/console lint:twig templates`, `php bin/console doctrine:schema:validate`, `php bin/console debug:translation uk --domain=messages --only-missing`, and focused PHPUnit tests.

## Git rules

- Do not create commits unless explicitly requested.
- Do not amend commits unless explicitly requested.
- Do not push changes unless explicitly requested.
- Before large changes, show a plan.
- After changes, summarize modified files and the reason for each change.

## Verification commands

When relevant, run or suggest verification commands through Docker:

- `php bin/console lint:container`
- `php bin/console lint:twig templates`
- `php bin/console doctrine:schema:validate`
- `php bin/console doctrine:migrations:migrate --dry-run`
- `vendor/bin/phpunit`
- `yarn encore dev`

For UML SVG generation, use the local PlantUML binary instead of Docker, for example:

- `/opt/homebrew/bin/plantuml -tsvg src/Uml/database/*.puml`

Do not run database-changing commands without explicit approval.

If the exact Docker service name is unclear, inspect `docker-compose.yml` first.

## Communication style

- Be concise but specific.
- Explain risks when changing legacy or sensitive code.
- If there are several possible solutions, recommend the safest one.
- Prefer ready-to-paste code when asked.
- For bugs, identify the likely root cause before changing code.
- For performance issues, include both the query-count impact and the memory/complexity tradeoff.

## Backend structure

Main backend code is in `src/`:

- `src/Controller/` - HTTP controllers.
- `src/Controller/Admin/` - admin area, routes usually under `/admin`.
- `src/Controller/Api/Admin/` - admin AJAX/API endpoints, routes usually under `/api/admin`.
- `src/Entity/` - Doctrine entities.
- `src/Dto/` - DTO classes.
- `src/Repository/` - Doctrine repositories and query logic.
- `src/Form/` - Symfony forms, including Admin/Type, Admin/FilterType, and form extensions.
- `src/Manager/` - business operations on entities.
- `src/Service/` - application services: filters, upload, access, utility logic.
- `src/Security/` - voters, email verifier, security-related classes.
- `src/Menu/` - KnpMenu builders and voters.
- `src/Twig/` - Twig extensions.
- `src/EventSubscriber/` - event subscribers.
- `src/DataFixtures/` - Doctrine fixtures.
- `src/Enum/` - enum classes.
- `src/Validator/` - Symfony validators and constraints.
- `src/Uml/` - PlantUML diagrams for database, domain, service, and implementation documentation.
- `migrations/` - Doctrine migrations. Do not edit committed or already executed migrations.
- `tests/` - PHPUnit and controller tests.
- `docker/` - Docker configs.
- `docker-compose.yml` - Docker Compose configuration.

## Frontend structure

Frontend is located in `assets/` and Twig templates:

- `assets/admin/app.js` - admin-app entrypoint.
- `assets/main/app.js` - main app entrypoint.
- `assets/bootstrap.js` - Stimulus bootstrap.
- `assets/controllers/` - Stimulus controllers.
- `assets/controllers.json` - Stimulus controller config.
- `assets/theme/admin_kit/` - AdminKit theme: SCSS, JS modules, images.
- `assets/js/` - additional JavaScript files, including FontAwesome/Select2-related code.
- `templates/` - Twig views.
- `templates/admin/` - admin pages, layout, components.
- `templates/admin/_components/` - reusable Twig components.
- `public/images/` - public images.
- `public/index.php` - Symfony front controller.
- `public/build/` - generated Encore output. Do not edit manually.

## Language and communication

- Always communicate with the user in Ukrainian.
- Write plans, explanations, summaries, questions, and final responses in Ukrainian.
- Ask clarification questions in Ukrainian.
- Keep code, class names, method names, variable names, routes, commands, SQL, migrations, logs, and error messages in their original language.
- Do not translate technical identifiers or existing project terms.
- If the user writes in another language, still answer in Ukrainian unless explicitly asked otherwise.
