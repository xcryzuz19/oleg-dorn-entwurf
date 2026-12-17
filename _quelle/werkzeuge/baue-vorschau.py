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

import html as _html
titel = _html.unescape(re.search(r'<title>(.*?)</title>', kopf).group(1))
beschreibung = re.search(r'<meta name="description" content="([^"]+)">', kopf).group(1)
og = '\n'.join([
    '<meta property="og:type" content="website">',
    f'<meta property="og:url" content="{URL}">',
    f'<meta property="og:title" content="{_html.escape(titel)}">',
    f'<meta property="og:description" content="{beschreibung}">',
    f'<meta property="og:image" content="{URL}og-image.jpg">',
    '<meta property="og:image:width" content="1200">',
    '<meta property="og:image:height" content="630">',
    '<meta name="twitter:card" content="summary_large_image">',
])
kopf = re.sub(r'(<title>.*?</title>)', lambda m: m.group(1) + '\n' + og, kopf, count=1)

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
    'Baustellenfotos zum Teil noch von Unsplash, bis zur Freigabe für Suchmaschinen gesperrt.\n\n'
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
    'Änderungen, die direkt im WordPress-Editor an der Seite „Startseite“ gemacht werden, überschreibt das Skript.\n\n'
    '## Texte und Fotos selbst ändern (WordPress)\n\n'
    'Angemeldet auf der Website oben „Seite bearbeiten“ (oder dornoleg.de/bearbeiten): Text anklicken und tippen, '
    'Fotos über „Foto austauschen“ aus der Mediathek, unten „Speichern“. Übersicht, Fotos und Verlauf unter „Website“ im Dashboard.\n\n'
    '- Geänderte Texte liegen in der Option `od_texte`, getauschte Fotos (Mediathek-IDs) in `od_fotos`, der Verlauf in `od_texte_verlauf`. '
    'Sie werden beim Ausliefern eingesetzt und überstehen Theme-Updates und dieses Skript.\n'
    '- Beim Theme-Bau bekommt jeder Text `data-t="STELLE~TEXT"` (Prüfsummen von Stelle und Inhalt) und jedes Foto `data-foto="PLATZ"` '
    '(Plätze und Bezeichnungen in `FOTO_PLAETZE` in `baue-theme.py`).\n'
    '- Wird ein Text hier in der Quelle geändert, gilt die Quelle; eine frühere Änderung im Bearbeiten-Modus erscheint dann unter '
    '„Geänderte Texte“ als „wird nicht mehr angezeigt“.\n\n'
    '## Noch nachzutragen\n\n'
    '- Anschrift: in `_quelle/index.html` an den Stellen `<!-- ANSCHRIFT -->` (Impressum und Datenschutz) '
    'und als `address` in den strukturierten Daten (`application/ld+json` im Kopf)\n'
    '- Umsatzsteuer-ID: Stelle `<!-- UST-ID -->` im Impressum (Zeile löschen, falls es keine gibt)\n'
    '- Postfach info@dornoleg.de bei IONOS anlegen (Anfragen aus dem Formular gehen dorthin, einstellbar unter Einstellungen → Allgemein)\n'
    '- Danach Suchmaschinen freigeben: WordPress → Einstellungen → Lesen\n')
print(len(dateien), 'Dateien kopiert')
