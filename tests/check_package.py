from pathlib import Path
import json,xml.etree.ElementTree as ET,subprocess
root=Path(__file__).resolve().parents[1]
addon=root/'upload/src/addons/Sbt/Matchday'
for p in (addon/'_data').glob('*.xml'):
    ET.parse(p)
    print('XML OK',p.name)
opts={x.attrib['option_id'] for x in ET.parse(addon/'_data/options.xml').getroot()}
for expected in ['sbtMatchEnabled','sbtMatchThread','sbtMatchFixture','sbtMatchApiKey','sbtMatchAutoNode','sbtMatchAutoPrefix','sbtMatchTeam','sbtMatchSeason','sbtMatchArchiveDays']:
    assert expected in opts,expected
meta=json.loads((addon/'addon.json').read_text())
assert meta['version_string']=='0.2.1 Alpha'
# XF version ids: major*1000000 + minor*10000 + patch*100 + state*10 + n (Alpha=1, Beta=3, RC=5, stable=7)
import re
m=re.fullmatch(r'(\d+)\.(\d+)\.(\d+)(?: (Alpha|Beta|Release Candidate)(?: (\d+))?)?',meta['version_string'])
state={'Alpha':1,'Beta':3,'Release Candidate':5,None:7}[m[4]]
assert meta['version_id']==int(m[1])*1000000+int(m[2])*10000+int(m[3])*100+state*10+int(m[5] or 0),meta['version_id']
for p in (addon/'_data').glob('*.xml'):
    for v in re.findall(r'version_id="(\d+)"',p.read_text()): assert int(v)<=meta['version_id'],(p.name,v)
for p in (root/'upload').rglob('*.php'):
    subprocess.run(['php','-l',str(p)],check=True)
subprocess.run(['node','--check',str(root/'upload/js/sbt/matchday/matchday.js')],check=True)
assert (root/'upload/js/sbt/matchday/matchday.js').read_text().strip() in (root/'demo.html').read_text(), 'demo.html JS is stale: run python3 tests/sync_demo.py'
print('Package static checks passed')
