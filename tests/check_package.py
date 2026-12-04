from pathlib import Path
import json,xml.etree.ElementTree as ET,subprocess
root=Path(__file__).resolve().parents[1]
addon=root/'upload/src/addons/Sbt/Matchday'
for p in (addon/'_data').glob('*.xml'):
    ET.parse(p)
    print('XML OK',p.name)
opts={x.attrib['option_id'] for x in ET.parse(addon/'_data/options.xml').getroot()}
for expected in ['sbtMatchEnabled','sbtMatchThread','sbtMatchFixture','sbtMatchApiKey','sbtMatchAutoNode','sbtMatchAutoPrefix','sbtMatchTeam','sbtMatchSeason','sbtMatchPollSeconds','sbtMatchArchiveDays','sbtMatchStatDays']:
    assert expected in opts,expected
meta=json.loads((addon/'addon.json').read_text())
assert meta['version_string']=='0.4.1 Alpha'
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
subprocess.run(['node','--check',str(root/'upload/js/sbt/ratings/ratings.js')],check=True)
assert (root/'upload/js/sbt/matchday/matchday.js').read_text().strip() in (root/'demo.html').read_text(), 'demo.html JS is stale: run python3 tests/sync_demo.py'
less=next(t.text for t in ET.parse(addon/'_data/templates.xml').getroot().findall('template') if t.attrib['title']=='sbt_matchday.less').strip()
assert less in (root/'demo.html').read_text(), 'demo.html CSS is stale: run python3 tests/sync_demo.py'
defaults={x.attrib['option_id']:x.findtext('default_value') for x in ET.parse(addon/'_data/options.xml').getroot()}
# Preset for Sky Blues Talk (checked live 4 Dec 2026); must still install switched off.
assert defaults['sbtMatchEnabled']=='0' and defaults['sbtMatchApiKey'] in (None,'')
assert (defaults['sbtMatchAutoNode'],defaults['sbtMatchAutoPrefix'],defaults['sbtMatchTeam'],defaults['sbtMatchSeason'],defaults['sbtMatchPollSeconds'])==('7','4','1346','0','5'),defaults
assert defaults['sbtMatchStatDays']=='0',defaults  # provider-data retention is opt-in (PR #5 review)
# The match centre no longer rates players: that's the separate Sbt/Ratings add-on (owner, 4 Dec 2026).
centre=(root/'upload/js/sbt/matchday/matchday.js').read_text()+(addon/'_data/templates.xml').read_text()
assert 'data-tab="ratings"' not in centre and 'postBallot' not in centre, 'ratings code left in the match centre'
assert not list((addon/'Service').glob('Ballot.php')), 'Ballot belongs to Sbt/Ratings'

# Install/upgrade must never drop tables (PR #7 review): only a deliberate uninstall does.
for setup in [addon/'Setup.php',root/'upload/src/addons/Sbt/Ratings/Setup.php']:
    src=setup.read_text(); body=src[src.index('function install'):src.index('function uninstall')]
    assert 'DROP' not in body.upper(),(setup,'install/upgrade drops a table')

# --- Sky Blue Player Ratings (Sbt/Ratings)
ratings=root/'upload/src/addons/Sbt/Ratings'
for p in (ratings/'_data').glob('*.xml'): ET.parse(p); print('XML OK Ratings',p.name)
rmeta=json.loads((ratings/'addon.json').read_text())
assert rmeta['version_string']=='0.1.0 Alpha' and rmeta['version_id']==10010,rmeta
for p in (ratings/'_data').glob('*.xml'):
    for v in re.findall(r'version_id="(\d+)"',p.read_text()): assert int(v)<=rmeta['version_id'],(p.name,v)
rdefaults={x.attrib['option_id']:x.findtext('default_value') for x in ET.parse(ratings/'_data/options.xml').getroot()}
assert (rdefaults['sbtRatingsEnabled'],rdefaults['sbtRatingsNode'],rdefaults['sbtRatingsPrefix'])==('0','7','14'),rdefaults  # installs switched off
assert 'Yann Gboho = Ogbo' in rdefaults['sbtRatingsAliases']
# Independent add-ons: nothing in Sbt/Ratings may need Sbt/Matchday except the guarded bridge call.
for p in ratings.rglob('*.php'):
    for line in p.read_text().splitlines():
        if 'Sbt\\Matchday' in line or 'Sbt\\\\Matchday' in line: assert 'RatingsBridge' in line,(p.name,line)
phrases={x.attrib['title'] for x in ET.parse(ratings/'_data/phrases.xml').getroot()}
for o in rdefaults: assert 'option.'+o in phrases and 'option_explain.'+o in phrases,o
print('Package static checks passed')
