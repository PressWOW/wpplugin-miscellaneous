# Architecture: PressWOW Miscellaneous

## Bootstrap and Runtime Shape

The 16 features target WordPress 7.2 and PHP 8.5. Build editor assets with Node.js 26. `presswow-miscellaneous.php` registers `pwmlang_option_paths` before `plugins_loaded` so Tab Away works in either plugin load order. `Generated\Plugin_Kernel::register_hooks()` boots the plugin through Composer on `plugins_loaded` and starts the Console update client on `init`. The entry file supplies the rewrite-flushing lifecycle callbacks. Deactivation clears all four cron hooks on each affected site. `uninstall.php` also removes plugin posts, metadata, options, transients and cache entries across Multisite.

`Plugin::init()` initializes the shared services once. Only admin requests create `Admin\Feature_List_Page`.

- `Admin\Feature_Manager` reads `generated/feature-registry.php` and the autoloaded `pwmisc_active_features` array. An option update fires `pwmisc_feature_deactivated` for each removed slug. Auto Updates, Depublication and SMTP Relay use it to clear scheduled jobs.
- `Admin\Feature_List_Page`: renders **Tools > Available Tools** (`tool_box`, `#pwmisc-features`), gated on `manage_options` and action nonces.
- `Admin\Feature_Settings` reads `features/{slug}/settings.json` and saves non-autoloaded `pwmisc_feature_{slug}_settings` arrays with hyphens converted to underscores. Saves preserve unknown keys. Option hooks invalidate cached values. Fields support text, number, email, time, checkbox groups and authenticated page search. Tabs and messages organize the form. `requires: multilingual` gates fields on provider availability.
- `Services\Multilingual` provides language lookup, translation, scoped queries and language copying. PressWOW Multi-Language is the sole supported provider. Without it, language queries add no constraints.
- `Services\Assets` reads editor asset manifests and enqueues deferred scripts with their dependencies, versions and optional translations and data.
- `Features\Feature_Loader`: calls `register_hooks()` on active `Contracts\Feature_Interface` classes and `register_admin_hooks()` on `Contracts\Admin_Feature_Interface` under `is_admin()`.
- `Blocks\Block_Registrar` registers metadata collections for all active features before `init`. At `init` it registers only blocks whose owners include `shared`, skips names already registered and defers editor scripts.
- `Abilities\Abilities_Registrar`: registers `presswow-miscellaneous` and read-only REST abilities `list-features`, `list-reusable-blocks`, and `list-email-logs`.

New features require `feature.json` (`slug` matching directory, PSR-4 `PressWOW\Miscellaneous\Features\{PascalSlug}\Feature`), `src/Feature.php`, `scripts/generate-metadata-registries --plugin presswow-miscellaneous`, and `composer dump-autoload`.

## Feature Modules and Invariants

### `admin-overflow-menu`

Moves selected top-level admin menu slugs (`pwmisc_admin_overflow_menu_items` in `pwmisc_feature_admin_overflow_menu_settings`) behind a **More...** toggle. On `admin_menu` (priority `9999`), repositions only the active overflow item (`$parent_file`) to slot `>= 899`; `admin_head` prints `#pwmisc-overflow-initial` FOUC-hiding CSS for inactive overflow items so they stay hidden during first paint without hiding the current screen.

### `auto-updates`

Schedules daily WP-Cron `pwmisc_auto_update_run` (`pwmisc_auto_updates_daily_time`, site timezone) on `admin_init`, settings option updates, and cron/CLI requests (never on frontend `init`), defines `PWMISC_DOING_AUTO_UPDATE` during runs, and sets `automatic_updater_disabled` outside runs. Tracks first-seen timestamps in non-autoloaded `pwmisc_auto_updates_first_seen` and last scheduled time in non-autoloaded `pwmisc_auto_updates_scheduled_time`. Suppresses WordPress core auto-update UI (`plugins_auto_update_enabled`, `themes_auto_update_enabled`) and default update emails, enforcing per-type delays (`core_major`, `core_minor`, `plugin`, `theme`, `translation`) and plugin/theme exclusion lists (`pwmisc_feature_auto_updates_settings`), plus manual execution via **Run Updates Now** (`pwmisc_run_updates`, gated on `manage_options` and `update_plugins`). Clears cron on deactivation via `pwmisc_feature_deactivated`.

### `clean-admin`

Zero-config admin simplification. Defines `DISALLOW_FILE_EDIT = true` if undefined in `register_admin_hooks()`, removes `gutenberg` and `edit-comments.php` (`admin_menu` `999`), strips admin bar nodes `wp-logo`, `comments`, `new-content`, `updates`, `autoptimize`, `redis-cache`, `duplicate-post` (`admin_bar_menu` `999`), removes dashboard widgets `dashboard_quick_press`, `dashboard_primary`, `dashboard_site_health`, `dashboard_activity` plus `welcome_panel`, removes contextual help tabs, blanks footer strings (`admin_footer_text`, `update_footer` `11`), and hides `#collapse-menu`.

