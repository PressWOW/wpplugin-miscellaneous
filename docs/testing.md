# Testing PressWOW Miscellaneous

Use WordPress 7.2, PHP 8.5, Node.js 26 and pnpm 12.30.1. Install the locked dependencies with `composer install` and `pnpm install --frozen-lockfile`. Run `./bin/check --full --no-cache` for a complete verification without reusing suite results. The runner takes the shared Docker lock for WordPress and browser tests.

## Focused checks

```bash
composer qa
composer test:unit
pnpm run test:js
pnpm run build
~/projects/presswow/plugins/scripts/with-wp-env-lock composer test:integration
~/projects/presswow/plugins/scripts/with-wp-env-lock composer test:multilingual
~/projects/presswow/plugins/scripts/with-wp-env-lock pnpm run test:e2e
```

- **Tier 1** runs offline. PHP unit tests in `qa/phpunittests/Unit/` cover bootstrap and manifest contracts. `composer registry:check` verifies 16 features and three block manifests, including shared registration for Latest YouTube Video. Jest tests in `tests/js/` cover settings controls, admin menus, page ordering, depublication dates, popup behavior, reusable block state and Tab Away.
- **Tier 2** runs the WordPress integration suite in `tests/phpunit/`. The PHP runner selects the integration suite from `phpunit.xml.dist` so the unit suite runs only once. Verify settings persistence and permissions, AJAX and REST access, abilities, cron cleanup, Multisite uninstall, language-aware rendering, SMTP delivery and SVG sanitization. The provider matrix also runs in this tier.
- **Tier 3** exercises browser journeys in `tests/e2e/features/`. For a focused run, append a spec path after `pnpm run test:e2e` under the same workspace lock. Use `pnpm run test:e2e:headed` for an interactive run.

## Environment and isolation

Development uses `.wp-env.json` on port 8878. Tests use `.wp-env.test.json` on port 8879. Only the test environment maps `tests/e2e/mu-plugins/`. Its `pwmisc-e2e-test-helper.php` exposes `POST /pwmisc-test/v1/reset` to users with `manage_options`. Use `resetMiscellaneousState()` from `tests/e2e/features/helpers.js` to reset fixtures over REST without spawning `wp-env run cli` per test.

`composer test:multilingual` runs `tests/e2e/features/multilingual/provider-matrix.spec.js` with PressWOW Multi-Language. The runner looks for the sibling provider checkout and then the workspace checkout. Set `PWMLANG_PLUGIN_PATH` to override discovery. Standalone runs destroy their environment on exit unless `KEEP_WP_ENV=1`. The Composer release gate includes this suite.

## Multilingual Provider Feature Matrix

| Feature / scenario | Shared or provider-specific | PressWOW Multi-Language only |
| --- | --- | --- |
| Provider exclusivity assertion | Shared | Required |
| Clone Post copies the language without joining the source translation group | Shared | Required |
| Custom 404 renders a linked translation and falls back to the source | Shared | Required |
| Reusable Blocks filters and renders the linked source in the current language | Shared | Required |
| Popup filters linked records and translates page targeting | Shared | Required |
| Tab Away reads and writes the message for the current language | Shared | Required |
| Custom 404, Reusable Blocks and Popup project integrated records | Provider-specific (PressWOW Multi-Language) | Required |
