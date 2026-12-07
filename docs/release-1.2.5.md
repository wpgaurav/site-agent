# Site Agent 1.2.5

Shipped December 6, 2026. Stricter MCP OAuth clients such as Antigravity failed on gauravtiwari.org
while Claude and ChatGPT worked; this release fixes that and the medium findings of a security audit.

## Why Antigravity failed

- Rank Math 1.0.283 bundles wp-media's MCP OAuth server (also in WP Rocket), on by default. It wires
  itself whenever `WP\MCP\Core\McpAdapter` exists, which Site Agent's adapter bridge supplies, and
  answers the site-root `/.well-known/oauth-protected-resource` and `oauth-authorization-server`
  (after a 301 to the trailing-slash form) for an MCP route that was not registered. Clients that
  probe the root found that server, not Site Agent's.
- Site Agent's 401 pointed `resource_metadata` at a REST URL, not the RFC 9728 well-known URL.
- Registration accepted only public clients, and CORS did not expose `WWW-Authenticate` or
  `Mcp-Session-Id` or allow `MCP-Protocol-Version`.

## Changes

- **Stop Rank Math's MCP sign-in server** (Tools > Access, off by default) turns that server off
  through the library's `wpmedia_mcp_oauth_server_enabled` filter and rebuilds rewrite rules when
  the choice changes and on deactivation. Diagnostics warns while it answers.
- The root protected-resource document is answered by Site Agent only when no other route claimed
  it (`pre_handle_404`, no content found). The root authorization-server document is never Site
  Agent's.
- The 401 challenge is `Bearer realm="site-agent", resource_metadata="…/.well-known/oauth-protected-resource/wp-json/site-agent/v1/mcp", scope="site-agent"`
  where WordPress answers at the host root (rewritten permalinks, not `/index.php/`, home at the
  root); the REST copy otherwise.
- Confidential clients (`client_secret_post`, `client_secret_basic`) with a once-shown secret and a
  keyed hash; PKCE still required; Basic credentials on token and revocation are not Application
  Password logins; a client that identifies itself revokes only its own tokens.
- CORS on Site Agent routes allows `MCP-Protocol-Version`, `Mcp-Session-Id`, `Last-Event-ID` and
  exposes `WWW-Authenticate`, `Mcp-Session-Id`, `MCP-Protocol-Version`.
- CI installs the pinned, checksum-verified WP-CLI 2.12.0 always: setup-php had moved to 3.0.1,
  whose make-pot output differs from the committed template.

## Security audit

A read-only audit of the whole plugin (auth core reviewed directly; execution and files, content
and media, partner bridges, admin and updater by four independent reviewers) found no critical or
high issues. Fixed here (medium):

1. Connections that may not run code lose `unfiltered_html` and `unfiltered_upload` for the request
   (`Permissions::restrict_markup()`), so content and media tools cannot store scripts or HTML
   uploads that run as a viewing administrator.
2. Core Forms restores a `[stored]` secret only when the action's type and destination settings are
   unchanged (`Core_Forms::restore_secrets()`); everything under a credential key is redacted.
3. WP-CLI's fallback `HOME` and the file lock use `Process::private_dir()`: a salt-named, 0700,
   owner-checked directory instead of the shared temp directory.
4. Update packages are pinned to gauravtiwari.org and the store's bucket
   `gauravtiwari-org-fluentcart.a6f90b6ea3dd1ee17fbca66a01108b5c.r2.cloudflarestorage.com`, and
   `Updater::fetch_package()` re-checks every redirect.
5. Fluent fallback abilities are served only while the plugin's own MCP switch is on.
6. The consent screen warns that clients name themselves and shows where approval sends access;
   registration, token and revocation require HTTPS; a client secret is read only from the body.

