#!/usr/bin/env python3
"""Validate the canonical product page and prepare a content-only update payload."""
from pathlib import Path
import hashlib,json,re
ROOT=Path(__file__).resolve().parent
content=(ROOT/'product-content.html').read_text()
blocks=[json.loads(m[1]) for m in re.finditer(r'<!-- wp:gt-page-block/page-block (\{.*?\}) /-->',content,re.S)]
assert len(blocks)==10
assert 'Version 1.0.0' in content
assert not re.search(r'Application Password|per-password|BASE64_TOKEN|Authorization:\s*Basic|\?auth=',content,re.I)
assert sum(b.get('content','').count('item_id=131') for b in blocks)>=3
assert sum(b.get('content','').count('class="gsa-ui') for b in blocks)>0
excerpt='Site Agent 1.0.0 connects your AI client to WordPress through OAuth, with content and developer tools, optional Core Support workflows, staged edits and PHP rollback.'
(ROOT/'product-page-payload.json').write_text(json.dumps({'content':content,'excerpt':excerpt},ensure_ascii=False,indent=2))
print(json.dumps({'post_id':1180328,'post_type':'fluent-products','version':'1.0.0','sha256':hashlib.sha256(content.encode()).hexdigest(),'blocks':len(blocks),'checkout_variation':131,'writes_to_wordpress':False}))
