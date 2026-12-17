#!/bin/bash
# Veröffentlicht die Website von Oleg Dorn – und nur diese:
#   1. Vorschau (GitHub Pages) und WordPress-Theme aus _quelle/index.html bauen
#   2. ins Repository xcryzuz19/oleg-dorn-entwurf pushen (Theme-ZIP liegt unter wp/)
#   3. Theme auf dornoleg.de per Selbst-Update einspielen (mit Prüfsumme)
#   4. Inhalt der WordPress-Seite „Startseite“ aktualisieren und als Startseite setzen
# Aufruf: _quelle/werkzeuge/veroeffentlichen.sh "Commit-Nachricht"
set -e
W=$(cd "$(dirname "$0")" && pwd); Q=$(dirname "$W"); R=$(dirname "$Q")
B=${BUILD:-/tmp/oleg-bau}
SITE=https://dornoleg.de
ZIP_URL=https://raw.githubusercontent.com/xcryzuz19/oleg-dorn-entwurf/main/wp/oleg-dorn.zip

rm -rf "$B"; mkdir -p "$B"
python3 -I "$W/baue-vorschau.py" "$Q" "$B/vorschau"
python3 -I "$W/baue-theme.py" "$Q" "$B/wp"

# Repository: Vorschau an die Wurzel, Theme-ZIP nach wp/, _quelle bleibt unangetastet
find "$R" -mindepth 1 -maxdepth 1 ! -name .git ! -name _quelle ! -name .gitignore -exec rm -rf {} +
cp -r "$B/vorschau/." "$R/"
mkdir -p "$R/wp" && cp "$B/wp/oleg-dorn.zip" "$B/wp/oleg-dorn.sha256" "$R/wp/"
cd "$R"
git add -A
git diff --cached --quiet || git -c user.name="${GIT_NAME:-Claude}" -c user.email="${GIT_MAIL:-noreply@anthropic.com}" commit -q -m "${1:-Website aktualisiert}" ${COMMIT_TRAILER:+-m "$COMMIT_TRAILER"}
git -c push.negotiate=true push -q origin main
[ -n "$NUR_REPO" ] && { echo "Nur Repository aktualisiert."; exit 0; }

# Warten, bis GitHub die neue ZIP ausliefert
SHA=$(cat "$B/wp/oleg-dorn.sha256")
for i in $(seq 1 36); do
  [ "$(curl -s "$ZIP_URL?v=${SHA:0:12}" | sha256sum | cut -c1-64)" = "$SHA" ] && break
  sleep 5
done

echo "Theme-Update:"
curl -sS -m 300 -X POST "$SITE/wp-json/oleg/v1/update" -H 'Content-Type: application/json' -d "{\"sha256\":\"$SHA\"}"; echo

# Seite „Startseite“ anlegen oder aktualisieren und als Startseite setzen
ID=$(curl -sS -m 60 "$SITE/wp-json/wp/v2/pages?slug=startseite&status=publish,draft,private&context=edit&_fields=id" | python3 -I -c "import sys,json;d=json.load(sys.stdin);print(d[0]['id'] if d else '')")
python3 -I -c "import json,sys;print(json.dumps({'title':'Startseite','slug':'startseite','status':'publish','content':open(sys.argv[1],encoding='utf-8').read()}))" "$B/wp/startseite.html" > "$B/seite.json"
ID=$(curl -sS -m 60 -X POST "$SITE/wp-json/wp/v2/pages${ID:+/$ID}" -H 'Content-Type: application/json' --data-binary @"$B/seite.json" | python3 -I -c "import sys,json;print(json.load(sys.stdin)['id'])")
curl -sS -m 60 -X POST "$SITE/wp-json/wp/v2/settings" -H 'Content-Type: application/json' -d "{\"show_on_front\":\"page\",\"page_on_front\":$ID}" > /dev/null
echo "Startseite: Seite $ID"
