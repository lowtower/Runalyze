# Frontend build and committed assets

Vite is the only production frontend build pipeline. Symfony Reprise integrates the generated assets into Twig. The three production entrypoints are `runtime-full` (JavaScript), `application` (CSS) and `installer` (CSS). Keep chart renderers lazily loaded.

## Build and validate

Use the dedicated frontend service from the repository root:

```sh
docker compose run --rm frontend
```

The default service command installs the locked npm dependencies and builds the frontend. With dependencies already installed, `docker compose run --rm frontend npm run build` rebuilds the assets. Review `git status --short` and commit all changed files under `public/build`, including removed hashed assets, manifests and license notices, together with the corresponding source changes.

For dependency changes, update `package.json` and `package-lock.json` together using npm in the frontend container. Do not remove optional peer dependencies from the lockfile manually. The production PHP images consume the committed build outputs and do not install Node.js or npm.

In npm pull requests of Dependabot, the workflow `dependabot-frontend.yml` rebuilds the assets and commits them to the branch if they changed. GitHub does not start checks for commits of a workflow on its own: select "Approve workflows to run" in the pull request afterwards.

CI performs a clean frontend build, checks the generated files against the committed tree, verifies license notices and exercises the browser fixtures. The isolated chart prototype fixture uses Vite without the production configuration and writes only to a temporary directory.

Font Awesome comes from the npm package `@fortawesome/fontawesome-free`. `lib/less/runalyze-style.less` imports its stylesheet and Vite copies the fonts into `public/build`. Icons are drawn in their natural width, add `fa-fw` for a fixed width. The free regular style only contains a few icons.

## Browser libraries

Browser libraries are npm packages, `npm ci` installs the versions of the lockfile. The only exceptions are the third-party sources committed under `lib`.

See the [browser library inventory](security/browser-library-inventory.json) for retained component versions and known evidence gaps. A successful npm audit covers the npm lockfile, not all manually vendored code; the inventory does not by itself establish upstream integrity or advisory coverage.
