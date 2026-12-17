"""Baut aus _quelle/index.html das WordPress-Theme „oleg-dorn“ und den Inhalt der Seite „Startseite“.

Aufruf: python3 -I baue-theme.py <quelle-ordner> <ausgabe-ordner>
Ergebnis im Ausgabe-Ordner:
  oleg-dorn/            das Theme
  oleg-dorn.zip         das Theme als ZIP (für WordPress)
  oleg-dorn.sha256      Prüfsumme der ZIP (für das Selbst-Update)
  startseite.html       Inhalt der WordPress-Seite „Startseite“ (HTML-Block)
"""
import hashlib, html, json, os, re, shutil, sys, time, zipfile

QUELLE, ZIEL = sys.argv[1:3]
W = os.path.dirname(os.path.abspath(__file__))
THEME = 'oleg-dorn'
T = os.path.join(ZIEL, THEME)
A = f'/wp-content/themes/{THEME}/assets/'
VERSION = '1.0.' + time.strftime('%y%m%d%H%M')

shutil.rmtree(T, ignore_errors=True)
os.makedirs(os.path.join(T, 'assets'), exist_ok=True)
s = open(os.path.join(QUELLE, 'index.html'), encoding='utf-8').read()
beschreibung = re.search(r'<meta name="description" content="([^"]+)">', s).group(1)
TITEL = html.unescape(re.search(r'<title>(.*?)</title>', s).group(1))
ld = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>', s, re.S).group(1))

# ---------- Teile der Vorschau ----------
css = s[s.index('<style>') + 7: s.index('</style>')]
start = s.index('</style>') + len('</style>')
ende = s.index('<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/')
rumpf = s[start:ende].strip()
j0 = s.index('<script>', ende) + len('<script>')
js = s[j0: s.rindex('</script>')].strip()
preload = re.search(r'<link rel="preload" as="image"[^>]*>', s).group(0)
for extern in ('fonts.googleapis.com', 'fonts.gstatic.com', 'cdnjs.cloudflare.com', 'cdn.jsdelivr.net', 'images.unsplash.com'):
    if extern in rumpf or extern in css or extern in js:
        sys.exit(f'Externer Verweis auf {extern} im Inhalt, bitte prüfen.')

# ---------- Bild- und Logo-Pfade auf das Theme umstellen ----------
dateien = {'logo/varianten/icon-dunkel.svg', 'logo/varianten/zeichen-akzent-negativ.svg', 'logo/od-icon-512.png'}
def pfade(html):
    def attr(m):
        teile = []
        for teil in m.group(2).split(','):
            t = teil.strip()
            if t.startswith(('img/', 'logo/')):
                dateien.add(t.split(' ')[0])
                t = A + t
            teile.append(t)
        return f'{m.group(1)}="{", ".join(teile)}"'
    return re.sub(r'\b(src|href|srcset|imagesrcset)="([^"]+)"', attr, html)
rumpf = pfade(rumpf)
preload = pfade(preload)
for d in sorted(dateien):
    ziel = os.path.join(T, 'assets', d)
    os.makedirs(os.path.dirname(ziel), exist_ok=True)
    shutil.copy(os.path.join(QUELLE, d), ziel)
shutil.copy(os.path.join(QUELLE, 'og-image.jpg'), os.path.join(T, 'assets', 'og-image.jpg'))

# ---------- Schriften (Mona Sans, selbst gehostet) ----------
google = open(os.path.join(W, 'cache', 'fonts', 'google.css'), encoding='utf-8').read()
faces = []
for sub in ('latin-ext', 'latin'):
    block = re.search(r'/\* ' + sub + r' \*/\s*(@font-face \{.*?\})', google, re.S).group(1)
    block = re.sub(r'url\(https://[^)]+\)', f'url(fonts/mona-sans-{sub}.woff2)', block)
    faces.append(block)
    os.makedirs(os.path.join(T, 'assets', 'fonts'), exist_ok=True)
    shutil.copy(os.path.join(W, 'cache', 'fonts', f'mona-sans-{sub}.woff2'), os.path.join(T, 'assets', 'fonts'))

# ---------- Skript-Bibliotheken (feste Versionen, selbst gehostet) ----------
os.makedirs(os.path.join(T, 'assets', 'lib'), exist_ok=True)
for lib in ('gsap.min.js', 'ScrollTrigger.min.js', 'lenis.min.js'):
    shutil.copy(os.path.join(W, 'cache', 'lib', lib), os.path.join(T, 'assets', 'lib', lib))

seite_css = open(os.path.join(W, 'theme', 'seite.css'), encoding='utf-8').read()
open(os.path.join(T, 'assets', 'site.css'), 'w', encoding='utf-8').write('\n'.join(faces) + '\n' + css.strip() + '\n' + seite_css)
open(os.path.join(T, 'assets', 'site.js'), 'w', encoding='utf-8').write(js + '\n')
shutil.copy(os.path.join(W, 'theme', 'assets.htaccess'), os.path.join(T, 'assets', '.htaccess'))

# ---------- Strukturierte Daten (aus dem Kopf der Quelle) ----------
os.makedirs(os.path.join(T, 'inc'), exist_ok=True)
open(os.path.join(T, 'inc', 'ld.json'), 'w', encoding='utf-8').write(json.dumps(ld, ensure_ascii=False, separators=(',', ':')))

# ---------- PHP-Dateien ----------
def php_str(x):
    return x.replace('\\', '\\\\').replace("'", "\\'")
for f in ('functions.php', 'header.php', 'footer.php', 'front-page.php', 'index.php', 'style.css'):
    inhalt = open(os.path.join(W, 'theme', f), encoding='utf-8').read()
    inhalt = (inhalt.replace('{{VERSION}}', VERSION)
                    .replace('{{TITEL}}', php_str(TITEL))
                    .replace('{{BESCHREIBUNG}}', php_str(beschreibung))
                    .replace('{{PRELOAD}}', "echo '" + php_str(preload) + "' . \"\\n\";"))
    if '{{' in inhalt:
        sys.exit(f'Platzhalter in {f} nicht ersetzt.')
    open(os.path.join(T, f), 'w', encoding='utf-8').write(inhalt)
if os.path.exists(os.path.join(W, 'theme', 'screenshot.png')):
    shutil.copy(os.path.join(W, 'theme', 'screenshot.png'), os.path.join(T, 'screenshot.png'))

# ---------- ZIP, Prüfsumme, Seiteninhalt ----------
zp = os.path.join(ZIEL, THEME + '.zip')
with zipfile.ZipFile(zp, 'w', zipfile.ZIP_DEFLATED) as z:
    for wurzel, _, namen in sorted(os.walk(T)):
        for n in sorted(namen):
            p = os.path.join(wurzel, n)
            info = zipfile.ZipInfo(os.path.relpath(p, ZIEL), date_time=(2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o644 << 16
            z.writestr(info, open(p, 'rb').read())
sha = hashlib.sha256(open(zp, 'rb').read()).hexdigest()
open(os.path.join(ZIEL, THEME + '.sha256'), 'w').write(sha + '\n')
open(os.path.join(ZIEL, 'startseite.html'), 'w', encoding='utf-8').write('<!-- wp:html -->\n' + rumpf + '\n<!-- /wp:html -->\n')
print(f'Theme {VERSION}: {len(dateien)} Bilder/Logos, ZIP {os.path.getsize(zp) // 1024} KB, sha256 {sha[:16]}…')
