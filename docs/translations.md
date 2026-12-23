# Translation workflow

## Repository ownership

Runalyze uses Symfony Translation and XLIFF 1.2. The application owns the
message IDs and their parameters; [Runalyze_translations](https://github.com/lowtower/Runalyze_translations)
owns the shared translation catalogs in `xlf/`. Composer installs the latter
as `runalyze/translations`. Keep the package source reference in `composer.json`
and the resolved revision in `composer.lock` synchronized.

The translator reads the installed catalogs from `vendor/runalyze/translations/xlf`.
The application translation directory is configured separately. Do not edit
installed vendor files or introduce a second authoritative set of catalogs.
Runtime translation must work without access to any online translation service.

The supported UI locales are defined in `config/locales.php`; catalog files for
other locales are not evidence that those locales are enabled in the application.

Missing messages fall back to English first and then to the configured default
locale (`LOCALE`). Message IDs are the English source strings, so a missing
target displays the English source text.

The application translation directory `translations/` is reserved for app-owned
catalogs that are not part of the shared package. Units there must not duplicate
entries of the installed shared catalogs: installed catalogs are loaded after
the application directory, so a duplicate entry in the installed catalog
silently overrides the application unit.

## Discover message IDs

Run the following commands in the application's PHP container, from the project
root, with Composer dependencies installed:

```sh
php bin/console translation:extract zz --dump-messages --domain=messages --no-ansi --no-interaction
php bin/console debug:translation en --domain=messages --only-missing --no-ansi --no-interaction
```

The first command uses a diagnostic locale without an existing catalog to inspect
the extracted IDs. The second reports missing English messages. Repeat the
second command for each supported UI locale. These commands do not write
translation catalogs. The debug command can return a nonzero exit status for
missing, unused, or fallback messages; examine the report rather than treating
every nonzero exit as a command failure.

The compiler pass adds `inc/`, `plugins/` and `templates/` to the regular Symfony
source paths. The existing `TranslationExtractionTest` verifies representative
PHP and Twig messages and fixed labels that were previously dynamic. It is not
a proof of complete coverage: form choices, dynamic messages and client-side
strings may require additional review.

Use literal translator calls or Symfony translatable messages for fixed
application labels. Translate user-interface labels, not stored user names or
other user-provided data. Keep security and validation messages in their
appropriate domains.

Do not run `translation:extract --force` against the installed package or copy
a generated catalog over an existing catalog. Do not use `--clean` or remove
messages solely because the extractor reports them as unused.

## Catalog changes and validation

1. Review the extracted IDs against the English catalog and add missing source
   entries in the translation repository. Preserve existing message IDs,
   source text, placeholders, HTML and inline XLIFF codes.
2. Add or update localized entries using the same IDs. Preserve the existing
   Symfony count-based plural syntax, including language-specific plural forms.
   Do not add a translated target simply to suppress a missing-message report.
3. Open a pull request in the translation repository. Its **Validate catalogs**
   workflow checks XLIFF structure, duplicate keys and changed entries, and
   reports coverage against English. It does not establish that the English
   catalog contains every current application message.
4. After the catalog PR passes validation and is merged, update the package
   source reference in the application's Composer configuration and run
   `composer update runalyze/translations`. Review the lockfile diff for
   unintended dependency changes.
5. Run application CI, including the real-catalog translation and extraction
   regression tests. Verify representative localized pages and charts before
   release.

Keep the historical gettext catalogs unchanged until their independent
retirement has been reviewed.

## Proposed Weblate pilot

Use Weblate as a translation editor backed by the translation repository, not
as a runtime dependency. The following settings are a starting point for a
pilot on a disposable branch, not an already deployed integration.

| Setting | Proposed value |
| --- | --- |
| Repository | `https://github.com/lowtower/Runalyze_translations.git` |
| Branch | Dedicated pilot branch; ultimately `main` via reviewed PRs |
| Version control | GitHub pull requests |
| File format | XLIFF 1.2 translation file |
| File mask | `xlf/messages.*.xlf` |
| Source language | English |
| Monolingual base language file | Empty (bilingual XLIFF) |
| Template for new translations | `xlf/messages.en.xlf` |
| Initial language filter | `^(en|de|pl|ca|nl|it|es|fr)$` |

The filter deliberately excludes the historical `messages.vendor.xlf` and
locales not enabled in the application. Review language detection and template
behavior in the pilot before enabling new translations. The catalogs use
legacy Symfony pipe-separated plural messages, not necessarily the gettext
plural representation understood by Weblate. Verify a round trip for German
and Polish plurals, named placeholders, printf arguments, inline markup,
message IDs and XLIFF metadata. Run the existing catalog validator and inspect
the actual diff. Do not enable automatic cleanup, propagation of source changes
or direct pushes to the main branch before these checks pass.

New application message IDs must still be added to the English and affected
bilingual catalogs in a reviewed change; the file mask is not an extraction
or synchronization mechanism. Keep Symfony's translation providers disabled
unless a separate reviewed provider workflow becomes necessary.

References:
- [Symfony 8.2 translation documentation](https://symfony.com/doc/8.2/translation.html)
- [Weblate XLIFF format](https://docs.weblate.org/en/latest/formats/xliff.html)
- [Weblate component configuration](https://docs.weblate.org/en/latest/admin/projects.html)
- [Weblate code-hosting integration](https://docs.weblate.org/en/latest/admin/code-hosting.html)
