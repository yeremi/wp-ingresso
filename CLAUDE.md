# wp-ingresso

Custom WordPress plugin (PHP ^8.2, PHP-DI) built on my libraries `yeremi/route-mapper` and `yeremi/schema-mapper`. PHP in `src/`, templates in `templates/`, build inputs in `resources/` (Tailwind/SCSS + webpack, video.js; not shipped), built and runtime files in `assets/`.

## Commands
- `composer test` — PHPUnit (Brain Monkey)
- `composer cs-check` / `composer cs-fix` — phpcs with inpsyde/php-coding-standards
- `composer psalm-check` — Psalm
- `composer rector-check` / `composer rector-fix` — Rector
- `npm run build` — production build (`build.sh`); `npm run dev:js` / `npm run dev:scss` — watch
- `python3 bin/capture-api-fixtures.py tests/Fixtures/IngressoApi` — re-capture the real API fixtures (from Brazil only; writes nothing unless every status is as expected)
- `npm run env:start` / `npm run env:stop` (or `npx wp-env …`; `@wordpress/env` is a pinned dev dependency) — local WordPress 6.7 on http://localhost:8890 (admin/password); block theme Twenty Twenty-Five by default, classic theme Twenty Twenty-One installed. A wp-env-only mu-plugin (`tests/WpEnv/`) answers the Ingresso API with the recorded fixtures and fills in their settings, so /cinema shows real data without a Brazilian connection.
  - If `npx wp-env run cli ls wp-content/mu-plugins` is empty (after checking out a commit without `tests/WpEnv/mu-plugins/` and coming back, the mount points to the deleted folder): `npx wp-env stop && npx wp-env start`.

CI (`quality-assurance.yml`) uses inpsyde reusable workflows for coding standards, static analysis and unit tests — run `composer cs-check`, `composer psalm-check` and `composer test` before finishing.
If a bug comes from route-mapper or schema-mapper, fix it in that library instead of working around it here.

## Invariants
- Value objects: a list of objects is declared `#[ApiSchema('key', Item::class, isArray: true)]` on an `array` property; `ValueObjectSchemaTest` enforces the declarations.
- Templates: never put a value in a `style` attribute with `esc_attr()` alone (it doesn't escape `)` or `;`); build CSS with a helper such as `Helper::backgroundImageStyle()`.
- Packaging: a file served at runtime must be inside a package.json `files` entry (what `wp-scripts plugin-zip` ships); template assets go through `Helper::ASSETS` (`PackagedAssetsTest`).
- Styles: every file that prints plugin markup is in tailwind.config.js `content` (`TailwindContentTest`), or its classes are purged on the next build. Blocks enqueue the stylesheet in their render callback and use block.json `editorStyle`, never `style` (core enqueues a block's `style` on every page).
- Blocks: sources in `resources/blocks`, built into `assets/blocks` with `npm run build:blocks` and committed (`BlockMetadataTest` fails when the build is stale).
- Accessibility: links that open a new tab contain `Helper::newTabNotice()` and no template goes past h4 (`TemplateRulesTest`); each page has one h1 (parts take a heading level).
- Repositories: `fetchList` for endpoints that return a JSON array, `fetchObject` for a JSON object. The real shapes are in `tests/Fixtures/IngressoApi/index.json`; a new endpoint gets a real fixture and a case in `RealApiFixturesTest` (re-capture from Brazil with `bin/capture-api-fixtures.py`).

## Changelog
- CHANGELOG.md follows Keep a Changelog and is written for site owners: what changed for them, one line each; developer detail goes in the README, PRs and Jira.
- No version tags, releases or version bumps until I say the plugin is ready to publish on WordPress.org; the plugin header's Version and readme.txt's Stable tag stay as they are.
- Until then, PRs don't add changelog entries: update the "Unreleased" summary only when a user-visible feature appears or goes away, and keep readme.txt's `= Unreleased =` changelog entry its short version.
- At the first release both "Unreleased" headings get the version. After it, every user-visible change adds one line, with its ticket at the end, under Added / Changed / Deprecated / Removed / Fixed / Security, and readme.txt's `== Changelog ==` gets a short version of each release.
