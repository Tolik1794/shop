# In-admin documentation and contextual help

The manager guide (`docs/admin-user-guide.md`) is rendered inside the admin panel as a
documentation page and as contextual help modals, so staff can read instructions without
leaving the page they work on.

## Components

- `App\Service\HelpDocService` parses the guide markdown and exposes:
  - `getDocument()` — full HTML plus a table of contents (`level`, `text`, `slug`) for the
    documentation page.
  - `getSection(slug)` — a single heading-delimited section (heading plus everything down to
    the next heading of the same or higher level) for a help modal, or `null` when unknown.
- `App\Controller\Admin\DocumentationController`:
  - `admin_documentation_index` (`/admin/help`) renders the full page.
  - `admin_documentation_section` (`/admin/help/section/{slug}`) returns one rendered section
    as an HTML fragment for AJAX, `404` for an unknown slug.
- `templates/admin/_components/help/_button.html.twig` renders the `ⓘ` trigger; the
  `help` Stimulus controller (`assets/controllers/help_controller.js`) fetches the section and
  shows it in the shared `#help-modal` defined in `templates/admin/layout.html.twig`.

## Rendering

- Markdown is rendered server-side with `league/commonmark` (CommonMark core, GitHub-flavored
  tables/autolinks, and the Attributes extension for explicit heading anchors).
- Raw HTML is escaped and unsafe links are disabled; the guide is a trusted repo file, but the
  output stays safe regardless.
- Heading anchors (`<h2 id="…">`) are slugged from heading text. English headings produce clean
  slugs (`orders`, `products`). For headings with non-ASCII parentheticals, pin a stable anchor
  in the guide, e.g. `### Tax control (контроль лімітів) {#tax-control}`.

## Freshness

- `getDocument()`/`getSection()` results are cached in `cache.app` under a key that includes the
  file modification time (`help_doc.<mtime>`). Editing `docs/admin-user-guide.md` changes the
  mtime, so the page and modals refresh automatically without a manual cache clear.

## Wiring contextual help

- Page headers accept an optional `help_topic` (slug) on `_navbar_header.html.twig` and
  `_page_header.html.twig`; the shared `detail/_section.html.twig` accepts it too for
  section-level hints. Pass the slug of the relevant guide heading, e.g.
  `{title: 'Orders'|trans, help_topic: 'orders'}`.

## Access

The page and section endpoint require `documentation.view`. Every default group receives it via
`PermissionCatalog` and the matching migration seed (`Version20260626120000`).
