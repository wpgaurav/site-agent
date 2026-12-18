=== Site Agent ===
Contributors: wpgaurav
Tags: mcp, developer-tools, ai, automation
Requires at least: 6.9
Requires PHP: 8.0
Stable tag: 1.2.7
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect an MCP client directly to WordPress with independently enabled developer tools.

== Description ==

Site Agent provides WordPress context, content, term and media discovery, content and media writes, source inspection, source editing, PHP execution, and foreground WP-CLI commands. Bundled builder skills explain to the connected client how to work with Gutenberg, GenerateBlocks, Elementor, Bricks and Divi layouts, an opt-in Bricks tools group serves Bricks Builder's own abilities (Bricks 2.4+) on the same connection, an opt-in Core Support tools group lets an assistant watch Core Support for new tickets, replies and feature requests, send team alerts and work the roadmap, and opt-in Core Forms and Core Commerce tools groups let it build and edit forms, fields and actions, read entries, and manage Core Commerce products, licenses, orders and client invoices, and an opt-in Core Tables tools group serves Core Tables' own table abilities. It is distributed independently through gauravtiwari.org.

Bundled plugin guides cover Core Forms, Core Commerce, MailerHive, Core Support, FluentCart, GT Extensions for FluentCart, Stackless for WooCommerce and Page Blocks Builder (PBB). Site context reports their installed versions, active state and matching skills. Active plugins can add their own detailed workflows. Reading guidance never enables developer tools or authorizes publishing, payments or customer messages.

Access starts disabled. Open Tools > Site Agent to choose the tool groups, then connect with a dedicated WordPress Application Password. Each password can be limited to some of the enabled groups. Remote requests require HTTPS. Administrators can connect; multisite requires a super administrator. Source/developer tools also respect WordPress's file modification restrictions. The settings page includes connection diagnostics and a Test connection button.

Edits to live posts are staged as autosaves unless a status is passed explicitly. PHP file changes are syntax- and compile-checked, and a change that makes the site fail with a fatal error is reverted.

PHP, executable file editing, and WP-CLI provide full developer access and are not sandboxed. Use developer tools on backed-up development or staging sites. They can change other settings and files even if another tool entry point is disabled.

The upcoming official WordPress MCP Adapter 0.7.0 prerelease is bundled at a reproducible source commit together with PHP MCP Schema 0.2.0. Runtime package versions, source commits, and GPL-compatible licenses are recorded in runtime/manifest.json. Their namespaces and adapter hooks are isolated to avoid conflicts. No Novamira code or dependencies are included.

== Privacy ==

Site Agent has no hosted MCP proxy, telemetry or external AI provider SDK. Your chosen client connects directly to WordPress. Its handling of returned data depends on the client's privacy policy. Developer code/commands can make outbound requests if instructed. GeneratePress AI's support tools, when its tools group is on, query GeneratePress's own support service.

Optional update activation sends the license key, site URL, plugin version, WordPress version and PHP version to the FluentCart store at https://gauravtiwari.org/. Credentials are encrypted with Sodium, stored without autoload and bound to this site. Activated licenses contact the store when WordPress checks for updates. Without a license, WordPress's update check asks the store for the latest version, sending only the product ID and the installed version. Plugin functionality remains available without activation. Privacy policy: https://gauravtiwari.org/privacy-policy/.

An optional history keeps the last 100 tool calls with the time, user ID, tool name, target (post or attachment ID, file path, WP-CLI command name or imported URL host), Application Password name, result status, and duration. It does not store content, code, other arguments, results, IP addresses, or credential secrets. This history is not a tamper-proof security log. Data removal on uninstall is optional.

== Installation ==

1. Upload the complete release ZIP through Plugins > Add New > Upload Plugin.
2. Activate Site Agent. Access remains disabled.
3. Open Tools > Site Agent, choose tools, and save.
4. Create a dedicated WordPress Application Password in your administrator profile.
5. Configure a Streamable HTTP MCP client with the endpoint shown on the settings page and HTTP Basic authentication.

