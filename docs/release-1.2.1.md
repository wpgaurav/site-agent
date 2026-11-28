# Site Agent 1.2.1

Prepared and shipped November 28, 2026. Shipped without waiting for GitHub CI, at Gaurav's
request. Local checks ran instead (below).

- **"Not recommended." in red.** On Tools > Site Agent, the URL authentication switch and the
  Connect with an Application Password card now open with "Not recommended." in bold red
  (`#c92a2a`, 5.4:1 contrast on white), so the warning reads before the description. The phrase is
  its own translatable string, and the rest of each description is unchanged.

Nothing else changed from 1.2.0.

## Local validation

Run instead of GitHub CI. On PHP 8.3 against the marked disposable fixture:

- 176 PHPUnit tests passed (1,839 assertions, 8 skips as before);
- the package guard tests and the translation template check passed;
- PHP syntax and WordPress coding standards were clean.

A render of the Tools and Connections tabs printed the red "Not recommended." lead-in on both.

| Local artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.1.zip` | 887826 | `907e9665bc08893b87a3624d87a96a223ada3303410757e2e9cc61405d045523` |
| `site-agent-companion-1.2.1.zip` | 23325 | `1abcf3e541c57864c55c3ca6479f9f5b3560912aca4dee221fc82e542fcdadac` |

The archive has the same 535 entries as 1.2.0 under a single `site-agent` root, and says 1.2.1 in
its header, constant and stable tag.

## Delivery receipt

Published on November 28, 2026 from merge commit `7a3c628` and annotated tag `v1.2.1`, after
[pull request #18](https://github.com/wpgaurav/site-agent/pull/18). It shipped before CI finished;
the PR run `46127165236` and the merge-commit run `46127179444` both passed afterwards.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.1) is
  published with both assets, and fresh downloads matched the local builds.
- **Store.** Uploaded to R2 as `site-agent-1.2.1.zip` through FluentCart Pro's driver and read
  back with the same size and SHA-256. One guarded transaction (expected 1.2.0, download 633)
  created download **634**, set the updater version and file, and prepended the changelog.
  Download 633 remains for rollback.
- **Licensed check: 13 of 13** with release-verification license 134, which was disabled again
  afterwards with 0 activations and no leftover example.net site row. The 7 customer activations
  were unchanged (fingerprint `43fe0c4302e890ad`).
- **gauravtiwari.org** was not moved to 1.2.1; it went from 1.2.0 to 1.2.2.

**Found after release.** On the live Tools tab, the URL authentication lead-in rendered dark with
a second red dot: the switch-label rule out-ranked the red rule. The check above had only looked
for the markup. The Connections card was red. 1.2.3 fixes the Tools tab.
