# Site Agent 1.2.0

Prepared November 28, 2026. Not yet published: GitHub, FluentCart and live installs follow
separately.

Site Agent 1.2.0 lets plugins that ship their own MCP work through Site Agent, and lets plugins
that need the official MCP Adapter plugin find Site Agent's bundled copy instead.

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

- **173 PHPUnit tests** passed on PHP 8.3 and 8.5 against the marked disposable fixture, with
  1,784 assertions and 8 skips as before.
  - The new end-to-end cases run WordPress in separate processes. They cover a consumer built
    for the official adapter, the allowlist and Automatic, an official adapter keeping its place,
    a FluentCRM stand-in's own server through router tools, an ACF stand-in from abilities alone,
    and GeneratePress AI schema publishing.
  - `FluentHubTest` covers the hub state, turning on, refusals and the wording.
- **Other checks:** Composer strict validation, the regenerated runtime (unchanged), PHP syntax,
  WordPress coding standards, skill validation (13 skills, 99 files, 74 pinned imports), the
  translation template check, the 9 JavaScript tests, and the artifact and HTTP-fixture guard
  tests.
- `tests/http-smoke.py` passed in full against the fixture served over HTTP with every group on.
- PHP 8.0 runs in CI only; there is no local 8.0 binary.

| Local artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.0.zip` | 833154 | `a8d6e299f20f4d2229bda19f8b7335abb7f3ed4a5dd1f37e786a58e603d1c73a` |
| `site-agent-companion-1.2.0.zip` | 23323 | `522d6d200818b34b10dd2680a656307ff1342210391034ac779f7df95077208c` |

The WordPress archive has 470 entries under a single `site-agent` root. That is 1.1.0's 466
plus the four new classes, and nothing else changed in the list. Its header, constant and stable
tag all say 1.2.0, and its 294 PHP files pass lint on PHP 8.3 and 8.5.

## Delivery receipt

Pending.
