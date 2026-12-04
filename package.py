"""Build one XenForo installer zip per add-on: SkyBlueMatchday-<version>.zip and SkyBluePlayerRatings-<version>.zip.
Each holds only its own files (upload/src/addons/Sbt/<Id>/ and upload/js/sbt/<id>/) and its own hashes.json."""
from pathlib import Path
import hashlib,json,zipfile,sys
root=Path(__file__).resolve().parent
upload=root/'upload'
ADDONS={'Matchday':'SkyBlueMatchday','Ratings':'SkyBluePlayerRatings'}

def build(name,label):
    addon=upload/f'src/addons/Sbt/{name}'
    hashes=addon/'hashes.json'
    files=sorted(p for d in (addon,upload/f'js/sbt/{name.lower()}') for p in d.rglob('*') if p.is_file() and p!=hashes)
    hashes.write_text(json.dumps({p.relative_to(upload).as_posix():hashlib.sha256(p.read_bytes()).hexdigest() for p in files},indent=2)+'\n')
    version=json.loads((addon/'addon.json').read_text())['version_string'].lower().replace(' ','-')
    output=root/f'{label}-{version}.zip'
    with zipfile.ZipFile(output,'w',zipfile.ZIP_DEFLATED) as z:
        for p in files+[hashes]: z.write(p,p.relative_to(root))
        z.write(root/'README.md','README.md')
    with zipfile.ZipFile(output) as z:
        assert z.testzip() is None
        names=z.namelist()
        assert not [n for n in names if n.startswith('upload/') and f'/Sbt/{name}/' not in n and f'/sbt/{name.lower()}/' not in n], 'another add-on leaked into '+output.name
        for n,h in json.loads(z.read(f'upload/src/addons/Sbt/{name}/hashes.json')).items():
            assert hashlib.sha256(z.read('upload/'+n)).hexdigest()==h
    print(output)

for name,label in ADDONS.items():
    if len(sys.argv)<2 or name in sys.argv[1:]: build(name,label)
