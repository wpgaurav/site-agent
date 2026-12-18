# Site Agent

![Site Agent for WordPress](site/assets/site-agent-social-centered-1200x630.png)

[Get Site Agent](https://gauravtiwari.org/product/site-agent/) · [Releases](https://github.com/wpgaurav/site-agent/releases) · [Security](SECURITY.md)

Site Agent connects an MCP client directly to WordPress. It provides site context, content and media discovery, content writes, plugin and theme source inspection, source editing, PHP execution, and foreground WP-CLI commands.

Site Agent is free and open source. The complete release ZIP and a free automatic-update license are available from [gauravtiwari.org](https://gauravtiwari.org/product/site-agent/). It runs independently of Functionalities. This repository is the public source; install the release ZIP, which includes the official scoped MCP runtime.

## Companion Package

The current source builds `site-agent-companion-1.2.7.zip` from `companion/site-agent/`. It supplies the approved icon, a credential-free MCP connection and a WordPress workflow skill for compatible ChatGPT/Codex hosts. The skill covers site inspection, raw-content audits, draft preparation, hash-checked edits and enabled developer tools.

Since 1.2.0 the companion also ships inside the plugin. Under Tools → Site Agent → Overview, an administrator downloads a copy for their own site: `Companion` packages `companion/site-agent/` on request and replaces the source endpoint (`https://gauravtiwari.org/wp-json/site-agent/v1/mcp`) with the site's own in every JSON and Markdown file. The download is nonce-checked and administrator-only, and like the release asset it contains no credentials.

This companion archive is separate from the WordPress installable ZIP and contains no credentials. With OAuth connections on (0.4.0+), an OAuth-capable host signs in through WordPress and needs nothing else. Otherwise, authentication is configured privately through the host with a WordPress Application Password in a Basic Authorization header or an explicitly enabled authenticated URL. ChatGPT web compatibility with credential-bearing URLs has not been verified.

Build and validate the companion with `python3 bin/build-companion.py`. Never include credentials in its manifests or archive.

## Requirements and Installation

- WordPress 6.9 or newer; PHP 8.0 or newer.
- HTTPS for remote connections; HTTP is accepted only with `WP_ENVIRONMENT_TYPE=local`.
- Administrator access, or super administrator access on multisite.
- An MCP client with Streamable HTTP and an HTTP Basic Authorization header, or a compatible Application Password bridge.
- WP-CLI in `/usr/local/bin/wp`, `/usr/bin/wp`, or `/opt/homebrew/bin/wp`, and `proc_open`, for the WP-CLI tool only.

Upload the complete ZIP through Plugins → Add New → Upload Plugin. Open Tools → Site Agent. Enable access and select each tool group. Create a dedicated WordPress Application Password in the administrator's profile. Use the endpoint and connection template shown on the settings page.

The settings page includes a browser-only credential converter. Enter your WordPress username and a dedicated Application Password, then copy the Base64 token, complete Authorization value or MCP configuration. Spaced passwords and UTF-8 usernames are supported. Inputs have no form names and are not submitted or stored by Site Agent. Clear credentials after copying; generated values are also cleared when you edit the inputs or navigate away. Your system clipboard retains what you copy until you replace it.

The usual endpoint is `/wp-json/site-agent/v1/mcp`. Sites with plain permalinks use the equivalent `?rest_route=/site-agent/v1/mcp` URL shown in the settings. Encode `username:application-password` as Base64 and pass it in `Authorization: Basic …`. Base64 is not encryption; remote transport requires HTTPS.

The settings page includes an inline guide with setup steps, a site-specific URL example, credential privacy and revocation instructions. For clients without custom headers, enable **URL authentication** in Tools → Site Agent, save, and use **Copy authenticated endpoint** in the converter. The format is `/wp-json/site-agent/v1/mcp?auth=BASE64_VALUE`; the converter percent-encodes the value and preserves existing query parameters on plain-permalink sites. Standard and URL-safe Base64 are accepted. The value must decode to `username:application-password`; an account password is rejected. Each request validates the Application Password through WordPress and rechecks administrator and enabled-tool permissions. Revoking that password stops URL access, including existing MCP sessions.

URL authentication is off by default and applies only to the Site Agent MCP route. It accepts query credentials, not credentials inside tool arguments. Invalid supplied tokens fail closed, including when another identity was authenticated. MCP responses are marked private/no-store. HTTPS remains required remotely. Credentials in URLs may be recorded in browser history, proxy/server logs or client configuration; Base64 is reversible. Use a dedicated, revocable Application Password and keep the complete URL private. The client must support the MCP transport/protocol and preserve the query on each request; this is not a guarantee of compatibility with every client.

All access and write/execution tool groups are off on installation. Deactivation also disables access. Revoke access by disabling Site Agent or deleting the dedicated Application Password. An emergency stop is available in `wp-config.php`:

```php
define( 'SITE_AGENT_DISABLED', true );
```

## Tools

| Tool | Opt-in group | Behavior |
| --- | --- | --- |
| `site-agent-site-context` | Enable Site Agent | WordPress/PHP versions, plugins, theme, active page builders, plugin workflow integrations and their versions/state, REST post types and taxonomies, tools available to this connection |
| `site-agent-list-content` | Enable Site Agent | Search and paginate accessible content, most recently modified first |
| `site-agent-get-content` | Enable Site Agent | Read by ID, URL or slug: raw content, terms, featured image, SEO meta, the user's autosave (and its text on request), the builder that stores the layout, content hash |
| `site-agent-list-terms` | Enable Site Agent | Find categories, tags and other taxonomy terms |
| `site-agent-list-media` | Enable Site Agent | Existing media URLs, MIME types, dimensions, and alt text |
| `site-agent-list-skills` | Enable Site Agent | Bundled builder and plugin skills, active state, installed versions, plugin-provided skills and files |
| `site-agent-get-skill` | Enable Site Agent | Read a builder or plugin skill's SKILL.md, references, patterns or examples |
| `site-agent-save-content` | Content writes | Create drafts or update posts, terms, featured image, slug, schedule and SEO meta through core APIs |
| `site-agent-upload-media` | Content writes | Import a public URL or base64 file into the media library with alt text |
| `site-agent-update-media` | Content writes | Set media title, alt text, caption and description |
| `site-agent-list-files` | Source inspection | Browse plugin, theme and must-use plugin directories |
| `site-agent-read-file` | Source inspection | Read UTF-8 source with a SHA-256 hash |
| `site-agent-write-file` | Source editing | Compare current hash, check PHP, lock, write, then load the site and revert fatal changes |
| `site-agent-create-directory` | Source editing | Create directories and missing parents |
| `site-agent-delete-file` | Source editing | Delete a hash-matched file or an empty directory |
| `site-agent-move-file` | Source editing | Rename a hash-matched file to a new path |
| `site-agent-execute-php` | PHP execution | Run PHP inside the loaded WordPress request |
| `site-agent-run-wp-cli` | WP-CLI execution | Run argument-array commands on this installation |
| `site-agent-bricks-abilities` | Bricks tools | List Bricks' own abilities, or describe one with its schemas |
| `site-agent-run-bricks-ability` | Bricks tools | Run a Bricks ability with its parameters |
| `bricks-*` | Bricks tools | Bricks' fast-path abilities, served under Bricks' own tool names |
| `core-support-*` | Core Support tools | Core Support's own abilities: new tickets, replies and feature requests since a cursor, tickets, team alerts and the roadmap |
| `site-agent-core-forms-overview` | Core Forms tools | Core Forms version, modules, action types with their default settings, field types, default form settings and messages, global settings (secrets hidden) and active wp-config.php constants |
| `site-agent-core-forms-list-forms` / `-get-form` | Core Forms tools | Forms with shortcode, actions and entry counts; one form's draft definition with its fingerprint, fields, markup, settings, actions and messages |
| `site-agent-core-forms-save-form` | Core Forms tools | Create a form or change it under its fingerprint: fields rendered by Core Forms' own renderer and saved with their schema, or code-view markup; title, slug, settings and messages |
| `site-agent-core-forms-save-actions` | Core Forms tools | Replace the ordered action list; unchanged actions kept by reference, stored secrets kept as `[stored]`, mapped field names checked by Core Forms |
| `site-agent-core-forms-rehearse` / `-test-action` | Core Forms tools | Plan a submission without storing or sending anything; run one action for real with sample answers |
| `site-agent-core-forms-publish-form` / `-duplicate-form` / `-trash-form` | Core Forms tools | Draft publishing (start, publish, discard), Core Forms' own duplicate, and moving a form to the trash |
| `site-agent-core-forms-list-submissions` / `-get-submission` / `-update-submission` | Core Forms tools | Read entries and set their status or spam flag |
| `core-forms-*` | Core Commerce tools | Core Commerce's own abilities: products, plans, releases, orders, licenses, activations, subscriptions, payment routing and client invoices |
| `core-tables-*` | Core Tables tools | Core Tables' own abilities: find, read, create, edit, publish, embed, export and import tables, plus revisions, trash, refresh sources and appearance defaults with Core Tables 1.3 or later |
| `generatepress-ai-*` | GeneratePress AI tools | GeneratePress AI's own abilities: the GenerateBlocks build contract, blueprints, patterns and drafts, Global Styles, design tokens, fonts, menus, forms, overlays, block conditions, site settings, media, staged content edits and GeneratePress support evidence |

Every tool argument has a schema description, and every tool declares an output schema. Errors report the underlying message and line, because the caller already controls the failing code.

Content creates default to drafts. Updates require `expected_content_sha256`; omitted fields are preserved. Edits to a published, private or scheduled post are saved as the user's autosave (shown in the editor for review) unless the call passes `status`; `get-content` returns the autosave's text with `autosave_content` and flags whether it is newer than the post, so clients can verify a staged edit and build the next one on it. Templates and template parts cannot be staged and need an explicit `status`. Publishing and scheduling always require an explicit status, and `future` needs a future `date_gmt`. Titles are stored as plain text without stripping tag-like text or percent sequences. Terms accept IDs or names (missing names are created). Meta writes are limited to Rank Math or Yoast SEO fields when those plugins are active, single scalar meta registered with `show_in_rest`, and keys added through the `site_agent_post_meta_keys` filter. Elementor, Bricks and Divi layout meta (`_elementor_*`, `_bricks_*`, `_et_*`) is excluded even when registered for REST, because a raw write skips the builder's validation and cache refresh; the builder skills describe the safe routes, and the filter can still add a key deliberately. Core save hooks, revisions, and the author's HTML filtering apply. Content hashes detect intervening changes before a save; they are not a database transaction or a replacement for backups.

Media imports use `wp_safe_remote_get()` (no private or loopback hosts) within WordPress's upload size limit, or base64 data up to 10 MiB, and pass through core's file type checks.

File tools operate only under `wp-content/plugins`, `wp-content/themes`, and `wp-content/mu-plugins`. Hidden (dot) paths, symlinks, and credential files such as `wp-config*.php`, `auth.json`, `credentials.json`, `secrets.*`, service-account JSON, and key files are blocked; the `site_agent_file_blocked` filter can block more. Ordinary files such as `tailwind.config.js` remain accessible. Source files may still contain sensitive data, so source inspection is an explicit opt-in. Source editing cannot rewrite Site Agent's own files. File content is bounded to 256 KiB. Writes, moves and deletes require the current `expected_sha256` (or `new` for a new file and `directory` for an empty directory). The file's current hash is checked under an exclusive lock.

PHP changes pass three checks. The tokenizer catches syntax errors; a matching PHP command-line binary (`SITE_AGENT_PHP_BINARY`, or one found automatically) catches compile errors such as redeclared functions; then, after the write, Site Agent loads the front end, an admin request, and the MCP route with WordPress's own edit-scrape mechanism, as the core plugin editor does, and reverts the change if it causes a fatal error. Must-use plugins load before WordPress starts scraping, so for `mu-plugins/` a server error counts as fatal. If the site cannot be reached, the change is kept and the result reports `health: unverified`. The `site_agent_health_check` and `site_agent_health_check_urls` filters control this check. None of this is a transactional deployment or proof that a change works.

PHP code is limited to 64 KiB. Output and JSON return values are each limited to 64 KiB. PHP runs in the WordPress process and is **not sandboxed**. Code containing `exit` or `die` is rejected, `wp_die()` becomes a tool error, and an early end of the request (for example a fatal error or `exit()` reached indirectly) is reported to the client as a tool error and recorded in the audit history. Infinite loops, memory exhaustion, or changes to output buffers can still disrupt the request. Use it on backed-up development or staging sites. PHP execution, executable file editing, and WP-CLI can each alter other settings or files; the switches control entry points, not isolation boundaries.

WP-CLI runs without a shell, on the current WordPress installation, and as the authenticated user. Identity, connection, bootstrap and `@alias` arguments are rejected. Commands have a 20-second foreground limit by default (`SITE_AGENT_WP_CLI_TIMEOUT` or the `site_agent_wp_cli_timeout` filter, up to 300); stdout/stderr are capped at 64 KiB each. The executable is found in common locations or set with `SITE_AGENT_WP_CLI`. The process inherits the server environment with a `PATH` that includes PHP and a `HOME`, so the WP-CLI phar works under PHP-FPM. Server-disabled functions and missing WP-CLI return a clear availability error. Detached jobs, descendants created by a command, and arbitrary PHP are not contained by this foreground timeout.

`DISALLOW_FILE_EDIT` and `DISALLOW_FILE_MODS` block source inspection, source editing, PHP execution, and WP-CLI entry points. Setting `SITE_AGENT_ALLOW_EXECUTION` to `false` in `wp-config.php` blocks source editing, PHP execution and WP-CLI on that site while leaving content tools and source inspection available. Each Application Password can be limited to a subset of the enabled tool groups under Tools → Site Agent; limited passwords do not see other tools in `tools/list`. Every ability checks authenticated administration rights, its group setting and the password's limit again at execution time. Abilities remain private to the Site Agent server, with no public exposure through the default adapter or core REST ability routes.

The settings page shows diagnostics for HTTPS detection (including proxies that hide HTTPS), Application Password availability, WP-CLI, PHP compile checks and symlinked folders. Its Test connection button calls the MCP endpoint from the browser with the generated token, without cookies, and names the likely cause of a failure. Refused MCP requests carry an `X-Site-Agent-Auth` header with a coarse reason such as `unauthenticated` or `https_required`.

## Builder and Plugin Skills

Site Agent bundles thirteen read-only skills under `skills/`: Gutenberg, GenerateBlocks, Elementor, Bricks, Divi, Core Forms, Core Commerce, MailerHive, Core Support, FluentCart, GT Extensions for FluentCart, Stackless for WooCommerce and Page Blocks Builder (PBB). An MCP client reads them with `site-agent-list-skills` and `site-agent-get-skill`; they need only the base Enable Site Agent switch and contain no site data. The builder guides explain layout storage and verification. Plugin guides explain their records, native agent APIs or REST/CLI routes, module dependencies and verification.

`site-context.integrations` reports the seven plugin workflows separately from `builders`, including plugin file, version, active/installed/missing state and associated skills. Guides remain available when a plugin is missing or inactive; a listed skill does not grant API access. PHP and WP-CLI workflows still require their respective opt-ins and connection permissions. The guides preserve native validation and distinguish drafts, publication, payment operations and customer messages. No new execution entry point or automatically enabled group is added.

Active plugins can supply more specific skills: GT Extensions provides `gtfc-store`, `gtfc-invoice` and `gtfc-quote`; Stackless provides corresponding `stackless-*` skills when its modules allow them; PBB provides `gt-page-blocks`. Read these for the installed version's detailed commands. The bundled guides use different names so these registrations continue to work. See [the integration source and verification notes](docs/plugin-workflows.md).

`site-agent-site-context` lists the active builders, and `site-agent-get-content` reports a post's `builder`: `gutenberg`, `generateblocks`, `elementor`, `bricks`, `divi` or `classic`. Bricks counts when its editor mode is `bricks`, or when it has layout data and the mode is not `wordpress` (how Bricks itself decides). GenerateBlocks counts for its free and Pro blocks and for its own `gblocks_*` records such as global styles. Elementor, Bricks and Divi 4 keep the visible layout outside the block markup that `save-content` writes. Their skills either produce paste or import files for the builder's own interface or, when the user asks for a direct change, use the opt-in PHP or WP-CLI tools with a snapshot, a hash check and a read-back. Because PHP code and return values are limited to 64 KiB, the skills read outlines and single elements and send element-level patches instead of whole layouts. Skills are guidance for the client, not a safety layer; the tool groups and their limits still decide what a connection can do.

The Bricks and GenerateBlocks skills are adapted from the author's [bricks-skills](https://github.com/wpgaurav/bricks-skills) and [generateblocks-skills](https://github.com/wpgaurav/generateblocks-skills) repositories, and the Gutenberg block reference from [WordPress-skills](https://github.com/wpgaurav/WordPress-skills). `skills/sources.json` pins each source commit and the SHA-256 of every imported file. `python3 bin/sync-skills.py` validates the bundled skills offline, and `--pull` re-imports the pinned files.

## Core Forms and Core Commerce

**Core Forms tools** (`core_forms`, off by default) need Core Forms 5.1 or later (field wrapper classes need 5.2). They call Core Forms' own `cf/v1` REST routes inside the request as the signed-in administrator, so Core Forms' capability and form-scope checks, fingerprint conflicts, locks, sanitizing, revisions and field-mapping validation all apply. Site Agent adds what an assistant can't do safely by hand: it renders a field list into markup with Core Forms' own renderer (the multi-step renderer for stepped layouts) and saves both together, as the visual builder does; it saves messages under the same version lock; it refuses new or edited actions whose type isn't registered; it gives new actions a stable `_cf_action_id`; and it never returns stored secrets. Any setting whose key names a secret, token, password or API key is shown as `[stored]`, and sending `[stored]` back keeps the stored value. Trashing keeps a form's entries; there is no permanent-delete or entry-delete tool. Successful calls are audited with `form N` or `entry N` as the target.

**Core Commerce tools** (`core_commerce`, off by default) serve Core Commerce's own abilities, registered by Core Forms' Licensing and Client Invoices modules in the `core-forms-commerce` category, as `core-forms-*` tools. Only the 42 abilities listed in `Core_Commerce::SERVED` are served, so a later ability or one another plugin registers under the prefix never reaches a connection that approved the group. Core Commerce keeps its own permission checks, and each call is audited with the record ID only.

The `core-forms` and `core-commerce` skills explain both workflows, wp-config.php constants (`CORE_FORMS_*`, `GT_TURNSTILE_*`, `CORE_FORMS_LICENSE_KEY`), and the REST and WP-CLI fallbacks for connections without these groups.

## Core Tables

**Core Tables tools** (`core_tables`, off by default) serve Core Tables' own abilities, registered in the `core-tables` category, as `core-tables-*` tools. Only the abilities listed in `Core_Tables::SERVED` are served, and only those Core Tables itself opens to MCP: its AI settings (MCP read, and write for changes) still decide exposure, and its capability and ownership checks still run. Names a given Core Tables version doesn't register are simply not served. Core Tables registers its own `core-tables` skill through `site_agent_skills`; Site Agent bundles none for it. Calls are audited with `table N` as the target.

## GeneratePress AI

**GeneratePress AI tools** (`generatepress_ai`, off by default) serve GeneratePress AI's own abilities, registered in the `generatepress-ai` category, as `generatepress-ai-*` tools on Site Agent's endpoint, so one connection reaches both. Only the abilities listed in `GeneratePress_AI::SERVED` are served, and only those GeneratePress AI marks public for MCP; it registers none without its license and GenerateBlocks, and theme-specific ones only with GeneratePress and GP Premium. GeneratePress AI's capability, rate and approval checks still run: new pages and posts are drafts, and edits to existing content are staged previews that apply through `generatepress-ai-apply-staged-change` only with the preview token and `approved: true`. Site Agent builds the tool definitions inside GeneratePress AI's own hook, so input schemas reach clients without root `anyOf`/`oneOf`/`allOf`, which the Claude API rejects. Calls are audited with the post or menu as the target. Its support tools query GeneratePress's own support service.

## MCP Adapter Compatibility

Some plugins need the official MCP Adapter plugin: they look for `WP\MCP\Core\McpAdapter`, sometimes `WP_MCP_VERSION`, and register servers on `mcp_adapter_init`. Site Agent bundles the same adapter under `SiteAgent\Vendor\WP\MCP` with `site_agent_mcp_adapter_*` hooks, so by default they don't see it. Under Tools → Site Agent → MCP Adapter compatibility, an administrator chooses which plugins may run their own servers on Site Agent's adapter (stored in `site_agent_adapter_plugins`): **Automatic**, every plugin whose own MCP is switched on (a plugin asks for the adapter only then), or only the ticked ones. A plugin whose Site Agent tools group is on is also allowed: Site Agent reads a Fluent plugin's own server, and GeneratePress AI then sees an adapter it can register on, never one that started without it (see [Other plugins' own MCP](#other-plugins-own-mcp)). With at least one allowed, Site Agent enabled and no official adapter loaded, Site Agent:

- resolves each `WP\MCP\*` and `WP\McpSchema\*` class to its scoped copy on first use, and defines `WP_MCP_VERSION`, starting at `plugins_loaded` priority -10 so plugins that check at priority 0 find it;
- fires `mcp_adapter_init` with its adapter after removing every callback that isn't from a ticked plugin, so other plugins never create a server;
- passes the per-server filters (`mcp_adapter_tools_list`, `mcp_adapter_pre_tool_call`, `mcp_adapter_tool_call_result` and the resource, prompt and initialize ones) to the servers those plugins create, never to Site Agent's own server;
- keeps the adapter's general-purpose default server (`mcp-adapter-execute-ability`) off.

Each bridged server keeps its plugin's own route, sign-in and permission checks. Site Agent's tool groups, connection limits and audit history don't apply to it. When the MCP Adapter plugin, or a plugin that bundles it, is loaded, that copy stays in charge and Site Agent keeps its own. Callbacks are matched to plugins by the file that defines them, so must-use plugins and themes can't be ticked.

## Other plugins' own MCP

Seven plugins get two router tools each on Site Agent's endpoint, behind their own tools group (off by default): `fluent-crm-read`/`-write` (`fluent_crm`), `fluent-cart-*` (`fluent_cart`), `fluent-community-*` (`fluent_community`), `fluent-player-*` (`fluent_player`), `acf-*` (`acf`), `rank-math-*` (`rank_math`) and `unblock-*` (`unblock`). One connection reaches them all with a short tool list: on gauravtiwari.org the first six plugins' tools carry 128 actions, and Unblock 1.2.0 adds 55.

- **Their MCP, not a copy.** Actions come from the plugin's own MCP server when it runs on Site Agent's adapter: its tool list, instructions and per-tool filters (FluentCRM, FluentCart, FluentCommunity and FluentPlayer each run one). Otherwise they come from the plugin's abilities marked public for MCP (ACF, Rank Math, Unblock). A plugin whose own MCP switch is off serves nothing, and each action's own permission check runs. Because the set follows the plugin's own MCP, it isn't a fixed list like the direct groups'.
- **Read and write apart.** Read-only actions are on `<slug>-read`, the rest on `<slug>-write`, with matching annotations. A write action sent to the read tool is refused with the tool to use.
- **Two-step discovery.** `{"action": "help"}` returns the plugin's summary, its own server instructions and one line per action; `{"action": "help", "arguments": {"actions": ["get-contact"]}}` (or `["all"]`) returns full descriptions and input schemas. An action runs as `{"action": "get-contact", "arguments": {...}}`; the full tool name and the ability name (`fluent-crm/get-contact`) also work, and arguments sent as a JSON string are read. Input placed beside `action` is refused rather than run with defaults.
- **Unblock's panel.** While the Unblock tools group is on, Site Agent answers Unblock's `unblock/admin/localize_script` data for administrators: the MCP Adapter plugin counts as present, so Unblock's "Work with your AI client" panel shows no install prompt, and its connection settings and OAuth sign-in use Site Agent's endpoint and discovery documents. The site is not reported as local, because Unblock's local mode runs the MCP Adapter plugin's own WP-CLI server.
- **Unblock's saves keep editor-only block settings.** Unblock serializes posts on the server, where a block's PHP registration may declare fewer attributes than its editor saves (FluentCart's product blocks, for example). While an `unblock-write` action runs, `Unblock_Content_Guard` compares each post being saved with its stored content and refuses the save, before WordPress writes anything, if any block loses an attribute the server registry does not declare; `copy-post` checks its source first. The call returns `site_agent_unblock_unsafe_content`, even if Unblock ignored the failed save. Synced pattern references are not expanded, and nothing outside an Unblock write is hooked.
- **Audit.** Calls are recorded as the action's ability (`fluent-crm/add-contact`) with an ID argument as the target; `help` calls are not recorded.

### Fluent plugins' MCP screens

Each Fluent plugin's MCP settings screen leads with "FluentHub", the one-URL hub its makers publish. The screens read it only through FluentHub's documented filters (`fluent_kit/mcp_hub_state` and `fluent_kit/mcp_hub_enable`, contract version 1). While FluentHub isn't active, Site Agent answers them, so the screens show Site Agent's endpoint, OAuth sign-in and per-app connection snippets, report which Fluent plugins are served, and name Site Agent where they named FluentHub. Their "install an MCP adapter" prompts point to Tools → Site Agent instead. "Turn on" on a Fluent screen switches on Site Agent's Fluent tools groups, or runs that plugin's own MCP switch handler, for an administrator. It never switches Site Agent itself on, never turns anything off and never changes OAuth. When FluentHub is active, it stays the hub.

## Bricks Abilities

Bricks 2.4 and later register their own builder abilities with the WordPress Abilities API (about 165 on Bricks 2.4.2) when AI/MCP is enabled in Bricks > Settings > AI, and add a fast path of about a dozen to the official MCP Adapter's default server. Site Agent serves the same abilities on its own endpoint, so one connection covers Site Agent's tools and Bricks', under Site Agent's access model:

- **Opt-in.** The Bricks tools group is off by default and available only while Bricks reports its abilities active. It can be limited per Application Password like any other group.
- **Same names.** Bricks' fast-path tools keep their names (`bricks-get-design-context`, `bricks-commit-agent-file` and so on, as returned by Bricks' `bricks/abilities/named_tools` list), plus `bricks-start-here`, so Bricks' own guidance applies unchanged. `site-agent-bricks-abilities` lists or describes the rest, and `site-agent-run-bricks-ability` runs them with the same `ability_name` and `parameters` that Bricks' guidance passes to `mcp-adapter-execute-ability`. The server instructions say so.
- **Bricks stays in charge of Bricks.** Its master switch, per-ability deny-list, `manage_options` and builder permission checks, input schemas and save pipeline all apply. A Bricks permission refusal reaches the client with Bricks' reason and data.
- **Code stays opt-in twice.** `bricks/execute-php` is never a direct tool, and `run-bricks-ability` refuses it unless the connection also has Site Agent's PHP execution group; Bricks then applies its own `BRICKS_ENABLE_PHP_ABILITIES` and Execute code gates.
- **Audit.** Dispatcher calls and direct Bricks tool calls are recorded with the ability name and post ID. A call that Bricks' own permission check refuses ends inside the adapter before Site Agent's hook and is not recorded.

The official MCP Adapter plugin and Bricks' own entries on its default server are unaffected; Site Agent's adapter is a separate, scoped copy with its own endpoint.

## Runtime Provenance

All Site Agent application code was written independently. No Novamira source, assets, build scripts, or dependencies are included.

The only bundled third-party runtime packages are the official [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) and [WordPress PHP MCP Schema](https://github.com/WordPress/php-mcp-schema), both GPL-2.0-or-later. The adapter is the upcoming **0.7.0 prerelease**, pinned by `composer.lock` to commit `ef6492880f0be9ec501881700a25a18f11953758`. PHP MCP Schema is version 0.2.0. These are not claims that adapter 0.7.0 is released.

`bin/build-runtime.php` copies only those packages' runtime PHP and licenses. It changes their namespaces, adapter-owned hooks/constants, and CLI command name so the bundled adapter can coexist with the canonical plugin. It preserves native WordPress functions/classes and upstream copyright notices. `runtime/manifest.json` records package sources, commits, versions, and licenses. The scoped adapter disables its default discovery server; Site Agent registers a dedicated server with explicitly selected abilities. Future upstream changes may require changes to the scoping procedure.

## Privacy and Updates

Site Agent has no hosted MCP proxy, telemetry or AI provider SDK. Requests go between the configured client and the site. What the client does with tool results is governed by that client/provider's policy. Developer tools can intentionally make outbound requests when instructed to do so.

The optional audit history stores the last 100 calls in a non-autoloaded WordPress option: UTC time, user ID, tool name, target, Application Password name and transport (header, URL or session), result with error code, and elapsed milliseconds. Targets identify what was touched: a post or attachment ID, a file path, the first WP-CLI command words, or the host of an imported URL. Authenticated calls refused by a switch or password limit are recorded as denied. It does not store content, code, other arguments, output, IP addresses, or credential secrets. Concurrent calls may overwrite audit rows; this history is an operational aid, not a tamper-proof security log. Clearing data on uninstall is opt-in.

The `Update URI` header prevents an unrelated WordPress.org plugin with a matching slug from replacing Site Agent. Version 0.1.1 adds native WordPress updates through FluentCart product 1180328 on gauravtiwari.org. Complete the free checkout, then activate its update license under Tools → Site Agent. The license controls automatic update delivery only; every tool remains available without activation.

License activation explicitly sends the key, site URL, plugin version, WordPress version and PHP version to the store. Activated licenses contact the store when WordPress checks updates. License keys and activation hashes are encrypted with Sodium, stored without autoload and bound to the site's home URL. Cloned sites and salt changes require their own activation. Failed connection/deactivation requests preserve credentials. The store's [privacy policy](https://gauravtiwari.org/privacy-policy/) applies to that service.

Update metadata is cached for three hours and partitioned by site, credentials and plugin version. A fresh protected URL is fetched before both single and bulk downloads. Packages require HTTPS on the store or its FluentCart R2 host, and their extracted name/version must match the offered Site Agent release. Invalid licenses never receive a package, and older versions are not offered as updates. Without a license, the update check looks up the public release with only the product ID and installed version (cached for four hours), so new versions still show under Dashboard > Updates and on the Plugins screen with an empty package and a note to activate the license; the upgrader stops with that note instead of WordPress's "Update package not available", and automatic updates skip it. Manual release ZIP updates remain available. See [Security and Access](#security-and-access) for the trust model.

Background WP-CLI jobs, an AI chat UI and a recoverable PHP sandbox are outside this version.

## OAuth connections

Version 0.4.0 added OAuth 2.1 following the MCP authorization specification, and from 0.4.1 **OAuth connections** are on by default whenever Site Agent is enabled (a site that turned them off keeps that choice). It is the recommended way to connect: add the endpoint to an OAuth-capable client with no credentials. Application Passwords keep working, but Tools → Site Agent warns about them, and `site-context` returns a `connection` warning that agents pass on whenever a call uses one.

- An unauthenticated MCP request answers 401 with `WWW-Authenticate: Bearer realm="site-agent", resource_metadata="https://example.com/.well-known/oauth-protected-resource/wp-json/site-agent/v1/mcp", scope="site-agent"`. Without pretty permalinks, or on a site below the host root, `resource_metadata` names the REST copy at `…/wp-json/site-agent/v1/oauth/protected-resource` instead, which keeps working everywhere.
- Protected resource metadata (RFC 9728) and authorization server metadata (RFC 8414) are served through REST and at the path-inserted well-known URLs, `/.well-known/oauth-protected-resource/wp-json/site-agent/v1/mcp` and `/.well-known/oauth-authorization-server/wp-json/site-agent/v1/oauth`, plus the OpenID Connect forms, including `/wp-json/site-agent/v1/oauth/.well-known/openid-configuration`. The issuer is `…/wp-json/site-agent/v1/oauth`, so Site Agent never takes over the site-root discovery documents that another plugin's OAuth server may serve (Rank Math's MCP server does). Site Agent answers the root `/.well-known/oauth-protected-resource`, which MCP clients try last, only when no other plugin's route claimed it; it never answers the root `/.well-known/oauth-authorization-server`.
- Rank Math (and WP Rocket) bundle wp-media's MCP OAuth server, on by default, which answers the site-root `/.well-known/oauth-protected-resource` and `/.well-known/oauth-authorization-server` addresses (after a trailing-slash redirect) for its own server. Tools > Access > "Stop Rank Math's MCP sign-in server" turns it off through the library's `wpmedia_mcp_oauth_server_enabled` filter and rebuilds rewrite rules when the choice changes, and again on deactivation. Diagnostics warns while that server answers. Rank Math tools on Site Agent do not use it.
- The MCP and OAuth routes let browsers send `MCP-Protocol-Version`, `Mcp-Session-Id` and `Last-Event-ID`, and read `WWW-Authenticate`, `Mcp-Session-Id` and `MCP-Protocol-Version`.
- Clients register through RFC 7591 dynamic client registration as public clients (`token_endpoint_auth_method` `none`, the default when omitted) or as confidential clients (`client_secret_post` or `client_secret_basic`), which receive a `client_secret` once and must present it at the token and revocation endpoints. Only a keyed hash of the secret is stored, and every client still needs PKCE. Unknown optional metadata is ignored. Redirect URIs must use HTTPS, an HTTP loopback address, or a private-use scheme.
- The authorization endpoint is a consent screen in wp-admin. An administrator signs in, sees the client and its return address, picks which enabled tool groups it may use, and allows or denies it. PKCE with S256 is required, codes are single-use and last ten minutes, and the response carries `iss` (RFC 9207).
- Access tokens last one hour and refresh tokens rotate, ending after 30 days without use. Only HMAC hashes are stored, in the approving user's meta. Tokens authenticate only the MCP route. Reusing a rotated refresh token ends the connection. Tokens stop working when OAuth is turned off, Site Agent is disabled, or the approving account loses administrator rights.
- Approved groups narrow access like per-password limits; Site Agent's switches and wp-config.php constants still apply. Audit history shows `via: oauth` and the client name.
- Revoke a connection in Tools → Site Agent or through the RFC 7009 revocation endpoint. Uninstalling always removes OAuth clients and connections.

## Skills from other plugins

Plugins can add read-only skills to `list-skills` and `get-skill` with the `site_agent_skills` filter:

```php
add_filter( 'site_agent_skills', function ( $skills ) {
	$skills['my-plugin-workflow'] = array( 'directory' => __DIR__ . '/skills/workflow', 'plugin' => 'My Plugin', 'version' => '1.2.0' );
	return $skills;
} );
```

Names use lowercase letters, numbers and hyphens, and cannot replace the bundled builder or plugin skills. The directory must contain `SKILL.md`. Only Markdown, JSON and HTML files up to 64 KiB are served, through the same path checks as bundled skills. At most 20 registered skills are listed.

## Security and Access

All access starts disabled. Developer tools run with server privileges, so use trusted clients and backups on development or staging sites. Read [SECURITY.md](SECURITY.md) for permission checks, emergency revocation, update trust and private vulnerability reporting.

- A connection that may not run code (no source editing, PHP or WP-CLI group that is on and within its OAuth grant or password limits) loses `unfiltered_html` and `unfiltered_upload` for the request, so content and media tools go through WordPress's content filter and file type list.
- Core Forms tools restore a `[stored]` secret only for an action whose type and destination settings are unchanged.
- WP-CLI's `HOME` (when PHP gives none) and the file tools' lock use a salt-named directory under the temp directory that only the server user can use; it is checked for ownership and mode 0700.
- Update downloads refuse any hop, including redirects, outside the update hosts.

## Development

```sh
composer install
composer runtime
composer lint
vendor/bin/phpcs
SITE_AGENT_WP_DIR=/path/to/disposable/wordpress vendor/bin/phpunit
python3 bin/sync-skills.py
bash bin/build.sh
```

Tests refuse to load an installation without a `.site-agent-test-install` marker. Never place that marker on a real site. HTTP smoke tests also verify that the authenticated server reports the same fixture path and marker hash before any mutation. Integration tests modify disposable options, users, posts, and fixture files. The build uses a runtime allowlist and excludes tests, development dependencies, Composer metadata, docs, and screenshots. Both package builders validate temporary ZIPs and checksums before replacing existing artifacts and restore the previous pair if publication fails. Ship `dist/site-agent-1.2.5.zip`, not a GitHub source archive.

## License and Contributions

Site Agent is GPL-2.0-or-later. Original upstream runtime notices and complete licenses are included. See [LICENSE](LICENSE), [runtime provenance](docs/PROVENANCE.md) and [CONTRIBUTING.md](CONTRIBUTING.md). No Novamira application code, assets, scripts or dependencies are included.
