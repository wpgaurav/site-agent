# Site Agent Product Page

The current page source is `product-content.html`, refreshed for Site Agent 1.0.0 on October 31, 2026. It contains all 10 page-owned PBB sections, including the existing seller section, checkout links and client setup guides.

Run `python3 site/build-product-page.py` from the repository root to validate the source and prepare `product-page-payload.json`. The script does not write to WordPress. Use an authenticated native autosave and hash-guarded update for publication.

The setup presented on this page uses OAuth. Legacy application-password, Basic-header and authenticated-URL instructions are intentionally absent. This page edit does not disable legacy authentication in the plugin or change site settings.

The hero and setup section use Gaurav's supplied Cursor OAuth approval screenshot, with a close view of the consent panel and a link to the original full-size image. The original PNG is retained in `assets/site-agent-cursor-oauth-approval-original.png` and the WordPress media library; its pixels, text and selected permissions were not changed. Framing is CSS only. Captions make clear that the selected permissions are an example, and the screenshot is included in the product gallery.

The per-client permission and tool-switch illustrations remain labeled as illustrations, use example data and make no live changes. They inherit the page's light/dark palette. The original tool-call examples remain available under “Explore the Tool Calls.”

Working sources and visual checks are retained in the writing-system workspace under `__work/2026-10-31-site-agent-1-0/` and `__work/site-agent-frame/mockups_v1.py` / `update_v1.py`. The old launch HTML files are historical; do not redeploy their application-password setup copy.

Commerce fields, the free offer, checkout variation 131, product slug, featured media and update-package configuration are outside this content payload and remain preserved.
