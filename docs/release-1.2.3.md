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

## Delivery receipt

Published on November 28, 2026 from merge commit `763ff28` and annotated tag `v1.2.3`, after
[pull request #20](https://github.com/wpgaurav/site-agent/pull/20). The merge tree is identical to
the tested head `827a47a`. It shipped before CI finished; the PR run `46128212067` and the
merge-commit run `46128223587` both passed afterwards.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.3) is
  published, stable and the repository's latest. Fresh downloads of both assets matched the local
  builds' SHA-256.
- **Store.** Before the upload, the object key `site-agent-1.2.3.zip` answered 404. It was
  uploaded through FluentCart Pro's R2 driver and read back as 888,253 bytes with the same
  SHA-256. One guarded transaction (expected 1.2.2, download 635) created download **636**, set
  `license_settings.version = 1.2.3` and `global_update_file = 636`, and prepended the changelog.
  Download 635 remains for rollback. The server staging copy was removed.
- **Licensed check: 13 of 13** with license 134: the store offers 1.2.3 with `license_status`
  valid, the package is off-site R2 with the exact bytes, a single `site-agent` root and version
  1.2.3, and an invalid activation gets no package. License 134 was disabled again with 0
  activations and no leftover example.net site row. Customer fingerprint `43fe0c4302e890ad`
  (7 active) unchanged.

**gauravtiwari.org** moved from 1.2.2 to 1.2.3 on November 28, 2026, at about 09:01 UTC.

- The live folder held exactly 1.2.2's 458 files. The GitHub asset matched the release SHA-256,
  and all 297 PHP files passed PHP 8.3 and 8.5 lint before an atomic folder swap.
- Backup: `~/backups/site-agent-1.2.2-20261128T090025`.
- OPcache was cleared for all 297 files from the LiteSpeed PHP 8.5 web process.
- The settings were kept: the option's hash was the same before and after.
- The live Tools tab loads `admin.css?ver=1.2.3`, and its "Not recommended." computes to
  `rgb(201, 42, 42)` with no dot after it. The Connections card still carries its red lead-in.
- GeneratePress AI still reported `ready` and registered, with the `fluent-crm` and
  `generatepress-ai` servers on Site Agent's adapter.
