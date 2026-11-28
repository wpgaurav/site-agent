# Site Agent 1.2.3

Shipped November 28, 2026, without waiting for GitHub CI, at Gaurav's request. Local checks ran
instead.

## Fixed

"Not recommended." on the URL authentication switch now shows in red, as on the Application
Password card.

**The bug.** 1.2.1 wrapped the words in `<strong class="sa-not-recommended">`. On the Tools tab
that element sits inside the switch's text, where two switch-label rules also matched it:

- `.sa-switch-text strong` (specificity 0,1,1) set the label's dark ink color, which beat
  `.sa-not-recommended` (0,1,0);
- `.sa-switch.is-danger .sa-switch-text strong::after` added the switch's red dot after it, so
  the dot showed twice.

On gauravtiwari.org's 1.2.2 Tools tab, the words were bold and dark, followed by a red dot. The
Connections card subtitle was not affected.

**The fix.** The two switch-label rules now match only the label (`.sa-switch-text > strong`),
and the red rule is scoped as `.sa-admin .sa-not-recommended`.

## Validation

- **In a browser**, from the Tools and Connections tabs rendered by the fixture with this
  stylesheet:
  - both "Not recommended." lead-ins compute to `rgb(201, 42, 42)` at weight 600, with no dot
    after them;
  - the four danger switch labels keep their red dot and dark ink.
- **Locally, on PHP 8.3** against the marked disposable fixture:
  - 177 PHPUnit tests passed (1,843 assertions, 8 skipped);
  - the package guard tests, the translation template check, PHP syntax and WordPress coding
    standards passed.

| Local artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.3.zip` | 888253 | `759d9956ec28eab9bd6cae738dde8c054c50ea999ad3fa4dd71dd7306e1d27ef` |
| `site-agent-companion-1.2.3.zip` | 23325 | `e672bb916e8fbf1af9e7e0d5119a8c386c6f46d8d4a933f91b8facc0134cc4d1` |

The archive has the same 535 entries as 1.2.0 through 1.2.2 under a single `site-agent` root, and
says 1.2.3 in its header, constant and stable tag.
