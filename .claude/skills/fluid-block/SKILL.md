---
name: fluid-block
description: Eigenen fluid-Block (auf der Website „Element“) als Klasse mit Feld-Attributen im Projekt oder in einem AddOn anlegen – Felder, Bearbeiten direkt auf der Seite, Darstellungen, Ausgabe per output() oder Kit-View. Verwenden, wenn ein neues Element entstehen oder ein Modul des Cores zum Block werden soll.
---

# Eigener fluid-Block

Ein Block ist ein **Modul des Cores** (`#[AsModule]`) mit der Basisklasse von fluid. Felder sind Attribute an
Eigenschaften, der Core befüllt, prüft und speichert sie (JSON-Spalte `data` des Slices). fluid ergänzt Bearbeiten auf
der Website, Abschnitt, Darstellungen und Layout-Spalten. Vorlagen: `examples/block/Teaser.php`, `examples/block/Hinweis.php`;
Referenz: `docs/entwickler.md` → „Ein eigener Block“.

## 1. Basisklasse wählen

- Mit fluid_plus (Kit NativeCSS): `Klxm\FluidPlus\Kit\Native\FluidBlock` – Ausgabe passt zum aktiven Kit, Helfer wie
  `self::ratios()`, `self::sizes()`, Kit-Funktionen wie `fluid_link_attrs()`.
- Liegt der Block in einem AddOn, das auch ohne fluid_plus laufen soll: vor die Klasse
  `if (!class_exists(FluidBlock::class)) { return; }` (Erweiterungs-API, wie der YForm-Guard).
- Eigene Basis nur über `Klxm\Fluid\BlockModule` (abstrakt, verlangt `kit(): Kit`).

## 2. Klasse anlegen

Im Projekt unter `src/` (PSR-4 aus der `composer.json` des Projekts), z. B. `src/Block/Teaser.php`:

```php
<?php

namespace Project\Block;

use Klxm\Fluid\Field\{AsFluidBlock, Choice, Link, RichText, Text, VisibleIf};
use Klxm\FluidPlus\Kit\Native\FluidBlock;
use Override;
use Redaxo\Core\Content\AsModule;

use function Redaxo\Core\View\escape;

#[AsModule('fluid.teaser', 'Teaser')]              // Schlüssel mit „fluid.“, Typ = Teil nach dem letzten Punkt („teaser“)
#[AsFluidBlock(icon: 'star', group: 'Inhalt', nestable: true, variants: ['card' => 'Karte', 'plain' => 'Schlicht'])]
final class Teaser extends FluidBlock
{
    #[Text('Überschrift', required: true, maxLength: 80)]
    public string $title = '';

    #[RichText('Text')]
    public string $text = '';

    #[Choice('Ziel', choices: ['none' => 'Kein Link', 'link' => 'Link'], width: 'half')]
    public string $target = 'none';

    #[Link('Link', width: 'half')]
    #[VisibleIf('target', is: 'link')]
    public string $link = '';

    #[Override]
    public function output(): string
    {
        return '<div class="wrap"><h2 class="h3"' . $this->edit('title') . '>' . escape($this->title) . '</h2>'
            . '<div' . $this->edit('text', 'rich') . '>' . $this->text . '</div></div>';
    }
}
```

- Felder: alle des Cores (`Redaxo\Core\Form\Field\…`) oder die gleichnamigen in `Klxm\Fluid\Field\…` mit Zusätzen
  (`width: 'half'`, `variants: [...]`, `placeholder`, `search: false`). Nur in fluid: `RichText`, `Link`, `Icon`, `Geo`,
  `MediaCategory`, `YFormTable`, `YFormForm`, `YFormField`.
- Wiederholgruppen: `#[Collection('Karten', item: Card::class, itemLabel: 'Karte', titleField: 'title', max: 12)]` an
  `public array $items`; `Card` ist eine kleine Klasse mit eigenen Feld-Attributen.
- Gliedern: `#[Fieldset('…')]` (`Redaxo\Core\Form\Fieldset`), `#[Design]` schiebt Felder in den Reiter „Darstellung“,
  `#[VisibleIf('feld', is: …, not: …)]` blendet Felder ein.
- `#[AsFluidBlock]`: `icon`, `group`, `help`, `label`, `variants` (erste = Standard), `variantHelp`, `nestable`,
  `requires: 'yform'`, `reload`, `background`, `jsonld`, `drags`, `listTemplate`. Texte für die Redaktion direkt oder als
  `new Translatable('schluessel')` – in einem AddOn immer über dessen lang-Dateien (de_de und en_gb).

## 3. Ausgabe

- `$this->edit('feld')` macht ein Feld auf der Seite bearbeitbar; `'lines'` mehrzeilig, `'rich'` mit TipTap; in Listen
  `items.0.title`. `$this->context()` liefert den `Block` (Darstellung: `->variant()`).
- Ohne eigenes `output()` rendert das Kit `views/{typ}.php` mit `$b` (Block), `$d` (Werte als Array) und `$m` (Modul).
  Eine View im eigenen Kit legt der Skill `fluid-kit` an.
- Den Abschnitt (`<section>`) legt fluid selbst um die Ausgabe.
- CSP: kein `style`-Attribut, keine Inline-Skripte – Klassen des Kits oder `Klxm\Fluid\InlineStyle::class('…')`.
  Alles escapen (`escape()`); `RichText`-Werte sind schon bereinigt.

## 4. Bekannt machen und prüfen

```bash
php -l src/Block/Teaser.php
bin/console cache:clear          # Klassenerkennung neu einlesen
bin/console fluid:selftest       # Blöcke, Views, Standardwerte
```

Auf der Website: Bearbeiten → „+“ → Gruppe „Inhalt“ → „Teaser“. Die Rolle braucht das Modulrecht für `fluid.teaser`.

- Ändert sich später der Standardwert eines Feldes, gespeicherte Blöcke per `FLUID_DEFAULT_CHANGES` absichern
  (`docs/entwickler.md` → „Geänderte Standardwerte“).
- Ein vorhandenes Core-Modul wird zum Block: von `FluidBlock` statt `Module` erben, `#[AsFluidBlock]` an die Klasse,
  `$this->edit()` in `output()` – Felder bleiben. Vorhandene Slices behalten ihren Modulschlüssel.
