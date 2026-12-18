# Site Agent 1.2.7

Shipped December 18, 2026. Unblock writes through Site Agent can no longer silently drop block
settings that a block keeps only in the editor.

## Why

Unblock serializes posts on the server. Some plugins register their blocks in PHP without every
attribute their editor saves: FluentCart's product blocks (`fluent-cart/products`,
`shopapp-product-loop`, `product-image`, `product-title`, `price-range`) are the reproduced case.
A server-side save through Unblock kept only the attributes the registry declares, so settings
such as a product grid's `per_page`, `filters` or `inside_product_info` disappeared without an
error.

## Changes

- **`Unblock_Content_Guard`** (`includes/class-unblock-content-guard.php`) wraps every
  `unblock-write` action in `Router::run()`, keyed to the canonical ability name rather than the
  alias the caller used.
- For the length of that call it adds a `wp_insert_post_empty_content` filter at `PHP_INT_MAX`.
  When an existing post's content changes, it counts each block's undeclared attributes (block
  name plus the sorted set of attributes the server registry doesn't declare, hashed) in the
  stored and the new content. If any signature's count drops, core gets `true`, so
  `wp_insert_post()` returns 0 or a `WP_Error` before writing the post, a revision or the
  modified date. Counting tolerates moved blocks but catches losing one of several identical blocks.
  Blocks missing from the registry count every attribute as undeclared.
- After the first refusal every further save in the same call is refused, and the call returns
  `site_agent_unblock_unsafe_content` even if Unblock ignored core's failure and reported success.
- `unblock/copy-post` needs a single source ID (`post_id`, `source_post_id`, `source_id` or `id`)
  the user can read. A source with undeclared attributes is refused before Unblock runs;
  ambiguous or missing sources return `site_agent_unblock_copy_source_unavailable`.
- `core/block` references are not expanded: editing the containing page is allowed, and editing
  the synced pattern itself is guarded.
- The filter is removed in `finally`, so a partner exception leaves nothing hooked. Read actions,
  other plugins' routers, metadata-only updates and normal editor saves are untouched.

## Validation

- **Locally, on PHP 8.3** against a disposable WordPress 7.2 SQLite fixture: 205 PHPUnit tests
  passed (2,112 assertions, 8 skipped for Core Forms), including 9 new
  `UnblockContentGuardTest` cases (103 assertions) that use real parsing, the server registry and
  WordPress persistence. Also clean: `composer validate --strict`, runtime freshness,
  `composer lint`, phpcs, JS 9/9, build-artifact and HTTP smoke guards, the translation template
  with WP-CLI 2.12.0, and `git diff --check`.
- **CI** passed on PHP 8.0, 8.3 and 8.5 for
  [pull request #28](https://github.com/wpgaurav/site-agent/pull/28). The merge tree is identical
  to the tested head `614da5b`.
- No write test of the guard was run on either production site.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.7.zip` | 903222 | `287e43d977006843ce995f831331e50bad23400193d055c382c2a7c5ee6b21c8` |
| `site-agent-companion-1.2.7.zip` | 23336 | `5e68b5ca080af96346df80d07560832d19ff7817b05af0dcdbbabb7286062231` |

The archive has 537 entries (460 files) under a single `site-agent` root and says 1.2.7 in its
header, constant and stable tag.

## Delivery receipt

Published on December 18, 2026 from merge commit `5081bc5` and annotated tag `v1.2.7`.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.7) is
  published, stable and latest. Fresh downloads of both assets matched the local SHA-256, and the
  store, both sites and GitHub serve the same binary.
- **Store.** Snapshot first: the store served 1.2.6 from download 815 with 9 active customer
  activations. The key `site-agent-1.2.7.zip` was uploaded through FluentCart Pro's R2 driver and
  read back as 903,222 bytes with the same SHA-256. One guarded transaction (expected 1.2.6,
  download 815) created download **817**, set `license_settings.version = 1.2.7` and
  `global_update_file = 817`, and prepended the changelog. Download 815 (1.2.6) remains for
  rollback. The server staging copy was removed.
- **Licensed check: 13 of 13** with synthetic license 134: 1.2.7 with `license_status` valid, an
  off-site R2 package that survives `.maintenance`, the exact bytes, a single `site-agent` root
  and version 1.2.7, and no package for an invalid activation. License 134 is disabled again with
  0 activations, and the license-site table matches its pre-check baseline. Customer activations:
  9 before and after. `Updater::PACKAGE_BUCKET_HOST` is unchanged.
- **Unlicensed check:** `get_license_version` with only `item_id` and `current_version=1.2.6`
  returns `new_version` 1.2.7 and no package.
- **Changelog page:** `wp core-support changelog sync site-agent` added 1.2.7;
  https://gauravtiwari.org/changelogs/site-agent/ lists it.
- **gauravtiwari.org and gatilab.com** both ran the stock 1.2.6 files. Each site downloaded the
  GitHub asset, checked its size and SHA-256, and staged it with the plugin folder's existing
  permissions. An atomic folder swap followed, guarded by tree digests, with OPcache invalidated.
  Both web processes load 1.2.7 with `Unblock_Content_Guard` present and settings unchanged. Both
  homepages answer 200, and the MCP route answers 401 with its challenge. The 1.2.6 folders are
  kept at `wp-content/upgrade/site-agent-127-287e43d977/previous` on each site.

**Rollback:** set `license_settings.version` back to 1.2.6 and `global_update_file` back to 815.
For a site, swap the kept `previous` folder back into `wp-content/plugins/site-agent`.
