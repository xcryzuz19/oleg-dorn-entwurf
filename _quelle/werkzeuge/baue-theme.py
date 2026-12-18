"""Baut aus _quelle/index.html das WordPress-Theme „oleg-dorn“ und den Inhalt der Seite „Startseite“.

Aufruf: python3 -I baue-theme.py <quelle-ordner> <ausgabe-ordner>
Ergebnis im Ausgabe-Ordner:
  oleg-dorn/            das Theme
  oleg-dorn.zip         das Theme als ZIP (für WordPress)
  oleg-dorn.sha256      Prüfsumme der ZIP (für das Selbst-Update)
  startseite.html       Inhalt der WordPress-Seite „Startseite“ (HTML-Block)
"""
import hashlib, html, json, os, re, shutil, sys, time, zipfile
from html.parser import HTMLParser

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

# ---------- Fotos zum Austauschen (Bearbeiten-Modus und Menü „Website → Fotos“) ----------
# Bilddatei (ohne Größenangabe) -> (Platz, Bezeichnung, Hinweis). Der Platz bleibt gleich, auch wenn die Datei später wechselt.
FOTO_HINWEIS_KARTE = 'Karte im Leistungs-Karussell. Der Text liegt unten auf dem Bild, das Bild wird passend beschnitten.'
FOTO_HINWEIS_ABLAUF = 'Querformat. Am Computer füllt das Bild den ganzen Bildschirm, der Text liegt unten darauf.'
FOTO_HINWEIS_BEREICH = 'Wird im Hochformat 4:5 gezeigt und passend beschnitten.'
FOTO_PLAETZE = {
    'baustelle-abend': ('hero', 'Großes Bild oben (Startbild)', 'Querformat, mindestens 2000 Pixel breit. Das Bild wird je nach Bildschirm beschnitten, wichtig ist die Mitte.'),
    'leistung-bauleitung': ('leistung-bauleitung', 'Leistung „Bauleitung“', FOTO_HINWEIS_KARTE),
    'leistung-ueberwachung': ('leistung-ueberwachung', 'Leistung „Bauüberwachung“', FOTO_HINWEIS_KARTE),
    'leistung-koordination': ('leistung-koordination', 'Leistung „Projektkoordination“', FOTO_HINWEIS_KARTE),
    'leistung-abnahme': ('leistung-abnahme', 'Leistung „Abnahme und Übergabe“', FOTO_HINWEIS_KARTE),
    'leistung-bauschaden': ('leistung-bauschaden', 'Leistung „Bauschäden“', FOTO_HINWEIS_KARTE),
    'phase-vorbereitung': ('ablauf-1', 'Ablauf, Schritt 1 „Vorbereitung“', FOTO_HINWEIS_ABLAUF),
    'phase-rohbau': ('ablauf-2', 'Ablauf, Schritt 2 „Rohbau“', FOTO_HINWEIS_ABLAUF),
    'phase-ausbau': ('ablauf-3', 'Ablauf, Schritt 3 „Ausbau“', FOTO_HINWEIS_ABLAUF),
    'phase-uebergabe': ('ablauf-4', 'Ablauf, Schritt 4 „Übergabe“', FOTO_HINWEIS_ABLAUF),
    'bereich-hochbau': ('bereich-hochbau', 'Bereich „Hochbau“', FOTO_HINWEIS_BEREICH),
    'projekt-mehrfamilienhaus': ('bereich-wohnungsbau', 'Bereich „Wohnungsbau“', FOTO_HINWEIS_BEREICH),
    'bereich-sanierung': ('bereich-sanierung', 'Bereich „Sanierung“', FOTO_HINWEIS_BEREICH),
    'bereich-innenausbau': ('bereich-innenausbau', 'Bereich „Innenausbau“', FOTO_HINWEIS_BEREICH),
    'oleg-dorn-stehend': ('person', 'Porträt im Abschnitt „Über mich“', 'Hochformat, die Person etwa in der Mitte. Das Bild wird leicht beschnitten.'),
    'kran-sonnenuntergang': ('region', 'Bild im Abschnitt „Region“', 'Querformat, mindestens 2000 Pixel breit. Der Text liegt darauf.'),
}
fotos = {}
def foto_platz(m):
    tag = m.group(0)
    src = re.search(r'\ssrc="([^"]+)"', tag).group(1)
    if not src.startswith(A + 'img/'):
        return tag
    datei = re.sub(r'-\d+\.(webp|jpe?g|png)$', '', os.path.basename(src))
    if datei not in FOTO_PLAETZE:
        sys.exit(f'Foto {datei} hat keinen Platz in FOTO_PLAETZE (baue-theme.py), bitte ergänzen.')
    platz, label, hint = FOTO_PLAETZE[datei]
    if platz in fotos:
        sys.exit(f'Fotoplatz {platz} doppelt vergeben.')
    attr = lambda n: (re.search(r'\s' + n + r'="([^"]*)"', tag) or [None, ''])[1]
    fotos[platz] = {'label': label, 'hint': hint, 'src': src, 'srcset': attr('srcset'), 'w': int(attr('width') or 0), 'h': int(attr('height') or 0), 'alt': attr('alt')}
    return '<img data-foto="' + platz + '"' + tag[4:]
