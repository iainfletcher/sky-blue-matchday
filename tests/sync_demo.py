"""Copy the add-on's matchday.js and sbt_matchday.less into demo.html.
Run after editing the JS or CSS; tests/check_package.py fails if they drift."""
from pathlib import Path
import xml.etree.ElementTree as ET

root = Path(__file__).resolve().parents[1]
js = (root / 'upload/js/sbt/matchday/matchday.js').read_text().strip()
templates = ET.fromstring((root / 'upload/src/addons/Sbt/Matchday/_data/templates.xml').read_text())
less = next(t.text for t in templates.findall('template') if t.attrib['title'] == 'sbt_matchday.less').strip()

demo = root / 'demo.html'
s = demo.read_text()

# Sync CSS (everything from `.sbt-md {` up to `</style>`)
css_start = s.index('.sbt-md {')
css_end = s.index('</style>', css_start)
s = s[:css_start] + less + '\n' + s[css_end:]

# Sync JS
js_start = s.index("(function () {\n  'use strict';")
js_end = s.index("window.SbtMatchday={mount};", js_start)
js_end = s.index("})();", js_end) + len("})();")
s = s[:js_start] + js + s[js_end:]

demo.write_text(s)
print('demo.html synced (CSS + JS)')