### `clone-post`

**Clone** and bulk **Duplicate** create drafts for eligible post types. Each item requires `edit_post` on the source and `create_posts` on the target type. Copies preserve content, excerpt, parent, menu order, template, featured image and eligible metadata. They get a fresh date, slug and author. Core locks, trash history and generated Social Image metadata stay behind. The clone inherits the source language independently of its translation group.

### `custom-404-page`

`pre_handle_404` displays the configured published or private page without redirecting the requested URL. It sends a 404 status and no-cache headers. Language-aware rendering uses the translated page when available and falls back to the source.

### `depublication`

The block editor uses `@wordpress/date`. PHP validates ISO date input with `DateTimeImmutable`, rejects invalid calendar dates and converts offsets to site-local `Y-m-d\TH:i:s`. The REST field `_pwmisc_depublication_date` requires publishing rights and `edit_post`. The minute schedule `pwmisc_check_depublications` runs only while published or scheduled posts have dates. Successful transitions clear the date and fire `pwmisc_post_depublished`.

### `group-alignment`

Extends `core/group` via `block_type_metadata_settings` with `left`/`right` in `supports.align`, adds `sideAlignWidth` (`20`-`80`, default `50`) in editor JS, and injects inline `max-width` on frontend `render_block_core/group` via `WP_HTML_Tag_Processor`. Frontend CSS attaches via `wp_enqueue_block_style()`; editor CSS uses `enqueue_block_assets` gated by `is_admin()` with logical margins for RTL support.

### `hide-title-prefixes`

Returns `'%s'` on `private_title_format` and `protected_title_format` to omit frontend `Private:` and `Protected:` prefixes without altering visibility checks.

### `latest-youtube-video`

Only `Blocks\Block_Registrar` registers `pwmisc/latest-youtube-video`. The feature owns `GET /pwmisc/v1/youtube-latest?channel_id=...` (`edit_posts`). Fetches `https://www.youtube.com/feeds/videos.xml?channel_id={id}` via `wp_safe_remote_get()`, parses the first `<yt:videoId>` via XPath while restoring `libxml_use_internal_errors()`, caches video IDs for 15 minutes (and failed lookups negatively for 2 minutes) in transient `pwmisc_yt_latest_{md5(channel_id)}`, and enforces a `1s` HTTP timeout on frontend render (outputs empty on failure) vs `5s` in the REST editor preview.

### `microsoft-exchange-smtp-relay`

Uses the settings option (`pwmisc_feature_microsoft_exchange_smtp_relay_settings`), and cron hooks (`pwmisc_exchange_smtp_send_email`, `pwmisc_exchange_smtp_cleanup_logs`). Replaces PHPMailer on `phpmailer_init` (`9999`) with `Queue_PHPMailer`, suspends KSES (`try`/`finally`) with `wp_slash()` when writing private `pwmisc_email_log` posts (`post_content` holds body; `_pwmisc_email_*` meta holds JSON-encoded arrays with base64-encoded binary string attachments/embeds), atomically claims `'queued'`/`'retrying'` rows to `'sending'` in SQL before delivery via unauthenticated STARTTLS (`SMTPAuth = false`, `SMTPAutoTLS = true`, `Timeout = 20`, required `pwmisc_exchange_smtp_host`, port `1`-`65535` default `25`, up to 3 attempts with 60s retry delay). Deletes expired logs after a fixed 14 days in bounded batches, clears cron on deactivation, and exposes **Tools > SMTP Relay Email Log** (`tools.php?page=pwmisc-smtp-relay-email-log`, `manage_options`, nonce `pwmisc_view_email_log_{id}`).

### `page-ordering`

The list screen uses `id=pwmisc-page-ordering` for menu-order sorting. Pointer Events handle dragging. Arrow controls provide keyboard access. `wp_ajax_pwmisc_page_ordering` checks the `pwmisc-page-ordering-nonce` nonce and the post type’s `edit_others_posts` capability. Direct menu-order updates clear post caches without creating revisions.

### `popup`

Registers private REST-enabled `pwmisc_popup` (`wp/v2/pwmisc_popup`, `multilanguage` support, `pwforms_embed_source_is_public` for published non-passworded popups). Server caches published popup IDs in versioned object cache group `pwmisc_popup` (invalidated on post save, status transition, trash, untrash, and delete), hydrates via `get_post()` guarded with `instanceof \WP_Post`, resets `$matching_popups` on `wp`, and selects all matching `anchor` popups plus one highest-priority automatic popup (`automaticEligible`), rendered inside `<template id="pwmisc-popup-tpl-{id}">` and `window.pwmiscPopupData`. Content runs through `the_content` with exact global post restoration in `finally` without replacing the surrounding query.