== Frequently Asked Questions ==

= Is Site Agent a Functionalities module? =
No. It is an independent plugin.

= Does Site Agent support OAuth? =
Yes. From 0.4.1 OAuth connections are on by default whenever Site Agent is enabled. Add the endpoint to an OAuth-capable MCP client without credentials. The client opens a WordPress sign-in and consent page, where an administrator approves it and picks its tool groups. Application Passwords in a header or URL keep working.

= Does this version run background commands? =
No. WP-CLI commands run in the foreground with a 20-second limit by default (SITE_AGENT_WP_CLI_TIMEOUT, up to 300 seconds). PHP execution is not sandboxed.

= WP-CLI is installed but reported as unavailable. =
Define SITE_AGENT_WP_CLI in wp-config.php with the full path to the wp executable. Process execution (proc_open) must also be enabled.

= My client cannot connect. =
Open Tools > Site Agent, check Diagnostics, then generate a token and use Test connection. It reports rejected credentials, a server that strips the Authorization header, missing administrator rights and HTTPS detection problems.

= How do I stop access? =
Disable Site Agent or revoke its Application Password. An emergency SITE_AGENT_DISABLED constant in wp-config.php blocks all access, and SITE_AGENT_ALLOW_EXECUTION set to false blocks only source editing, PHP and WP-CLI. Deactivation also disables access until it is explicitly re-enabled, including on every site of a network.

= How do updates work? =
Get the free checkout license from https://gauravtiwari.org/product/site-agent/ and activate it under Tools > Site Agent. New versions show under Dashboard > Updates and on the Plugins screen with or without a license; installing one needs the license. FluentCart supplies automatic updates through protected HTTPS packages. The Update URI protects against unrelated WordPress.org slug matches. Manual release ZIP updates remain available. Licensing never disables the developer tools.

== Changelog ==

= 1.2.7 =
* Fixed: Unblock writes can no longer drop block settings that a block keeps only in the editor. Some plugins, such as FluentCart, register their blocks on the server without every setting the editor saves, so Unblock's server-side save could quietly remove settings like a product grid's page size or filters. Site Agent now refuses any Unblock save or copy that would lose one of those settings, says why, and leaves the post, its revisions and its modified date untouched. Edits that keep them, metadata-only changes and normal block editor saves work as before.

= 1.2.6 =
* Added: Unblock tools. A new opt-in tools group, off by default, serves the abilities Unblock opens to MCP as unblock-read and unblock-write: block trees with block IDs, blocks written as HTML and Twig, CSS, rendered HTML, posts, patterns, templates, custom post types, taxonomies, field groups, global styles, fonts, media, SEO and site settings, with undo. Unblock's own permission checks, content hashes and live-site confirmation still apply.
* Added: While Site Agent serves Unblock, Unblock's "Work with your AI client" panel no longer asks for the MCP Adapter plugin. Its connection settings and OAuth sign-in point at Site Agent's endpoint, and its local WP-CLI mode, which needs the MCP Adapter plugin, is not suggested.
* Changed: Router tools for other plugins' own MCP also accept an action's ability name, such as unblock/get-context, as well as its short and full tool names, so the names a plugin's own instructions use all work.
* Changed: The audit history records template_id as the target of a router call.

