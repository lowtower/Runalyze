# Frontend build and committed assets

Vite is the only production frontend build pipeline. Symfony Reprise integrates the generated assets into Twig. The three production entrypoints are `runtime-full` (JavaScript), `application` (CSS) and `installer` (CSS). Keep chart renderers lazily loaded.

## Build and validate

Use the dedicated frontend service from the repository root:

```sh
docker compose run --rm frontend
```

The default service command installs the locked npm dependencies and builds the frontend. With dependencies already installed, `docker compose run --rm frontend npm run build` rebuilds the assets. Review `git status --short` and commit all changed files under `public/build`, including removed hashed assets, manifests and license notices, together with the corresponding source changes.

For dependency changes, update `package.json` and `package-lock.json` together using npm in the frontend container. Do not remove optional peer dependencies from the lockfile manually. The production PHP images consume the committed build outputs and do not install Node.js or npm.

CI performs a clean frontend build, checks the generated files against the committed tree, verifies license notices and exercises the browser fixtures. The isolated chart prototype fixture uses Vite without the production configuration and writes only to a temporary directory.

Font Awesome comes from the npm package `@fortawesome/fontawesome-free`. `lib/less/runalyze-style.less` imports its stylesheet and Vite copies the fonts into `public/build`. Icons are drawn in their natural width, add `fa-fw` for a fixed width. The free regular style only contains a few icons.

## Retained vendor libraries

The seven remaining `public/vendor` directories and the retained third-party sources under `lib` are committed to Git. A fresh checkout contains these sources; no Bower installation or separate upstream download is required. The former vendor recovery script used historical upstream tags (including older Moment and Moment Timezone versions) and could replace the committed distribution or discard local changes. It has been retired.

If tracked vendor files are missing, first inspect `git status --short -- public/vendor` and preserve any intended local modifications. To restore a specific missing tracked file from the current commit, use:

```sh
git restore --source=HEAD --worktree -- public/vendor/path/to/missing-file
```

Replace the example path with the actual missing file. Do not download an arbitrary upstream archive to repair a checkout. Library upgrades are separate, reviewed changes including source bytes, version evidence, license notices, generated assets and regression tests as appropriate.

See the [browser library inventory](security/browser-library-inventory.json) for retained component versions and known evidence gaps. A successful npm audit covers the npm lockfile, not all manually vendored code; the inventory does not by itself establish upstream integrity or advisory coverage.
