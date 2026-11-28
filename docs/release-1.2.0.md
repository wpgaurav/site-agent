# Site Agent 1.2.0

Prepared November 28, 2026. Not yet published: GitHub, FluentCart and live installs follow
separately.

Site Agent 1.2.0 lets plugins that ship their own MCP work through Site Agent, and lets plugins
that need the official MCP Adapter plugin find Site Agent's bundled copy instead. It also
redesigns Tools > Site Agent and ships the AI app companion inside the plugin.

- **Redesigned settings screen** in the style of Core Support's admin screens. It has a page
  header, section tabs (Overview, Tools, Connections, Plugins, Activity, License and updates),
  cards, switches and a data grid.
  - The Overview leads with the endpoint, per-app connection instructions, status and
    diagnostics.
  - Settings, adapter choices and password limits save in separate settings groups, so saving
    one section never resets another.
  - Styles and Tabler icons (MIT) load only on this screen and are scoped to `.sa-admin`.
- **The AI app companion ships inside the plugin.** An administrator downloads it from the
  Overview, and the package is built on request with this site's endpoint in place of
  gauravtiwari.org's.
  - It holds the same 10 files as the release companion and no credentials.
  - The download is nonce-checked and administrator-only, and uses PclZip when ZipArchive is
    missing.

- **MCP Adapter compatibility** (`site_agent_adapter_plugins`, empty by default). Plugins that
  look for the official adapter, such as GeneratePress AI, run their own MCP servers on Site
  Agent's adapter.
  - The administrator chooses **Automatic** (every plugin whose own MCP is switched on) or
    ticks individual plugins.
  - `WP\MCP\*` and `WP\McpSchema\*` resolve to the scoped copy, and `WP_MCP_VERSION` is defined.
    Both start at `plugins_loaded` priority -10, so plugins that check at priority 0 find them.
  - `mcp_adapter_init` fires only for allowed plugins' callbacks. The unprefixed per-server
    filters reach their servers and never Site Agent's own. The adapter's default server stays
    off.
  - It runs only while Site Agent is enabled and steps aside when an official adapter is loaded.
- **GeneratePress AI tools** (`generatepress_ai`, off by default) serve the 76 listed
  `generatepress-ai/*` abilities that GeneratePress AI opens to MCP as direct tools.
  - Their input schemas are published through GeneratePress AI's own tool-definition hook, so
    root `anyOf`/`oneOf`/`allOf` never reach clients.
  - Calls are audited with the post or menu as the target.
- **Router tools for six plugins**, each behind its own group (off by default): FluentCRM
  (`fluent_crm`), FluentCart (`fluent_cart`), FluentCommunity (`fluent_community`), FluentPlayer
  (`fluent_player`), ACF (`acf`) and Rank Math (`rank_math`).
  - Each plugin gets `<slug>-read` and `<slug>-write`. The `help` action returns the plugin's
    summary, its own server instructions, an action index, and the input schema of any action.
  - Actions come from the plugin's own MCP server when it runs on Site Agent's adapter (the four
    Fluent plugins), otherwise from its MCP-public abilities (ACF, Rank Math). A plugin whose own
    MCP is off serves nothing.
  - A Fluent plugin whose group is on is allowed on the adapter automatically.
  - Calls are audited as the action's ability with an ID argument as the target. `help` calls
    are not recorded.
- **Fluent plugins' MCP screens** lead with Site Agent while FluentHub is not active.
  - Site Agent answers FluentHub's published `fluent_kit/mcp_hub_state` and
    `fluent_kit/mcp_hub_enable` filters (contract version 1).
  - The screens show Site Agent's endpoint, OAuth sign-in, per-app snippets and which Fluent
    plugins are served. Their FluentHub wording and adapter prompts name Site Agent.
  - "Turn on" switches on Site Agent's Fluent groups, or runs the plugin's own switch handler, for
    an administrator. It never switches Site Agent on, turns anything off or changes OAuth.
- **OAuth consent and Application Password limits** cover the seven new groups. The adapter
  choice is removed on uninstall when data removal is on.

## Checked on gauravtiwari.org before release

These checks ran read-only, from a temporary copy loaded with `--skip-plugins=site-agent` and
in-memory settings. Nothing was installed or saved, and the MCP session list and audit history
were left as they were.

- GeneratePress AI 1.0.0 reported `ready`, with no MCP Adapter problem. Its own
  `/generatepress-ai/mcp` server listed 68 tools.
- With every new group on, Site Agent's endpoint listed 99 tools: its own, the 68 GeneratePress
  AI tools, and six router tools carrying 128 actions.
  - FluentCRM: 28 actions, read from its own server, with its server instructions.
  - ACF: 71 actions, including those for the site's own post types and taxonomies.
  - Rank Math: 29 actions.
  - No tool had root schema combinators.
- FluentCRM's hub state was `ready` at Site Agent's endpoint. FluentCart, FluentCommunity and
  FluentPlayer reported their own MCP switches off, so they weren't served.
- With only GeneratePress AI allowed, FluentCRM's own route stayed at 404.
- Only `help`, tool lists and registration status were called. No plugin action ran.

## Local validation

- **176 PHPUnit tests** passed on PHP 8.3 and 8.5 against the marked disposable fixture, with
  1,839 assertions and 8 skips as before.
  - The new end-to-end cases run WordPress in separate processes. They cover a consumer built
    for the official adapter, the allowlist and Automatic, an official adapter keeping its place,
    a FluentCRM stand-in's own server through router tools, an ACF stand-in from abilities alone,
    and GeneratePress AI schema publishing.
  - `FluentHubTest` covers the hub state, turning on, refusals and the wording.
  - `CompanionTest` checks that every companion file names this site's endpoint, never the
    source site's, and carries no credential. It also checks that the ZIP holds exactly those
    files under one root.
