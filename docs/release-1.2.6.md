# Site Agent 1.2.6

Shipped December 17, 2026. Site Agent serves Unblock natively, and Unblock's AI client panel leads to Site Agent instead of asking for the MCP Adapter plugin.

## Changes

- **Unblock tools** (`unblock`, off by default): Unblock's MCP-public abilities served through the Router as `unblock-read` and `unblock-write`. Unblock registers no MCP server of its own on Site Agent's adapter, so the actions come from its abilities, like ACF and Rank Math. With Unblock 1.2.0 on gauravtiwari.org: 55 actions, 20 read-only. All 55 convert to tools; tool names match the `unblock-<action>` names Unblock's own instructions use.
- **Unblock's panel** (`Unblock` class): Unblock's "Work with your AI client" panel asks for the MCP Adapter plugin until `mcp-adapter/mcp-adapter.php` is active. While the Unblock group is on, Site Agent answers Unblock's `unblock/admin/localize_script` data for administrators: `mcpAdapter` active with no install button, `mcpConnection` and `mcpOAuth` pointing at Site Agent's endpoint and discovery documents (`OAuth::server_metadata_url()` is new), `isLocal` false because Unblock's local mode runs the MCP Adapter plugin's WP-CLI server. OAuth is offered only on HTTPS or a local environment with Site Agent's OAuth on.
- Router tools accept an action's ability name (`unblock/get-context`) as well as its short and full tool names.
- `template_id` is a router audit target.

Existing OAuth grants carry the groups approved at consent, so a connection made before 1.2.6 does not list `unblock-*` until it is reconnected with "Unblock tools" approved. That is by design.

## Found while building /shop/ with Unblock

Unblock's server-side writes (`post_id` targets) re-serialize the whole post and keep only block attributes the server's block registry declares. FluentCart registers `fluent-cart/products`, `shopapp-product-loop`, `product-image`, `product-title` and `price-range` on the server without the attributes its editor uses (`per_page`, `filters`, `enable_filter`, `inside_product_info` and others), so any Unblock write to a page holding the FluentCart catalog dropped them and the shop filters disappeared. `unblock/copy-post` did the same. The /shop/ draft keeps the catalog in synced pattern 1198297 (`core/block` with `ref`, a registered attribute), which Unblock leaves intact.

## Validation

- Locally on PHP 8.3 against a disposable WordPress 6.9 fixture: PHPUnit 196 tests (2,009 assertions, 8 skipped for Core Forms), including `UnblockTest` and the `unblock` router scenario; phpcs; lint; JS 9/9; build artifacts 11/11; smoke unit; translation template; skills and runtime freshness. CI passed on PHP 8.0, 8.3 and 8.5 on [pull request #26](https://github.com/wpgaurav/site-agent/pull/26).
- On gauravtiwari.org: the panel data answered as above for an administrator; the protected-resource and authorization-server well-known URLs return 200 JSON.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.6.zip` | 900535 | `a03286e892cf807090699905e265ba541b36b1d88abe3cfab43f6c0f5fed3ae2` |
| `site-agent-companion-1.2.6.zip` | 23335 | `0114ab5568b2c28e3e2175c9dacf176faf46253f9778e75dba14b72d78a29b14` |

The archive has 536 entries under a single `site-agent` root and says 1.2.6 in its header, constant and stable tag.

## Delivery receipt

Published on December 17, 2026 from merge commit `89fd215` and annotated tag `v1.2.6`. The merge tree is identical to the tested head.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.6) is published and latest. Fresh downloads of both assets matched the local SHA-256.
- **Store.** `site-agent-1.2.6.zip` was absent from R2 before upload, uploaded through FluentCart Pro's R2 driver and read back with the same bytes and SHA-256. One guarded transaction (expected 1.2.5, download 688) created download **815**, set `license_settings.version = 1.2.6` and `global_update_file = 815`, and prepended the changelog. Every store step ran through Site Agent (`__release-1.2.6/run.py`, adapted from the Core Tables 1.5.2 kit), no SSH.
- **Licensed check: 13 of 13** with synthetic license 134 on a `.test` site. License 134 is disabled again with 0 activations. Customer activations unchanged (9 active).
- **Unlicensed check:** `get_license_version` with `current_version=1.2.5` returns `new_version` 1.2.6 and no package.
- **Changelog page:** Core Support changelog 1184364 synced (23 releases, 1 new); https://gauravtiwari.org/changelogs/site-agent/ lists 1.2.6.
- **Keep-2 trim:** download 663 (1.2.4) and its R2 object deleted after checking no row, permission or public meta used them; its row is kept in option `gt_product_downloads_trim_backup_20261217`. The store keeps 688 (1.2.5) and 815 (1.2.6).
- **gauravtiwari.org** runs 1.2.6, installed before publication from the same ZIP by a two-rename folder swap after the live tree matched the 1.2.5 ZIP file for file (458 files). "Unblock tools" is on.

**Rollback:** set `license_settings.version` back to 1.2.5 and `global_update_file` back to 688, and strip the leading `<h4>1.2.6</h4>` changelog section.
