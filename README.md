# Oleg Dorn – Website

Website für Oleg Dorn, Bauleitung, Bauüberwachung und Projektkoordination.
Baustellenfotos zum Teil noch von Unsplash, bis zur Freigabe für Suchmaschinen gesperrt.

- Vorschau (GitHub Pages): https://xcryzuz19.github.io/oleg-dorn-entwurf/
- WordPress: https://dornoleg.de (Theme „oleg-dorn“, Inhalt in der Seite „Startseite“)

## Aufbau

- `_quelle/index.html` – die eigentliche Seite (Quelle für Vorschau und WordPress)
- `_quelle/img`, `_quelle/logo` – Bilder und Logos
- `_quelle/werkzeuge/` – Bau der Vorschau, Bau des Themes, Veröffentlichen
- `wp/oleg-dorn.zip` – das WordPress-Theme, `wp/oleg-dorn.sha256` seine Prüfsumme
- alles andere in der Wurzel ist die gebaute Vorschau

## Veröffentlichen

`_quelle/werkzeuge/veroeffentlichen.sh "Nachricht"` baut Vorschau und Theme, pusht beides, spielt das Theme auf dornoleg.de ein (Selbst-Update mit Prüfsumme) und aktualisiert die Seite „Startseite“. Änderungen, die direkt im WordPress-Editor an der Seite „Startseite“ gemacht werden, überschreibt das Skript.

## Texte und Fotos selbst ändern (WordPress)

Angemeldet auf der Website oben „Seite bearbeiten“ (oder dornoleg.de/bearbeiten): Text anklicken und tippen, Fotos über „Foto austauschen“ aus der Mediathek, unten „Speichern“. Übersicht, Fotos und Verlauf unter „Website“ im Dashboard.

- Geänderte Texte liegen in der Option `od_texte`, getauschte Fotos (Mediathek-IDs) in `od_fotos`, der Verlauf in `od_texte_verlauf`. Sie werden beim Ausliefern eingesetzt und überstehen Theme-Updates und dieses Skript.
- Beim Theme-Bau bekommt jeder Text `data-t="STELLE~TEXT"` (Prüfsummen von Stelle und Inhalt) und jedes Foto `data-foto="PLATZ"` (Plätze und Bezeichnungen in `FOTO_PLAETZE` in `baue-theme.py`).
- Wird ein Text hier in der Quelle geändert, gilt die Quelle; eine frühere Änderung im Bearbeiten-Modus erscheint dann unter „Geänderte Texte“ als „wird nicht mehr angezeigt“.

## Noch nachzutragen

- Anschrift: in `_quelle/index.html` an den Stellen `<!-- ANSCHRIFT -->` (Impressum und Datenschutz) und als `address` in den strukturierten Daten (`application/ld+json` im Kopf)
- Umsatzsteuer-ID: Stelle `<!-- UST-ID -->` im Impressum (Zeile löschen, falls es keine gibt)
- Postfach info@dornoleg.de bei IONOS anlegen (Anfragen aus dem Formular gehen dorthin, einstellbar unter Einstellungen → Allgemein)
- Danach Suchmaschinen freigeben: WordPress → Einstellungen → Lesen