= 1.2.5 =
* Added: "Stop Rank Math's MCP sign-in server" under Tools > Access. Rank Math (and WP Rocket) include an MCP sign-in server, on by default, that answers the site's root /.well-known OAuth addresses with its own details. AI apps that look there first, such as Antigravity, found that server instead of Site Agent's and failed to connect. The switch turns it off and rebuilds the site's rewrite rules; Rank Math tools on Site Agent keep working. Diagnostics warns while that server is answering.
* Added: When no other plugin answers the site-root /.well-known/oauth-protected-resource address, Site Agent answers it, with no redirect.
* Added: OAuth clients can register as confidential clients with client_secret_post or client_secret_basic, as cloud-hosted MCP apps often do. They get a secret once, Site Agent stores only a keyed hash, and every client still needs PKCE. Registration ignores optional fields it does not use.
* Changed: An unauthenticated MCP request now points clients to the standard /.well-known/oauth-protected-resource/... address, with realm and scope, wherever WordPress answers at the host root. The REST address keeps working.
* Fixed: Browser-based MCP clients can send MCP-Protocol-Version and Mcp-Session-Id to Site Agent's routes and read WWW-Authenticate and Mcp-Session-Id from them.
* Security: A connection that may not run code (no source editing, PHP or WP-CLI within its OAuth grant or password limits) no longer saves raw scripts or uploads HTML and JavaScript. WordPress's content filter and file type list apply, so content tools can no longer be used to get around the code switches.
* Security: Core Forms tools restore a [stored] secret only when the action's type and destinations (URLs, hosts, recipients, lists) are unchanged, so a stored secret can never be sent to a new address. Everything under a credential key is now hidden, along with passwords, signing keys and bearer values.
* Security: WP-CLI's home directory and the file tools' lock live in a private directory only the site's server user can use, never the shared temp directory, where another account on the server could plant WP-CLI configuration or packages.
* Security: Update downloads come only from gauravtiwari.org or the store's own R2 bucket on its Cloudflare account, and every redirect is checked against those hosts instead of followed anywhere.
* Security: FluentCRM, FluentCart, FluentCommunity and FluentPlayer tools are served only while that plugin's own MCP switch is on.
* Security: The OAuth consent screen says that an application chooses its own name and shows where approval sends access. Registration, token and revocation requests need HTTPS, and a client secret is accepted only in the request body.

= 1.2.4 =
* Changed: New Site Agent versions now show under Dashboard > Updates and on the Plugins screen even without an update license, with a link to activate one. Installing the update still needs the license: without it, the update stops with "Activate your Site Agent license to update" instead of WordPress's "Update package not available", and it is never queued as an automatic update. The version check without a license sends only the product ID and installed version.

= 1.2.3 =
* Fixed: "Not recommended." on the URL authentication switch now shows in red, as on the Application Password card. The switch label's styles had overridden it, and the switch's red dot no longer repeats after it.

= 1.2.2 =
* Fixed: With GeneratePress AI tools on, GeneratePress AI can now use Site Agent's MCP adapter too. Before, turning on another plugin's tools could start the adapter without letting GeneratePress AI register, and its settings screen reported that the MCP Adapter initialized before it could register its server.

= 1.2.1 =
* Changed: "Not recommended." now stands out in red on the URL authentication switch and the Application Password connection card.

