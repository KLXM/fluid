---
name: fluid-kit
description: Eigenes fluid-Kit (Gestaltung der ganzen Website) anlegen, das vom Kit „NativeCSS“ erbt – mit bin/console fluid:kit:create, #[AsFluidKit(parent: 'native')], eigenen Views, CSS, Seitenrahmen und Design-Vorlagen. Verwenden für ein Projekt-Design oder ein Kit als Composer-Paket.
---

# Eigenes fluid-Kit

Ein Kit bestimmt Seitenrahmen, CSS, Ausgabe der Blöcke (`views/{typ}.php`) und die Optionen des Style-Editors. Inhalte
gehören zu keinem Kit – beim Wechsel bleiben sie, nur die Gestaltung ändert sich. Ein Kit erbt von einem Eltern-Kit
und bringt nur mit, was es ändert. Das mitgelieferte Kit ist **`native`** („NativeCSS“, in fluid_plus unter
`kits/native/`); es gibt kein Kit „fluid“ mehr. Referenz: `docs/entwickler.md` → „Eigene Kits“, Klassen `Klxm\Fluid\Kit`,
`Klxm\Fluid\AsFluidKit`, Befehl `src/Console/KitCreateCommand.php`.

## 1. Anlegen

```bash
bin/console fluid:kit:create nature --label="Nature" --parent=native --view=hero,cards --template
```

- `key`: Kleinbuchstaben, Ziffern, `-` (2–31 Zeichen); `--parent` Standard ist `native` (`Kit::DEFAULT`).
- `--view` kopiert Views des Eltern-Kits zum Anpassen, `--template` den Seitenrahmen.
- Ziel ist `src/Kit/Nature/` im Projekt, Namensraum aus dem PSR-4-Eintrag für `src/` der Projekt-`composer.json`
  (sonst `Project\`). Der Befehl leert den Cache, damit das Kit sofort in der Auswahl steht.

Ergebnis:

| Datei | Inhalt |
|---|---|
| `NatureKit.php` | `#[AsFluidKit('nature', 'Nature', parent: 'native')] final class NatureKit extends Kit {}` |
| `kit.php` | Definition – nur Abweichungen, `$parent` = Definition des Eltern-Kits |
| `assets/css/kit.css` | eigenes CSS, geladen nach dem CSS des Eltern-Kits und der Blöcke |
| `views/hero.php` … | kopierte Views (`--view`) |
| `template.view.php` | kopierter Seitenrahmen (`--template`) |

Der Ordner des Kits ist der Ordner der Kit-Klasse (`Kit::path()`).

## 2. Anpassen

Jede Datei im Kit-Ordner ersetzt die gleichnamige des Eltern-Kits (`Kit::file()` sucht entlang der Vererbung):

- `views/{typ}.php` – Ausgabe eines Blocktyps mit `$b` (Block, `$b->edit('feld')`, `$b->variant()`), `$d` (Werte) und
  `$m` (Modul). Der Typ ist der Teil des Modulschlüssels nach dem letzten Punkt (`fluid.media_text` → `media_text`).
- `template.view.php` – Seitenrahmen; im Kopf `KitHead::render()` und `KitHead::htmlAttributes()` behalten.
- `assets/…` – einzelne Dateien, z. B. `assets/css/b-cards.css` statt der des Eltern-Kits.
- `functions.php` – zusätzliche Helfer (die des Eltern-Kits sind schon geladen).
- `kit.php` – wird über die Definition des Eltern-Kits gelegt:

```php
<?php // src/Kit/Nature/kit.php

return [
    'label' => 'Nature',
    'css' => ['css/kit.css'],                              // angehängt
    'backgrounds' => ['sand' => 'Sand'],                     // je Schlüssel ergänzt
    'assets' => ['css/b-gallery.css' => ['gallery']],        // CSS je Blocktyp, ergänzt
    'blocks' => [
        'hero' => ['variants' => ['leaf' => 'Mit Blatt']],     // Variante ergänzt, Ausgabe in views/hero.php
    ],
    'design' => $parent['design'],                         // Style-Editor; eigene Vorlagen unter ['presets']
];
```

`text` (Textformate für TipTap) wird je Gruppe ergänzt, alle anderen Einträge ersetzt. Innerhalb desselben
CSS-Frameworks erben (`parent: 'native'`); ein Kit anderer Art (z. B. Tailwind) lässt `parent` weg und bringt alle Views selbst mit.

Regeln: keine `style`-Attribute und keine Inline-Skripte in Views und Seitenrahmen (CSP); Texte für Besucher in der
Sprache der Seite; alles escapen.

## 3. Aktivieren und prüfen

1. Auf der Website: Website-Einstellungen → Reiter **Kit** → „Nature“ wählen (der Reiter erscheint ab zwei Kits).
2. `php -l` auf die PHP-Dateien; `bin/console fluid:selftest` (prüft u. a. die Views).
3. Eine Seite mit den geänderten Blöcken in allen Darstellungen und im Style-Editor ansehen, hell und dunkel.
4. Auf dem Server: Ordner ausrollen, dann `bin/console migrate` (veröffentlicht die Assets nach `assets/fluid-kits/{kit}/`).

## Varianten

- **Kit je Domain:** Extension Point `FLUID_KIT` liefert je Anfrage einen anderen Schlüssel.
- **Eigener Stil nur für eine Seite oder einen Bereich** braucht kein Kit: Style-Editor → „Gilt für“ (`Klxm\Fluid\Area`).
- **Als Composer-Paket:** ein AddOn (`"type": "redaxo-addon"` mit leerer AddOn-Klasse), denn `#[AsFluidKit]` wird nur im
  Projekt und in aktiven AddOns gefunden. Kit-Klasse, `kit.php`, `views/`, `assets/` liegen zusammen unter `src/`;
  nach `composer require` und `bin/console migrate` steht das Kit in der Auswahl.
