# Site Agent 1.2.2

Shipped November 28, 2026, without waiting for GitHub CI, at Gaurav's request. Local checks ran
instead.

## Fixed

With GeneratePress AI tools on, GeneratePress AI can now use Site Agent's MCP adapter too.

**The bug.** On gauravtiwari.org, the FluentCRM, FluentCart, FluentCommunity and FluentPlayer tools
groups were on. That allowed those four plugins on the adapter, which started the bridge. The
adapter's class names are global, so GeneratePress AI saw an adapter. It was not on the allowlist,
though, so its `mcp_adapter_init` callback was held back. Its settings screen then reported: "The
MCP Adapter initialized before GeneratePress AI could register its server."

**The fix.** `Adapter_Bridge::implied()` allows every plugin whose Site Agent tools group is on:
the Fluent plugins whose own servers Site Agent reads, as before, and now GeneratePress AI
(`GeneratePress_AI::bridged()`). The Plugins tab lists them under "Also allowed while their Site
Agent tools are on".

## Validation

- **Reproduced read-only on gauravtiwari.org**, with the live settings and nothing saved:
  - with live 1.2.0, GeneratePress AI's registration probe returned
    `adapter_initialized_before_registration`;
  - with a temporary copy of the fix, it returned `ready`, with the `generatepress-ai` and
    `fluent-crm` servers registered.
- **Locally, on PHP 8.3** against the marked disposable fixture:
  - 177 PHPUnit tests passed, including a new check that the GeneratePress AI group allows its
    plugin on the adapter and stops allowing it when the group is off;
  - the package guard tests, the translation template check, PHP syntax and WordPress coding
    standards passed.

| Local artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.2.zip` | 888166 | `61774db29cb54f37603dff80137991f4b04994b5b5b65b4d1240617f69b2e1fa` |
| `site-agent-companion-1.2.2.zip` | 23325 | `c03e6ff4a3b5e7c2224c9ee99e4d3b1aec4116344b2ab65a9af949b596a201e1` |

The archive has the same 535 entries as 1.2.0 and 1.2.1 under a single `site-agent` root, and
says 1.2.2 in its header, constant and stable tag.
