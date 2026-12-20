import hashlib, re, json
from pathlib import Path
folder = Path("storage/app/bukti-tc-png")
files = sorted(folder.glob("TC_PRIM_*.png"))
print("total file:", len(files))
grup = {}
for f in files:
    m = re.match(r"TC_PRIM_([A-Z]{3})_", f.name)
    grup.setdefault(m.group(1), []).append(f)
print("fitur:", len(grup), "| file per fitur:", sorted({len(v) for v in grup.values()}))
dup = {}
for k, fs in sorted(grup.items()):
    h = {}
    for f in fs:
        h.setdefault(hashlib.md5(f.read_bytes()).hexdigest(), []).append(f.name.replace("TC_PRIM_","").replace(".png",""))
    if len(h) < len(fs):
        dup[k] = [v for v in h.values() if len(v) > 1]
print("\nfituur dengan gambar identik:", len(dup))
for k, v in dup.items():
    print(" ", k, v)
