# Integration: PressWOW Miscellaneous

## Compatibility Rules

- No dependency on other PressWOW plugins. Detect with `defined( 'PWMISC_VERSION' )` and check active feature surfaces (post types, blocks, shortcodes, REST routes) before consuming them.
- Feature classes and internal services are private; integrate via WordPress hooks, REST routes, Abilities API, blocks, shortcode, or documented data contracts.
- Optional multilingual support prefers PressWOW Multi-Language (`pwmlang_*`) over Polylang (`pll_*`) when both are active. On sites running PressWOW Multi-Language, manually deactivate `polylang-enhancements` under **Tools > Available Tools** because Multi-Language provides the same `[translation-url]` contract.

## Updates and Constants

- Slug: `presswow-miscellaneous`
- Update URI: `https://console.presswow.com/plugins/presswow-miscellaneous`
- Credentials: `PW_CONSOLE_USER` and `PW_CONSOLE_LICENSE` constants in `wp-config.php` (shared across Console-enabled plugins; enforced HTTPS route, zero redirects, SHA-256 verification).

| Constant | Purpose | Stability |
| --- | --- | --- |
| `PWMISC_VERSION` | Active plugin version and presence check. | Stable |
| `PWMISC_FILE` | Main plugin file path. | Stable |
| `PWMISC_PATH` | Plugin filesystem directory path. | Stable |
| `PWMISC_URL` | Plugin directory URL. | Stable |
| `PWMISC_BASENAME` | WordPress plugin basename. | Stable |

## REST API and Form Handlers

Namespace: `pwmisc/v1`.

| Method and route | Access | Contract |
| --- | --- | --- |
| `GET /youtube-latest?channel_id={id}` | `edit_posts` | Requires `channel_id`. Returns `{"videoId": string, "embedUrl": string}` or `no_video` (`404`). Cached 15 minutes (`pwmisc_yt_latest_{md5}`, with 2-minute negative caching on failures). |
| `GET /reusable-blocks?post={id}` | `edit_posts` | Optional host `post` ID. Returns `[{"id": number, "title": string}]` filtered by host PressWOW Multi-Language language, current request language, or Polylang language; lists all published sources if no language applies. |

## WordPress Abilities API

Category `presswow-miscellaneous` (`wp_abilities_api_categories_init`) and read-only REST-exposed abilities (`public => true`, `show_in_rest => true`, `wp_abilities_api_init`):

| Ability | Availability | Capability | Input / Output |
| --- | --- | --- | --- |
| `presswow-miscellaneous/list-features` | Always | `manage_options` | Empty input; returns `{ features: [{ slug, name, description, active, settings_configured }], total }`. |
| `presswow-miscellaneous/list-reusable-blocks` | `reusable-blocks` active | `edit_posts` | Optional `limit` (`1`-`100`, default `50`); returns `{ items: [{ id, title, modified_gmt }], total }` or `pwmisc_feature_inactive` (`400`). |
| `presswow-miscellaneous/list-email-logs` | `microsoft-exchange-smtp-relay` active | `manage_options` | Optional `limit` (`1`-`100`, default `20`), `status` (`queued`\|`sent`\|`failed`); returns `{ logs: [{ id, queued_at, status, attempts, subject, to, smtp_host }], total }` excluding secrets, or `pwmisc_feature_inactive` (`400`). |

## Data Contracts

- `pwmisc_active_features`: autoloaded array of active slugs (`admin-overflow-menu`, `auto-updates`, `clean-admin`, `clone-post`, `custom-404-page`, `depublication`, `group-alignment`, `hide-title-prefixes`, `latest-youtube-video`, `microsoft-exchange-smtp-relay`, `page-ordering`, `polylang-enhancements`, `popup`, `reusable-blocks`, `svg-upload`, `tab-away-message`, `toc-exclude`).
- `pwmisc_feature_{feature_slug}_settings`: non-autoloaded option arrays behind `Admin\Feature_Settings`; unknown stored keys survive updates, and autoload flags are internal.
- `pwmisc_popup`: private, REST-enabled CPT (`wp/v2/pwmisc_popup`, `multilanguage` support) with REST-visible `_pwmisc_popup_*` meta.
- `pwmisc_reuse_block`: private, REST-enabled CPT (`wp/v2/pwmisc_reuse_block`, revisions, `multilanguage` support). `pwmisc/reusable-block` persists `ref` and `overrides` (`tagName`, `align`, `className`, `style`, `backgroundColor`, `textColor`, `gradient`, `fontSize`, `fontFamily`, `borderColor`, `layout`, `ariaLabel`, `anchor`); associative maps merge recursively, lists replace, `null` deletes, and unknown/mistyped keys are ignored.
- `pwmisc_email_log`: private internal CPT (`post_status: private`) storing queued/sent/failed SMTP Relay messages (`_pwmisc_email_*` meta, 14-day retention).
- `_pwmisc_depublication_date`: REST-visible `Y-m-d\TH:i:s` string (site timezone; ISO UTC/offset values are converted on write) on supported public post types excluding `attachment`, `wp_template`, and `wp_template_part`; requires both the post type's `publish_posts` capability and per-post `edit_post`.
- Clone Post preserves source language via PressWOW Multi-Language or Polylang without joining a translation group and excludes Polylang taxonomies/meta (`language`, `post_translations`, `_pll*`, `pll_*`), core lock/trash/old-slug meta, and `_pwsocimg_*`.

