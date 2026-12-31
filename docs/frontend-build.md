# Frontend build and committed assets

Vite is the only production frontend build pipeline. Symfony Reprise integrates the generated assets into Twig. The production entrypoints are `runtime-full` (application JavaScript), `registration` (password reveal and time zone detection), `application` (legacy CSS) and `ui` (CSS of the new design). Keep chart renderers lazily loaded.

Public account pages use no application scripts by default. Only the registration form loads `registration`. Shared activities and athlete statistics keep `runtime-full` for maps and charts.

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

Font Awesome comes from the npm package `@fortawesome/fontawesome-free`. `lib/less/runalyze-style.less` imports its stylesheet and Vite copies the fonts into `public/build`. Icons are drawn in their natural width, add `fa-fw` for a fixed width. The free regular style only contains a few icons.

## Styles of the new design

The interface moves step by step from the LESS files in `lib/less` to Tailwind CSS and daisyUI ([issue 706](https://github.com/lowtower/Runalyze/issues/706)). Both stylesheets are loaded on every page:

- `lib/less/runalyze-style.less` puts the legacy styles into the cascade layer `legacy`. It has the lowest priority, so utilities such as `p-4` win against rules like `* { padding: 0 }`. Declarations with `!important` are the exception: in a lower layer they win.
- `assets/styles/app.css` contains Tailwind CSS, daisyUI and the themes `runalyze` and `runalyze-dark`. The attribute `data-theme` of the `html` element selects a theme, `runalyze` is the default.

daisyUI classes have the prefix `d-`, for example `d-btn`, because names such as `tab` and `label` already exist. Tailwind only scans templates that are listed with `@source`. Preflight, the reset of Tailwind CSS, stays off until the LESS files are gone.

Tailwind CSS 4 needs Chrome 111, Safari 16.4 or Firefox 128, see its [compatibility page](https://tailwindcss.com/docs/compatibility). `tests/browser/appearance.spec.mjs` runs in Chrome, Firefox and WebKit.

### Components

The building blocks are anonymous [Twig components](https://symfony.com/bundles/ux-twig-component/current/index.html) in `templates/components`: `Alert`, `Button`, `Card`, `FormSection`, `Menu`, `Metric`, `Navigation`, `Panel`, `Progress`, `Switcher`, `Table` and `Tabs`.

```twig
<twig:Card title="{{ 'Goals'|trans }}">
    <twig:Progress label="{{ goal.name }}" :value="goal.distance" :max="goal.target" />
</twig:Card>
```

They need a parent with the class `ui`, on converted pages the `body` element. In `base_logged_in.twig`, only the navigation, the header, the activity and the panels of the overview have this class, because the other content still uses the legacy styles. Add every converted template to the `@source` list in `assets/styles/app.css`. The legacy styles do not apply inside of it, except for the icons, the charts and the maps.

Forms use the theme `form/ui.html.twig` by default. Rows with the variable `help_tooltip` show their help text behind a button instead of below the field. Pages with text only extend `dashboard/page.html.twig` and fill the blocks `page_title` and `page_body`; the class `text-content` formats text without own classes, such as the glossary.

The page `/_ui` shows all components and the form theme, `/_ui?theme=dark` in the dark theme. It only exists in the environments `dev` and `test`. Add new components there, the browser tests check the page for accessibility problems with axe.

## Browser libraries

Browser libraries are npm packages, `npm ci` installs the versions of the lockfile. The only exceptions are the third-party sources committed under `lib`.

The sport and weather icons use file-backed Material Symbols Rounded SVG masks from the pinned source in `lib/material-symbols-rounded`. Cross-country skiing uses the existing Font Awesome Free SVG. The stored sport icon identifiers remain unchanged for compatibility with existing accounts and backups. The mask selectors are defined in `lib/less/runalyze-icon-masks.css`.

The [browser library inventory](security/browser-library-inventory.json) records manually retained third-party JavaScript in `lib/`. It is now empty. A successful npm audit covers the npm lockfile, not every distributed asset or code outside the package graph.
