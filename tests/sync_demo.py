"""Copy the add-on's matchday.js into demo.html (the demo embeds it verbatim).
Run after editing the JS; tests/check_package.py fails if they drift."""
from pathlib import Path
import re
root=Path(__file__).resolve().parents[1]
js=(root/'upload/js/sbt/matchday/matchday.js').read_text().strip()
demo=root/'demo.html'
s=demo.read_text()
start=s.index("(function () {\n  'use strict';")
end=s.index("window.SbtMatchday={mount};",start)
end=s.index("})();",end)+len("})();")
demo.write_text(s[:start]+js+s[end:])
print('demo.html synced')
