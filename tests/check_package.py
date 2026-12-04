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
assert json.loads((addon/'addon.json').read_text())['version_string']=='0.2.0 Alpha'
for p in (root/'upload').rglob('*.php'):
    subprocess.run(['php','-l',str(p)],check=True)
subprocess.run(['node','--check',str(root/'upload/js/sbt/matchday/matchday.js')],check=True)
print('Package static checks passed')
