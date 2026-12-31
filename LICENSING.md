# Licensing this fork

## Independent work by lowtower

lowtower licenses independent software written for this fork under the
[GNU Affero General Public License, version 3 only](LICENSES/AGPL-3.0-only.txt)
(`AGPL-3.0-only`). This grant covers existing and new work that meets **all**
of the following conditions:

- lowtower authored the work and holds the rights needed to license it.
- The work can be identified and used separately from the RUNALYZE application.
- It contains no code copied or adapted from upstream or other authors.

For example, the [standalone archive query](docs/licensing/upstream-952.sql)
is covered. Its results are historical statements by other people and fall
outside this grant. The software is provided without warranty as described
in sections 15 and 16 of the license.

For new files that meet these conditions, record the copyright holder and add
`SPDX-License-Identifier: AGPL-3.0-only` in the file's comment syntax.
For older files without a notice, check their source and history against the
conditions above. A new path, a commit author or a rewrite alone cannot
establish independent authorship. If the origin is unclear, ask the maintainer
before relying on this grant.

## Upstream code and adaptations

This fork is based on [RUNALYZE v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0).
Its [license section](https://github.com/Runalyze/Runalyze/blob/8d0fa7c0539cefac929b233a737fb5142f20490a/README.md#L59-L61)
refers readers to issue #952. The [archived discussion](docs/licensing/upstream-952.md)
records an AGPL decision in 2015, a statement supporting forks and sharing
changes in 2018, and a later refusal to add a license. The scope of the
permission and the rights of other contributors remain unresolved.

The grant above excludes upstream code and adaptations, including ports,
refactorings and changes to existing upstream files. Moving code from
`inc/` to `src/` or updating it for Symfony does not change its origin.

## Other contributions and dependencies

This fork contains the work of Hawk (codeproducer198) from the preceding fork
[codeproducer198/Runalyze](https://github.com/codeproducer198/Runalyze).
It covers most of the features added between July 2020 and June 2026. The
license grant above does not include it.

Keep existing copyright and license notices. Other contributors license their
own work under the terms they provide. For future contributions of independent
software, see the [contribution policy](CONTRIBUTING.md#licensing-new-contributions).
The policy leaves earlier contributions and upstream adaptations unchanged.

Libraries, bundled assets and other
third-party materials keep their own terms. Check the relevant files, package
metadata and third-party notices for the version you use. The
[component inventory](docs/licensing/components.md) records dependency sources,
license declarations and unresolved evidence gaps.

## Distributing or hosting the application

The grant for independent software does not establish permission to distribute
the combined application as source or as a build, or to
operate it as a public service. The upstream comment addresses a fork and
sharing changes. It leaves these other uses open. Establish the relevant rights
with the rights holders before relying on permission for those uses.
