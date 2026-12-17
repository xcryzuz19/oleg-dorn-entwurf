import sys
import numpy as np
from PIL import Image, ImageFilter, ImageEnhance

quelle, ziel_ordner, vorschau = sys.argv[1], sys.argv[2], sys.argv[3]
im = Image.open(quelle).convert('RGB')
W, H = im.size

# Natürliche Tiefenunschärfe nach vorne: Schriftfeld (Name/Adresse) unlesbar machen.
start, voll = int(H * .600), int(H * .665)
weich = im.filter(ImageFilter.GaussianBlur(W / 2600 * 16))
a = np.zeros((H, 1), np.float32)
y = np.arange(H, dtype=np.float32)[:, None]
a = np.clip((y - start) / (voll - start), 0, 1)
a = a * a * (3 - 2 * a)
a = np.repeat(a, W, axis=1)[..., None]
erg = (np.asarray(im, np.float32) * (1 - a) + np.asarray(weich, np.float32) * a)
im = Image.fromarray(np.clip(erg, 0, 255).astype(np.uint8))

# Leicht wärmer und etwas mehr Tiefe, passend zu den Gelbtönen.
im = ImageEnhance.Contrast(im).enhance(1.06)
im = ImageEnhance.Color(im).enhance(1.04)

im.save(vorschau, quality=90)
for b in (480, 800, 1200, 1800, 2600):
    h = round(H * b / W)
    im.resize((b, h), Image.LANCZOS).save(f'{ziel_ordner}/phase-vorbereitung-{b}.webp', 'WEBP', quality=82, method=6)
print(W, H)
