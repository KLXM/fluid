# Beispiel: fluid ohne fluid plus

Die Dateien der Anleitung „fluid ohne fluid plus: Schritt für Schritt zur eigenen kleinen Website“ (News auf
[fluid.klxm.de](https://fluid.klxm.de)) – eine kleine Website „Gärtnerei Musterstadt“ mit eigenem Template und eigenem
Design, gepflegt direkt auf der Seite. Geprüft mit einer frischen Installation nur mit fluid (`install-dev.sh --core`).

| Datei | Inhalt |
|---|---|
| `src/Template/DefaultTemplate.php` + `.view.php` | Template mit Menü; `KitHead` schreibt Titel, Canonical, Open Graph und JSON-LD |
| `public/css/site.css` | das ganze Design, mit CSS-Variablen (`--accent`, `--radius` …) |
| `src/Module/TextModule.php` | normales REDAXO-Modul – fluid pflegt es in der Seitenleiste |
| `src/Module/TextBild.php` | fluid-Element: `BlockModule`, `#[AsFluidBlock]`, `RichText`, `MediaPicker`, `edit()` |
| `src/Module/Aufruf.php` | fluid-Element mit dem Feld `Link` |
| `src/Module/Spalten.php` | Spalten (`LayoutBlock`) – das CSS dazu steht in `site.css` |
| `src/Kit/GaertnereiKit.php` + `kit.php` | optional: eigenes Kit nur mit Design-Werten – der Design-Editor ändert dann die Variablen aus `site.css` |

In ein Projekt kopieren (Namensraum `Project\…`, `composer.json` mit `"Project\\": "src/"`), dann
`composer dump-autoload` und `php bin/console cache:clear`. `site.css` steht im Template **vor** `KitHead::render()`, damit die
Werte des Design-Editors gewinnen.

Den Design-Bereich abschalten (z. B. in `Project::boot()`):

```php
Extension::register('FLUID_EDITOR_CONFIG', static fn (ExtensionPoint $ep): array => ['design' => null] + (array) $ep->subject);
```