Open (low or needing a decision): package signing (`Updater::PUBLIC_KEY` is empty; needs a key
Gaurav generates), registration-cap exhaustion, audit-log flushing by refused calls and its
unlocked rewrite, audit targets for numeric-string IDs, Test connection sending the Application
Password in a URL when URL auth is on, multisite uninstall leaving a subsite enabled, the Bricks
dispatcher ignoring `mcp.public`, server identity by ID string, the cached PHP binary path, and
residual DNS-rebinding risk in media import.

## Validation

- **Locally, on PHP 8.3** against a disposable WordPress 7.1.5 fixture: 192 PHPUnit tests passed
  (1,978 assertions, 8 skipped for Core Forms), with and without Rank Math 1.0.283 active and under
  pretty and plain permalinks; phpcs clean on `includes/`; JS 9/9; build-artifact 11/11; smoke unit
  17/17; translation template check. CI passed on PHP 8.0, 8.3 and 8.5.
- **End to end on the fixture with Rank Math 1.0.283:** switch off reproduced production (301,
  Rank Math metadata); switch on served Site Agent's root document with 200 and no redirect and 404
  for the root authorization-server document and `/oauth/authorize`.
- **On gauravtiwari.org** (test build installed at Gaurav's request before release, then the
  release ZIP): the 401 challenge, the advertised well-known URL (200), the three token
  authentication methods, CORS, and, with the switch on, Site Agent's root document (200, no
  redirect) with Rank Math's root addresses at 404.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.5.zip` | 897779 | `8520195a7ab834ed0a5a194a1eb392d0baa0a82cfbcdae5ed218572626bf4dea` |
| `site-agent-companion-1.2.5.zip` | 23326 | `7a1731e6ef283db8384acf020dc632b0b032d38d813af8e4099246e22879503d` |

The archive has 535 entries under a single `site-agent` root and says 1.2.5 in its header,
constant and stable tag.

## Delivery receipt

Published on December 6, 2026 from merge commit `71f7307` and annotated tag `v1.2.5`, after
[pull request #24](https://github.com/wpgaurav/site-agent/pull/24) passed CI. The merge tree is
identical to the tested head `04b0de3`.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.5) is
  published, stable and latest. Fresh downloads of both assets matched the local SHA-256.
- **Store.** The key `site-agent-1.2.5.zip` answered 404 before upload, and FluentCart's signed URL
  host equals `Updater::PACKAGE_BUCKET_HOST`. It was uploaded through FluentCart Pro's R2 driver and
  read back as 897,779 bytes with the same SHA-256. One guarded transaction (expected 1.2.4,
  download 663) created download **688**, set `license_settings.version = 1.2.5` and
  `global_update_file = 688`, and prepended the changelog. Download 663 (1.2.4) remains for
  rollback. The server staging copy was removed.
- **Licensed check: 13 of 13** with synthetic license 134 on a `.test` site: 1.2.5 with
  `license_status` valid, an off-site R2 package with the exact bytes, a single `site-agent` root
  and version 1.2.5, and no package for an invalid activation. Also: Site Agent 1.2.5 accepts the
  live package host; the store answered 503 under `.maintenance` while `Updater::fetch_package()`
  downloaded the exact package; `.maintenance` was removed. License 134 is disabled again with 0
  activations and its `.test` site row deleted. Customer activations unchanged (7 active, same
  fingerprint before and after).
- **Unlicensed check:** `get_license_version` with only `item_id` and `current_version=1.2.4`
  returns `new_version` 1.2.5 and no package.
- **Changelog page:** `wp core-support changelog sync site-agent` picked up 1.2.5;
  https://gauravtiwari.org/changelogs/site-agent/ lists it.
- **R2:** the reconcile dry run found every Site Agent object referenced (1.2.0 to 1.2.5).
- **gauravtiwari.org** runs 1.2.5; its 458 installed files match the release ZIP. The 1.2.4 backup
  is `~/backups/site-agent-1.2.4-20261206T162621`. "Stop Rank Math's MCP sign-in server" is on.

**Rollback:** set `license_settings.version` back to 1.2.4 and `global_update_file` back to 663.
