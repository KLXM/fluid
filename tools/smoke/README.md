# Rauchtest

Schneller Durchlauf nach Core-Updates (neue Meldung in fluid #10) oder vor Releases. Er prüft nicht jede Funktion,
nur ob etwas offensichtlich kaputt ist. Daten werden nicht geändert.

## Backend und Website (Playwright)

```bash
cd tools/smoke && npm install && npx playwright install chromium   # einmalig
SMOKE_LOGIN_FILE=~/pfad/zugang.txt node smoke.mjs                  # Backend der lokalen Instanz
SMOKE_LOGIN_FILE=… node smoke.mjs --frontend                       # dazu alle Seiten der Sitemap
SMOKE_USER=… SMOKE_PASSWORD=… node smoke.mjs --url=https://… --addons=fluid,routes
```

Je Seite: Statuscode, Fehlerseite (Whoops, Fatal error), Fehler in der Konsole, Anfragen mit 4xx/5xx, CSP-Verstöße,
sichtbar doppelt escapte Texte (`&amp;` …). Ausgabe nur der Seiten mit Befund, Exit-Code 1 bei Befund.
Zugangsdaten nie ins Repo: Umgebungsvariablen oder eine Datei mit den Zeilen `Benutzer: …` und `Passwort: …`.

## Übersetzungen doppelt escapt (PHPStan-Regel des Cores)

```bash
tools/smoke/phpstan.sh                       # alle Pakete unter vendor/klxm im Container redaxo-redaxo6-web
tools/smoke/phpstan.sh redaxo-redaxo6-web tiptap routes
```

Nutzt die Regel `EscapedTranslationAsTextRule` aus den Entwicklerwerkzeugen des Cores (Core #6854). Sie findet nur
direkte Übergaben von `I18n::msg()` an Komponenten; Umwege über eigene Hilfsfunktionen oder Arrays fängt der
Playwright-Teil über die sichtbaren Texte ab.
