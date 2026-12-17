"""Baut aus oleg-dorn/index.html eine eigenständige Seite (vollständiges HTML-Gerüst) für GitHub Pages."""
import os, re, shutil, sys

QUELLE, ZIEL = sys.argv[1], sys.argv[2]
URL = 'https://xcryzuz19.github.io/oleg-dorn-entwurf/'

shutil.rmtree(ZIEL, ignore_errors=True)
os.makedirs(ZIEL)
s = open(os.path.join(QUELLE, 'index.html'), encoding='utf-8').read()
s = s.replace('<meta name="claude:viewport-fit-sides" content="cover">\n', '')
i = s.index('</style>') + len('</style>')
kopf, rumpf = s[:i], s[i:]

og = '\n'.join([
    '<meta property="og:type" content="website">',
    f'<meta property="og:url" content="{URL}">',
    '<meta property="og:title" content="Oleg Dorn | Bauleitung und Bauüberwachung">',
    '<meta property="og:description" content="Bauleitung, Bauüberwachung und Projektkoordination in Bremerhaven, Cuxhaven, Bremen und Umgebung. Website-Entwurf.">',
    f'<meta property="og:image" content="{URL}og-image.jpg">',
    '<meta property="og:image:width" content="1200">',
    '<meta property="og:image:height" content="630">',
    '<meta name="twitter:card" content="summary_large_image">',
])
kopf = kopf.replace('<title>Oleg Dorn Bausachverständiger</title>',
                    '<title>Oleg Dorn | Bauleitung und Bauüberwachung</title>\n' + og)

seite = ('<!doctype html>\n<html lang="de">\n<head>\n<meta charset="utf-8">\n'
         '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">\n'
         + kopf + '\n</head>\n<body>' + rumpf + '\n</body>\n</html>\n')
open(os.path.join(ZIEL, 'index.html'), 'w', encoding='utf-8').write(seite)

dateien = set()
for wert in re.findall(r'(?:src|href|srcset|imagesrcset)="([^"]+)"', seite):
    for teil in wert.split(','):
        pfad = teil.strip().split(' ')[0]
        if pfad.startswith(('img/', 'logo/')):
            dateien.add(pfad)
for d in sorted(dateien):
    os.makedirs(os.path.join(ZIEL, os.path.dirname(d)), exist_ok=True)
    shutil.copy(os.path.join(QUELLE, d), os.path.join(ZIEL, d))

if os.path.exists(os.path.join(QUELLE, 'og-image.jpg')):
    shutil.copy(os.path.join(QUELLE, 'og-image.jpg'), os.path.join(ZIEL, 'og-image.jpg'))
open(os.path.join(ZIEL, 'robots.txt'), 'w').write('User-agent: *\nDisallow: /\n')
open(os.path.join(ZIEL, '.nojekyll'), 'w').write('')
open(os.path.join(ZIEL, 'README.md'), 'w', encoding='utf-8').write(
    '# Oleg Dorn – Website\n\n'
    'Website für Oleg Dorn, Bauleitung, Bauüberwachung und Projektkoordination.\n'
    'Noch mit Platzhaltern (E-Mail, Baustellenfotos von Unsplash), für Suchmaschinen gesperrt.\n\n'
    '- Vorschau (GitHub Pages): https://xcryzuz19.github.io/oleg-dorn-entwurf/\n'
    '- WordPress: https://dornoleg.de (Theme „oleg-dorn“, Inhalt in der Seite „Startseite“)\n\n'
    '## Aufbau\n\n'
    '- `_quelle/index.html` – die eigentliche Seite (Quelle für Vorschau und WordPress)\n'
    '- `_quelle/img`, `_quelle/logo` – Bilder und Logos\n'
    '- `_quelle/werkzeuge/` – Bau der Vorschau, Bau des Themes, Veröffentlichen\n'
    '- `wp/oleg-dorn.zip` – das WordPress-Theme, `wp/oleg-dorn.sha256` seine Prüfsumme\n'
    '- alles andere in der Wurzel ist die gebaute Vorschau\n\n'
    '## Veröffentlichen\n\n'
    '`_quelle/werkzeuge/veroeffentlichen.sh "Nachricht"` baut Vorschau und Theme, pusht beides, '
    'spielt das Theme auf dornoleg.de ein (Selbst-Update mit Prüfsumme) und aktualisiert die Seite „Startseite“. '
    'Änderungen, die direkt in WordPress an der Seite „Startseite“ gemacht werden, überschreibt das Skript.\n')
print(len(dateien), 'Dateien kopiert')