= 1.2.0 =
* Changed: Tools > Site Agent is redesigned in the style of Core Support's screens, with sections for Overview, Tools, Connections, Plugins, Activity, and License and updates. The Overview shows the endpoint with per-app connection instructions, status and diagnostics. Each section saves on its own, so saving one never resets another.
* Added: The AI app companion ships inside the plugin. Download it from the Overview: the package points at this site's own endpoint and contains no credentials.
* Added: Router tools for six plugins' own MCP, each behind its own opt-in tools group: FluentCRM, FluentCart, FluentCommunity, FluentPlayer, ACF and Rank Math. Each plugin gets <slug>-read and <slug>-write, with a help action that returns the plugin's own instructions and the input schema of any action, so one connection reaches them all with a short tool list. Actions come from the plugin's own MCP server when it runs on Site Agent's adapter, otherwise from its MCP-public abilities, so the plugin's own MCP switch and permission checks decide what is served.
* Added: Fluent plugins' MCP screens lead with Site Agent's one URL and OAuth sign-in while FluentHub is not active, through FluentHub's published hub filters, and their FluentHub and adapter prompts name Site Agent.
* Added: An Automatic choice for MCP Adapter compatibility: every plugin whose own MCP is switched on gets Site Agent's adapter. Site Agent also defines WP_MCP_VERSION for these plugins and starts early enough for plugins that look for the adapter at plugins_loaded priority 0.
* Added: MCP Adapter compatibility. Plugins that need the official MCP Adapter plugin, such as GeneratePress AI, can run their own MCP servers on Site Agent's bundled adapter instead of a second copy. Only plugins an administrator ticks under Tools > Site Agent are called; the rest never create a server. It runs only while Site Agent is enabled and the MCP Adapter plugin is not active, keeps the adapter's general-purpose default server off, and leaves each plugin's own address, sign-in and permission checks in charge.
* Added: An opt-in GeneratePress AI tools group that serves GeneratePress AI's own abilities on Site Agent's endpoint as generatepress-ai-* tools: GenerateBlocks blueprints, patterns and drafts, Global Styles, design tokens, fonts, menus, forms, overlays, block conditions, site settings, media, staged content edits and GeneratePress support evidence. Only the listed abilities that GeneratePress AI opens to MCP are served, behind the group switch, OAuth consent, per-password limits and the audit history, with input schemas published the way GeneratePress AI publishes them.

= 1.1.0 =
* Added: An opt-in Core Forms tools group (Core Forms 5.1+). An assistant can list, read, create, edit, duplicate, publish and trash forms; build fields from the visual builder's schema with Core Forms' own renderer or edit code-view markup; change settings (field wrapper classes need Core Forms 5.2) and messages; add, edit, remove and reorder actions; rehearse a submission without sending anything; test one action for real; and read and triage entries. Every change goes through Core Forms' REST API with its permission checks, form version checks and revisions.
* Added: Stored secrets in Core Forms actions and settings are shown as [stored] and kept when sent back unchanged, so API keys and signing secrets never reach the assistant.
* Added: An opt-in Core Commerce tools group that serves Core Commerce's own abilities as core-forms-* tools: products, plans, releases, orders, licenses, activations, subscriptions, payment routing and client invoices. Only the listed abilities are served, behind the group switch, OAuth consent, per-password limits and the audit history.
* Added: Bundled core-forms and core-commerce guides, covering fields, file uploads, conditions, actions and data variables, draft publishing, entries, global settings, wp-config.php constants and the REST and WP-CLI fallbacks. Site context reports Core Forms as a plugin workflow.
* Added: An opt-in Core Tables tools group that serves Core Tables' own abilities as core-tables-* tools: find, read, create, edit, publish, embed, export and import tables, and manage revisions, trash, refresh sources and appearance defaults. Core Tables 1.2 registers 11 of these abilities; Core Tables 1.3 adds revisions, trash, refresh sources, appearance defaults, table listing and editing. Core Tables' own AI settings and capability checks still decide what is served.
* Added: OAuth consent offers the new groups when they are on, and Application Passwords can be limited to them.

= 1.0.0 =
* Added: An opt-in Core Support tools group that serves Core Support's own abilities on Site Agent's endpoint as core-support-* tools: checking for new tickets, customer replies and feature requests, reading tickets, sending team alerts and working the roadmap. Only the listed abilities are served, behind the group switch, OAuth consent, per-password limits and the audit history.
* Added: OAuth consent offers "Check Core Support tickets and feature requests, send team alerts and work the roadmap" when the group is on.
* Changed: Successful read-only Core Support checks stay out of the audit history, so a scheduled watch never crowds it. Failed checks and every change are still recorded.
* Updated: The bundled Core Support guide explains the new tools and how an assistant should watch for new activity and message only when something is new.