`_pwmisc_popup_style_overrides` separates saved presentation values from explicit editor overrides (`position_desktop`, `position_mobile`, `width_desktop`, `rounded_corners`, `overlay_color`, `close_button_color`); zero-specificity `:where()` CSS lets themes style popups unless overridden. `popup-frontend.js` opens native `<dialog>` elements (`showModal()` with overlay + scroll-lock priority restoration; `show()` without overlay preserving interaction/focus), names dialogs from first visible heading or title fallback, disables dismissal (`closedby="none"`, Escape, hash change, replacement) when both `_pwmisc_popup_show_close_button` and `_pwmisc_popup_close_on_outside` are false, tracks `pwmisc_popup_{id}_seen` / `pwmisc_popup_{id}_pending` for automatic triggers (`sessionStorage`/`localStorage`), and handles case-sensitive decoded `#anchor` opening, history cleanup (`history.replaceState`), and lowest priority/post ID tie-breaking.

### `reusable-blocks`

Registers private REST-enabled `pwmisc_reuse_block` (`wp/v2/pwmisc_reuse_block`, revisions, `multilanguage`, `core-admin/layout` menu icon), `GET /pwmisc/v1/reusable-blocks?post={id}`, and `pwmisc/reusable-block` (`apiVersion: 3`, `save: () => null`). Only `ref` and `overrides` serialize to the host post; the 13 Group attributes use `role: "local"`. The editor loads sources with `useEntityRecord` and computes minimal diffs using `null` as a recursive deletion marker under a hydration guard; switching `ref` clears `overrides`.

`Renderer` resolves translations (`Services\Multilingual`), enforces published non-passworded state, blocks direct/indirect recursion (`$seen`), replays embeds, strips trailing empty `core/paragraph` roots, flattens sole `core/group` or `core/columns` roots without an extra wrapper (patching Columns attributes via `WP_HTML_Tag_Processor`), wraps all other shapes in one synthetic `core/group`, validates `tagName` (`div|header|main|section|article|aside|footer`), and ignores unknown/mistyped overrides.

### `svg-upload`

Adds `image/svg+xml` MIME type (`upload_mimes`, `wp_check_filetype_and_ext`), sanitizes uploads server-side with `enshrined/svg-sanitize` (removing remote references, rejecting invalid XML, and reporting write failures on `wp_handle_upload_prefilter`), extracts width/height/`viewBox` (whitespace/comma-separated, restoring `libxml_use_internal_errors()`) into attachment metadata (`wp_generate_attachment_metadata`), reuses `$meta` dimensions in `prepare_svg_for_js()`, disables `srcset` (`wp_calculate_image_srcset`), prevents division-by-zero in `wp_get_attachment_image_src`, and uses CSS alone for uncropped grid and modal previews.

### `tab-away-message`

Early `pwmlang_option_paths` registration (wired in `presswow-miscellaneous.php` through `Plugin` and `Admin\Feature_Manager` to `TabAwayMessage\Feature::register_multilanguage_option_paths()`) exposes `pwmisc_feature_tab_away_message_settings.pwmisc_tab_away_text` while active. Enqueues `Page Visibility` JS globally on frontend pages using `pwmisc_tab_away_text` (`{{site_title}}` placeholder) and `pwmisc_tab_away_timer` (`1`-`3600` seconds, default `240`).

### `toc-exclude`

Adds `excludeFromToc` (boolean, default `false`) to `core/heading` and strips editor auto-anchor writes (`editor.BlockEdit` priority `1`) while preserving manual HTML anchors. Registers fallback `core/table-of-contents` at `init` priority `20` from `toc-block/` (intentionally outside `blocks/` auto-discovery) when absent, overrides `core/table-of-contents` `render_callback` via `register_block_type_args`, adds `data-toc-exclude="true"` to excluded headings (`render_block_core/heading`), and tracks/assigns deterministic frontend-only slugified `id`s (`-2`, `-3`) per post (`the_content` priority `0`, `the_post`). Both the render callback and the thin template in `toc-block/table-of-contents.php` delegate to `Feature::render_toc()`.

## Browser Assets, Composition, and Metadata

- `webpack.config.js` builds six feature editor bundles (`features/{slug}/build/editor/index.js`) with `output.clean: false` and `path` at plugin root.
- Group Alignment uses `wp_enqueue_block_style()`. When popups match, WordPress enqueues `popup-frontend.js` with `defer` and supplies `window.pwmiscPopupData` before the script. Tab Away and Admin Overflow Menu load across their respective frontend and admin screens while active.
- `Feature_Loader`, `Feature_Manager`, `Block_Registrar`, and `Abilities_Registrar` stay shared across request audiences; only `Feature_List_Page` is admin-only.
- All 16 `features/*/feature.json` manifests and 3 block manifests compile into `generated/feature-registry.php`, `generated/block-registry.php`, and `generated/block-metadata/*.php`.
