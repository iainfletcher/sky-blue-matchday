from pathlib import Path
import hashlib,json,zipfile
root=Path(__file__).resolve().parent
upload=root/'upload'
addon=upload/'src/addons/Sbt/Matchday'
hashes=addon/'hashes.json'
files=sorted(p for p in upload.rglob('*') if p.is_file() and p!=hashes)
hashes.write_text(json.dumps({str(p.relative_to(upload)):hashlib.sha256(p.read_bytes()).hexdigest() for p in files},indent=2)+'\n')
version=json.loads((addon/'addon.json').read_text())['version_string'].lower().replace(' ','-')
output=root/f'SkyBlueMatchday-{version}.zip'
with zipfile.ZipFile(output,'w',zipfile.ZIP_DEFLATED) as z:
    for p in sorted(upload.rglob('*')):
        if p.is_file(): z.write(p,p.relative_to(root))
    z.write(root/'README.md','README.md')
with zipfile.ZipFile(output) as z:
    assert z.testzip() is None
    for name,h in json.loads(z.read('upload/src/addons/Sbt/Matchday/hashes.json')).items():
        assert hashlib.sha256(z.read('upload/'+name)).hexdigest()==h
print(output)