rumpf = re.sub(r'<img\b[^>]*>', foto_platz, rumpf)

# ---------- Texte zum Selbst-Bearbeiten markieren ----------
# Jedes Element mit eigenem Text bekommt data-t="STELLE~TEXT" als erstes Attribut:
#   STELLE = genau diese Stelle (Text und wievieltes Vorkommen), TEXT = alle Stellen mit gleichem Inhalt.
# Ausgenommen: Kopfzeile und Menü, Formular, Knöpfe, Telefon-/Mail-Links, Grafiken und reine Bedienelemente.
T_VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'}
T_BLOCK = {'div', 'p', 'ul', 'ol', 'li', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'main', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
           'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'form', 'input', 'textarea', 'select', 'option', 'button', 'img', 'picture',
           'video', 'audio', 'iframe', 'figure', 'figcaption', 'details', 'summary', 'dl', 'dt', 'dd', 'blockquote', 'hr', 'label', 'canvas',
           'fieldset', 'legend', 'address', 'pre', 'template', 'object', 'embed', 'dialog', 'menu'}
T_SKIP_TAGS = {'script', 'style', 'svg', 'noscript', 'template', 'form', 'header', 'nav', 'textarea', 'select', 'iframe', 'video', 'audio', 'canvas', 'button'}
T_SKIP_CLASS = {'kranlast', 'leiste', 'scroll-hinweis', 'steuer', 'marke', 'telefon', 'hp', 'punkte', 'pfeile'}
# Bereiche für die Übersicht „Geänderte Texte“
T_BEREICHE = {'start': 'Startbereich', 'leistungen': 'Leistungen', 'ablauf': 'Ablauf', 'bereiche': 'Bereiche', 'person': 'Über mich',
              'schaden': 'Bauschäden', 'region': 'Region', 'kontakt': 'Kontakt', 'impressum-inhalt': 'Impressum', 'datenschutz-inhalt': 'Datenschutzerklärung'}
def tnorm(h):
    return re.sub(r'[ \t\n\r\f]+', ' ', h.replace('\u00ad', '').replace('&shy;', '')).strip(' \t\n\r\f')
