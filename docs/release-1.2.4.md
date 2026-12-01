# Site Agent 1.2.4

Shipped December 1, 2026, as one of the "updates without a license" patch releases Gaurav approved
for every licensed product.

## Changed

New Site Agent versions now show under Dashboard > Updates and on the Plugins screen without an
update license.

- **Lookup.** Without credentials, the update check asks the store's `get_license_version` for the
  public release with only `item_id` and `current_version`: no key, site URL or environment. The
  answer is validated like licensed metadata, cached for four hours in
  `site_agent_update_release` (keyed to the installed version), and never carries a package.
- **Entry.** A newer release is listed with an empty package and an `upgrade_notice`: "Activate
  your Site Agent license to update. Add your key under Tools > Site Agent > License and updates."
  A licensed site whose license is invalid gets the same entry; before, it saw no update.
- **Refusal.** `upgrader_pre_download` returns that message as a `WP_Error`, so bulk, single, Ajax
  and WP-CLI updates stop with it instead of WordPress's "Update package not available".
- **Automatic updates** skip the entry (`auto_update_plugin`), the Plugins row links to the
  License and updates tab (`in_plugin_update_message-site-agent/site-agent.php`), and the details
  popup shows the public changelog.

Licensed delivery is unchanged.

## Validation

- **Locally, on PHP 8.3** against the marked disposable fixture: 178 PHPUnit tests passed
  (1,857 assertions, 8 skipped), including a new unlicensed test; phpcs passed on the changed
  classes; the translation template was regenerated. CI passed on PHP 8.0, 8.3 and 8.5.
- **Against the live store**, on a disposable WordPress with the new code lowered to 1.2.0 and no
  license: `wp plugin list` showed 1.2.3 available with no package; Dashboard > Updates showed the
  row with the notice; the Plugins row read "Automatic update is unavailable for this plugin.
  Activate your Site Agent license to update." with the link to `tab=license`;
  `wp plugin update site-agent` and the Ajax `update-plugin` action both stopped with the message
  and the plugin files were unchanged; `auto_update_plugin` returned false; the details popup
  showed the store changelog.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| `site-agent-1.2.4.zip` | 889626 | `69d9ad0408ea246d319c5de4148faa14ffc34fcda6fa94ca605bd00cf9ccecd7` |
| `site-agent-companion-1.2.4.zip` | 23325 | `7e67f9a16727b39660d1094d4d6922b53c602a1ded53ec79617a66916000950f` |

The archive has the same 535 entries as 1.2.0 through 1.2.3 under a single `site-agent` root, and
says 1.2.4 in its header, constant and stable tag.

## Delivery receipt

Published on December 1, 2026 from merge commit `2110fa7` and annotated tag `v1.2.4`, after
[pull request #22](https://github.com/wpgaurav/site-agent/pull/22) passed CI. The merge tree is
identical to the tested head.

- **GitHub.** The [release](https://github.com/wpgaurav/site-agent/releases/tag/v1.2.4) is
  published, stable and latest. Fresh downloads of both assets matched the local SHA-256.
- **Store.** The key `site-agent-1.2.4.zip` answered 404 before upload. It was uploaded through
  FluentCart Pro's R2 driver and read back as 889,626 bytes with the same SHA-256. One guarded
  transaction (expected 1.2.3, download 636) created download **663**, set
  `license_settings.version = 1.2.4` and `global_update_file = 663`, and prepended the changelog.
  Download 636 (1.2.3) remains for rollback. The server staging copy was removed.
- **Licensed check: 13 of 13** with synthetic license 134 on a `.test` site: 1.2.4 with
  `license_status` valid, an off-site R2 package with the exact bytes, a single `site-agent` root and
  version 1.2.4, and no package for an invalid activation. License 134 is disabled again with 0
  activations, and its `.test` site row (192) was deleted. The other customer activations were
  unchanged (7 active).
- **Unlicensed check:** `get_license_version` with only `item_id` and `current_version=1.2.3`
  returns `new_version` 1.2.4, `license_status` invalid and an empty package.
- **Changelog page:** `wp core-support changelog sync site-agent` picked up 1.2.4 from
  `readme.txt`; https://gauravtiwari.org/changelogs/site-agent/ lists it.
- **R2:** the reconcile dry run found every Site Agent object referenced.

gauravtiwari.org still runs 1.2.3; installing 1.2.4 there was not part of this release.

**Rollback:** set `license_settings.version` back to 1.2.3 and `global_update_file` back to 636.
