# Frontend build and committed assets

Vite is the only production frontend build pipeline. Symfony Reprise integrates the generated assets into Twig. The production entrypoints are `runtime-full` (application JavaScript), `registration` (password reveal and time zone detection), `widget` (embedded activity maps), and `ui` (application styles). Keep chart renderers lazily loaded.

Public account pages use no application scripts by default. Only the registration form loads `registration`. Shared activities and athlete statistics keep `runtime-full` for maps and charts. Embedded activity widgets skip application scripts entirely unless the server includes a visible route. Only then does `widget` load Leaflet near the viewport.

See the [JavaScript inventory](javascript-inventory.md) for chunk sizes, imports and browser dependencies.

## Build and validate

Use the dedicated frontend service from the repository root:

```sh
docker compose run --rm frontend
```

The default service command installs the locked npm dependencies and builds the frontend. With dependencies already installed, `docker compose run --rm frontend npm run build` rebuilds the assets. Review `git status --short` and commit all changed files under `public/build`, including removed hashed assets, manifests and license notices, together with the corresponding source changes.

For dependency changes, update `package.json` and `package-lock.json` together using npm in the frontend container. Do not remove optional peer dependencies from the lockfile manually. Production installations use the committed build outputs and do not need Node.js or npm.

In npm pull requests of Dependabot, the workflow `dependabot-frontend.yml` rebuilds the assets and commits them to the branch if they changed. GitHub does not start checks for commits of a workflow on its own: select "Approve workflows to run" in the pull request afterwards.

CI performs a clean frontend build, checks the generated files against the committed tree, verifies license notices and exercises the browser fixtures. The isolated chart prototype fixture uses Vite without the production configuration and writes only to a temporary directory.

Font Awesome comes from the npm package `@fortawesome/fontawesome-free`. `assets/styles/app.css` imports its stylesheet and Vite copies the fonts into `public/build`. Icons are drawn in their natural width, add `fa-fw` for a fixed width. The free regular style only contains a few icons.

## Styles

The interface uses Tailwind CSS with its reset Preflight and daisyUI. There is one stylesheet, the entry `ui`:

- `assets/styles/app.css` contains the themes `runalyze` and `runalyze-dark`, the base styles and the few classes for markup without utilities, such as striped tables and text pages. Without the attribute `data-theme` of the `html` element, the browser follows the setting of the device. The attribute is only set for accounts that have chosen one of the themes in the general settings.
- `icons.css`, `charts.css` and `maps.css` in the same directory style markup that scripts or PHP classes create.

Everything except for the utilities is in the layers `base` and `components`, so a utility such as `p-4` always wins. Use the colors of the theme instead of fixed values; [images/color-palette.svg](images/color-palette.svg) shows them, `app.css` is the source. daisyUI classes have the prefix `d-`, for example `d-btn`. Tailwind scans the templates, the plugins and `assets/modules` for class names. Class names in PHP code are not scanned, so they need a rule in a stylesheet.

Tailwind CSS 4 needs Chrome 111, Safari 16.4 or Firefox 128, see its [compatibility page](https://tailwindcss.com/docs/compatibility). `tests/browser/appearance.spec.mjs` runs in Chrome, Firefox and WebKit.

### Components

The building blocks are anonymous [Twig components](https://symfony.com/bundles/ux-twig-component/current/index.html) in `templates/components`: `Alert`, `Button`, `Card`, `FormSection`, `Menu`, `Metric`, `Navigation`, `PageHeader`, `Panel`, `Progress`, `Switcher`, `Table` and `Tabs`.

```twig
<twig:Card title="{{ 'Goals'|trans }}">
    <twig:Progress label="{{ goal.name }}" :value="goal.distance" :max="goal.target" />
</twig:Card>
```

Forms use the theme `form/ui.html.twig` by default. Rows with the variable `help_tooltip` show their help text behind a button instead of below the field. Pages with text only fill the blocks `page_title` and `page_body` of `dashboard/page.html.twig`; the class `text-content` formats text without own classes, such as the glossary.

All pages of the application extend `dashboard/page.html.twig`, directly or through the templates for tools, settings, statistics and the administration. It puts the panels next to the content. They are rendered with the page as a fragment with its own request. Only the response to a submitted form loads them afterwards, because an invalid form can have changed entities. The component `PageHeader` shows the title with its menus and actions, on wide screens in the same row as the buttons for uploading and adding. The cookie `panels` remembers if the panels are collapsed on wide screens, `navigation.mjs` sets it and the template reads it. The utility `title-row` keeps the title clear of these buttons. The sizes of `h1`, `h2` and `h3` are set once in the base layer of `app.css`, so headings need no classes for their size.

The page `/_ui` shows all components and the form theme, `/_ui?theme=dark` in the dark theme. It only exists in the environments `dev` and `test`. Add new components there, the browser tests check the page for accessibility problems with axe.

## Browser libraries

`npm ci` installs browser libraries at the versions pinned in the lockfile. The npm audit covers the package graph. The stylesheet tests verify the separately maintained SVG sources and their built copies.

The sport and weather icons use file-backed Material Symbols Rounded SVG masks from the pinned source in `assets/icons/material-symbols-rounded`. Cross-country skiing uses the existing Font Awesome Free SVG. The stored sport icon identifiers remain unchanged for compatibility with existing accounts and backups. The mask selectors are defined in `assets/styles/icons.css`.

The Mapbox attribution logo is stored in `assets/images/mapbox/`. See the [provider notes](licensing/data-providers.md) for its source and usage.
