# Architecture: PressWOW Miscellaneous

## Bootstrap and Runtime Shape

PressWOW Miscellaneous is a toggleable feature pack (`PressWOW\Miscellaneous\`, `PWMISC_*` constants). `presswow-miscellaneous.php` attaches `pwmisc_register_multilanguage_option_paths()` to `pwmlang_option_paths` early (before `plugins_loaded`) delegating through `Plugin::register_multilanguage_option_paths()` and `Admin\Feature_Manager` regardless of plugin load order, then delegates requirements checks (PHP 8.5+, WordPress 7.2+), Composer loading, singleton startup (`src/Plugin.php`), Console update registration (`Update URI: https://console.presswow.com/plugins/presswow-miscellaneous`), and rewrite-flushing activation/deactivation hooks (unscheduling all four plugin cron hooks across single-site and Multisite deactivation) to `src/Generated/Plugin_Kernel.php` and `src/Generated/Console_Update_Client.php`. Multisite-aware `uninstall.php` removes plugin CPT posts, `_pwmisc_*` post meta, `pwmisc_*` options/transients, object cache keys, and scheduled crons.

`Plugin.php` enforces an idempotent `init()` guard (`$initialized`), initializes shared services (`Admin\Feature_Manager`, `Features\Feature_Loader`, `Blocks\Block_Registrar`, `Abilities\Abilities_Registrar`), instantiates `Admin\Feature_List_Page` only under `is_admin()`, and skips `load_plugin_textdomain()` while no compiled `.mo` catalogs ship.

- `Admin\Feature_Manager`: loads `generated/feature-registry.php` (never scans `features/` at runtime) and stores active slugs in the autoloaded `pwmisc_active_features` option; unknown/retired slugs are ignored.
- `Admin\Feature_List_Page`: renders **Tools > Available Tools** (`tool_box`, `#pwmisc-features`), gated on `manage_options` and action nonces.
- `Admin\Feature_Settings`: schema-driven native persistence (`features/{slug}/settings.json`) storing non-autoloaded `pwmisc_feature_{slug}_settings` arrays (hyphens to underscores). Primes native and legacy `options_*` option families before first-read migration, uses request memoization invalidated by option hooks, and preserves unknown keys. Supports `text`, `textarea`, `number`, `email`, `url`, `time`, `boolean`, `checkbox`, `select`, `taxonomy`, `repeater`, and `page_search` (authenticated admin AJAX search over published/private pages); `"requires": "multilingual"` checks PressWOW Multi-Language first then Polylang, while `"requires": "polylang"` is Polylang-only.
- `Features\Feature_Loader`: calls `register_hooks()` on active `Contracts\Feature_Interface` classes and `register_admin_hooks()` on `Contracts\Admin_Feature_Interface` under `is_admin()`.
- `Blocks\Block_Registrar`: reads `generated/block-registry.php` and `generated/block-metadata/` before `init` for active features whose block `owners` include `'shared'`, keeps duplicate-name guards, and adds `strategy => 'defer'` to editor scripts.
- `Abilities\Abilities_Registrar`: registers `presswow-miscellaneous` and read-only REST abilities `list-features`, `list-reusable-blocks`, and `list-email-logs`.

New features require `feature.json` (`slug` matching directory, PSR-4 `PressWOW\Miscellaneous\Features\{PascalSlug}\Feature`), `src/Feature.php`, `scripts/generate-metadata-registries --plugin presswow-miscellaneous`, and `composer dump-autoload`.

## Feature Modules and Invariants

### `admin-overflow-menu`

Moves selected top-level admin menu slugs (`pwmisc_admin_overflow_menu_items` in `pwmisc_feature_admin_overflow_menu_settings`) behind a **More...** toggle. On `admin_menu` (priority `9999`), repositions only the active overflow item (`$parent_file`) to slot `>= 899`; `admin_head` prints `#pwmisc-overflow-initial` FOUC-hiding CSS for inactive overflow items so they stay hidden during first paint without hiding the current screen.

### `auto-updates`

Schedules daily WP-Cron `pwmisc_auto_update_run` (`pwmisc_auto_updates_daily_time`, site timezone) on `admin_init`, settings option updates, and cron/CLI requests (never on frontend `init`), defines `PWMISC_DOING_AUTO_UPDATE` during runs, and sets `automatic_updater_disabled` outside runs. Tracks first-seen timestamps in non-autoloaded `pwmisc_auto_updates_first_seen` and last scheduled time in non-autoloaded `pwmisc_auto_updates_scheduled_time`. Suppresses WordPress core auto-update UI (`plugins_auto_update_enabled`, `themes_auto_update_enabled`) and default update emails, enforcing per-type delays (`core_major`, `core_minor`, `plugin`, `theme`, `translation`) and plugin/theme exclusion lists (`pwmisc_feature_auto_updates_settings`), plus manual execution via **Run Updates Now** (`pwmisc_run_updates`, gated on `manage_options` and `update_plugins`). Clears cron on deactivation via `update_option_pwmisc_active_features`.

### `clean-admin`

Zero-config admin simplification. Defines `DISALLOW_FILE_EDIT = true` if undefined in `register_admin_hooks()`, removes `gutenberg` and `edit-comments.php` (`admin_menu` `999`), strips admin bar nodes `wp-logo`, `comments`, `new-content`, `updates`, `autoptimize`, `redis-cache`, `duplicate-post` (`admin_bar_menu` `999`), removes dashboard widgets `dashboard_quick_press`, `dashboard_primary`, `dashboard_site_health`, `dashboard_activity` plus `welcome_panel`, removes contextual help tabs, blanks footer strings (`admin_footer_text`, `update_footer` `11`), and hides `#collapse-menu`.

### `clone-post`

Adds **Clone** row action (`admin_action_pwmisc_clone_post`, nonce `pwmisc_clone_post_{id}`, 30s user transient `pwmisc_clone_notice_{user_id}`) and **Duplicate** bulk action (`pwmisc_duplicate`, `admin_init`) to `show_ui => true` post types excluding `attachment`. Requires both `edit_post` and target `create_posts`; bulk operations process items independently without rollback (`pwmisc_duplicated`, `pwmisc_duplicate_skipped`). Copies content, excerpt, featured image, template, parent, menu order, comment/ping status, and allowed meta as a draft (`Copy of ...`, fresh date/slug/author, no password). Replaces `single => true` registered meta via `delete_post_meta()` before `add_post_meta()` to avoid duplicate insertion-hook rows. Excludes WordPress lock/slug/trash meta (`_edit_lock`, `_edit_last`, `_wp_old_slug`, `_wp_old_date`, `_wp_trash_meta_*`, `_wp_desired_post_slug`), Social Image meta (`_pwsocimg_generated_id`, `_pwsocimg_hash`), and Polylang taxonomies/meta (`language`, `post_translations`, `_pll*`, `pll_*`), assigning the source language via `pwmlang_set_post_language()` or `pll_set_post_language()` without joining a translation group.

### `custom-404-page`

Intercepts frontend missing requests on `pre_handle_404` and suppresses canonical redirects via `redirect_canonical`, swapping `$wp_query`, `$wp_the_query`, and `$post` to `pwmisc_custom_404_page_id` (`pwmisc_feature_custom_404_page_settings`, valid `publish` or `private` `page`) while preserving the requested URL and sending `404` + nocache headers. Resolves translations via `pwmlang_get_post_translation()` (inside `pwmlang_with_language()` for linked mode, or projecting the source under `pwmlang_get_current_language()` for integrated mode) or Polylang `pll_get_post()`, falling back to the source page when no valid translation exists.

### `depublication`

Registers `_pwmisc_depublication_date` (`Y-m-d\TH:i:s` in `wp_timezone()`, normalizing ISO UTC/offset inputs in both PHP and editor JS) on supported public post types excluding `attachment`, `wp_template`, and `wp_template_part`, gated by both `$post_type_object->cap->publish_posts` and per-post `edit_post`. Schedules 1-minute WP-Cron `pwmisc_check_depublications` (`pwmisc_every_minute`) on demand only when published/scheduled posts carry dates, unscheduling automatically when no dates remain or on feature deactivation. Uses a single `BETWEEN` meta query, verifies `! is_wp_error()` on `wp_update_post(..., true)` before clearing meta or firing `pwmisc_post_depublished`, hides Gutenberg controls during template-editing modes, and uses `__back_compat_meta_box => true` for Classic Editor.

### `group-alignment`

Extends `core/group` via `block_type_metadata_settings` with `left`/`right` in `supports.align`, adds `sideAlignWidth` (`20`-`80`, default `50`) in editor JS, and injects inline `max-width` on frontend `render_block_core/group` via `WP_HTML_Tag_Processor`. Frontend CSS attaches via `wp_enqueue_block_style()`; editor CSS uses `enqueue_block_assets` gated by `is_admin()` with logical margins for RTL support.

### `hide-title-prefixes`

Returns `'%s'` on `private_title_format` and `protected_title_format` to omit frontend `Private:` and `Protected:` prefixes without altering visibility checks.

### `latest-youtube-video`

Registers `pwmisc/latest-youtube-video` and `GET /pwmisc/v1/youtube-latest?channel_id=...` (`edit_posts`). Fetches `https://www.youtube.com/feeds/videos.xml?channel_id={id}` via `wp_safe_remote_get()`, parses the first `<yt:videoId>` via XPath while restoring `libxml_use_internal_errors()`, caches video IDs for 15 minutes (and failed lookups negatively for 2 minutes) in transient `pwmisc_yt_latest_{md5(channel_id)}`, and enforces a `1s` HTTP timeout on frontend render (outputs empty on failure) vs `5s` in the REST editor preview.

### `microsoft-exchange-smtp-relay`

Retains its legacy slug, namespace, option (`pwmisc_feature_microsoft_exchange_smtp_relay_settings`), and cron hooks (`pwmisc_exchange_smtp_send_email`, `pwmisc_exchange_smtp_cleanup_logs`). Replaces PHPMailer on `phpmailer_init` (`9999`) with `Queue_PHPMailer`, suspends KSES (`try`/`finally`) with `wp_slash()` when writing private `pwmisc_email_log` posts (`post_content` holds body; `_pwmisc_email_*` meta holds JSON-encoded arrays with base64-encoded binary string attachments/embeds), atomically claims `'queued'`/`'retrying'` rows to `'sending'` in SQL before delivery via unauthenticated STARTTLS (`SMTPAuth = false`, `SMTPAutoTLS = true`, `Timeout = 20`, required `pwmisc_exchange_smtp_host`, port `1`-`65535` default `25`, up to 3 attempts with 60s retry delay). Deletes expired logs after 14 days in bounded batches, clears cron on deactivation, and exposes **Tools > SMTP Relay Email Log** (`tools.php?page=pwmisc-smtp-relay-email-log`, `manage_options`, nonce `pwmisc_view_email_log_{id}`).

### `page-ordering`

Admin-only (`load-edit.php`, `wp_ajax_pwmisc_page_ordering`, `pwmisc-page-ordering-nonce`). Requires hierarchical post type or `page-attributes` support and `edit_others_posts` (filterable via `simple_page_ordering_is_sortable` / `simple_page_ordering_edit_rights`). Enqueues drag-and-drop and floating arrow controls (`top`, `up`, `down`, `bottom`, staying in tab order via opacity and preserving `post_parent` + contiguous descendant subtrees) when sorted by `menu_order`. Direct `$wpdb->update` + `clean_post_cache()` updates avoid revisions; processes batches of 50 (`simple_page_ordering_limit`, min `5`), returns bare string `'children'` to trigger hierarchy reload, restores DOM + announces errors on initial AJAX failure, and reloads via `window.pwmisc_page_ordering_reload || window.location.reload` on mid-batch failure.

### `polylang-enhancements`

Registers `[translation-url]` shortcode (positional `[translation-url de]` or `[translation-url lang="de"]`, normalized via `sanitize_key()`) emitting `//translation-url-{code}`. On `! is_admin()`, `template_redirect` starts an HTML response buffer (skipping feeds, embeds, `robots.txt`, JSON) resolving tokens against the main queried singular post (`is_singular()` + `get_queried_object_id()`, never `$post`) and escaping with `esc_url()`. Uses PressWOW Multi-Language (`pwmlang_get_exact_post_url`, `pwmlang_get_language_home_url`) over Polylang (`pll_get_post`, `pll_home_url`), requires `is_post_publicly_viewable()` before taking a post permalink (else language home), resolves to `home_url( '/' )` when no provider exists, and leaves unknown/inactive codes untouched. Manual deactivation is recommended when PressWOW Multi-Language is active because Multi-Language ships the same token resolver.

### `popup`

Registers private REST-enabled `pwmisc_popup` (`wp/v2/pwmisc_popup`, `multilanguage` support, `pll_get_post_types`, `pwforms_embed_source_is_public` for published non-passworded popups). Server caches published popup IDs in versioned object cache group `pwmisc_popup` (invalidated on post save, status transition, trash, untrash, and delete), hydrates via `get_post()` guarded with `instanceof \WP_Post`, resets `$matching_popups` on `wp`, and selects all matching `anchor` popups plus one highest-priority automatic popup (`automaticEligible`), rendered inside `<template id="pwmisc-popup-tpl-{id}">` and `window.pwmiscPopupData`. Content runs through `the_content` with exact global post restoration in `finally` without replacing the surrounding query.

`_pwmisc_popup_style_overrides` separates saved presentation values from explicit editor overrides (`position_desktop`, `position_mobile`, `width_desktop`, `rounded_corners`, `overlay_color`, `close_button_color`); zero-specificity `:where()` CSS lets themes style popups unless overridden. `popup-frontend.js` opens native `<dialog>` elements (`showModal()` with overlay + scroll-lock priority restoration; `show()` without overlay preserving interaction/focus), names dialogs from first visible heading or title fallback, disables dismissal (`closedby="none"`, Escape, hash change, replacement) when both `_pwmisc_popup_show_close_button` and `_pwmisc_popup_close_on_outside` are false, tracks `pwmisc_popup_{id}_seen` / `pwmisc_popup_{id}_pending` for automatic triggers (`sessionStorage`/`localStorage`), and handles case-sensitive decoded `#anchor` opening, history cleanup (`history.replaceState`), and lowest priority/post ID tie-breaking.

### `reusable-blocks`

Registers private REST-enabled `pwmisc_reuse_block` (`wp/v2/pwmisc_reuse_block`, revisions, `multilanguage`, `pll_get_post_types`), `GET /pwmisc/v1/reusable-blocks?post={id}`, and `pwmisc/reusable-block` (`apiVersion: 3`, `save: () => null`). Only `ref` and `overrides` serialize to the host post; the 13 Group attributes use `role: "local"`. Editor loads sources via REST and computes minimal diffs using `null` as a recursive deletion marker under a hydration guard; switching `ref` clears `overrides`.

`Renderer` resolves translations (`pwmlang_get_post_translation` / `pll_get_post` fallback), enforces published non-passworded state, blocks direct/indirect recursion (`$seen`), replays embeds, strips trailing empty `core/paragraph` roots, flattens sole `core/group` or `core/columns` roots without an extra wrapper (patching Columns attributes via `WP_HTML_Tag_Processor`), wraps all other shapes in one synthetic `core/group`, validates `tagName` (`div|header|main|section|article|aside|footer`), and ignores unknown/mistyped overrides.

### `svg-upload`

Adds `image/svg+xml` MIME type (`upload_mimes`, `wp_check_filetype_and_ext`), sanitizes uploads server-side with `enshrined/svg-sanitize` (removing remote references, rejecting invalid XML, and reporting write failures on `wp_handle_upload_prefilter`), extracts width/height/`viewBox` (whitespace/comma-separated, restoring `libxml_use_internal_errors()`) into attachment metadata (`wp_generate_attachment_metadata`), reuses `$meta` dimensions in `prepare_svg_for_js()`, disables `srcset` (`wp_calculate_image_srcset`), prevents division-by-zero in `wp_get_attachment_image_src`, and styles non-cropped grid/modal previews.

### `tab-away-message`

Early `pwmlang_option_paths` registration (wired in `presswow-miscellaneous.php` through `Plugin` and `Admin\Feature_Manager` to `TabAwayMessage\Feature::register_multilanguage_option_paths()`) exposes `pwmisc_feature_tab_away_message_settings.pwmisc_tab_away_text` while active (`polylang` string registration when Multi-Language is absent). Enqueues `Page Visibility` JS globally on frontend pages using `pwmisc_tab_away_text` (`{{site_title}}` placeholder) and `pwmisc_tab_away_timer` (`1`-`3600` seconds, default `240`).

### `toc-exclude`

Adds `excludeFromToc` (boolean, default `false`) to `core/heading` and strips editor auto-anchor writes (`editor.BlockEdit` priority `1`) while preserving manual HTML anchors. Registers fallback `core/table-of-contents` at `init` priority `20` from `toc-block/` (intentionally outside `blocks/` auto-discovery) when absent, overrides `core/table-of-contents` `render_callback` via `register_block_type_args`, adds `data-toc-exclude="true"` to excluded headings (`render_block_core/heading`), and tracks/assigns deterministic frontend-only slugified `id`s (`-2`, `-3`) per post (`the_content` priority `0`, `the_post`) matching the TOC template.

## Browser Assets, Composition, and Metadata

- `webpack.config.js` builds six feature editor bundles (`features/{slug}/build/editor/index.js`) with `output.clean: false` and `path` at plugin root.
- Features gate assets per screen/block (`wp_enqueue_block_style` for Group Alignment, conditional footer inline script for Popup); only `tab-away-message` (frontend) and `admin-overflow-menu` (admin) enqueue globally while active.
- `Feature_Loader`, `Feature_Manager`, `Block_Registrar`, and `Abilities_Registrar` stay shared across request audiences; only `Feature_List_Page` is admin-only.
- All 17 `features/*/feature.json` manifests and 3 block manifests compile into `generated/feature-registry.php`, `generated/block-registry.php`, and `generated/block-metadata/*.php`.