= 0.5.2 =
* Updated: The bundled GenerateBlocks guide now covers GenerateBlocks 2.5.0 and Pro 2.8.0: inline-only block CSS, site breakpoint presets, the editor Query Loop preview cap, the fixed compiled rule order and the dynamic-tag save rules for the connected account.
* Updated: Its examples carry CSS in the order GenerateBlocks 2.5 compiles, and the guide reads the installed GenerateBlocks and Pro versions from site-context before writing.

= 0.5.1 =
* Fixed: OAuth connections are bound to the approving site, and concurrent token use cannot restore revoked credentials or overwrite a completed refresh.
* Fixed: Partial autosaves preserve omitted fields; registered metadata honors native permissions and schemas; save hooks see final metadata and terms.
* Fixed: File mutations and fatal-change rollbacks preserve concurrent edits, including must-use plugin moves.
* Fixed: Captured output remains valid UTF-8 and preserves JSON object shapes; imported media and new terms retain literal backslashes.
* Fixed: Failed package builds preserve previous ZIPs and checksums; HTTP mutation checks require a verified disposable fixture and recognize all bundled skills.

= 0.5.0 =
* Added: Bundled workflow guides for MailerHive, Core Support, FluentCart, GT Extensions for FluentCart, Stackless for WooCommerce and Page Blocks Builder (PBB).
* Added: site-context reports plugin workflow integrations, installed versions, active state and associated skills. Existing plugin-provided skills continue to supply their detailed commands.
* Updated: MCP server instructions, the settings skills panel and companion guidance direct clients to the matching plugin workflows. All developer operations retain their existing opt-ins.

= 0.4.2 =
* Fixed: OAuth sign-in failed with "Sorry, you are not allowed to access this page" in clients that add their parameters to the authorization address with a second "?", such as Grok. The advertised authorization endpoint is now `/wp-json/site-agent/v1/oauth/authorize`, which has no query string and forwards to the consent screen, and the old consent address repairs such requests.

= 0.4.1 =
* OAuth connections are on by default. Sites that never changed the setting get them as soon as Site Agent is enabled; a site that turned them off keeps its choice.
* Tools → Site Agent leads with connecting through OAuth and moves Application Passwords to a "not recommended" section with a warning. It also warns when OAuth is off, when URL authentication is on, and when Application Passwords made tool calls in the last 30 days.
* site-context reports how the connection authenticated. For an Application Password or an authenticated URL it carries a warning that agents pass on, asking the user to reconnect with OAuth.
* Tools → Site Agent lists the plugins that give agents their own skill (GT Extensions for FluentCart, GT Page Blocks Builder and GT Link Manager) and shows which are active here.
* Fixed: list-skills showed plugin skill descriptions with their YAML quotes.

= 0.4.0 =
* Add opt-in OAuth 2.1 connections for MCP clients that support the MCP authorization specification: protected resource and authorization server metadata under Site Agent's own issuer path, which leaves the site-root discovery documents to other plugins such as Rank Math, dynamic client registration for public clients, PKCE (S256) authorization codes, and a WordPress consent screen where an administrator approves each client and picks its tool groups.
* OAuth clients get one-hour bearer tokens and rotating refresh tokens that end after 30 days without use. Only token hashes are stored, tokens work on the MCP endpoint only, reusing a rotated refresh token ends the connection, and a demoted administrator's connections stop working. Revoke connections in Tools → Site Agent or through the revocation endpoint.
* Unauthenticated MCP requests now answer with a WWW-Authenticate header that points OAuth clients to discovery when OAuth is on.
* Audit history records OAuth calls with the client name.
* Let other plugins add read-only skills to list-skills and get-skill through the site_agent_skills filter. Bundled builder skills cannot be replaced, and only Markdown, JSON and HTML files are served.

