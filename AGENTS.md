# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**fluid** (`klxm/fluid`, Namensraum `Klxm\Fluid`) ist der Kern für REDAXO 6: Bearbeiten direkt auf der Website,
Blöcke als Module mit Feld-Attributen, Kit-System, Style-Editor (auch je Seite/Bereich: `Area`), Datensätze für
YForm-Tabellen. Verlangt `redaxo/core` 6, `klxm/tiptap` und `klxm/fonts` (Schriften, lädt über `klxm/proxy`); optional `yakamara/yrewrite` 3 (Adressen, Domains, SEO-Felder), `klxm/nav`,
`klxm/meta_extras` und YForm. Kits „NativeCSS“ mit allen Elementen, News, Suche, Diagramme und MCP-Server liegen in
**fluid_plus** (`Klxm\FluidPlus\…`), das fluid verlangt – fluid kennt fluid_plus nicht. Ohne Kit (`BareKit`) bearbeitet
fluid die Module und Templates des Projekts. Doku: `README.md`, `docs/entwickler.md`, `docs/erweiterungs-api.md`, `docs/umbau.md`.

## Aufbau

| Pfad | Inhalt |
|---|---|
| `src/FluidAddon.php` | AddOn-Klasse (`boot()`, Schema) |
| `src/BlockModule.php`, `Block.php`, `BlockData.php`, `BlockOps.php` | Blöcke: Basis aller Elemente (ein Modul des Cores), Ausgabe, Änderungen |
| `src/Field/` | Feld-Attribute (gleichnamige Unterklassen der Core-Felder + `RichText`, `Link`, `Icon` …), `AsFluidBlock`, `VisibleIf`, `Design`, `BlockSchema` |
| `src/Kit.php`, `AsFluidKit.php`, `BareKit.php`, `KitHead.php` | Kits: Anmeldung, Vererbung (`Kit::DEFAULT` = `native`), Seitenkopf |
| `src/Design.php`, `src/Area.php`, `src/KitFonts.php` | Style-Editor; eigener Stil je Seite oder Bereich (Konfiguration `areas`); Schriften der Kits für klxm/fonts |
| `src/Data/` | YForm-Anbindung: `YFormBridge`, Feld `FluidBlocks`, Datensätze (`RecordApi`, `FluidStatus`, `RecordVersions`), Postfach |
| `src/Extension/` | Erweiterungs-API für andere AddOns: `#[AsFluidApi]`, `#[AsFluidDialog]`, `#[AsFluidPanel]`, `#[AsFluidSelfTest]` |
| `src/Console/` | `fluid:kit:create`, `fluid:selftest`, `fluid:demo`, `fluid:upgrade:defaults`, `fluid:upgrade:slices` |
| `src/Seo/`, `Legal/`, `Mail/`, `Media/`, `Picker/`, `Tiptap/` | Teilbereiche |
| `assets/` | Editor (`editor/`), Formulare, TipTap-Plugin, Picker; `lang/` Sprachdateien; `pages/` Backend; `migrations/` |
| `examples/` | Vorlagen: eigener Block (`block/`), Modul (`module/`), YForm-Tabellen (`yform/`), Adressen (`routing/`) |

Extension Points beginnen mit `FLUID_` (Liste in `docs/entwickler.md` → „Extension Points“).

## Regeln

- **Anmeldung über Attribut-Klassen** wie im Core (`#[AsModule]`): Blöcke mit `#[AsFluidBlock]`, Kits mit `#[AsFluidKit]`,
  Erweiterungen mit `#[AsFluid…]`. Neue Attribute tragen den AddOn-Namen. Keine Listen in Konfigurationsdateien.
- **Texte nur über lang-Dateien** (`lang/de_de.lang` und `lang/en_gb.lang`, beide pflegen; `I18n::msg()`, `Translatable`).
  Oberfläche für die Redaktion in der Sprache ihres Profils, Website-Texte in der Sprache der Seite, **Konsole,
  Selbsttests und API-Meldungen englisch**. Code-Kommentare und Commit-Texte englisch; `CHANGELOG.md` und Doku deutsch.
- **Redaktion arbeitet auf der Website**, nicht im Backend: Funktionen für Redakteure gehören ins Frontend (Leiste,
  Seitenleiste, Dialoge). Ausnahme: Medienpool.
- **Backend** nur mit Komponenten und Styles des Cores; alle KLXM-AddOns einheitlich aufgebaut.
- Für Nutzer heißen Blöcke **„Elemente“** (nicht Bausteine/Baukasten).
- **YForm ist optional:** Dateien, die YForm-Klassen erweitern oder implementieren, beginnen mit
  `if (!class_exists(Elternklasse::class)) { return; }`; Blöcke mit YForm `requires: 'yform'`.
  `php tools/check-optional.php` muss grün sein.
- **CSP:** keine Inline-Skripte, keine `style`-Attribute, keine Event-Handler im Frontend-HTML. Stile über Klassen bzw.
  `InlineStyle::class('…')`; jede Ausgabe mit `escape()`, Rich-Text über `RichText`.
- Abhängigkeiten zeigen nur in eine Richtung: fluid kennt weder fluid_plus noch andere AddOns, die andocken.
- Testdateien des Cores (`tests/`, `.tools/fixtures` von redaxo/core) nie ändern.
- Paketnamen auf Packagist nie umbenennen; veröffentlichte Tags nie verschieben – neue Version hochzählen
  (`1.0.0-beta.N`), Release auf GitHub mit dem Text aus `CHANGELOG.md`.
- README mit Screenshots (`docs/bilder/`); GitHub-Beschreibung beginnt mit „REDAXO 6 AddOn :: “.
- Keine Geheimnisse, Zugangsdaten, Serveradressen oder Kundendaten in Code, Tests, Beispielen und Commits
  (Beispiele: `example.org`, „Musterstadt“).

## Prüfen vor dem Commit

- `php -l` auf geänderte PHP-Dateien.
- `php tools/check-optional.php` (läuft auch in CI, `.github/workflows/checks.yml`).
- Tests (`phpunit.dist.xml`: `tests/Unit`, `tests/Integration`) brauchen eine REDAXO-Installation mit fluid:
  `REDAXO_BOOTSTRAP=/pfad/zum/projekt/.tools/bootstrap.php vendor/bin/phpunit -c phpunit.dist.xml`.
- In der Installation: `bin/console fluid:selftest` grün; nach Änderungen an Schema oder Assets `bin/console migrate`.
- Neue Texte in beiden lang-Dateien; Eintrag in `CHANGELOG.md`; Doku in `docs/entwickler.md` bzw. `README.md`.
- Commits klein, Betreff englisch; Commits von KI-Assistenten enden mit einer `Co-Authored-By:`-Zeile.
  Kein Push und kein Release ohne Auftrag.

## Rauchtest

Nach Core-Updates (neue Meldung in #10) und vor Releases: `tools/smoke/` (siehe README dort) – Backend-Seiten aller
KLXM-AddOns und die Website mit Playwright, dazu die PHPStan-Regel des Cores gegen doppelt escapte Übersetzungen.
