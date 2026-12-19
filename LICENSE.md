# Licensing status of this fork

This repository currently contains **no finalized license**. This file
documents the situation transparently instead of silently implying one.

## Why there is no license yet

This fork is based on [RUNALYZE v4.3.0](https://github.com/Runalyze/Runalyze/releases/tag/v4.3.0)
by the RUNALYZE project. The upstream repository does not ship a license file,
which means the upstream code remains **"all rights reserved" by its original
copyright holders** by default. A fork cannot relicense third-party code
unilaterally, so no license can be applied here before the situation with the
upstream project is clarified.

## Current status

- Upstream code: © the RUNALYZE project and its contributors, without an
  explicit license grant.
- Changes made in this fork (see the [CHANGELOG](CHANGELOG.md)): maintained by
  lowtower, without an explicit license grant yet.
- Commercial or public redistribution of this repository is currently **not
  authorized** by either party.

## Next steps

The intended step is to clarify the licensing with the upstream project
(RUNALYZE, mail@runalyze.com). Once a license is agreed upon, this file will
be replaced by the proper license text, and the `license` field of
`composer.json` will be set accordingly.

Candidates under discussion are AGPL-3.0 or GPL-3.0-or-later (typical for
self-hosted web applications of this kind) or MIT (the least invasive option,
which the `runalyze/*` companion packages already use, as documented in their
source headers).

## Notice

Until a license is in place, you may read and study this code, but any use
beyond that is at your own legal risk. If you need certainty, ask the upstream
project and the fork maintainer.
