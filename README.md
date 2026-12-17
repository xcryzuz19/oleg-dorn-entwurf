# Oleg Dorn – Website

Website für Oleg Dorn, Bauleitung, Bauüberwachung und Projektkoordination.
Noch mit Platzhaltern (E-Mail, Baustellenfotos von Unsplash), für Suchmaschinen gesperrt.

- Vorschau (GitHub Pages): https://xcryzuz19.github.io/oleg-dorn-entwurf/
- WordPress: https://dornoleg.de (Theme „oleg-dorn“, Inhalt in der Seite „Startseite“)

## Aufbau

- `_quelle/index.html` – die eigentliche Seite (Quelle für Vorschau und WordPress)
- `_quelle/img`, `_quelle/logo` – Bilder und Logos
- `_quelle/werkzeuge/` – Bau der Vorschau, Bau des Themes, Veröffentlichen
- `wp/oleg-dorn.zip` – das WordPress-Theme, `wp/oleg-dorn.sha256` seine Prüfsumme
- alles andere in der Wurzel ist die gebaute Vorschau

## Veröffentlichen

`_quelle/werkzeuge/veroeffentlichen.sh "Nachricht"` baut Vorschau und Theme, pusht beides, spielt das Theme auf dornoleg.de ein (Selbst-Update mit Prüfsumme) und aktualisiert die Seite „Startseite“. Änderungen, die direkt in WordPress an der Seite „Startseite“ gemacht werden, überschreibt das Skript.

## Noch nachzutragen

- Anschrift: in `_quelle/index.html` an den Stellen `<!-- ANSCHRIFT -->` (Impressum und Datenschutz) und als `address` in den strukturierten Daten (`application/ld+json` im Kopf)
- Umsatzsteuer-ID: Stelle `<!-- UST-ID -->` im Impressum (Zeile löschen, falls es keine gibt)
- Danach Suchmaschinen freigeben: WordPress → Einstellungen → Lesen
