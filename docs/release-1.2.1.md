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