= 0.3.0 =
* Bundle read-only builder skills for Gutenberg, GenerateBlocks, Elementor, Bricks and Divi, with list-skills and get-skill tools, active builders in site-context and the storing builder in get-content.
* Add an opt-in Bricks tools group that serves Bricks 2.4+ abilities on Site Agent's endpoint: Bricks' fast-path tools under their own names, bricks-abilities and run-bricks-ability, with per-password limits, audit history and a PHP execution requirement for Bricks' PHP ability.
* Refuse Elementor, Bricks and Divi layout meta in content writes, because raw writes skip each builder's validation and cache refresh.
* Return the text of the user's autosave from get-content on request, and whether it is newer than the post, so staged edits can be verified and chained.
* Refuse to stage edits to templates and template parts, which core cannot autosave by post ID, with a clear error instead of a REST failure.
* Detect Bricks layouts without an editor mode, GenerateBlocks Pro blocks and GenerateBlocks global styles and conditions.
* Fix the documented default page size of list-terms.

= 0.2.0 =
* Revert PHP file writes, moves and deletes that make the site fail with a fatal error, using WordPress's edit-scrape check; compile-check PHP with a matching PHP binary before writing.
* Report PHP and tool errors with their message and line. Reject exit and die, and report wp_die(), indirect exits and fatal errors during PHP execution as tool errors.
* Stage edits to live posts as autosaves unless a status is passed. Require a future date for scheduling. Keep tag-like text and percent sequences in titles.
* Add terms, featured image, slug, publish date and SEO meta to content writes; read posts by URL or slug; list terms; sort listings by modification date.
* Add media import from a URL or base64 data with alt text, and media metadata updates.
* Add create-directory, delete-file and move-file tools and must-use plugin access. Block credential files by name instead of blocking any path containing "config".
* Limit tools per Application Password, record the target and password in the audit history, and audit denied calls.
* Add diagnostics, a browser connection test and an X-Site-Agent-Auth reason header on refused requests.
* Remove URL credentials from the request before dispatch. Reject WP-CLI @aliases. Add SITE_AGENT_WP_CLI, SITE_AGENT_WP_CLI_TIMEOUT, SITE_AGENT_PHP_BINARY and SITE_AGENT_ALLOW_EXECUTION.
* Describe every tool argument and declare output schemas.
* Use WordPress's Update URI hook for updates, cache failed update checks for 15 minutes, keep validated update metadata when the store is unreachable during an upgrade (so gauravtiwari.org can update itself in maintenance mode), and add signed package verification for use once a release key is configured.
* Disable every site on network deactivation and remove MCP sessions and caches on uninstall.

= 0.1.5 =
* Add inline setup instructions for authenticated MCP URLs, including a site-specific example, credential privacy, revocation and client compatibility.

= 0.1.4 =
* Add opt-in MCP endpoint authentication through the auth query parameter using native Application Password validation.
* Add a browser-only copy action for the authenticated endpoint, including safe URL encoding.
* Keep route, administrator, HTTPS and tool permission checks; reject invalid tokens and mark MCP responses private/no-store.

= 0.1.3 =
* Release an optional companion package with WordPress workflow skills and a credential-free MCP connection.
* Correct the companion compatibility manifest to use its included MCP configuration.
* Preserve the existing WordPress runtime and authentication model.

= 0.1.2 =
* Add a browser-only username and Application Password converter to the connection instructions.
* Copy the Base64 token, complete Authorization value or ready-to-use MCP configuration.
* Keep credentials out of submitted settings and clear generated values on edits or navigation.

= 0.1.1 =
* Add free FluentCart license activation, encrypted site-bound credentials, and native automatic updates.
* Refresh protected package URLs before single/bulk upgrades and validate extracted plugin identity.
* Keep all plugin functionality available without an update license.

= 0.1.0 =
* Initial independently implemented WordPress MCP developer plugin.
* Separate opt-ins for content writes, source inspection, source editing, PHP, and WP-CLI.
* Native WordPress authentication, private abilities, strict schemas, and scoped official MCP runtime.
* File conflict and PHP syntax checks, metadata-only audit history, and emergency disable.