class Tagger(HTMLParser):
    def __init__(self, src):
        super().__init__(convert_charrefs=False)
        self.stack = []; self.hosts = []
        self.lines = [0] + [m.end() for m in re.finditer('\n', src)]
    def pos(self):
        l, c = self.getpos(); return self.lines[l - 1] + c
    def skipped(self, tag, a):
        if tag in T_SKIP_TAGS: return True
        if tag == 'a' and re.match(r'(tel|mailto):', a.get('href') or ''): return True
        return bool(T_SKIP_CLASS & set((a.get('class') or '').split()))
    def bereich(self, stack):
        for e in reversed(stack):
            if e['id'] in T_BEREICHE: return T_BEREICHE[e['id']]
            if e['tag'] == 'footer': return 'Fußbereich'
            if 'aussage' in e['cls']: return 'Aussage unter dem Startbild'
        return 'Seite'
    def handle_starttag(self, tag, attrs):
        a = dict(attrs); start = self.pos(); txt = self.get_starttag_text()
        parent_skip = self.stack[-1]['skip'] if self.stack else False
        if self.stack and tag in T_BLOCK:
            for e in self.stack: e['block'] = True
        if tag in T_VOID: return
        self.stack.append({'tag': tag, 'start': start, 'inner': start + len(txt), 'skip': parent_skip or self.skipped(tag, a),
                           'text': False, 'block': False, 'id': a.get('id') or '', 'cls': (a.get('class') or '').split()})
    def handle_startendtag(self, tag, attrs):
        if self.stack and tag in T_BLOCK:
            for e in self.stack: e['block'] = True
    def handle_endtag(self, tag):
        if tag in T_VOID: return
        idx = next((i for i in range(len(self.stack) - 1, -1, -1) if self.stack[i]['tag'] == tag), None)
        if idx is None: return
        end = self.pos()
        while len(self.stack) > idx + 1: self.stack.pop()
        e = self.stack.pop()
        if e['text'] and not e['block'] and not e['skip']:
            self.hosts.append((e['start'], e['inner'], end, tag, self.bereich(self.stack + [e])))
    def _text(self, data):
        if self.stack and data.replace('\u00ad', '').strip(' \t\n\r\f'): self.stack[-1]['text'] = True
    def handle_data(self, data): self._text(data)
    def handle_entityref(self, name): self._text('&' + name + ';')
    def handle_charref(self, name): self._text('&#' + name + ';')
def texte_markieren(h, scope='start'):
    p = Tagger(h); p.feed(h); p.close()
    aussen = []
    for x in sorted(p.hosts):   # nur äußerste Elemente (keine verschachtelten Schlüssel)
        if aussen and x[0] < aussen[-1][2]: continue
        aussen.append(x)
    gesehen = {}; alle = {}; keys = []; wo = {}; out = []; last = 0
    for start, inner, end, tag, ber in aussen:
        n = tnorm(h[inner:end])
        occ = gesehen.get(n, 0); gesehen[n] = occ + 1
        pk = hashlib.sha1(f'{scope}|{occ}|{n}'.encode()).hexdigest()[:10]
        gk = hashlib.sha1(n.encode()).hexdigest()[:10]
        alle[gk] = alle.get(gk, 0) + 1
        keys.append(pk); wo[pk] = ber
        at = start + 1 + len(tag)
        out.append(h[last:at] + f' data-t="{pk}~{gk}"'); last = at
    out.append(h[last:])
    info = {'g': {gk: [n, 1] for gk, n in alle.items() if n > 1}, 'gall': sorted(alle), 'keys': {scope: keys}, 'wo': wo}
    return ''.join(out), info
rumpf, texte_info = texte_markieren(rumpf)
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
json.dump(texte_info, open(os.path.join(T, 'inc', 'texte.json'), 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
json.dump(fotos, open(os.path.join(T, 'inc', 'fotos.json'), 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))

# ---------- Bearbeiten-Modus (nur für angemeldete Redakteure geladen) ----------
for f in ('editor.js', 'editor.css'):
    shutil.copy(os.path.join(W, 'theme', f), os.path.join(T, 'assets', f))

# ---------- PHP-Dateien ----------
def php_str(x):
    return x.replace('\\', '\\\\').replace("'", "\\'")
for f in ('functions.php', 'bearbeiten.php', 'pruefen.php', 'header.php', 'footer.php', 'front-page.php', 'index.php', 'style.css'):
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
print(f'Theme {VERSION}: {len(dateien)} Bilder/Logos, {len(texte_info["keys"]["start"])} bearbeitbare Texte, {len(fotos)} Fotoplätze, ZIP {os.path.getsize(zp) // 1024} KB, sha256 {sha[:16]}…')
