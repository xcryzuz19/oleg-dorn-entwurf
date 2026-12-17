"""Bearbeitet zwei Projektfotos von Oleg Dorn für die Bereichs-Karten (4:5) und schreibt WebP-Varianten ohne Metadaten."""
import sys, numpy as np
from PIL import Image, ImageFilter, ImageDraw

U = '/root/.claude/uploads/940c2949-9878-568b-a796-9912112de393/'
ZIEL = sys.argv[1]
VORSCHAU = sys.argv[2]

def f32(im): return np.asarray(im.convert('RGB'), dtype=np.float32) / 255.0
def bild(a): return Image.fromarray((np.clip(a, 0, 1) * 255 + .5).astype(np.uint8))
def lum(a): return a[..., 0] * .2126 + a[..., 1] * .7152 + a[..., 2] * .0722
def unscharf(a, r):
    return f32(bild(a).filter(ImageFilter.GaussianBlur(r)))

def grundton(a, schwarz=1.0, weiss=99.6, kontrast=.22, tiefen=.05, waerme=.025, vib=1.16, klarheit=.22):
    L = lum(a)
    lo, hi = np.percentile(L, schwarz), np.percentile(L, weiss)
    a = (a - lo) / max(1e-3, hi - lo)
    a = np.clip(a, 0, 1)
    s = a * a * (3 - 2 * a)                      # S-Kurve
    a = a + (s - a) * kontrast
    a = a + tiefen * (1 - a) ** 3 * (a < .6)     # Schatten leicht aufhellen
    a[..., 0] *= 1 + waerme; a[..., 2] *= 1 - waerme
    L = lum(a)[..., None]
    sat = a.max(-1, keepdims=True) - a.min(-1, keepdims=True)
    f = 1 + (vib - 1) * (1 - np.clip(sat * 2.2, 0, 1))   # Dynamik: blasse Farben stärker
    a = L + (a - L) * f
    b = unscharf(a, 18)                          # Klarheit (lokaler Kontrast)
    mitte = 1 - np.abs(lum(a) - .5)[..., None] * 1.6
    a = a + (a - b) * klarheit * np.clip(mitte, 0, 1)
    return np.clip(a, 0, 1)

def himmel_maske(a, schwelle_l=.80, schwelle_s=.11):
    """Zusammenhängende helle, graue Fläche ab der oberen Bildkante (verkleinert berechnet, dann weich hochskaliert)."""
    h, w = a.shape[:2]
    k = 4
    klein = bild(a).resize((w // k, h // k), Image.BILINEAR)
    m = f32(klein)
    L = lum(m); S = m.max(-1) - m.min(-1)
    kand = ((L > schwelle_l) & (S < schwelle_s)).astype(np.uint8) * 255
    km = Image.fromarray(kand).convert('L').copy()
    for x in range(0, km.width, 3):
        if km.getpixel((x, 0)) == 255:
            ImageDraw.floodfill(km, (x, 0), 128)
    sky = (np.asarray(km) == 128).astype(np.uint8) * 255
    mk = Image.fromarray(sky).convert('L').resize((w, h), Image.BILINEAR).filter(ImageFilter.GaussianBlur(2.2))
    return np.asarray(mk, dtype=np.float32)[..., None] / 255.0

def neuer_himmel(a, maske, oben=(0.62, 0.76, 0.91), unten=(0.88, 0.91, 0.95), bis=.62):
    h, w = a.shape[:2]
    y = np.linspace(0, 1, h)[:, None, None] / bis
    t = np.clip(y, 0, 1) ** .9
    verlauf = np.array(oben)[None, None, :] * (1 - t) + np.array(unten)[None, None, :] * t
    L = lum(a)[..., None]
    struktur = (L / max(1e-3, float(np.median(L[maske[..., 0] > .5])))) ** .6   # Wolkenstruktur behalten
    neu = np.clip(verlauf * struktur, 0, 1)
    return a * (1 - maske) + neu * maske

def vignette(a, staerke=.12, unten=0.0):
    h, w = a.shape[:2]
    yy, xx = np.mgrid[0:h, 0:w].astype(np.float32)
    d = np.sqrt(((xx - w / 2) / (w / 2)) ** 2 + ((yy - h * .45) / (h * .62)) ** 2)
    v = 1 - staerke * np.clip(d - .55, 0, 1) ** 1.6
    if unten:
        v = v * (1 - unten * np.clip((yy / h - .72) / .28, 0, 1) ** 1.4)
    return a * v[..., None]

def ausgeben(im, name, breiten=(480, 800, 960)):
    for b in breiten:
        h = round(b * 5 / 4)
        v = im.resize((b, h), Image.LANCZOS).filter(ImageFilter.UnsharpMask(radius=1.0, percent=55, threshold=2))
        v.save(f'{ZIEL}/{name}-{b}.webp', 'WEBP', quality=84, method=6)   # ohne EXIF/GPS

# 1) Mehrfamilienhaus mit Klinker und Glasbalkonen (Wohnungsbau)
roh1 = Image.open(U + '0333d52e-image.jpg').convert('RGB')
a = f32(roh1)
maske = himmel_maske(a)
a = grundton(a, kontrast=.26, tiefen=.06, waerme=.03, vib=1.18, klarheit=.26)
a = neuer_himmel(a, maske)
a = vignette(a, .14, unten=.12)
fertig1 = bild(a)
box1 = (580, 0, 1540, 1200)
ausgeben(fertig1.crop(box1), 'projekt-mehrfamilienhaus')

# 2) Neues Wohnhaus kurz vor der Fertigstellung (Hochbau)
roh2 = Image.open(U + 'e2d54474-image.jpg').convert('RGB')
b = f32(roh2)
b = grundton(b, schwarz=.6, weiss=99.8, kontrast=.12, tiefen=.09, waerme=.02, vib=1.10, klarheit=.18)
b = vignette(b, .12, unten=.16)
fertig2 = bild(b)
box2 = (440, 0, 1400, 1200)
ausgeben(fertig2.crop(box2), 'projekt-neubau')

if len(sys.argv) > 3:
    fertig1.save(sys.argv[3] + '/projekt-mehrfamilienhaus-bearbeitet.jpg', 'JPEG', quality=92)
    fertig2.save(sys.argv[3] + '/projekt-neubau-bearbeitet.jpg', 'JPEG', quality=92)
# Vorschau vorher / nachher
def paar(roh, fertig, box):
    v = roh.crop(box).resize((384, 480)); n = fertig.crop(box).resize((384, 480))
    c = Image.new('RGB', (384 * 2 + 12, 480), 'white'); c.paste(v, (0, 0)); c.paste(n, (396, 0)); return c
p1, p2 = paar(roh1, fertig1, box1), paar(roh2, fertig2, box2)
c = Image.new('RGB', (p1.width, 480 * 2 + 12), 'white'); c.paste(p1, (0, 0)); c.paste(p2, (0, 492)); c.save(VORSCHAU)
Image.fromarray((maske[..., 0] * 255).astype(np.uint8)).resize((400, 300)).save(VORSCHAU.replace('.png', '-maske.png'))
print('fertig')