## Actions, Filters, Blocks, and Shortcode

- `pwmisc_post_depublished( int $post_id, string $target_status )`: fires after Depublication moves a post to `pending` or `draft`.
- Page Ordering filters/actions: `simple_page_ordering_is_sortable`, `simple_page_ordering_edit_rights`, `simple_page_ordering_limit`, `simple_page_ordering_pre_order_posts`, `simple_page_ordering_ordered_posts`.
- Custom 404 Page: filters `pre_handle_404` and `redirect_canonical`; reads `pwmisc_custom_404_page_id` from `pwmisc_feature_custom_404_page_settings` and resolves translations when available.
- Tab Away Message: registers `pwmisc_feature_tab_away_message_settings.pwmisc_tab_away_text` via `pwmlang_option_paths` before `plugins_loaded` while active.
- Blocks (registered only when active): `pwmisc/latest-youtube-video` (`channelId`, `caption`, `allowResponsive`), `pwmisc/reusable-block` (`ref`, `overrides`, plus 13 `local`-role Group attributes).
- Core block extensions: `toc-exclude` overrides `core/table-of-contents` `render_callback` (and registers fallback when absent), adds `excludeFromToc` to `core/heading`, and emits `data-toc-exclude="true"`; `group-alignment` adds `left`/`right` alignment and `sideAlignWidth` (`20`-`80`, default `50`) to `core/group`.
- Shortcode (`polylang-enhancements`): `[translation-url de]` / `[translation-url lang="de"]` emits `//translation-url-{language}` resolved on frontend HTML responses to exact translation URL, language home URL, or site home URL (empty code returns `''`; unknown/inactive leaves token unchanged).

## Popup Themes, Accessibility, and Anchors

- Popup content runs through `the_content` with the popup as global `$post` and restores caller globals in `finally`. While `popup` is active, `pwforms_embed_source_is_public` authorizes published, passwordless `pwmisc_popup` embeds for PressWOW Forms rendering and submission while retaining the popup as source document.
- Selectors: `.pwmisc-popup`, `.pwmisc-popup__inner`, `.pwmisc-popup__overlay`, `.pwmisc-popup__close`, `.pwmisc-popup__content`. Uses native `<dialog>` (`showModal()` when overlay enabled; `show()` otherwise) with zero-specificity `:where()` fallback styles and `currentColor` close icon.
- Accessible naming prefers the first visible heading (`aria-labelledby`), then title, then translated `"Popup"`; closing restores focus (automatic non-modal popups preserve focus). Disabling both `_pwmisc_popup_show_close_button` and `_pwmisc_popup_close_on_outside` locks dismissal (`closedby="none"`, Escape, fragment change, replacement).
- `_pwmisc_popup_style_overrides` (default `[]`, allowed keys `position_desktop`, `position_mobile`, `width_desktop`, `rounded_corners`, `overlay_color`, `close_button_color`) controls when saved style values apply; desktop width overrides apply above `768px`.
- `_pwmisc_popup_triggers` supports `time_delay`, `user_activity`, `exit_intent`, `scroll_percent`, and `anchor` (`_pwmisc_popup_anchor`, leading `#` stripped on save, exact decoded case-sensitive match, lowest priority then post ID tie-breaker). Anchor opens bypass frequency/automatic priority, cancel pending automatic triggers, replace dismissible active popups, write no `pwmisc_popup_{id}_seen` or `_pending` records, and remove matching fragments via `history.replaceState` on close.
