# AI And Agent Readiness

dDocs documentation should be easy for humans to scan and safe for AI agents to
use as context.

## Page Shape

- Start with a short purpose paragraph.
- Use stable headings that can be referenced directly.
- Keep one audience and one primary documentation type per page.
- Put reference facts in tables.
- Keep commands in language-tagged code fences.
- State boundaries explicitly, especially read-only and writable surfaces.

## Implementation Context

Developer-facing pages should include:

- runtime model;
- routes;
- config keys;
- services and responsibilities;
- source discovery contract;
- safe path rules;
- cache behavior;
- extension boundaries;
- verification commands.

## Safety Notes

- Do not include secrets, tokens, customer data, or private URLs.
- Do not include local absolute paths unless the page is explicitly documenting
  a local developer command and the path is inside a fenced example.
- Mark generated files and legacy docs clearly.
- Keep dIssues task artifacts out of public package docs.
- Never create `docs/ua`; migrate Ukrainian docs to `docs/uk` and leave legacy
  `ua` only in migration or runtime-normalization notes.
- Never create a placeholder `frontend-guide.md` for a package without a real
  frontend surface.

## Finding Context in an Installed Site

Start with `php artisan ddocs components --json` in the Evolution CMS `core`
directory. Search docs and installed skills with `php artisan ddocs search`.
Read the selected Markdown through `php artisan ddocs show`. Keep the package,
path, locale, and document ID with any finding. Use `ast:search` to verify code
symbols and implementations. See the [Artisan workflow](developer-guide.md#artisan-for-agents).

The Manager's live filter uses the navigation index. The Artisan command can
also reuse a file-based token cache built with `php artisan ddocs index`.

## Agent Checklist

Before an agent changes package docs, it should check:

- Which package is in scope.
- Which docs type the page represents.
- Whether locale updates are required.
- Whether links, code fences, headings, and screenshots still pass quality
  gates.
- Whether the change accidentally promotes a legacy alias into a canonical docs
  locale.
