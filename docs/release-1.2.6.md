# Site Agent 1.2.6

Shipped December 17, 2026. Site Agent serves Unblock's own abilities, so an AI client builds and
edits pages with Unblock through the same Site Agent connection.

## Changes

- **Unblock tools.** A new opt-in tools group, `unblock`, is off by default. It serves the
  abilities Unblock opens to MCP as `unblock-read` and `unblock-write`: block trees with block IDs,
  blocks written as HTML and Twig, CSS, rendered HTML, posts, patterns, templates, custom post
  types, taxonomies, field groups, global styles, fonts, media, SEO and site settings, with undo.
  Unblock's own permission checks, content hashes and live-site confirmation still apply. With
  Unblock 1.2.0 that is 55 actions, 20 of them read-only.
- **Unblock's AI client panel.** While Site Agent serves Unblock, the panel no longer asks for the
  MCP Adapter plugin. Its connection settings and OAuth sign-in point at Site Agent's endpoint,
  and its local WP-CLI mode, which needs the MCP Adapter plugin, is not suggested.
- **Router names.** Router tools for other plugins' own MCP also accept an action's ability name,
  such as `unblock/get-context`, as well as its short and full tool names.
- **Audit.** The audit history records `template_id` as the target of a router call.

Existing OAuth connections keep the tool groups they were approved for. Reconnect and approve
"Unblock tools" to use them.

## Validation

CI passed on PHP 8.0, 8.3 and 8.5 for
[pull request #26](https://github.com/wpgaurav/site-agent/pull/26) (commits `f3bbfec` and
`1ba0d3b`). The merge tree is identical to the tested head `1ba0d3b`.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.6.zip` | 900535 | `a03286e892cf807090699905e265ba541b36b1d88abe3cfab43f6c0f5fed3ae2` |
| `site-agent-companion-1.2.6.zip` | 23335 | `0114ab5568b2c28e3e2175c9dacf176faf46253f9778e75dba14b72d78a29b14` |

The archive has 536 entries under a single `site-agent` root.

## Delivery receipt

Published on December 17, 2026 from merge commit `89fd215` and annotated tag `v1.2.6`.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.6) is
  published, stable and latest. Both assets, downloaded again on December 18, matched the
  SHA-256 values above.
- **Store.** Snapshot first: the store served 1.2.5 from download 688, from bucket
  `gauravtiwari-org-fluentcart`, with 9 active customer activations. The key `site-agent-1.2.6.zip`
  was uploaded through FluentCart Pro's R2 driver and read back with the same size and SHA-256.
  One guarded transaction created download **815**, set `license_settings.version = 1.2.6` and
  `global_update_file = 815`, and prepended the changelog. Download 688 (1.2.5) remains for
  rollback.
- **Licensed check: 13 of 13** with synthetic license 134: 1.2.6 with `license_status` valid, an
  off-site R2 package that survives `.maintenance`, the exact bytes, a single `site-agent` root
  and version 1.2.6, and no package for an invalid activation. License 134 was restored to its
  previous state.
- **Installs.** No install record was kept for this release. On December 18, before the 1.2.7
  update, the installed files on gauravtiwari.org (459) and gatilab.com (459) both matched the
  1.2.6 release ZIP exactly.

**Rollback:** set `license_settings.version` back to 1.2.5 and `global_update_file` back to 688.
