# Testing: PressWOW Miscellaneous

PressWOW Miscellaneous implements the shared PressWOW testing contract (`composer qa`, `composer test:unit`, `composer test:integration`, `composer test:multilingual`, `composer test`, `composer release:gate`, `composer ci:local`, `composer coverage:php`, plus npm `build`, `lint`, `test`, `test:js`, `test:php`, `test:e2e`, `test:e2e:headed`, `audit:prod`, `audit:dev`, `release:gate`).

```bash
composer qa
composer test:unit
~/projects/presswow/plugins/scripts/with-wp-env-lock composer test:integration
~/projects/presswow/plugins/scripts/with-wp-env-lock composer test:multilingual
~/projects/presswow/plugins/scripts/with-wp-env-lock npm run test:e2e
```

## Suites and Coverage

- Pure PHP unit tests in `qa/phpunittests/Unit/` run without WordPress (`composer test:unit`), covering `Plugin_Structure_Test` (subprocess bootstrap probes for missing Composer autoloader, WordPress requirement failure, missing Console client, and `uninstall.php` constant guard), `Console_Update_Client_Test`, `Generated_Registry_Test` (`composer registry:check` across all 17 feature manifests and 3 block manifests), `Feature_Manifest_Test`, and `Translation_Url_Shortcode_Test`.
- WordPress integration tests in `tests/phpunit/` run in `.wp-env.test.json` (combined with `qa/phpunittests` in root `phpunit.xml.dist` for `composer coverage:php`), covering feature loading, `Plugin::init()` idempotency and request-audience partitioning (`CoreServicesTest`), 4-cron deactivation and Multisite-safe `uninstall.php` cleanup (`PluginBootstrapTest`), abilities (`AbilitiesIntegrationTest`), settings migration/bounds/capability-before-nonce checks (`AdminSettingsRenderingTest`, `MultilingualSettingsRequirementTest`), REST routes, on-demand depublication cron/timezone/`edit_post` checks, SMTP atomic queue claiming and binary attachments/KSES safety, `clone-post` backslash preservation, popup object caching, SVG upload hardening, YouTube negative caching, page-ordering cache clearing, reusable blocks, and multilingual translation-URL and cloning behavior. Polylang tests use `$GLOBALS['pwmisc_test_pll_*']` doubles (`tests/bootstrap.php`); PressWOW Multi-Language unit/integration tests run in isolated processes with `tests/phpunit/fixtures/pwmlang-functions.php`.
- Jest/jsdom tests in `tests/js/` (`npm run test`) cover settings UI, asset loading policy (`asset-loading-policy.test.js`), admin overflow, page ordering, popup state/overrides (`popup-frontend.test.js`), tab-away, and reusable-block diff/merge helpers.
- Playwright E2E specs in `tests/e2e/features/` run sequentially against `.wp-env.test.json`; popup accessibility/anchor checks (`tests/e2e/features/popup`) require a focused run (`~/projects/presswow/plugins/scripts/with-wp-env-lock npm run test:e2e -- tests/e2e/features/popup --workers=1`).

## Test Environment and Mocks

| Environment | Config | Port |
| --- | --- | ---: |
| Development | `.wp-env.json` | 8878 |
| Test | `.wp-env.test.json` | 8879 |

- `.wp-env.test.json` maps the plugin to `wp-content/plugins/presswow-miscellaneous`, maps capability-gated helpers (`pwmisc-test/v1`) under `tests/e2e/mu-plugins`, and installs Polylang for ordinary E2E runs.
- `composer test:multilingual:polylang` and `composer test:multilingual:presswow-multilanguage` isolate one real provider at a time via the workspace v2 matrix runner (`PWMLANG_PLUGIN_PATH` defaults to `../multilanguage`) and destroy containers on exit unless `KEEP_WP_ENV=1`.
- External services are never called in tests: PHP tests intercept `pre_http_request` for YouTube and mock SMTP delivery; Jest mocks `window.fetch`.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | Polylang only | PressWOW Multi-Language only |
| --- | --- | --- | --- |
| Provider exclusivity assertion | Shared | Required | Required |
| Clone Post copies the source language without joining its translation group | Shared | Required | Required |
| Custom 404 renders a linked translation and falls back to its source | Shared | Required | Required |
| Reusable Blocks filters and renders linked sources after post-type configuration | Shared | Required | Required |
| Popup filters linked records and translates specific-page targeting after post-type configuration | Shared | Required | Required |
| Translation URL resolves exact translations and language-home fallbacks | Shared | Required | Required |
| Tab Away writes and reads the provider-language message | Shared | Required | Required |
| Integrated Custom 404, Reusable Blocks, Popup, and Translation URL use one projected record | Provider-specific (PressWOW Multi-Language) | Not applicable | Required |