- **Other checks:** Composer strict validation, the regenerated runtime (unchanged), PHP syntax,
  WordPress coding standards, skill validation (13 skills, 99 files, 74 pinned imports), the
  translation template check, the 9 JavaScript tests, and the artifact and HTTP-fixture guard
  tests.
- `tests/http-smoke.py` passed in full against the fixture served over HTTP with every group on.
- **In a browser**, against the same fixture: all six sections rendered at 1440 pixels and at
  375 pixels, with no page-level horizontal scroll.
  - A Tools save returned to the Tools tab with "Settings saved." It stored the change and left
    the adapter choice and password limits alone.
  - The Overview download returned a valid `site-agent-companion-1.2.0.zip`.
- PHP 8.0 runs in CI only; there is no local 8.0 binary.

| Local artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.0.zip` | 887485 | `96acc15341630e7db36fb4702139c39b79f37ce40a5a1122ae40408e36fb6af1` |
| `site-agent-companion-1.2.0.zip` | 23323 | `522d6d200818b34b10dd2680a656307ff1342210391034ac779f7df95077208c` |

The WordPress archive has 535 entries under a single `site-agent` root. That is 1.1.0's 466
plus:

- the seven new classes;
- the admin stylesheet and script;
- 42 icons with their MIT license;
- the companion source (`companion/site-agent/`).

Nothing from 1.1.0 was removed. Its header, constant and stable tag all say 1.2.0, and its 297
PHP files pass lint on PHP 8.3 and 8.5.

## Delivery receipt

Published on November 28, 2026 from merge commit `1060084` and annotated tag `v1.2.0`, after
[pull request #16](https://github.com/wpgaurav/site-agent/pull/16).

**CI.** The merge tree is identical to the tested head `4debae4`. Both the PR run `46123319498`
and the merge-commit run `46123532961` passed all three WordPress jobs, on PHP 8.0, 8.3 and 8.5.
Two earlier runs on the PR failed before any test failed:

- `setup-php` could not download WP-CLI on two runners. The workflow now installs the same
  pinned WP-CLI 2.12.0, checked against its published SHA-512, whenever `wp` is missing.
- The translation template still carried line references from before the companion license
  change. It was regenerated, which also gave the plugin package the checksum above.

**GitHub.** The [GitHub release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.0) is
published and stable, and it is the repository's latest release. Fresh downloads of both assets
matched the local builds byte for byte.

**Store.** FluentCart post 1180328, free variation 131.

- The upload went through FluentCart Pro's R2 driver from the server, so the keys stayed there.
  Before the upload, the object key `site-agent-1.2.0.zip` answered 404. Afterwards the stored
  object read back as 887,485 bytes with the same SHA-256, before any row pointed at it.
- One transaction, guarded by the previous state (1.1.0, download 569):
  - created download **633** (serial 10);
  - set `license_settings.version = 1.2.0` and `global_update_file = 633`;
  - prepended the 1.2.0 changelog.
  Download 569 and `site-agent-1.1.0.zip` remain for rollback.
- R2 reconcile (dry run): both referenced objects were kept. It also reported three older
  objects that no row references (`site-agent-0.5.1.zip`, `site-agent-0.5.2.zip` and
  `site-agent-1.0.0.zip`). They predate this release and were not deleted.
- The server staging copy was removed after verification.

**Licensed check: 13 of 13**, with release-verification license 134 (customer 0, order 0). It was
enabled with a fresh key that never left the server, then activated for a reserved example.net
site; the verifier's newest active activation was confirmed to be license 134's. The checks:

- the store offers 1.2.0 with `license_status` valid;
- the package is an off-site HTTPS R2 address, not the `?fluent-cart=` route;
- the package has the exact bytes, a single `site-agent` root and version 1.2.0;
- an invalid activation gets no package.

Afterwards the activation and the example.net site row were removed, and license 134 was
disabled with a rotated key and 0 activations. The 7 customer activations were unchanged
(fingerprint `43fe0c4302e890ad` before and after).

**gauravtiwari.org** moved from 1.1.0 to 1.2.0 on November 28, 2026, at about 08:15 UTC.

- The live folder held exactly 1.1.0's 397 files, so nothing written at runtime was lost.
- The GitHub asset was staged beside `plugins/` and matched the release SHA-256. All 297 PHP
  files passed PHP 8.3 and 8.5 lint before an atomic folder swap.
- OPcache was then cleared for all 297 files from inside the LiteSpeed PHP 8.5 web process.
- Backup: `~/backups/site-agent-1.1.0-20261128T081332`.
- The settings were kept: the option's hash was the same before and after. The seven new groups
  are off, MCP Adapter compatibility has nothing allowed, and the Fluent hub filters are
  registered.
- Site context answered over the site's OAuth MCP connection and reported Site Agent 1.2.0.
- The redesigned Tools > Site Agent screen rendered on the live site. Its Plugins tab listed
  GeneratePress AI and FluentCRM as waiting for the MCP Adapter.
- This site has no active PHP error log (its WordPress debug log was last written in June), so
  the checks were functional only.

**Not done in this delivery.** WordPress's bulk upgrader was not run under `.maintenance` on
gauravtiwari.org, because that would put the live site in maintenance mode. The verifier confirmed
the package URL is off-site R2, which `.maintenance` cannot block.
