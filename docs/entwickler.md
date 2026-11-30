# fluid – Entwickler-Referenz

Technische Doku zu fluid für REDAXO 6. Einstieg und Installation: [README](../README.md).

## Inhalt

- [Ein eigener Block](#ein-eigener-block) · [Eigenes Template](#eigenes-template) · [Text-Editor (TipTap)](#text-editor-tiptap) · [Eigene Kits](#eigene-kits)
- [Extension Points](#extension-points)
- [YForm: Formulare und Datenlisten](#yform-formulare-und-datenlisten) · [Listen-Vorlagen](#listen-vorlagen) · [Einträge im Menü](#einträge-im-menü) · [Glossar](#glossar) · [Wissensbereich](#wissensbereich)
- [Blöcke in YForm-Tabellen](#blöcke-in-yform-tabellen-feld-fluid-blöcke) · [Datensätze auf der Website: Status, Versionen, neu anlegen](#datensätze-auf-der-website-status-versionen-neu-anlegen)
- [Adressen, Domains, SEO](#adressen-domains-seo)
- [Geänderte Standardwerte](#geänderte-standardwerte) · [Interaktives Bild](#interaktives-bild) · [Video-Links in der Lightbox](#video-links-in-der-lightbox) · [Termine (.ics)](#termine-ics) · [Fußbereich](#fußbereich)
- [Sprachen](#sprachen) · [Videos](#videos) · [Blog](#blog) · [Karten](#karten) · [Diagramme](#diagramme) · [Rechtstexte](#rechtstexte)
- [Versionen](#versionen) · [MCP-Server](#mcp-server) · [E-Mail](#e-mail)
- [Suche](#suche) · [Neu laden auf Aktion](#neu-laden-auf-aktion) · [Live-Aktualisierung](#live-aktualisierung) · [Präsenz der Redaktion](#präsenz-der-redaktion)
- [Konsole](#konsole) · [Rechte](#rechte) · [Gastzugang](#gastzugang-für-addons) · [Bausteine](#bausteine-später-eigene-addons) · [Aufbau des AddOns](#aufbau-des-addons) · [Mitentwickeln](#mitentwickeln)


## Ein eigener Block

Ein Block – auf der Website „Element“ – ist ein ganz normales Modul des Cores mit kleinen Extras, nur mit anderer Basisklasse: die Felder als Attribute an Eigenschaften, die Ausgabe in
`output()`. Der Core befüllt die Eigenschaften, speichert und prüft wie bei jedem Modul; fluid gibt Bearbeiten auf der
Website, Abschnitt (Hintergrund, Abstände, Sprungmarke), Darstellungen, Layout-Spalten und das Kit dazu. Im Projekt,
ohne das Kit zu ändern (`examples/block/`):

```php
// src/Block/Teaser.php
namespace Project\Block;

use Klxm\Fluid\Field\AsFluidBlock;
use Klxm\Fluid\Field\Link;
use Klxm\FluidPlus\Kit\Native\FluidBlock;
use Redaxo\Core\Content\AsModule;
use Redaxo\Core\Form\Field\{Text, Textarea};

use function Redaxo\Core\View\escape;

#[AsModule('fluid.teaser', 'Teaser')]
#[AsFluidBlock(icon: 'star', group: 'Inhalt', nestable: true)]   // nestable: darf in eine Layout-Spalte
final class Teaser extends FluidBlock
{
    #[Text('Überschrift', required: true, maxLength: 80)]
    public string $title = '';

    #[Textarea('Text', rows: 3)]
    public string $text = '';

    #[Link('Link')]                                           // Feld nur von fluid
    public string $link = '';

    public function output(): string
    {
        return '<div class="wrap"><h2 class="h3"' . $this->edit('title') . '>' . escape($this->title) . '</h2>'
            . '<p' . $this->edit('text', 'lines') . '>' . nl2br(escape($this->text), false) . '</p></div>';
    }
}
```

- `$this->edit('feld')` macht ein Feld direkt auf der Seite bearbeitbar (`'lines'` mehrzeilig, `'rich'` mit
  Formatierung mit TipTap, siehe [Text-Editor](#text-editor-tiptap); in Listen `items.0.title`). `$this->context()` ist der Block mit Darstellung (`variant()`) und Abschnitt.
- Ohne eigenes `output()` gibt der Block die View seines Kits aus: `views/{typ}.php` mit `$b` (Block), `$d` (Werte als
  Array, mit Standardwerten) und `$m` (das Modul mit den typisierten Eigenschaften). So haben die Blöcke von fluid ihre
  Ausgabe im Kit, damit jedes Kit sie anders gestalten kann. Den Abschnitt (`<section>`) legt fluid um die Ausgabe.
- Gespeichert wird wie beim Core: in der JSON-Spalte `data` des Slices je Feld unter seinem Schlüssel (Name der
  Eigenschaft in snake_case, `$buttonLink` → `button_link`, anders mit `key:`), dazu `variant` (Darstellung) und `tunes`
  (Abschnitt). Echte Slices mit Rechten, Arbeitsversion, Historie und Verwendungsliste (Medien, Seiten) des Cores.
  Datenbanken mit dem früheren Format von fluid (`{values, tunes}`) stellt `console fluid:upgrade:slices` um.
- Was den Blocktyp betrifft, ist statisch: `kit()`, `fields()`, `definition()`, `label()`, `variants()`.
  `BlockModule::classFor($key)` liefert die Klasse eines Blocks, `BlockModule::all()` alle; `->data()` die Werte eines
  Slices als Array.

**Vom Modul des Cores zum Block:** von `FluidBlock` statt `Module` erben, Schlüssel mit `fluid.`, `#[AsFluidBlock]` an die
Klasse – Felder und `output()` bleiben, wie sie sind. Für das Bearbeiten direkt auf der Seite `$this->edit('feld')` an
die Elemente setzen. Vorhandene Slices behalten ihren Modulschlüssel; neue Inhalte kommen mit dem Block.

**Felder.** Alle Felder des Cores (`Redaxo\Core\Form\Field\…`) funktionieren in Blöcken und in der Seitenleiste – auch
in gewöhnlichen Modulen. fluid bietet dieselben Felder unter **gleichem Namen** in `Klxm\Fluid\Field\…` an: als
Unterklassen mit allen Parametern des Cores und **zusätzlichen, optionalen** Parametern. Ohne sie verhalten sie sich
genau wie die des Cores; der Core kann sie überall verwenden (im Backend zeigt er sein eigenes Formular).

| Feld (Core) | Ergänzungen von fluid (optional) |
|---|---|
| `Text`, `Email`, `Url`, `Textarea` | `placeholder`, `search: false` (nicht in den Suchindex; Text/Textarea) |
| `Number`, `Checkbox`, `Choice`, `DatePicker`, `TimePicker`, `DateTimePicker`, `ArticlePicker` | – |
| `MediaPicker` | `preview: true` (Core) zeigt in fluid ein Bildfeld mit Bildbearbeitung, sonst eine Dateiauswahl |
| `Collection` | `itemLabel` (Bezeichnung eines Eintrags, „+ Karte“), `titleField` (Feld als Titel des zugeklappten Eintrags) |
| alle | `width: 'half'` (halbe Breite in der Seitenleiste), `variants: ['…']` (nur in diesen Darstellungen) |

Warum Ergänzungen: Die Seitenleiste ist schmal und zeigt je Darstellung andere Felder – Breite und Darstellung gibt es
im Formular des Cores nicht. `placeholder` fehlt dem Core bei Textfeldern; `search` steuert die Suche von fluid;
`itemLabel` und `titleField` machen lange Listen in der Seitenleiste übersichtlich.

**Wiederholgruppen** sind die `Collection` des Cores: jeder Eintrag ist ein Objekt einer kleinen Klasse mit eigenen
Feldern, die Ausgabe bekommt eine Liste dieser Objekte, gespeichert wird eine Liste der Werte je Schlüssel.

```php
final class Card
{
    #[MediaPicker('Bild', preview: true)]
    public ?Media $image = null;

    #[Text('Titel', required: true, maxLength: 90)]
    public string $title = '';
}

/** @var list<Card> */
#[Collection('Karten', item: Card::class, itemLabel: 'Karte', titleField: 'title', max: 12)]
public array $items = [];
```

**Felder nur von fluid** (eigene Namen; Unterklassen von `Text`, `Textarea` bzw. `Choice` des Cores):

| Feld | | Wert |
|---|---|---|
| `RichText` | formatierter Text | bereinigtes HTML |
| `Link` | Seite (Linkmap), `#anker`, `https://…`, `mailto:`, `tel:` | `redaxo://12` bzw. Adresse |
| `Icon`, `Geo` | Symbol des Kits, Ort mit Adresssuche | Name, „Breite, Länge“ |
| `MediaCategory`, `Blog` | Kategorie des Medienpools, Blog | ID |
| `YFormTable`, `YFormForm`, `YFormField` | Tabelle, Formular-Klasse, Feld der gewählten Tabelle | Name |

Auswahlen aus Code: `choices: static function (): array { return Klasse::liste(); }` (wie beim Core; Pfeilfunktionen
sind in Attributen nicht erlaubt) oder ein `ChoiceProvider`.

**Lange Formulare gliedern.** Gruppiert wird wie im Formular des Cores mit `#[Fieldset]`: Die Gruppe beginnt an der
Eigenschaft und reicht bis zur nächsten. Im Backend wird daraus ein `<fieldset>`, auf der Website ein Abschnitt zum
Aufklappen. Offen ist ein Abschnitt, wenn ein Pflichtfeld darin leer ist. Sonst ist nur der erste offen, und auch nur,
wenn kein Feld darüber steht. Mit dem Marker `#[Design]` kommt ein Feld (neben `#[Fieldset]` die ganze Gruppe) in den
Reiter „Darstellung“, neben die Darstellung des Blocks. Die Seitenleiste zeigt die Reiter **Inhalt | Darstellung |
Abschnitt**, aber nur, wenn es mehr als einen gibt. Fehler öffnen ihren Reiter und ihren Abschnitt.

**Bedingte Felder** mit `#[VisibleIf]`, einem Marker wie `#[Translated]` des Cores:

```php
use Klxm\Fluid\Field\{Design, VisibleIf};
use Redaxo\Core\Form\Fieldset;

#[Choice('Medium', choices: ['image' => 'Bild', 'video' => 'Video'])]
public string $kind = 'image';

#[Url('Video-Adresse', required: true)]
#[VisibleIf('kind', is: 'video')]           // is: Wert oder Liste (einer genügt), not: keiner davon
public string $video = '';

#[Fieldset('Button')]
#[Text('Button-Text')]
public string $buttonLabel = '';

#[Url('Button-Link')]
#[VisibleIf('button_label')]                // ohne is/not: sobald gesetzt; filled: false = solange leer
public string $buttonLink = '';

#[Fieldset('Gestaltung')]
#[Design]
#[Choice('Ausrichtung', choices: ['left' => 'Links', 'center' => 'Mitte'])]
public string $align = 'left';
```

Mehrere `#[VisibleIf]` müssen alle gelten. In einer Wiederholgruppe ist das Feld desselben Eintrags gemeint, sonst das
Feld des Blocks; `variant` ist die Darstellung. Ein ausgeblendetes Feld behält seinen Wert (Hin- und Herschalten verliert
nichts) und ist solange kein Pflichtfeld. Die Bedingung steuert nur das Formular; die Ausgabe prüft selbst, was sie
zeigt. Dieselbe Gliederung mit `#[Fieldset]` gilt auch für Meta-Schemas in den Seiteneinstellungen (Panels).

**Block** (`#[AsFluidBlock]`): `icon`, `group`, `help`, `label` (Standard: Name aus `AsModule`), `variants` (Darstellungen,
erste = Standard), `variantHelp`, `nestable` (`true` oder Liste der Varianten), `background`, `requires` (`'yform'`),
`reload` (Teil der Seite ohne Neuladen aktualisieren), `jsonld` (strukturierte Daten, z. B.
`['type' => 'faq', 'items' => 'items', 'question' => 'q', 'answer' => 'a']`), `drags` (Greifer auf der Seite:
`[['field' => 'measure', 'target' => '.prose', 'class' => 'prose--m-{v}', 'label' => 'Textbreite']]`).

Beschriftungen und Darstellungen ändern, ohne die Klasse anzufassen: Kit (`kit.php` → `'blocks'`) oder Extension Point
`FLUID_BLOCK_DEFINITION`. Neue Felder gehören als Eigenschaften in die Klasse (bzw. eine abgeleitete) – nur sie speichert
der Core.

### Geänderte Standardwerte

Ändert sich der Standardwert eines Blockfelds (oder kommt ein Feld dazu, dessen Standard anders aussieht als bisher), sähen
gespeicherte Blöcke ohne Wert nach einem Update anders aus. `Klxm\Fluid\DefaultChanges` schreibt deshalb einmal je Änderung
den bisherigen Zustand in alle gespeicherten Blöcke ohne Wert – Slices (Live- und Arbeitsversion), Versionen
(`rex_article_slice_history`) und Felder „Fluid-Blöcke“ in YForm-Tabellen. Danach gilt der neue Standard nur für neue
Blöcke. Läuft bei `console migrate` (und mit `console fluid:upgrade:defaults`, auch `--dry-run`); erledigte Änderungen merkt
sich die Konfiguration `block_defaults`; vorhandene Werte (auch `null`) bleiben.

```php
// Eigener Block, neuer Standard „gross“ statt bisher „klein“ für das Feld size:
#[AsExtension]   // bzw. Extension::register('FLUID_DEFAULT_CHANGES', …) in boot()
public static function defaults(ExtensionPoint $ep): array
{
    return $ep->subject + ['2026-12-teaser-size' => ['teaser' => ['size' => 'klein']]];   // Kennung => [Blocktyp => [Feld => bisher]]
}
```

Eingebaut (1.0.0-beta.9): Text + Bild `valign` = `center`, Bildergalerie `single_size` = `grid`, Scrollytelling `ratio` = `4:5`.

**Gewöhnliche Module in der Seitenleiste:** fluid zeigt die Felder jedes Moduls mit Feld-Attributen (auch `Collection`
und die Felder von fluid) in seinem Formular und speichert über das Formular des Cores – mit dessen Prüfungen und
`validate()`. Nur Module mit eigenem `input()` und Mehrfachauswahlen von Medien bzw. Seiten öffnen das Formular des Cores.

**Gewöhnliche Module hinzufügen:** Module, deren Felder das Formular von fluid vollständig zeigt, stehen auch in der Auswahl
auf der Website (Gruppe „REDAXO-Module“) – mit Modulrecht, erlaubt im Template (`isModuleAllowed()`) und in der Kategorie
(`isAllowedInCategory()`). Zuerst öffnet ihr Formular (Standardwerte, `ArticleSlice::forNewSlice()`), erst „Übernehmen“
legt den Slice an – geprüft wie im Backend (`ModuleForm::create()`), es entstehen keine leeren Slices. Nicht in
Layout-Spalten und nicht für Gäste der Demo.

## Eigenes Template

fluid braucht kein eigenes Template. **Bearbeiten auf der Website und normale Module funktionieren mit jedem Template:**
die Leiste hängt sich per `OUTPUT_FILTER` an jede Seite, Module erscheinen in der Seitenleiste, sofern das Template sie
erlaubt (`isModuleAllowed()`).

Für die **Elemente und das Design von fluid** (Styles des Kits, Design-Leiste, Schriften, Skripte der Elemente) und den
**Seitenkopf** (Titel, Canonical, hreflang, Open Graph, JSON-LD) kommen zwei Zeilen dazu – `Klxm\Fluid\KitHead`:

```php
<?php

use Klxm\Fluid\KitHead;
use Redaxo\Core\Content\ArticleContent;

return static function (ArticleContent $content): void { ?>
    <!DOCTYPE html>
    <html lang="de" <?= KitHead::htmlAttributes() ?>>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <?= KitHead::render() ?>
    </head>
    <body>
        <main id="main"><?= $content->renderContent() ?></main>
    </body>
    </html>
<?php };
```

- `KitHead::render()` setzt nur eine Markierung. Ersetzt wird sie am Ende der Anfrage (`OUTPUT_FILTER`, früh), wenn bekannt
  ist, welche Elemente die Seite nutzt – geladen werden nur deren Styles – und welche SEO-Angaben sie setzen
  (`PageSettings::override()`). Der Kopf darf also vor dem Inhalt stehen. Kein eigenes `<title>`: das schreibt `render()`.
- `KitHead::htmlAttributes()` – Klassen des Designs an `<html>` (Palette, Kopf, Knöpfe …) und `data-fluid-classes` für die
  Vorschau der Design-Leiste.
- Was im Kopf steht, bestimmt das aktive Kit: `Kit::head()` (Standard), überschrieben vom Kit „NativeCSS“
  (`NativeKit::head()`, Cascade Layers). Ein eigenes Kit überschreibt `head()` nur, wenn es einen anderen Aufbau braucht;
  die Helfer `titleTags()`, `stylesheets()` und `script()` stehen bereit. Der Seitenrahmen des Kits „NativeCSS“ nutzt `KitHead` selbst.
- Kopf, Menü und Fuß des Kits gibt es nur im Seitenrahmen des Kits; im eigenen Template baut man sie selbst (Menü z. B. mit
  nav, siehe README).

## Ohne fluid plus: eigenes Design im Design-Editor

Ohne Kit (`BareKit`) gibt es nichts zu gestalten – der Knopf „Design“ fehlt dann. Damit der Design-Editor die Farben und
Formen des **eigenen** Templates ändert, genügt ein Kit ohne Ansichten: eine Klasse mit `#[AsFluidKit]` und daneben eine
`kit.php` mit `design` → `groups` → `tokens`. Jeder Wert wird eine CSS-Variable (`var`), die das eigene Stylesheet nutzt.
Das Kit ist ohne fluid plus automatisch aktiv (es ist das einzige). Eigene Elemente geben in `kit()` `Kit::active()` zurück
– ohne Kit ist das `BareKit`.

```php
#[AsFluidKit('gaertnerei', 'Gärtnerei')]
final class GaertnereiKit extends Kit {}
```

```php
// kit.php neben der Klasse
return ['design' => ['groups' => [
    ['id' => 'farben', 'label' => 'Farben', 'tokens' => [
        ['name' => 'accent', 'label' => 'Akzent', 'type' => 'color', 'var' => '--accent', 'default' => '#2f6b3b'],
    ]],
]]];
```

Das Stylesheet steht im Template **vor** `KitHead::render()`, damit die Werte des Design-Editors gewinnen. Den
Design-Bereich ganz abschalten: `FLUID_EDITOR_CONFIG` mit `design` = `null`
(`Extension::register('FLUID_EDITOR_CONFIG', static fn (ExtensionPoint $ep): array => ['design' => null] + (array) $ep->subject);`).
Vollständiges Beispiel: `examples/ohne-kit/`.

## Eigene Kits

Ein Kit bestimmt die Gestaltung der ganzen Website: Seitenrahmen, CSS, Ausgabe der Blöcke, Design-Optionen. fluid selbst
bringt kein Kit mit; ohne Kit bearbeitet es die Module und Templates des Projekts (`BareKit`). fluid_plus liefert genau ein
Kit: **`native`** („NativeCSS“, `kits/native/`, Standard `Kit::DEFAULT`). Weitere Kits liegen im Projekt oder kommen als
Composer-Paket; welches gilt, wählen Admins unter **Website → Kit** (der Reiter erscheint, sobald es mehr als ein Kit gibt).

Das Kit „NativeCSS“ baut auf [NativeCSS](https://github.com/skerbis/nativecss) auf: `src/Module/` (Blockklassen), `views/`,
`kit.php`, `design.php`, `functions.php`, `lang/`, `demo/media/`. Das frühere Kit „fluid“ ist darin aufgegangen
(Grund-Definition `base.php`, Views `views/base/`, Grund-CSS `assets/css/site.css`). Die Reihenfolge der Cascade Layers
(`tokens, reset, base` von NativeCSS, dann das Grund-CSS der Elemente als Layer `fluid`, dann `helpers, components`, dann
`native`) steht in `NativeKit::head()` (`kits/native/src/NativeKit.php`), die Brücke von der Design-Leiste (`--f-…`) zu den
Tokens von NativeCSS (`--ncss-…`) in `assets/css/native.css`.

**Inhalte bleiben beim Wechsel.** Die Block-Module (`fluid.hero`, `fluid.cards` …) gehören zu keinem Kit, sie zeigen
sich im gewählten. Eigene Kits erben vom Kit `native` (`parent: 'native'`) und bringen nur mit, was sie ändern –
alle Blöcke sind also immer da, und Updates von fluid_plus kommen beim abgeleiteten Kit mit an.

### Anlegen

```bash
php bin/console fluid:kit:create nature --label="Nature" --view=hero,cards --template
```

Legt `src/Kit/Nature/` im Projekt an:

| Datei | |
|---|---|
| `NatureKit.php` | Anmeldung: `#[AsFluidKit('nature', 'Nature', parent: 'native')] final class NatureKit extends Kit {}` |
| `kit.php` | Definition – nur, was vom Eltern-Kit abweicht (`$parent` steht bereit) |
| `assets/css/kit.css` | eigenes CSS, geladen nach Grund- und Block-CSS des Eltern-Kits |
| `views/hero.php` … | mit `--view` kopierte Views zum Anpassen |
| `template.view.php` | mit `--template` kopierter Seitenrahmen |

### Was ein Kit ersetzen kann

Jede Datei im Kit-Ordner ersetzt die gleichnamige des Eltern-Kits, alles andere gilt von dort:

- `views/{typ}.php` – Ausgabe eines Blocktyps (`$b` = Block, `$d` = Daten, wie beim eigenen Block); die Felder stehen
  in den Blockklassen (`kits/native/src/Module/` in fluid_plus)
- `template.view.php` – Seitenrahmen (Kopf, Menü, Fuß); Vorlage ist `kits/native/template.view.php` in fluid_plus
- `head()` in der Kit-Klasse – Inhalt des Seitenkopfs (Styles, Skripte), siehe [Eigenes Template](#eigenes-template)
- `assets/…` – einzelne Dateien, z. B. `assets/css/b-cards.css` statt der des Eltern-Kits
- `functions.php` – zusätzliche Hilfsfunktionen (die des Eltern-Kits sind schon geladen)
- `kit.php` – Definition, über die des Eltern-Kits gelegt:

```php
<?php // src/Kit/Nature/kit.php
return [
    'label' => 'Nature',
    'css' => ['css/kit.css'],                                   // Stylesheets für jede Seite (angehängt)
    'backgrounds' => ['sand' => 'Sand'],                          // ergänzt die Hintergründe
    'assets' => ['css/b-gallery.css' => ['gallery']],             // CSS je Blocktyp (ergänzt)
    'blocks' => [                                                // je Blocktyp über die Blockklasse gelegt
        'hero' => ['variants' => ['leaf' => 'Mit Blatt']],          // neue Variante, Ausgabe in views/hero.php
    ],
    'design' => $parent['design'],                              // Style-Editor; eigene Vorlagen unter ['presets']
];
```

`backgrounds` und `assets` werden je Schlüssel ergänzt, `text` je Gruppe ([Textformate](#textformate-im-kit)), `css`
wird angehängt, alle anderen Einträge ersetzt. `blocks` legt
sich über die Definition aus der Blockklasse: `variants` und `variant_help` werden ergänzt, `fields` angehängt, alles
andere (z. B. `label`, `help`) ersetzt.

### Textformate im Kit

Was Redakteure im Text auszeichnen können, bringt das Kit mit – passend zu seinem CSS. Optional: Ein Kit ohne `text` hat
die Formate seines Eltern-Kits. Jede Angabe ist `Klasse => Bezeichnung`:

```php
'text' => [
    'paragraphs' => ['t-quote' => 'Großes Zitat'],                    // Absatzformat
    'headings' => ['h-line' => 'Mit Linie'],                          // für jede Überschrift, Ebene bleibt
    'colors' => ['c-brand' => 'Markenfarbe'],                         // Textfarbe für markierten Text
    'lists' => [
        'list-arrows' => 'Pfeile',                                    // für ul und ol
        'list-steps' => ['label' => 'Schritte', 'list' => 'ol'],      // nur nummerierte Listen
    ],
    'links' => ['btn btn--primary' => false, 'button' => 'Button'],   // false nimmt ein geerbtes Format weg
],
```

Der Editor bietet genau diese Formate an (Menüs „Blockformat“, „Textformat“, Listenformat und Linkformat), und die Ausgabe
behält nur diese Klassen (`RichText::html()`, `Klxm\Fluid\TextFormats`). Wechselt die Website das Kit, fallen Klassen des
anderen Kits bei der Ausgabe weg – der Text bleibt. Bilder gibt es im Text nicht. Kit „NativeCSS“: aus der
Grund-Definition (`base.php`) Absatzstile `t-*`, Überschrift „Groß“ `h-display`, Farben
`c-accent|secondary|muted|success|warning|danger`, Häkchen-Liste `check`; dazu Farbverlauf für Überschriften, die Listen
`ncss-list--dot|dash|divided|steps` und statt der Buttons `btn btn--primary|secondary` die Buttons `ncss-btn ncss-btn--primary|secondary|ghost`.

**Wie die Formate in den Editor kommen:** fluid meldet sie bei TipTap an wie jedes andere AddOn, als Klasse
`Tiptap\KitStyles` mit `#[AsTiptapStyles('fluid.kit', 'fluid-Kit', profiles: ['tiptap.fluid'])]`. Formate anderer AddOns und
des Projekts kommen auf demselben Weg dazu, etwa ein Link „Cookie-Einstellungen“ eines Consent-AddOns. Die Ausgabe
(`RichText::html()`) behält genau die Klassen, die das Profil `tiptap.fluid` dann kennt
(`Tiptap::profile('tiptap.fluid')->styleClasses('a')`):

```php
#[AsTiptapStyles('project.text', 'Projekt', profiles: ['tiptap.fluid'])]
final class ProjectStyles extends StyleDefinition
{
    public function styles(): array
    {
        return ['inlineStyles' => [['label' => 'Preis', 'class' => 'price']]];
    }
}
```

Die Kennung hat ein Präfix wie die fluid-Elemente (`project.text`). Eine Klasse im Projekt mit der Kennung `fluid.kit`
ersetzt die von fluid. Mehr dazu in der Doku von TipTap, Abschnitt „Formate anmelden“.

**Design-Werte** speichert jedes Kit für sich. Solange ein abgeleitetes Kit keine eigenen hat, übernimmt es die seines
Eltern-Kits – nach dem Wechsel sieht die Website also zunächst aus wie vorher.

**Assets** veröffentlicht fluid nach `assets/fluid-kits/{kit}/`: bei `console migrate` komplett, im Betrieb je Datei,
sobald sie fehlt oder sich geändert hat. Relative Pfade im CSS zeigen auf `assets/` des eigenen Kits.

### NativeCSS im Kit „NativeCSS“

**Nur laden, was die Seite braucht.** Der Seitenrahmen lädt `assets/css/ncss-base.css` – das Manifest `ncss.css` von
NativeCSS ohne die Komponenten, die nur einzelne Blöcke brauchen (`Kit\Native\NcssUpdate::ON_DEMAND`) oder die fluid nicht
verwendet (`::UNUSED`). Die Komponenten für Blöcke stehen in `kit.php` → `assets` als kleine Wrapper (`css/ncss-video-player.css`
= `@import url("../ncss/components/video-player.css") layer(components);`) und mit ihren Skripten aus `ncss/js/` – geladen
werden sie wie das CSS der Blöcke von fluid nur auf Seiten mit diesem Block bzw. dieser Variante. Feinere Schlüssel setzt die
View selbst: `Kit::active()->markUsed('video', '@player')` nur bei eigener Videodatei, `'stats', '@count'` nur bei zählbaren
Werten, `'@reveal'` (Block) bei einem Einblend-Effekt. Beim Bearbeiten lädt fluid alle CSS-Dateien, aber keine Skripte der
Blöcke: Player, Laufband & Co. zeigen dann ihre Form ohne JavaScript (Player des Browsers, statischer Vergleich).

**Einblend-Effekt (Abschnitt).** Ein Kit bietet Effekte über `kit.php` an; ohne den Eintrag fehlt die Option:

```php
'reveal' => [
    'fade' => ['label' => 'Sanft einblenden', 'class' => 'ncss-reveal ncss-reveal--fade ncss-reveal--once', 'attr' => 'data-ncss-reveal'],
],
```

Gespeichert wird `tunes.reveal`; `Block::sectionClass()`/`revealAttrs()` setzen Klasse und Attribut – nicht beim
Bearbeiten, nicht beim ersten Block, nicht bei „Dezente Animationen“ aus. „Bewegung reduzieren“ regelt das CSS des Kits.

**Darstellungen nur in diesem Kit.** `kit.php` → `blocks` → `media_text` ergänzt „Morphing beim Scrollen“ (`morph`,
`.ncss-morph`, CSS `css/ncss-morph.css` über `media_text:@morph`). Einem Kit, das nicht von `native` erbt, fehlt die
Darstellung in der Auswahl; ein so gespeicherter Block erscheint dort wie „Bild rechts“.

**Darstellung für Besucher.** Website → Kopf, Fuß & Hinweis → „Darstellungs-Knopf für Besucher anzeigen“ (`visitor_prefs`,
Standard aus; `visitor_prefs_fonts` für die Lese-Schriften) gibt im Seitenrahmen `ncss/js/preferences-early.js` und
`js/prefs-theme.js` synchron vor den Stylesheets aus, dazu `css/ncss-preferences.css` (+ `-fonts.css`), `preferences.js`
(defer) und `<ncss-preferences settings="…">` zweimal: in der Kopfleiste (breit) und im Menü (schmal). `theme` fehlt in
`settings`, wenn das Design kein dunkles Schema erlaubt. Die Attribute am `<html>` (`data-theme`, `data-contrast`,
`data-motion`, `data-text-scale`, `data-ncss-font` …) wirken über NativeCSS; damit auch die Blöcke von fluid folgen:
Design-Werte mit `'dark' => ['attr' => 'data-theme']` (dunkle Werte bei `dark`, nicht bei `light`), `js/prefs-theme.js`
setzt `is-dark` bzw. nimmt `has-dark` (bei „Bewegung: Reduziert“ auch `has-motion`) zurück, `native.css` leitet Kontrast und
Lese-Schrift auf `--f-…` um. Platz: in den Werkzeugen der Kopfleiste, sobald die Navigation dort steht, sonst im Menü.

**Kopfleiste.** Marke, Menü und Werkzeuge stehen immer in einer Zeile. Ob das Menü hineinpasst, entscheidet NativeCSS
(ab 1.3) schon ohne JavaScript per Container Query an der Breite der Kopfzeile (`.ncss-topbar-inner` ist Container
`ncss-nav`): `NativeKit::navFit()` schätzt aus Menüpunkten, Marke, Sprachen, Darstellungs-Knopf, Suche und Handlungsaufruf die
nötige Zeilenbreite und schreibt sie als `data-ncss-nav-fit="N"` (rem, 24–120 in Vierer-Schritten) an `.nv-nav`; über 120rem
steht immer die Menü-Schaltfläche (`.ncss-nav--compact`). `ncss/js/nav.js` misst danach genau nach und setzt
`data-ncss-nav-auto="inline|compact"` (hat Vorrang, Hysterese 24 px, Ereignis `ncss-nav-change`). Alle Wege setzen denselben
Schalter `--ncss-nav-compact` an der Nav und ihren Geschwistern in der Zeile – `native.css` schreibt jede Regel nur einmal:

```css
.mein-werkzeug { --_d: var(--ncss-nav-compact) none; display: var(--_d, inline-flex); }  /* kompakt: none, sonst inline-flex */
```

Sprachen (`.nv-langs` → `.nv-nav__langs`), Darstellungs-Knopf und Handlungsaufruf (`.nv-head-cta` → `.nv-nav__cta`) wandern
nur im Kompakt-Zustand ins Menü – wer eigene Werkzeuge ergänzt, blendet sie ebenfalls über den Schalter aus, sonst schafft
das Ausblenden Platz, das Menü passt wieder, und die Leiste springt hin und her.

#### Klassen auf Basis von YForm

YForm ist optional. Die Klassensuche von REDAXO 6 lädt aber jede Klasse unter `src/` – eine Klasse, die von YForm erbt,
bricht ohne YForm mit „Class … not found“ ab (z. B. bei `migrate`). Solche Dateien beginnen deshalb nach den `use`-Zeilen mit

```php
// Nur mit YForm (fluid läuft auch ohne)
if (!class_exists(Field::class)) {
    return;
}
```

`php tools/check-optional.php` prüft das (auch in der CI).

#### NativeCSS aktualisieren

```bash
# im Repo von fluid_plus, ohne REDAXO
php tools/ncss-update.php --from=../nativecss --dry-run     # zeigen, was sich ändert
php tools/ncss-update.php --from=../nativecss --ref=v1.5.0  # genau diesen Git-Stand übernehmen
php tools/ncss-update.php --tag=v1.5.0                      # Release/Tag/Branch von GitHub (Zip)

# in einer Installation (schreibt nach kits/native/assets – unter vendor/ nur zum Ausprobieren, --target für die Arbeitskopie)
php bin/console fluid:kit:ncss-update --from=/pfad/zu/nativecss [--ref=HEAD] [--tag=…] [--target=…/kits/native/assets] [--dry-run]
```

Kopiert `dist/` unverändert nach `assets/ncss/` (CSS, `components/`, `helpers/`, `js/`, `fonts/` mit den OFL-Lizenzen
und die LICENSE; nicht `integrations/`), entfernt Dateien, die es upstream nicht mehr gibt, schreibt `assets/ncss/VERSION.txt` (Version aus `package.json`, Commit,
Datum, Quelle; „nicht committete Änderungen“, wenn die Arbeitskopie ohne `--ref` schmutzig war) und erzeugt
`assets/css/ncss-base.css` neu. Eigenes von fluid (`assets/css/native.css`, Wrapper, Views, Seitenrahmen) bleibt
unberührt. Fehlt upstream eine Datei aus `ON_DEMAND`, bricht der Befehl ab. In einer Installation danach `php bin/console migrate` – das veröffentlicht die neuen Dateien nach
`assets/fluid-kits/native/` (Dateien, die nur per `@import` geladen werden, kopiert fluid im Betrieb nicht einzeln; ohne
`migrate` fehlen sie, z. B. eine neue Komponente). Danach die Seiten im Kit ansehen
(Komponenten mit neuen Klassen brauchen ggf. Anpassungen in `native.css`) und `VERSION.txt` mit committen. Neue
Komponenten, die fluid nutzen soll: in `ON_DEMAND` eintragen, Wrapper anlegen und in `kit.php` → `assets` abbilden.
Neue Skripte unter `js/` kommen mit (`dist/js` wird ganz kopiert); braucht eine Komponente ein weiteres Skript – etwa
`js/media-core.js`, den gemeinsamen Kern der Player ab NativeCSS 1.4 –, steht es in `kit.php` → `assets` **vor** den
Skripten, die es nutzen (Reihenfolge der Abbildung = Reihenfolge der `<script defer>`), dann lädt es genau einmal.

Datenliste als Tabelle mit „Spalten sortierbar“: Spalten aus Ganzzahl- und Dezimalfeldern bekommen
`data-sort-type="number"` und `data-sort-align="end"` (rechtsbündig, Klasse `dl-num`), Datumsfelder `data-sort-type="date"`;
die Zellen tragen den gespeicherten Wert als `data-sort-value` (Datum ISO 8601), sortiert wird also unabhängig von der
Anzeige (`YFormBridge::sortType()`, `::sortValue()`).

### Als Composer-Paket

Ein Kit für mehrere Projekte ist ein eigenes Composer-Paket – und zwar ein **AddOn** (Typ `redaxo-addon` mit
AddOn-Klasse): REDAXO sucht Klassen mit Attributen (`#[AsFluidKit]`) nur im Projekt und in aktiven AddOns, nicht in
beliebigen Paketen unter `vendor/`. Die Dateien des Kits (`kit.php`, `views/`, `assets/` …) liegen neben der Kit-Klasse.

```json
{
    "name": "acme/fluid-kit-nature",
    "type": "redaxo-addon",
    "require": { "klxm/fluid": "*@dev" },
    "autoload": { "psr-4": { "Acme\\FluidKitNature\\": "src/" } },
    "extra": { "redaxo": { "addon-class": "Acme\\FluidKitNature\\NatureAddon" } }
}
```

`src/NatureAddon.php` ist eine leere AddOn-Klasse (`final class NatureAddon extends Addon {}`), `src/NatureKit.php` die
Kit-Klasse, daneben `src/kit.php`, `src/views/` und `src/assets/`. Nach `composer require` und `console migrate` steht
das Kit in der Auswahl. Ein Kit kann auch von einem anderen Kit als `native` erben (`parent: 'nature'`).

### Kit je Domain

Standard ist ein Kit für die ganze Instanz. Per Extension Point `FLUID_KIT` lässt es sich je Anfrage wählen:

```php
Extension::register('FLUID_KIT', static fn (ExtensionPoint $ep) => 'shop.example.org' === Request::server('HTTP_HOST', 'string', '') ? 'nature' : $ep->subject);
```

## Extension Points

| Name | Subject | Params | Zweck |
|---|---|---|---|
| `FLUID_BLOCK_DEFINITION` | Definition (array) | `type`, `module`, `kit` | Felder ergänzen, Beschriftungen ändern |
| `FLUID_BLOCK_VIEW` | Pfad der View | `type`, `variant`, `block` | Ausgabe eines Blocks überschreiben |
| `FLUID_SETTINGS_SCHEMA` | Reiter der Website-Einstellungen | – | eigene Einstellungen (lesen mit `setting('name')`) |
| `FLUID_SEARCH_DOCUMENT` | Dokument (array) oder null | `article` | Suchindex ergänzen, Seiten ausschließen |
| `FLUID_STRUCTURED_DATA` | JSON-LD (`@graph`) | `article`, `url`, `org`, `lang` | schema.org ergänzen |
| `FLUID_SITE_TRANSLATIONS` | Übersetzungen (array) | `code` | feste Texte des Kits für eine Sprache ergänzen/ändern |
| `FLUID_EDITOR_CONFIG` | Einstellungen des Editors | `article`, `user` | Blöcke/Menüpunkte für Rollen ausblenden |
| `FLUID_KIT` | Schlüssel des Kits | – | Kit je Anfrage wählen, z. B. je Domain |
| `FLUID_DEFAULT_CHANGES` | Änderungen (Kennung => [Typ => [Feld => bisher]]) | – | bestehende Blöcke behalten ihr Aussehen (siehe [Geänderte Standardwerte](#geänderte-standardwerte)) |
| `FLUID_HOTSPOT_EDITORS` | Liste (`url`, `label`, `title`) | – | weiterer Editor für das Feld „Markierungen“ (siehe [Interaktives Bild](#interaktives-bild)) |
| `FLUID_HOTSPOT_TERM` | `null` | `key` | Glossar-Begriff einer Markierung: `['term', 'short', 'url']` – das Glossar von fluid antwortet selbst (Slug oder Begriff) |
| `FLUID_MENU_ENTRIES` | Menüpunkte (`label`, `href`, `current`, `active`, `children`, `entry`) | `article`, `language`, `config` | Einträge im Menü ändern (siehe [Einträge im Menü](#einträge-im-menü)) |
| `FLUID_LIST_TEMPLATES` | Vorlagen (Schlüssel => `name`, `options`, `tables`, `default`, `block`) | `table`, `block` | Listen-Vorlagen vordefinieren (siehe [Listen-Vorlagen](#listen-vorlagen)) |

Das Routing hat eigene Extension Points als Klassen (wie der Core), Namespace `Klxm\Routes\ExtensionPoint`:

| Klasse | Subject | Eigenschaften | Zweck |
|---|---|---|---|
| `ArticleMeta` | `PageMeta` | `article`, `match` | Meta-Angaben der Seite, bevor Eintrag und Overrides dazukommen (fluid trägt hier die SEO-Felder ein) |
| `PageMetaResolved` | `PageMeta` | `article`, `match` | fertige Meta-Angaben kurz vor der Ausgabe – ändern, eigene Tags, JSON-LD |
| `SitemapEntries` | Einträge (`loc`, `lastmod`, `alternates`, `images`) | `site`, `domain` | Adressen der sitemap.xml ergänzen, ändern, entfernen |
| `RobotsTxt` | Text | `part` (`rules` bzw. `text`) | Regeln ersetzen (`rules`, fluid setzt hier den eigenen Text der Website) bzw. fertigen Text ergänzen |
| `RoutesRebuilt` | – | `source` | Adressen wurden neu berechnet (Seiten bzw. eine Quelle) |

Angemeldet wie im Core, z. B. als Methode mit `#[AsExtension]` – der Name kommt aus dem Typ des Parameters:

```php
#[AsExtension]
public static function head(PageMetaResolved $ep): PageMeta
{
    return $ep->subject->add(HeadTag::meta('theme-color', '#1f7a4d'));
}
```

Dazu nutzt fluid die Extension Points des Cores, z. B. `ArticleUrl` für die Adressen.

```php
// Eigene Website-Einstellung
Extension::register('FLUID_SETTINGS_SCHEMA', static function (ExtensionPoint $ep) {
    $schema = $ep->subject;
    $schema['base']['fields'][] = ['name' => 'claim_en', 'label' => 'Claim (englisch)', 'type' => 'text'];
    return $schema;
});
```

## YForm: Formulare und Datenlisten

fluid arbeitet mit den Mitteln von YForm 6 – Tabellen und Formulare sind Klassen im Projekt (`#[AsTable]`, `#[AsForm]`):

- **Eigenes Formular** (Block „Formular“, ohne gewählte Klasse): Die Redaktion stellt Felder auf der Website zusammen
  (Textzeile, E-Mail, Telefon, Auswahl, Häkchen, Datum, Datei, Hinweistext …), teilt das Formular mit „— Neuer Schritt —“ in
  Schritte und wählt, was nach dem Absenden passiert: speichern, per E-Mail senden oder beides, Bestätigung an den
  Absender, Text oder Weiterleitung. Technisch eine YForm-`FormDefinition` (`Data\BuiltForm`), deren Felder aus dem Block
  kommen – Prüfung, CSRF, Honigtopf und Aktionen (`SaveRecord`, `SendMail`, `Redirect`) laufen über YForm, ebenso der EP
  `YFORM_FORM_SUBMITTED`. Schritte = Reiter des YForm-Layouts (`js/formsteps.js`, ohne JavaScript alle untereinander).
  Gespeichert wird in die YForm-Tabelle **„Formular-Eingänge“** (`rex_fluid_form_entry`, Klasse in fluid, Postfach
  „Anfragen“) oder in eine eigene YForm-Tabelle (Felder mit gleichem Feldnamen).
  „Mindestens/Höchstens“ je Feld werden YForm-Regeln: `Length` für Textfelder, `min()`/`max()` für Zahlen und Datum
  (auch relativ: `today`, `+1 year`; Datumswähler des Browsers begrenzt mit). Die Art „Datei hochladen“ ist YForms
  `Field\Upload` mit `types()` (Liste der Redaktion, ohne ausführbare Typen wie `php`, `js`, `svg`; leer = `BuiltForm::FILE_TYPES`)
  und `maxSize()`. Die Dateien gehen als Anhang an die Mail ans Team (`Submission::files()`); eine eigene Tabelle mit
  Upload-Feld gleichen Namens speichert sie, „Formular-Eingänge“ nennen nur den Dateinamen – YForm löscht ungespeicherte
  Uploads nach einem Tag.
- **Block „Formular“** mit Klasse und Formular im **Block „Kontakt“**: Die Redaktion wählt ein Formular. Prüfung, CSRF, Honigtopf
  und Aktionen (`SaveRecord`, `SendMail`, `ShowMessage` …) kommen aus der Formular-Klasse; fluid gibt es im Stil des Kits aus.
- **Block „Datenliste“**: eine Tabelle als Karten, Liste oder Tabelle mit Detailansicht (`?eintrag=ID`), Filter und
  Sortierung; „Bearbeiten“ öffnet die Maske von YForm.
  „Suchfeld für Besucher“ sucht serverseitig in allen Textfeldern der Tabelle (`?suche=…`, auch beim Blättern) – mit der
  Syntax der YForm-Suche (`Search\TextFilter`): `tee` enthält, `tee*` beginnt mit, `"tee"` genau, `!tee` schließt aus.
  Ein Treffer in einem Feld reicht (`whereAny`), ein Ausschluss gilt für alle (`whereAll`); für eigene Abfragen
  `YFormBridge::search($query, $table, $term)`.
- **Postfach „Anfragen“**: Einträge der Tabellen, in die die Formulare der Website speichern; Status neu/erledigt.
- **Kurzmeldungen, Presse, Termine**: Datenliste mit Sortierung (z. B. Datum absteigend), Blättern („Höchstens“ = je Seite,
  über YForms `paginate()`) und Detailansicht (Adresse siehe „Adressen von Datensätzen“) – Titel, Beschreibung, Bild und
  Canonical des Eintrags, Eintrag in der Sitemap, 404 für fehlende Einträge.
  Wann Blog, wann Datenliste? Blog = Beiträge mit Blöcken, Entwurf und Versionen; Datenliste = gleichförmige Einträge
  mit festen Feldern, gepflegt in der YForm-Maske.

## Adressen von Datensätzen

fluid schreibt Adressen nicht um. Ein Datensatz hat die Adresse `{Seite}?eintrag={ID}`. Kennt ein Rewriter (URL-AddOn,
Virtual URLs, eigener Code) schönere Adressen, sagt das Projekt es fluid in `Project::configure()`:

```php
use Klxm\Fluid\RecordUrl\{RecordRef, RecordUrlCallback, RecordUrlConfig, RecordUrlPattern, RecordUrls};

RecordUrls::$config = new RecordUrlConfig(tables: [
    // URL-Profil: Schlüssel als Parameter der Seitenadresse, der Rewriter macht daraus die schöne Adresse
    'rex_yf_project' => 'project-id',

    // Trigger im Pfad: {page}, {id}, {slug} (aus dem Titel), {field:name} (Feld des Datensatzes)
    'rex_yf_news' => new RecordUrlPattern('{page}/news/{field:url}', current: static fn (Article $a): ?int => MyRewriter::recordId()),

    // beliebig
    'rex_yf_event' => new RecordUrlCallback(
        url: static fn (RecordRef $r): ?string => '/termine/' . $r->id,
        current: static fn (Article $a): ?int => MyRewriter::recordId(),
    ),

    // nur auf der Seite 12
    'rex_yf_project@12' => 'reference-id',
]);
```

Eigene Klassen implementieren `RecordUrl`; AddOns melden sie mit `#[AsFluidRecordUrl('rex_yf_project')]` an, der Eintrag
des Projekts geht vor. `url()` liefert die Adresse (`null` = Standard), `current()` den Datensatz, den der Rewriter für die
Anfrage gefunden hat – nach `PACKAGES_INCLUDED`. Menü, Links, Seitenkopf, Sitemap und Editor nutzen dieselbe Adresse.
Fertige Anbindungen gibt es noch nicht: das URL-AddOn und Virtual URLs haben noch keine Fassung für REDAXO 6.

## Listen-Vorlagen

Gespeicherte Darstellungen der Datenliste (`Klxm\Fluid\Data\ListTemplates`, Tabelle `rex_fluid_list_template`) je YForm-Tabelle.
Eine Vorlage legt Darstellung, Bild-, Text- und Zusatzfeld, Sortierung, Spalten-Sortierung, Besucher-Filter und Breite fest; beim
Block bleiben Überschrift, Tabelle, Titelfeld, Bedingung, Anzahl, Blättern, Detailansicht und Menü (`ListTemplates::BLOCK_KEYS`).
`BlockModule::data()`/`block()` legen die Werte der gewählten Vorlage über die Blockdaten – Views bekommen normale Daten. Ohne
gewählte Vorlage (Feld `template` leer) ändert sich nichts; fehlt eine gewählte Vorlage, gelten die eigenen Werte des Blocks.

```php
// kit.php – Vorlagen des Kits (Schlüssel „kit:team“, nur lesbar); Feldwerte ohne Tabellen-Präfix
'list_templates' => [
    'team' => ['name' => 'Team mit Foto', 'tables' => ['rex_yf_team'], 'default' => true,
        'options' => ['variant' => 'cards', 'size' => 's', 'image_field' => 'foto', 'meta_field' => 'funktion']],
],

// Extension Point – Vorlagen einer Erweiterung (Schlüssel „ext:…“)
Extension::register('FLUID_LIST_TEMPLATES', static fn (ExtensionPoint $ep) => $ep->subject + ['kompakt' => ['name' => 'Kompakt', 'options' => ['variant' => 'list']]]);
```

Eigene Listenblöcke nehmen teil mit `#[AsFluidBlock(listTemplate: true)]` (oder einer Liste weiterer Felder, die beim Block bleiben) und
einem Feld `#[ListTemplate('Vorlage')] public string $template = '';`. Verwalten (Speichern, Standard, Überschreiben, Umbenennen,
Löschen) in der Seitenleiste mit `fluid[design_full]`; Vorschläge je Tabelle legt `ListTemplates::seed()` beim ersten Öffnen an.

## Einträge im Menü

Block „Datenliste“ mit Detailansicht → „Einträge im Menü zeigen“ (`menu_entries`: `''` keine, `top`, `two`) und „Höchstens im Menü“
(`menu_limit`, 1–50, Standard 12). `Klxm\Fluid\Data\MenuEntries::extend()` hängt in `FluidTemplate::menu()` an jede Seite mit
eingeschalteter Datenliste ihre Einträge als Kinder an (`entry` = ID des Datensatzes) – damit gelten sie im Kit „NativeCSS“ für Kopf- und
Mobilmenü (der Kopf zeigt eine Ebene darunter, das Mobilmenü alle). Zwei Ebenen nur bei Tabellen der Art „Wissen“ (Kapitelbaum), sonst
die Sortierung der Datenliste. Auf der Detailseite: Eintrag `current`, Übersicht (und Oberkapitel) `active`. Ohne Einstellung bleibt das
Menü unverändert. Eigene Kits mit eigenem Menü rufen `MenuEntries::items($articleId, $languageId)`.

## Glossar

Ein Glossar je Website (`Klxm\Fluid\Glossary\Glossary`): Begriffe mit Schreibweisen, Kurztext und ausführlicher Erklärung.

- **Daten:** YForm-Tabelle `rex_fluid_glossary` (`Glossary\GlossaryTable`, legt `migrate` an) über die Schnittstelle
  `Glossary\GlossaryStore` (`terms()`, `longHtml()`, `create()`, `addVariant()`, `canEdit()`, `editUrl()`). Andere Quelle:
  `Glossary::$store = new MeinStore();` in `Project::configure()`.
- **Markieren:** `Glossary::annotate()` im `OUTPUT_FILTER` (Website → Glossar → „Begriffe automatisch markieren“, Standard aus;
  „Wie oft“: je Seite oder je Abschnitt). `Glossary\Annotator` (aus KLXM Studio) arbeitet auf dem fertigen HTML: nur in `<main>`,
  nicht in Links, Knöpfen, Beschriftungen, Code, Navigation, Kopf/Fuß außerhalb von Inhalten, h1–h3, versteckten Bereichen und
  Elementen mit `data-glossary="off"`. Markup: `<span class="gl"><button class="gl-term" popovertarget>…</button><span class="gl-pop" popover>…</span></span>`;
  Kits passen es mit `--gl-*` an oder ersetzen `css/glossary.css`.
- **Übersicht und Detailseiten:** Block „Glossar“ (`fluid.glossary`). Die Seite mit dem Block ist die Übersicht; Begriffe haben die
  Adresse `{seite}/{slug}` (Resolver des Routings, Sitemap, DefinedTermSet/DefinedTerm). `Glossary::current()` liefert den Begriff der
  Detailseite.
- **Quick-Glossar:** Text im Inhalt markieren → Knopf „Zum Glossar“ unter der Markierung (2–120 Zeichen), Menü ⋯ → Glossar bzw. Alt+G im Editor (API-Aktion `glossary`: `list`, `create`, `variant`); Recht über `canEdit()`
  der Datenquelle (YForm: Tabelle bearbeiten).

## Wissensbereich

Tabellenart „Wissen“: im Projekt von `Klxm\Fluid\Data\KnowledgeTable` ableiten (`areas()` für Bereiche, `contentBlocks()` für die
erlaubten Blöcke, `fields()` erweitern mit `yield from parent::fields();`) – Beispiel `examples/yform/HandbuchTable.php`.

```php
#[AsTable('rex_yf_handbuch', label: 'Handbuch', icon: 'fa-book-open')]
final class HandbuchTable extends KnowledgeTable
{
    public function areas(): array { return ['start' => 'Erste Schritte', 'alltag' => 'Im Alltag']; }
}
```

Ausgabe mit dem Block „Datenliste“: Darstellung „Inhaltsverzeichnis“ (`Data\Knowledge::toc()`) oder Karten/Liste in Baumreihenfolge;
Detailansicht `Data\Knowledge::detail()` mit Kapitelnavigation, Stil „Magazin“ oder „Sachlich“ (Feld `knowledge_style`), CSS
`css/knowledge.css` und `js/knowledge.js` (Suche) nur auf solchen Seiten (`@knowledge`). `Knowledge::tree()` liefert den Kapitelbaum
(`nodes`, `roots`, `order`, Nummern), `ancestors()`, `neighbours()`, `sections()`; die einzige Stelle mit YForm ist `Knowledge::chapters()`.
Strukturierte Daten über `FLUID_STRUCTURED_DATA` (Article, CollectionPage, Collection, lastReviewed, about = DefinedTerm).

## Blöcke in YForm-Tabellen: Feld „Fluid-Blöcke“

Jede YForm-Tabelle kann Inhalt aus den Blöcken von fluid haben – ein Feld wie jedes andere in der Tabellenklasse:

```php
use Klxm\Fluid\Data\FluidBlocks;

yield FluidBlocks::new('inhalt')->label('Inhalt');
yield FluidBlocks::new('inhalt')->label('Inhalt')->blocks('richtext', 'media_text', 'video');   // nur diese Blöcke
```

- Bearbeiten in der YForm-Maske: Blöcke hinzufügen, bearbeiten (dieselben Felder wie auf der Website – Medienpool,
  Linkmap, Text-Editor), verschieben, entfernen. Gespeichert als JSON (`longtext`).
- Ausgabe: Die Detailansicht der Datenliste zeigt das Feld automatisch als Blöcke. In eigenen Templates:
  `echo \Klxm\Fluid\BlockData::render($record->get('inhalt'));` – Klartext für Listen und Suche:
  `BlockData::text(…)`.
- **Auf der Website bearbeiten:** Im Bearbeiten-Modus sind die Blöcke eines Eintrags in der Detailansicht der Datenliste
  bearbeitbar wie Seiten-Blöcke – Texte direkt auf der Seite, Seitenleiste, Greifer, hinzufügen (nur die im Feld
  erlaubten Blöcke), verschieben (Pfeile, Ziehen), verdoppeln, kopieren/einfügen (auch zwischen Seite und Eintrag),
  löschen. Gespeichert wird sofort in den Datensatz (YForm-Record-API mit Prüfung und Hooks) – Datensätze kennen keinen
  Entwurf. Recht: YForm „Tabelle bearbeiten“ und Modulrecht des Blocks. Technisch: Block-IDs `r~tabelle~id~feld~uid`
  (`Data\RecordBlocks`), jeder Block hat eine feste Kennung `uid`.
- Layout-Spalten gibt es im Feld nicht (sie brauchen Slices); Rechte: Modulrecht des Blocks wie auf den Seiten.

Für eigene Ausgaben: `PageSettings::override(['title' => …, 'description' => …, 'image' => …, 'canonical' => …])`
setzt den Seitenkopf aus einem Block heraus (z. B. eigene Detailansichten).

Vorlagen: `examples/yform/` (`TerminTable`, `NewsTable`, `ProjectTable`, `AnfrageTable`, `AnfrageForm`, `HandbuchTable`) – nach `src/` kopieren, `console migrate`.

## Datensätze auf der Website: Status, Versionen, neu anlegen

Allgemeine Bausteine für **jede** YForm-Tabelle (nur mit YForm, abgesichert wie alle YForm-Klassen). Fertige Lösungen darauf
– etwa News als Datensätze – liefert fluid_plus.

**Feld „Status“** (`Data\FluidStatus`): Entwurf oder Online, optional geplant über ein Datumsfeld.

```php
use Klxm\Fluid\Data\FluidStatus;

yield FluidStatus::new('status');                        // Entwurf | Online
yield FluidStatus::new('status')->scheduledBy('date');   // … und erst ab dem Datum im Feld „date“
```

- Wie das Feld „Sprache“ wirkt es von selbst: Alles, was über `YFormBridge` liest (Datenliste, Detailansicht, Sitemap,
  Wissensbereich), zeigt Besuchern nur Einträge, die online sind und deren Datum erreicht ist. Entwürfe und geplante
  Einträge der Detailansicht antworten mit 404.
- Die Redaktion (angemeldet, Recht „Tabelle bearbeiten“, kein Gast) sieht im Bearbeiten-Modus auch Entwürfe; die
  Vorschau einer Detailansicht geht auch außerhalb des Bearbeiten-Modus.
- Für eigene Abfragen: `YFormBridge::published($table, $query, $preview)`, `YFormBridge::canPreview($table)`,
  `YFormBridge::state($table, $record)` (`draft`, `scheduled`, `online`).

**Versionen** (`Data\RecordVersions`, Tabelle `rex_fluid_record_version`): Jede Tabelle mit einem Feld „Fluid-Blöcke“ oder
„Status“ hält bei jedem Speichern den Stand des Datensatzes fest (Website, Backend, MCP – über die YForm-Ereignisse
`YFORM_RECORD_SAVE`/`YFORM_RECORD_SAVED`). Beim ersten Speichern eines älteren Datensatzes kommt der Stand davor dazu.
Speichern derselben Person innerhalb von 2 Minuten wird ein Stand, es bleiben 40 je Datensatz. `RecordVersions::list()`,
`RecordVersions::restore($table, $id, $version)` (schreibt über die Record-API zurück – Prüfungen und Hooks gelten, der
jetzige Stand bleibt als Version erhalten).

**Auf der Website** (`Data\RecordApi`, Editor-API `record`):

- `RecordApi::bar($table, $record)` gibt in der Detailansicht die Leiste der Redaktion aus: Status mit „Veröffentlichen“ /
  „Zurück in den Entwurf“, „Geplant ab …“, Versionen mit „Wiederherstellen“. Für Besucher leer.
- „+ Neuer Eintrag“: ein Knopf mit `data-fluid-new-record="{tabelle}"` (optional `data-field="title"` für das Titelfeld,
  `data-label` für die Überschrift des Dialogs). fluid fragt den Titel ab, legt den Datensatz an (Sprache der Seite bei einem
  Feld „Sprache“) und öffnet seine Detailansicht im Bearbeiten-Modus, wenn die Seite die Tabelle mit Detailansicht zeigt.
- Rechte: wie bei den Blöcken eines Datensatzes (YForm „Tabelle bearbeiten“), nie für Gäste.

**Detailansicht für eigene Elemente:** Die Detailansicht (`/seite/titel-ID`, Seitenkopf, Sitemap, Werkzeugleiste) findet
neben der Datenliste auch andere Elemente über den Extension Point `FLUID_DETAIL_CONFIG`
(Parameter `article_id`, `language_id`; Rückgabe `['table' => …, 'title_field' => 'tabelle.feld', 'text_field' => …,
'image_field' => …]` oder `null`).

## Adressen, Domains, SEO

Adressen, Websites und Domains, Weiterleitungen, Sitemap, robots.txt, llms.txt, Seitenkopf und SEO der Seiten kommen
aus dem eigenständigen AddOn [klxm/routes](https://github.com/KLXM/routes) (Namespace `Klxm\Routes`, Doku dort unter
„Für Entwickler“). fluid ist eine Oberfläche dafür: Seitenleiste „Websites & Domains“, „Weiterleitungen“, die
SEO-Felder der Seiteneinstellungen, „SEO & KI“ und der Domain-Wechsel im Menü ⋯.
Eingestellt wird er wie REDAXO 6 selbst im Code, ein Backend braucht er nicht.

**So arbeitet er**

- **Feste Adressen:** Jede Seite hat je Sprache einen Slug (Tabelle `rex_fluid_route`). Er entsteht beim Anlegen aus dem
  Namen und bleibt beim Umbenennen gleich; ändern lässt er sich in den Seiteneinstellungen. Adresse = Slugs der
  Elternseiten + eigener Slug. Gleiche Adressen werden durchnummeriert (`-2`, `-3` …); Umlaute und Akzente werden umschrieben
  (`Café Müller` → `cafe-mueller`).
- **Aufbau je Seite** (Seiteneinstellungen auf der Website, Spalten `own_path`/`hide` in `rex_fluid_route`):
  „Eigene Adresse“ – der Slug ist die ganze Adresse ohne Elternseiten, auch mit `/` (`Routes::setAddress()`);
  „In den Adressen der Unterseiten ausblenden“ für Menüpunkte – aus `/leistungen/beratung` wird `/beratung`, in allen
  Sprachen (`Routes::setHidden()`). Kollisionen bekommen eine Nummer, alte Adressen eine Weiterleitung.
- **Kurzlinks** (`Klxm\Routes\Shortlinks`): Weiterleitungen mit `origin = 'short'`, Code 302 (Ziel änderbar, jeder Klick
  zählt), optional mit Ablaufdatum (`expires`, danach 404). Anlegen in den Seiteneinstellungen (Wunschadresse oder Code
  ohne Verwechsler wie 0/o, 1/l) oder unter „Website → Weiterleitungen“ auch zu anderen Websites. Belegte Adressen (Seite,
  Eintrag, Regel) werden abgelehnt.
- **Extension Points** (Klassen in `Klxm\Routes\ExtensionPoint`, wie im Core): `ShortlinkPath` (Adresse eines neuen Kurzlinks
  ändern, z. B. Präfix `/go/`), `ShortlinkAdded`, `ShortlinkDeleted`, `RedirectMatched` (Ziel einer Weiterleitung ändern,
  z. B. Kampagnen-Parameter; `''` = nicht weiterleiten), `PageAddressChanged`, `UrlFormatChanged`, dazu wie bisher
  `RoutesRebuilt`, `ArticleMeta`, `PageMetaResolved`, `SitemapEntries`, `RobotsTxt`.

  ```php
  #[AsExtension]
  public static function shortlinkPrefix(ShortlinkPath $ep): string
  {
      return '/go' . $ep->subject;
  }
  ```
- **Endung** (`UrlFormat`): auf der Website unter „Website → Adressen“ (Vorgabe des AddOns über `Router::defaults()`) oder
  im Projekt per `Router::$config` – das Projekt gewinnt, die Oberfläche zeigt es dann nur an.
- **Neu berechnet** wird nach jeder Strukturänderung (Artikel, Kategorien, Status, Sprachen – per `#[AsExtension]` am
  Router). Geänderte Adressen online stehender Seiten bekommen automatisch eine 301-Weiterleitung (`redaxo://ID@Sprache`; Ziele ohne `@Sprache` – aus älteren Versionen – nehmen die Sprache
  der aufgerufenen Adresse).
- **Eine Adresse je Seite:** Andere Schreibweise, Schrägstrich am Ende, eine andere Endung, `/EN/` statt `/en/`, die
  natürliche Adresse der Startseite (`/start`) und alte Links `?article_id=…` leiten per 301 auf die kanonische Adresse.
  POST-Anfragen werden nie umgeleitet.
- **Aufgelöst** wird bei `PACKAGES_INCLUDED` (früh), wenn alle AddOns geladen sind – ihre Quellen und Endpunkte sind dann
  bekannt, egal in welcher Reihenfolge sie starten. Ablauf: frühe Endpunkte · Alias-Domain → 301 · Endpunkte · Gates ·
  `?article_id` → 301 · Sprachpräfix · Endung weg · Seite, Eintrag einer Quelle oder Resolver · kanonische Adresse
  prüfen · Weiterleitungen · 404 (mit Protokoll).
- **Cache:** Die Adressen der Seiten liegen als PHP-Datei im Cache (`var/cache/routing/pages.php`, OPcache), die
  Einträge jeder Quelle in einer eigenen Datei, die erst geladen wird, wenn eine Adresse der Quelle gebraucht wird. Eine
  Adresse, die keine Seite ist, kostet eine indizierte Abfrage. `console cache:clear` leert ihn, er entsteht von selbst neu.

**Einstellen** in `Project::configure()`:

```php
use Klxm\Routes\{Router, RoutingConfig, UrlFormat};
use Klxm\Routes\Seo\{Head, HeadConfig, HeadTag};

Router::$config = new RoutingConfig(
    format: UrlFormat::mixed(),   // none() /a/b · slash() /a/b/ · html() /a/b.html · mixed() /a/ + /a/b.html · suffix('.htm')
    cache: true,                  // Adressen als PHP-Datei im Cache
    redirectBy: 'REDAXO',         // Kopfzeile X-Redirect-By ('' = keine)
    enabled: true,                // false: Rewriter ganz aus (z. B. wenn yrewrite die Adressen übernimmt)
);
Head::$config = new HeadConfig(
    siteName: null,               // og:site_name und Titel; fluid setzt den Namen aus Website → Allgemein
    tags: [HeadTag::meta('theme-color', '#1f7a4d')],   // auf jeder Seite
    twitterCard: 'summary_large_image',               // null = kein twitter:card
);
```

Gespeichert wird immer ohne Endung – ein Wechsel des Formats braucht keinen Neuaufbau, alte Schreibweisen (auch `.html`
und `.htm`) leiten per 301 um. Startseiten (`/`, `/en/`) haben nie eine Endung. Für ganz eigene Regeln lässt sich
`UrlFormat` ableiten (`append()`, `strip()`).

**Eigene Adressen für Einträge (Quellen)**

News, Termine, Produkte … bekommen eine Adresse unter ihrer Seite – gespeichert wie Seiten (`rex_fluid_route_entry`),
eindeutig gegen Seiten und andere Einträge, mit 301 nach einer Änderung (`route://quelle/ID`), in der Sitemap (mit
hreflang und Bildern) und mit Canonical, hreflang, Open Graph und schema.org im Seitenkopf. Die Seite bekommt die
Parameter des Eintrags (Request und `$_GET`) und gibt ihn aus; gibt es den Eintrag nicht mehr, kommt 404.

Aus einer Tabelle (auch YForm) nur mit Attributen – REDAXO findet die Klasse selbst (`examples/routing/NewsRoutes.php`):

```php
#[AsRoutesSource('news', label: 'News')]
#[FromTable('rex_news', page: 12, where: 'status = 1', param: 'news_id')]   // language: 'clang_id' – sonst alle Sprachen
#[Slug('title')]            // withId: true → /aktuelles/titel-12
#[Title('seo_title')]       // sonst die Slug-Spalte
#[Description('teaser')]    // ohne HTML, gekürzt
#[Image('image')]           // Datei(en) des Medienpools – die erste zählt
#[Modified('updatedate')]   // Zeitstempel oder Datum
final class NewsRoutes extends TableSource {}
```

Für alles andere eine eigene Quelle mit `entries()` (und optional `meta()`, `exists()`, `editable()`, `save()`):

```php
#[AsRoutesSource('events', label: 'Termine')]
final class EventRoutes extends RouteSource
{
    public function entries(): iterable
    {
        foreach (Event::upcoming() as $e) {
            yield new RouteEntry('events', (string) $e->id, $e->languageId, articleId: 7,
                slug: $e->date->format('Y') . '/' . $e->title, params: ['event' => $e->id], modified: $e->updated);
        }
    }

    public function meta(RouteEntry $entry): ?PageMeta
    {
        $e = Event::get((int) $entry->id);

        return new PageMeta(title: $e->title, description: $e->teaser, image: $e->image, type: 'article');
    }
}
```

```php
Router::urlFor('news', $id);            // Adresse (aktuelle Sprache), Router::urlFor('news', $id, 2) in Sprache 2
Router::canonicalFor('news', $id, 1);   // absolut
Routes::rebuildSource('news');          // nach dem Speichern (alle Einträge der Quelle)
Routes::put($entry); Routes::remove('news', $id);   // einzelne Einträge
Router::current()?->entry;              // Eintrag der aktuellen Adresse (oder null)
```

Konsole: `routing:rebuild` (Seiten und alle Quellen), `routing:rebuild --source=news`.

**Bearbeiten auf der Website:** Spalten mit `#[Slug]`, `#[Title]`, `#[Description]` und `#[Image]` (Standard
`editable: true`) zeigt fluid in den Seiteneinstellungen der Detailseite über den Feldern der Seite. Gespeichert wird
bei YForm-Tabellen über die Record-API (Prüfungen und Zeitstempel der Tabelle greifen, Recht auf die Tabelle nötig),
sonst über `RouteSource::save()`; danach wird die Quelle neu berechnet und der Editor springt auf die neue Adresse.

**Dynamische Adressen** ohne Speicherung (z. B. die Detailseiten der Datenlisten `/seite/titel-ID`) liefern einen
`RouteMatch` – mit kanonischer Adresse (abweichende Anfragen → 301), Parametern, Meta-Angaben und Sprachfassungen:

```php
Router::resolver(static function (string $path, int $lang, array $query): ?RouteMatch {
    // $path ohne Sprachpräfix und Endung
    return …matches… ? new RouteMatch($pageId, $lang, ['item' => $id], url: $canonical, meta: new PageMeta(title: …)) : null;
});
```

**Seitenkopf** (`Klxm\Routes\Seo\Head`, im Template `Head::title()` und `Head::render()` – bzw. die Kurzformen
`PageSettings::title()`/`head()`): Titel, Beschreibung, robots, Canonical, hreflang samt `x-default`, `og:type`,
`og:url`, `og:title`, `og:description`, `og:site_name`, `og:locale` (+ `og:locale:alternate`), `og:image` mit Typ,
Maßen und Alt-Text, `article:published_time`/`modified_time`, `twitter:card` und JSON-LD. Von X/Twitter kommt nur
`twitter:card` – Titel, Text und Bild liest X aus Open Graph.

Woher die Angaben kommen (leere Werte überschreiben nie): Seite (Name, Adresse, Sprachen) → `ArticleMeta` (fluid: SEO-Titel,
Beschreibung bzw. Standard der Website, Bild, „nicht indexieren“) → Eintrag der Quelle bzw. `RouteMatch` → `Head::override()`
(Blöcke; `PageSettings::override()` ist die Kurzform) → `PageMetaResolved` (fluid: Bild für soziale Netzwerke mit
image_editor 1200 × 630 als JPEG um den Fokuspunkt, schema.org-@graph).

Eigene Tags: `HeadTag::meta()`, `::property()`, `::link()`, `::html()` (nur aus Code) und `::remove('property:og:image')`.
Gleicher Schlüssel ersetzt – so lässt sich jede Angabe des Rewriters überschreiben. Anmelden über `HeadConfig::$tags`
(jede Seite), `Head::add()` (diese Anfrage) oder `$ep->subject->add()` in `PageMetaResolved`.

**Domains, Sitemap, robots.txt**

- Websites & Domains (Website → Websites & Domains, Recht `routes[sites]`): mehrere **Websites** mit Startpunkt,
  Sprachen, 404-Seite, Titel-Vorlage, KI-Crawlern und llms.txt; je Website **Hauptdomain** (auch je Sprache),
  **Varianten** (Stage, lokal – nie indexiert) und **Aliase** (301), https erzwingen. Landing-Page = Website „nur diese
  Seite“, Spiegel = Canonical bleibt auf der Haupt-Website. Im Code per `#[AsRoutesSite]` (klxm/routes).
- Menü ⋯ → **Domain wechseln**: dieselbe Seite auf einer anderen Domain, dort angemeldet (eine Anmeldung für alle
  Domains, klxm/routes `Sso`). Menü ⋯ → **SEO & KI**: Hinweise für diese Seite und die ganze Website.
- `sitemap.xml` je Website und Host: Seiten, die online sind (samt Eltern), nicht auf „nicht
  indexieren“ stehen und deren Canonical auf diese Domain zeigt – mit `lastmod` (Änderungsdatum mit Uhrzeit), hreflang samt
  `x-default` (Startsprache), bis zu fünf Bildern je Adresse (Vorschaubild der Seite, Bilder der veröffentlichten Blöcke),
  den Einträgen der Quellen und den Detailseiten von Datenlisten. Ab 45 000 Adressen ein Sitemap-Index mit
  `/sitemap-1.xml`, `/sitemap-2.xml` … Im Browser zeigt `/sitemap.xsl` die Adressen als Tabelle; Sitemap und robots.txt
  kommen mit `Cache-Control: no-cache`. Ergänzen:

  ```php
  Sitemap::exclude(static fn (int $id, int $lang): bool => …);                    // Seite weglassen
  Sitemap::images(static fn (int $id, int $lang): iterable => ['/media/x.jpg']);    // Bilder einer Seite
  Sitemap::children(static fn (int $id, int $lang, string $loc): iterable => …);  // dynamische Adressen unter einer Seite
  Extension::register(SitemapEntries::class, static fn (SitemapEntries $ep) => [...$ep->subject, ['loc' => 'https://example.org/extra', 'lastmod' => null, 'alternates' => []]]);
  ```
- `robots.txt` je Website mit Zeile „Sitemap:“ und Regeln für KI-Crawler (Einstellung der Website); eigener Text unter
  Website → Recht & Suchmaschinen. Eine gesperrte Website (Einstellung „für Suchmaschinen sperren“, Varianten-Domains)
  bekommt `Disallow: /`; Linkvorschauen dürfen dann wahlweise trotzdem lesen (`Robots::PREVIEW_BOTS`). Dazu `/llms.txt`
  und die Markdown-Fassung jeder Seite (`/seite.md`) – siehe klxm/routes.
- Erstes Bild im ersten Block der Seite: ohne Angabe im Kit sofort und mit `fetchpriority="high"` (Einstieg, LCP);
  `img(…, ['eager' => false])` im Kit hat Vorrang.
- Weitere Sprachen bekommen ein Präfix (`/en/…`); die Sprachwahl zeigt nur Sprachen, in denen die Seite online ist
  (`Router::alternates($article)` – auf der Adresse eines Eintrags dessen Sprachfassungen).

## Sprachen

Website-Texte (Claim, Hinweisleiste, Fußtext …) pflegt man in „Website“ je Sprache; leer = Text der Startsprache.
Eigene Einstellungen werden mit `'translate' => true` im Schema (EP `FLUID_SETTINGS_SCHEMA`) übersetzbar.

Sprachen sind die des Cores (`LanguageHandler`) – angelegt unter Website → Sprachen oder im Backend. Feste Texte des Kits
(„Menü“, „Öffnungszeiten“ …) schreibt das Kit mit `lt('Text')`; Übersetzungen liegen in `kits/native/lang/site/{code}.php` (fluid_plus)
(`['Menü' => 'Menu', …]`). Eigene Sprachen oder Änderungen ohne das Kit anzufassen:

```php
Extension::register('FLUID_SITE_TRANSLATIONS', static function (ExtensionPoint $ep) {
    return 'fr' === $ep->getParam('code') ? $ep->subject + ['Menü' => 'Menu', 'Suche' => 'Recherche'] : $ep->subject;
});
```

## Videos

Für eigene Videodateien arbeitet fluid mit dem AddOn [video_editor](https://github.com/KLXM/video_editor) zusammen. Es
ist optional, so wie image_editor für Bilder.

| | ohne video_editor | mit video_editor |
|---|---|---|
| Quellen | die Originaldatei | Web-Fassungen (480p/720p/1080p je nach Bildschirm, WebM) |
| Vorschaubild | nur ein gewähltes Bild | gewähltes Bild, sonst das im Video-Editor gesetzte Poster, sonst ein Standbild per ffmpeg |
| Untertitel und Kapitel | gewählte `.vtt`-Dateien, so wie sie sind | `.vtt` und `.srt`, geprüft und gesäubert als WebVTT; ohne Auswahl im Block die im Video-Editor verknüpften Spuren |
| Text zum Video | – | aus der Untertiteldatei in der Sprache der Seite (`<details>`) |

- **Vorschaubild:** Media-Manager-Typ `fluid_poster` für gewählte Bilder (verkleinert, AVIF/WebP). Das Standbild
  kommt von `VideoEditor::frameUrl()` (Typ `video_editor_poster`).
- **Untertitel:** im Block je Spur Datei, Sprache und Art. „Gleich einschalten“ wählt die Spur in der Sprache der Seite.
- **Eigene Ausgabe:** `fluid_video_embed($url, $datei, $poster, $format, $titel, $spuren, $einschalten, $transkript)`,
  dazu `fluid_track_url($datei)` und `fluid_track_label($art, $sprache)`. Mit video_editor auch direkt
  `VideoEditor::html()`, `sources()`, `trackUrl()` und `transcript()`.
- **Hintergrundvideo mit Play/Pause-Schalter** (Einstieg „Vollflächig“ beider Kits, Video „Morphing“ im Kit NativeCSS):
  `fluid_video_toggle($klasse, 'icon'|'text')` gibt einen runden Symbol-Knopf aus (mind. 44 px, Fläche mit Rand, doppelter
  Fokusring). Läuft das Video, zeigt er „Pause“, angehalten „Play“; der zugängliche Name steht als Text im Knopf und wechselt
  („Hintergrundvideo anhalten“ / „… abspielen“) – kein `aria-pressed`. Bei „Bewegung reduzieren“, „Daten sparen“ und im
  Kontrastmodus startet das Video nicht, der Knopf bietet „abspielen“ an. Option im Block: „Video-Schalter: Symbol | Symbol mit
  Text“ (Feld `video_toggle`, Standard Symbol). Markup für eigene Views: Rahmen mit `data-hero-video-box` (und
  `position: relative`), darin `<video data-hero-video muted loop playsinline preload="none">` (Quellen auch als `data-src` –
  geladen wird erst beim Abspielen) und der Knopf. CSS und Skript (`css/video-toggle.css`, `js/hero-video.js`) lädt das Kit nur
  auf Seiten mit Schalter (`kit.php` → `assets`, Schlüssel `@videotoggle`); ein eigenes Kit ersetzt sie mit gleichnamigen
  Dateien. Tokens: `--hx-vt-size`, `--hx-vt-icon`, `--hx-vt-bg`, `--hx-vt-bg-hover`, `--hx-vt-fg`, `--hx-vt-border`,
  `--hx-vt-border-width`, `--hx-vt-radius`, `--hx-vt-x`, `--hx-vt-y`, `--hx-vt-focus`, `--hx-vt-focus-halo`,
  `--hx-vt-focus-width`, `--hx-vt-font-size`.

## Text-Editor (TipTap)

Formatierter Text (`#[RichText]`, Ausgabe mit `rich()` bzw. `RichText::html()`) läuft mit dem AddOn
[TipTap](https://github.com/KLXM/tiptap) (`klxm/tiptap`, kommt mit fluid) – in der Seitenleiste wie jedes TipTap-Feld,
direkt auf der Seite im Inline-Modus von TipTap (`RexTiptap.inline()`): Klick in den Text startet den Editor an der
Stelle, die Werkzeugleiste schwebt darüber, Änderungen landen wie bei allen Feldern im Entwurf.

- **Profil als Klasse:** `Klxm\Fluid\Tiptap\FluidProfile` – `#[AsTiptapProfile('tiptap.fluid', …)]`. Überschriften h2–h4,
  Markieren, Hoch-/Tiefstellen, Zitat; Absatz-, Überschriften-, Farb-, Listen- und Linkformate kommen aus dem Kit
  ([Textformate im Kit](#textformate-im-kit)). Ein Projekt passt es an wie jedes
  Profil: eigene Klasse mit demselben Namen (`tiptap.fluid`) – Code im Projekt geht vor.
- **Plugin** `fluid` (`Tiptap\FluidTiptap`, `assets/tiptap-fluid.js`): behält Anker an Überschriften (`id`) und die
  Video-Lightbox an Links (`data-video-lb`).
- **Links:** TipTap schreibt das Ziel in `href` (`redaxo://12`, `redaxo://12-2#anker`); gespeichert und ausgegeben wird es
  wie zuvor als `data-link` mit aktueller Adresse in `href` (`RichText::html()`). fluids eigene Formate `media://`,
  `detail://` und `route://` erlaubt das Profil über `link.schemes`. Auf der Website wählen Redakteure Seiten und Dateien
  mit der Auswahl von fluid (`FrontendPicker`, an TipTap als `RexTiptap.pick`).
- **Seitenleiste im Shadow DOM:** fluid lädt `tiptap.css` in seinen Shadow Root und wandelt `textarea[data-tiptap]`
  nach dem Einfügen um (`RexTiptap.upgrade()`).

## Bild an dieser Stelle

Im Bearbeiten-Modus hat jedes Bild aus `img()` den Knopf „Hier anpassen“: Effekt (`Media\ImageEffect`), Sättigung,
Helligkeit, Kontrast, Darstellung (`Media\ImageFit`: Rahmen füllen, ganzes Bild, Originalgröße) mit Hintergrund (unscharfes
Bild, Akzentfarbe, eigene Farbe) und Ausschnitt mit Zoom. Gespeichert wird **je Verwendung** im Block unter `_img`, Schlüssel
ist der Feldpfad (`image`, `items.2.image`) – nicht an der Datei; die Einstellung gilt nur, solange dieselbe Datei an der
Stelle steht (`Media\ImagePlace`, `Media\ImagePlaces`). Ausgabe als Klasse über `InlineStyle` (CSP, kein `style`-Attribut).
Der unscharfe Hintergrund braucht image_editor (Medientyp `image_editor_backdrop`, `ImageEditor::backdropUrl()`); ohne ihn
bleibt der Hintergrund leer. Ein eigenes Kit bekommt das, wenn es Bilder über `img()` ausgibt.

## Interaktives Bild

Block `fluid.hotspots` (Gruppe Medien): ein Bild aus dem Medienpool mit Markierungen – Punkt (Nummer), Kreis, Rechteck oder Fläche
(Vieleck). Jede Markierung hat Titel, Rich-Text (ohne Bilder), Link (Linkmap), Linktext, optional einen Glossar-Begriff und ein
Symbol statt der Nummer. Ausgabe `Klxm\Fluid\Hotspots::render($datei, $daten, $optionen)`: `<button popovertarget>` öffnet ein
`<div popover role="dialog">` (Esc, Klick daneben, Fokus zurück übernimmt der Browser), Flächen als SVG, darunter die Liste aller
Markierungen – auf schmalen Flächen sichtbar, sonst für Screenreader (Option „Immer“). Keine `style`-Attribute: Lage über Klassen
`x0`–`x100`/`y0`–`y100`, genau per CSSOM (`js/hotspots.js`). Stile `css/hotspots.css` mit Variablen `--hs-*` (aus `--kit-*`).

**Datenformat Version 1** – dasselbe wie in KLXM Studio (`Core\Hotspots`), Markierungen lassen sich austauschen:

```json
{"v": 1, "items": [
  {"id": "h1", "shape": "point",  "x": 12.5, "y": 40, "title": "…", "text": "<p>…</p>", "link": "redaxo://12", "link_label": "", "term": "", "icon": ""},
  {"id": "h2", "shape": "circle", "x": 50, "y": 50, "r": 8},
  {"id": "h3", "shape": "rect",   "x": 10, "y": 60, "w": 20, "h": 15},
  {"id": "h4", "shape": "poly",   "points": [[10, 10], [30, 12], [20, 30]]}
]}
```

Koordinaten in Prozent der Bildbreite bzw. -höhe (0–100, zwei Nachkommastellen); `r` in Prozent der Breite; Reihenfolge = Nummer.
`Hotspots::normalize()` bereinigt jede Eingabe (JSON, Liste, Formularzeilen), `Hotspots::json()` gibt das Format aus.

**Feld „Markierungen“** für eigene Blöcke: `#[Hotspots('Markierungen', image: 'image')] public array $hotspots = [];`
(Klxm\Fluid\Field\Hotspots, `image` = Bildfeld im selben Formular). In der Seitenleiste und im Backend: Marker-Editor über einer
Zeile je Markierung – ins Bild klicken setzt eine Markierung, ziehen verschiebt sie (Ecke/Radius/Eckpunkte an der gewählten),
Pfeiltasten 1 % (Umschalt 5 %, Alt 0,1 %), Entf entfernt, Eingabe öffnet die Zeile, Bild auf/ab wechselt; Umschalt + Klick fügt
einer Fläche einen Eckpunkt an. JavaScript: `window.BlocksHotspots.get(feld)`, `.set(feld, daten)`, `.normalize(daten)`.

**Andockstelle für externe Editoren** (z. B. ein Grafik-Editor): Extension Point `FLUID_HOTSPOT_EDITORS` liefert Knöpfe
`['url' => '/…', 'label' => 'Im Grafik-Editor öffnen', 'title' => '']`. Die Seite öffnet in einem Dialog mit
`?format=hotspots&embed=1&media={datei}` und spricht per `postMessage` (gleiche Herkunft) – Protokoll wie KLXM Studio:
Editor → `{source: 'klxm-hotspot-editor', type: 'ready'}`, Feld → `{source: 'klxm-hotspots', type: 'init', v: 1, data, media: {file, url, width, height}}`,
Editor → `{…, type: 'apply', data, close?: true}` bzw. `{…, type: 'close'}`. Gespeichert wird mit dem Formular.

## Video-Links in der Lightbox

Website → Kopf, Fuß & Hinweis → „Video-Links in Lightbox öffnen“ (`video_lightbox`, Standard aus). Aus: Ausgabe unverändert.
An: `Klxm\Fluid\VideoLinks::inject()` (im Seitenrahmen) kennzeichnet Links auf YouTube- und Vimeo-Videos (`youtube.com/watch?v=`,
`/shorts/`, `youtu.be/`, `vimeo.com/ID`) mit `data-video-lb="youtube|vimeo"` und `data-video-id` und lädt `js/video-lightbox.js`
(nur auf Seiten mit solchen Links). Beim Klick prüft das Skript die Einwilligung: AddOn **consent_kit** (`window.ConsentKit.has('youtube')`
bzw. `'vimeo'`), die Einwilligungs-API von KLXM Studio (`window.cmsConsent.embed`) oder die Freigabe „Videos künftig direkt laden“
des Blocks Video. Ohne Einwilligung bleibt es ein normaler Link – es geht keine Anfrage an den Anbieter. Der Player
(youtube-nocookie.com bzw. player.vimeo.com) öffnet in einem modalen `<dialog>`; Esc schließt, der Fokus kehrt zum Link zurück.
Ausnahmen: je Link-Feld eines Blocks „Video ohne Lightbox öffnen“ (`{feld}_nolb`, nur im Editor auf der Website), im HTML
`data-video-lb="off"` am `<a>` (bleibt im Rich-Text erhalten). Stile `css/video-lightbox.css`, ein Kit ersetzt sie.

## Termine (.ics)

Datenliste mit Detailansicht und Option „In den Kalender anbieten“ (`ics`): Die Detailansicht zeigt „In den Kalender“ –
`/fluid-ics/{seite}-{eintrag}.ics` (`Klxm\Fluid\Data\Ics`). Beginn = erstes Datumsfeld der Tabelle (YForm `Date` ganztägig,
`DateTime` mit Uhrzeit), Ende = Datumsfeld mit `end`/`bis`/`until` im Namen, Ort = Textfeld mit `place`/`ort`/`location`/`venue`,
Titel und Beschreibung aus der Datenliste, dazu die Adresse der Detailseite. Es gelten dieselben Bedingungen wie für die
Detailansicht (Filter, Sprache). Eigene Kalenderdateien: `Ics::event(['uid' => …, 'start' => …, 'title' => …])`.
Serien (wiederkehrende Termine mit einzelnen Vorkommen) kennt fluid nicht – jeder Eintrag ist ein Termin.

## Fußbereich

- **Handlungsaufruf im Fuß** (Website → Kopf, Fuß & Hinweis: `footer_cta_label`, `footer_cta_link`), getrennt vom Button im Kopf –
  `fluid_footer_cta()`. Kit NativeCSS: unter dem Text (`.nv-footer__action`).
- **Dichte des Fußbereichs** (Design-Token `footer_density`, Klasse `fd-normal|fd-compact`): „Kompakt“ mit weniger Abstand, Links
  als Zeilen, Touch-Ziele ≥ 2,75 rem. Kit NativeCSS: in `native.css`, Token unter „Form & Raum“.
- **Kopf weicht dem Fuß:** Ist der Fuß höher als der Bildschirm, gleitet der haftende Kopf mit dem Anfang des Fußes weg
  (View-Timeline `--f-ftr` bzw. `--nv-ftr`, ohne JavaScript); Browser ohne View-Timelines wie bisher.

## News (fluid_plus)

News gehört zu **fluid_plus**. Beiträge sind normale Artikel in einer Kategorie mit „News-Bereich“ (Meta-Feld des Cores
`NewsArea`, auf der Website in den Seiteneinstellungen der Menüseite). Editor, Entwurf, Versionen, Rechte, Adressen,
Sprachen und Suche gelten wie überall. Datum, Autor und Schlagworte sind Meta-Felder des Cores (`NewsPost`, im Backend
beim Artikel, auf der Website in den Seiteneinstellungen). Teaserbild = Bild für soziale Netzwerke, Kurztext =
Beschreibung.

- **Reihenfolge:** nach Datum, neueste zuerst. Das gilt überall gleich, weil fluid_plus den Extension Point
  `ArticleListOrder` des Cores bedient: in der Struktur im Backend, im Seitenbaum der Website und in den Übersichten.
- Neue Beiträge bekommen das heutige Datum und den Namen der Redakteurin (Extension Point `ArticleAdded`, auch im
  Backend und über MCP).
- Beitragsseiten bekommen im Template Kopf und „Älterer/Neuerer Beitrag“, schema.org `BlogPosting`, die Übersicht `Blog`.
- RSS 2.0 unter `/{bereich}/feed.xml` (EP `FLUID_PLUS_NEWS_FEED`), `<link rel="alternate">` im Kopf.
- Eigene Ausgaben: `News::posts($areaId, ['limit' => 3, 'tag' => 'team'])` liefert `Post`-Objekte
  (`article`, `date`, `author`, `tags`, `image`, `excerpt`, `url`); `News::areaOf($article)`, `News::tags($areaId)`.
- Feld `Klxm\FluidPlus\Field\News` (Auswahl der News-Bereiche) für eigene Elemente.
- Seitenbaum: Kategorien, deren Seiten Einträge sind, melden das über `FLUID_TREE_ENTRIES` (Beiträge eingeklappt,
  „+ Neuer Beitrag“).
- Daten aus fluid ≤ 1.0.0-beta.32 (`rex_fluid_page`) übernimmt fluid_plus beim ersten Start.

### News als Datensätze (fluid_plus)

Parallel zu den Seiten: Beiträge als Einträge einer YForm-Tabelle der Art „News“ (`Klxm\FluidPlus\News\Records\NewsTable`).
fluid_plus bringt die Tabelle `rex_fluid_news` („News“) mit; weitere Blogs sind weitere Tabellen im Projekt:

```php
#[AsTable('rex_yf_presse', label: 'Presse', icon: 'fa-newspaper')]
final class PresseTable extends \Klxm\FluidPlus\News\Records\NewsTable {}
```

- Felder: Titel, Datum (Reihenfolge, späteres Datum = geplant), Autor (neu: Name der Redakteurin), Schlagworte, Kurztext,
  Bild, Inhalt (Fluid-Blöcke, Auswahl über `contentBlocks()`), Status (`FluidStatus`), Sprache. Eigene Felder:
  `fields()` überschreiben, `yield from parent::fields();`.
- Ausgabe: Element „Beiträge“, Quelle = die Tabelle (Wert `table:{name}`). Liste und Detailansicht `/seite/titel-ID` auf
  derselben Seite, RSS `/seite/feed.xml`, schema.org `Blog`/`BlogPosting`, Sitemap.
- Bearbeiten auf der Website mit den allgemeinen Bausteinen (Abschnitt „Datensätze auf der Website“): neuer Beitrag,
  Felder direkt auf der Seite, Blöcke, Status, Versionen.
- Eigene Ausgaben: `RecordNews::posts($table, ['limit' => 3, 'tag' => …])` liefert `RecordPost`-Objekte (`title`, `date`,
  `author`, `tags`, `image`, `excerpt`, `url`, `state`, `record`), `RecordNews::post()`, `neighbors()`, `tags()`.

Wann welcher Weg? Seiten: Arbeitsversion bis „Veröffentlichen“, Sprachen des Cores, Spalten, Rechte je Kategorie.
Datensätze: außerhalb der Struktur, echte Spalten für Datum und Schlagworte, Import und API, Versionen bei jedem Speichern.

## Karten

MapLibre GL und OpenFreeMap über den eigenen Proxy `/proxy/ofm/…` (Cache im Cache-Ordner des AddOns). Besucher verbinden
sich nicht mit Dritten. Detailkacheln gibt es nur rund um Orte, die auf der Website als Karte vorkommen.

## Rechtstexte

`Klxm\Fluid\Legal\Legal` liefert Impressum, Datenschutz und Barrierefreiheit aus Website → Einstellungen →
„Recht & Suchmaschinen“ (`Legal::url('privacy')`, `Legal::links()`, `Legal::article('imprint')`). Ohne Einstellung gilt für
den Datenschutz eine Seite der obersten Ebene, deren Name mit „Datenschutz“ bzw. „Privacy“ beginnt.

**Datenschutz im Dialog** (optional, Standard aus) – in `Project::configure()`:

```php
Legal::$config = new LegalConfig(dialog: true);
```

Dann öffnet der Link „Datenschutzhinweise“ unter Formularen die Erklärung im Dialog über dem Formular (Eingaben bleiben
erhalten). Eigene Links: `<a href="<?= escape(Legal::url('privacy')) ?>"<?= LegalDialog::attrs() ?>>…</a><?= LegalDialog::script() ?>`.
Der Endpunkt `/_legal/privacy?lang=ID` liefert Titel und bereinigtes HTML; das geht nur mit einer Seite der Website
(nicht mit einer externen Adresse) und ohne JavaScript bleibt es ein gewöhnlicher Link.

## Diagramme

`Klxm\FluidPlus\Chart\Chart` zeichnet Diagramme mit austauschbarer Engine (aus KLXM Studio). Aufrufer
beschreiben ein Diagramm in einem eigenen, schlichten Format – nie im Format einer Bibliothek:

```php
echo Chart::render([
    'type' => 'bar',                       // line | area | bar | hbar | pie | donut (Torte/Ring: eine Reihe)
    'labels' => ['Jan', 'Feb', 'Mär'],
    'series' => [['name' => 'Anfragen', 'data' => [12, 19, 15]]],
    'description' => 'Anfragen je Monat',  // Screenreader (role="img")
    'format' => 'number',                  // number | percent | bytes | duration (Sekunden)
    'unit' => '', 'stacked' => false, 'height' => 320,
], ['table' => false]);                    // true = Tabelle aufgeklappt, 'none' = ohne
```

- **Ausgabe:** `<figure data-chart>` mit den Daten als `<script type="application/json">`, einer Tabelle („Als Tabelle
  anzeigen“, auch ohne JavaScript) und einmal je Seite `assets/css/charts.css` und `assets/js/charts.mjs`. Der Lader
  holt die Engine erst in Sichtweite und zeichnet bei Hell/Dunkel neu.
- **Farben:** `--chart-1` … `--chart-8` (hell), `--chart-d1` … `--chart-d8` (dunkel), Text und Linien aus der Umgebung;
  Kits setzen `--chart-c1` … `c6` (das Kit NativeCSS nimmt für Reihe 1 die Akzentfarbe).
- **Engine tauschen:** Klasse mit `#[AsFluidChartEngine('name')]`, die `ChartEngine` implementiert (`url()` → ES-Modul mit
  `export function render(el, spec, theme) → {update, resize, dispose, image?}`), gewählt in `Project::configure()`:
  `Chart::$config = new ChartConfig(engine: 'name')`. Vorlage: `resources/js/charts-echarts.mjs` (Quelle des Bundles
  `assets/vendor/echarts/charts-echarts.mjs`, Apache ECharts, Apache-2.0, nur Linie/Balken/Torte, Canvas).
- **Datenquellen:** statische Methode mit `#[AsFluidChartSource('key', 'Bezeichnung')]`, die `labels` und `series` liefert
  (optional `type`, `format`, `unit`, `description`) – erscheint im Block „Diagramm“ unter „Daten“, Werte bei jedem
  Aufruf frisch. Beispiel: `kits/native/src/ChartSources.php` in fluid_plus.
- **Block „Diagramm“** (`fluid.chart`): Art, Daten (von Hand oder Quelle), Beschriftungen je Zeile, Reihen als
  `Collection` (Werte mit `;` oder Zeilenumbruch, `Chart::number()` liest „1.250“, „12,5“, „3.5“), Zahlen, Einheit,
  Stapeln, Höhe, Tabelle, Satz für Screenreader; Darstellungen „standard“ und „split“.

## Versionen

Zwei Arten von Ständen in der Historie-Tabelle des Cores (`rex_article_slice_history`, Spalte `revision`), je Seite,
Sprache und Fassung die letzten 40 (`Versions::KEEP`):

- **Veröffentlicht (Archiv, Live-Version):** Jede Live-Schaltung legt den Stand an, der live geht. Lag die bisherige
  Live-Version noch nicht im Archiv (z. B. im Backend direkt geändert), wird sie vorher gesichert („Vor dem
  Veröffentlichen“). Geht etwas unverändert noch einmal live, entsteht kein neuer Stand.
- **Entwurf (Zwischenstände der Arbeitsversion):** beim Speichern (zusammengefasst, solange dieselbe Person innerhalb von
  2 Minuten weiterarbeitet), vor dem Verwerfen und vor dem Wiederherstellen. Sie waren nie online und werden bei der
  Live-Schaltung geleert (`Versions::publish()`).
- **Wiederherstellen** holt jeden Stand in den Entwurf; live geht er erst mit „Veröffentlichen“, Korrekturen davor sind
  möglich. Ohne Arbeitsversion (System → Einstellungen) schreibt es direkt live.
- Die Historie unterscheidet Stände nur nach ihrem Zeitpunkt (Sekunde) – fluid weicht auf die nächste freie Sekunde aus.
- Die Ansicht zeigt beide Arten getrennt (Seitenleiste: zwei Listen, Zeitleiste: Kennzeichen „Entwurf“/„Veröffentlicht“).
  Die Historie im Backend des Cores zeigt nur die veröffentlichten Stände.

- Ansicht: `assets/editor/versions.js` + `versions.css` (aus KLXM Studio übernommen), Daten von `?fluid_api=version_view`.
- Vorschau eines Stands: `?fluid_version=now|live|<revision>-<YmdHis>` rendert die Seite aus der Historie. Dafür
  tauscht `ArticleSlicesQuery` die Tabelle gegen die Zeilen des Stands. Die Vorschau gibt es nur mit Recht auf die Seite,
  ohne Leiste und nie aus dem Cache. `&fluid_mark=1` setzt `data-vdiff="new|changed"` am äußersten Element geänderter
  Blöcke (`SliceOutput`).
- Vergleich je Block: erst über die Slice-ID, dann über gleichen Inhalt, dann über Blocktyp in Reihenfolge.
  Veröffentlichen und Wiederherstellen legen Slices mit neuen IDs an.
- Ältere Stände mit demselben Inhalt wie ein neuerer erscheinen nicht.

## MCP-Server

Der MCP-Server liegt in [fluid_plus](https://github.com/KLXM/fluid_plus): `Klxm\FluidPlus\Mcp` (`Server`, `Access`,
`Tools`, `Content`, `Tokens`), Endpunkt `POST /fluid-mcp` (ohne schöne Adressen `/index.php?fluid_mcp=1`), angemeldet mit
`#[AsRoutesEndpoint]`, Backend-Seite **fluid plus → MCP**. Der Kern von fluid stellt nur die Wege
bereit, über die er schreibt (`BlockOps`, `Versions`, `Activity`, `Api::publish`).

## E-Mail

fluid nutzt den Mailer des Cores (`Core::getMailer()`, Symfony Mailer). Eingerichtet wird er in `.env.local`:

```dotenv
MAILER_DSN="smtp://benutzer:passwort@smtp.example.org:587"   # null://null = Mails verwerfen (Demo, Test)
REX_MAILER_FROM="Website <noreply@example.org>"             # Absender, wenn eine Mail keinen eigenen hat
REX_MAILER_RECIPIENTS="test@example.org"                    # Staging: alle Mails nur hierhin
REX_MAILER_LOG=errors                                       # none | errors | all → var/log/mail.log
REX_MAILER_ARCHIVE=1                                        # Mails als .eml aufbewahren (auch nicht gesendete)
```

Antwortet der Mailserver nicht, wartet PHP bis `default_socket_timeout` (Standard 60 s) – in der php.ini kürzer stellen.
Ab Symfony 8.2 geht das auch in der DSN: `smtp://…?timeout=10`.

- **Statusseite** (AddOns → fluid → Status → „E-Mail“): Versand, Absender, Umleitung, Protokoll, Archiv, Testmail,
  die letzten Fehler und nicht gesendete Mails mit „Erneut senden“ – an die ursprünglichen Empfänger samt Bcc, sofern der
  Core sie als `X-Envelope-To` im Archiv vermerkt (redaxo/core#6755), sonst an An und Kopie. `Bcc` und `X-Envelope-To`
  werden vor dem Senden aus dem Kopf entfernt.
- **Formulare** (Block „Formular“) senden HTML-Mails im Stil der Website – Logo (kein SVG, das zeigen Gmail und
  Outlook nicht), Akzentfarbe des Kits, Anschrift im Fuß – mit Textteil für Mailprogramme ohne HTML.
- **Mailfehler bei Formularen** verwerfen die Eingabe nicht: Ist der Eintrag gespeichert, landet der Fehler im
  Systemprotokoll und in der Aktivität („Formular-Mail nicht gesendet“), die Bestätigung wird trotzdem versucht und
  Besucher sehen die Erfolgsmeldung – mit Hinweis, falls die Bestätigung nicht rausging (`Data\SafeMail`).
- **Aufbewahrung:** Der Cronjob `fluid_mail_archive_purge` (täglich, `#[AsCronjob]`) löscht archivierte Mails nach
  „Gesendete Mails aufbewahren (Tage)“ (Website → Recht & Suchmaschinen; Standard 90, 0 = nie).
  Dazu muss der System-Cron jede Minute `php bin/console cronjob:run` aufrufen.
- Eigene Mails im Stil der Website: `Mail::layout($titel, $html)` liefert die HTML-Hülle.

```php
Core::getMailer()->send(new Email()->to('info@example.org')->subject('Neue Bestellung')
    ->html(\Klxm\Fluid\Mail\Mail::layout('Neue Bestellung', '<p>…</p>')));
```

## Suche

`src/Search/Search.php` – Loupe (SQLite) je Sprache, aus den Blockdaten der veröffentlichten Fassung. In den Index kommt
nur, was Besucher sehen können:

- Seiten, die samt Eltern online sind, in einer Sprache, die online ist. Ohne „nicht indexieren“, ohne Seitenvorlagen,
  ohne die Fehlerseite.
- Nur die Live-Fassung, nie Entwürfe der Arbeitsversion.
- Nur Blöcke, die online sind. Spalten eines Layouts zählen nur, wenn auch das Layout online ist.
- Nur Felder vom Typ Text, Textarea und Rich-Text. Redaktionskommentare `[# … #]` werden entfernt.
- Einstellungen, die nicht auf der Seite stehen, fehlen: Empfänger und Betreff von Formularen, Bestätigungstexte,
  Platzhalter, Filterwerte, Hinweise für leere Listen (`Search::NO_FIELDS`).
- Eigene Blöcke: `'search' => false` am Feld (z. B. interne Kennungen) oder am ganzen Block im Kit.

Der Index wird neu aufgebaut, wenn sich etwas ändert: Veröffentlichen, Struktur (online/offline, verschieben, löschen),
Inhalte im Backend (`ART_CONTENT_UPDATED`), jede Aktion mit Eintrag in der Aktivität (Editor, MCP). Außerdem prüft
`Search::search()` jeden Treffer vor der Ausgabe noch einmal. Ist eine Seite inzwischen nicht mehr öffentlich, fällt
der Treffer weg und der Index wird sofort neu aufgebaut. Das gilt auch für das MCP-Werkzeug `search`.

## Neu laden auf Aktion

Filtern, Blättern und Suchen ohne Seitenwechsel – aus KLXM Studio (`Core\Live`, MIT), gleiche Attribute und Skripte.
Die Blöcke Datenliste (Blättern), Beiträge (Schlagworte, Blättern) und Suche (Treffer beim Tippen) nutzen es.
Ohne JavaScript bleiben es normale Links und Formulare.

Eigener Block:

```php
// an der Blockklasse: #[AsFluidBlock(reload: true)]
<div class="wrap …"<?= \Klxm\Fluid\Live::region($b) ?>>
  <a href="?seite=2#<?= $b->domId() ?>" data-live-nav>Weiter</a>
  <form method="get" data-live-nav><input name="q" id="…" data-live-input data-live-delay="600" data-live-min="3"></form>
  <p role="status" data-live-count>12 Treffer</p>
</div>
<?= \Klxm\Fluid\Live::assets() ?>
```

- Eingabefelder: `data-live-delay` = Pause nach dem letzten Tastendruck (Standard 350 ms), `data-live-min` = erst ab so
  vielen Zeichen. Ein geleertes Feld lädt sofort neu (zurücksetzen). Die Suche nutzt 600 ms und 3 Zeichen.
- `Live::region($b)` setzt `data-live-region` (= `domId`) und `data-live-src` (Seitenadresse mit `?fluid_block={slice}`).
  Im Bearbeiten-Modus und bei Blöcken aus Daten bleibt es leer.
- `assets/live.js` holt den Block mit den Parametern des Links bzw. Formulars und tauscht `[data-live-region]` aus.
  - Links und Absenden: `pushState`, Eingabe: `replaceState`, Zurück/Vor lädt passend nach.
  - Laufende Anfragen werden abgebrochen, danach kommt das Ereignis `cms:content-replaced`.
  - Der Fokus bleibt im Feld (mit Cursor) bzw. geht an den Block. Die Ansage für Screenreader nimmt den Text aus
    `[data-live-count]`.
  - Bei Fehlern lädt es die Seite normal.
- Der Server (`Live::block()`, über `FE_OUTPUT`) rendert nur Blöcke mit `reload` (bzw. `'live'` in der Definition) der veröffentlichten
  Seite. Die übrigen Parameter liest der Block wie beim normalen Aufruf und prüft sie selbst. `fluid_block` ist reserviert.

## Live-Aktualisierung

Versionen statt Inhalte über Server-Sent Events: `GET /fluid-live?t={abo}`, Ereignis `v` = `{abo: version}`.

- Kanäle sind Namen, deren Version steigt: `Live::touch('ext:shop:lager')`. fluid selbst setzt `page:{id}` beim
  Veröffentlichen und `presence:default` bei Kommen und Gehen in der Präsenz.
- Abos sind signiert (HMAC mit einem Schlüssel in der Konfiguration des AddOns): `Live::token([...])`,
  `Live::attrs([...], $src)` fürs Element. `live.js` hält eine Verbindung je Seite. Neue Version → Element mit
  `data-live-src` neu laden (`[data-live-list]`, `[data-live-id]`) bzw. Ereignis `cms:live` für eigenes JavaScript.
- Betrieb: höchstens 16 offene Streams zu je 20 Sekunden. Darüber und auf dem Entwicklungsserver (`php -S`) antwortet
  der Endpunkt sofort, und der Browser fragt alle 15 Sekunden nach.

## Präsenz der Redaktion

Wer arbeitet gerade wo – aus KLXM Studio (`Core\Presence`, `presence.mjs`), das Modul ist unverändert übernommen.

- In der Leiste: „Anna bearbeitet gerade“ (Initialen), sonst „Zuletzt gespeichert: Ben, vor 5 Min.“ (aus der Aktivität).
- Konflikt: Hat jemand anderes seit dem Öffnen gespeichert, zeigt die Leiste ⚠. Vor dem nächsten Speichern fragt fluid
  nach. Ohne Bearbeitungssperre ist „Trotzdem speichern“ erlaubt, der vorige Stand bleibt als Version.
- Im Seitenbaum ein Kürzel an Seiten, die gerade jemand bearbeitet. Unter „Verlauf & Entwürfe“ → Aktivität die Liste
  „Gerade aktiv“.
- Nur für angemeldete Backend-Benutzer mit Recht auf die Seite. Gespeichert werden nur Name, Ort und Zeitpunkt der letzten
  Meldung (Cache des AddOns, 45 Sekunden), es gibt kein Protokoll. Abschalten: Config `presence` des AddOns auf `false`.

**Bearbeitungssperre** (`EditLock`, aus Studio; Website → Einstellungen → Redaktion, Standard aus, braucht die Präsenz):
Eine Seite in einer Sprache bearbeitet immer nur eine Person. Gesperrt hält, wer sie am längsten ohne Unterbrechung im
Bearbeiten-Modus hat – abgeleitet aus der Präsenz, ohne eigene Tabelle und ohne hängende Sperren (frei spätestens etwa
45 Sekunden nach dem Schließen).

- Andere sehen die Seite nur an, auch mit `?fluid_edit=1` (`Editing::requested()`), mit Hinweiszeile unter der Leiste;
  wird sie frei: „Jetzt bearbeiten“.
- Speichern lehnt fluid mit HTTP 423 ab – alle Aktionen des Editors, die die Seite ändern (`Api::LOCKED`), die
  Seitenleiste gewöhnlicher Module und MCP (Schlüssel ohne Person gelten als fremd). Gäste und Abläufe ohne Person
  (Konsole, Cronjob) sperrt nichts; das Backend des Cores kennt die Sperre nicht.
- Administratoren können übernehmen („Übernehmen“ in der Hinweiszeile): Ihr Eintrag rückt vor den bisherigen Inhaber,
  dem der Editor beim nächsten Herzschlag sagt, dass er nicht mehr speichern kann. Vermerk in der Aktivität.
- Im Code: `EditLock::on()`, `holder($article)`, `blockedFor($article, $userId)`, `assert($article, $userId)`,
  `take($article, $userId)`; Selbsttest in `console fluid:selftest`.

Teile:

| Teil | Aufgabe |
|---|---|
| `src/Presence.php` | Speicher: `beat($who, $meta)`, `leave($who)`, `list($filter)`, `setSince($who, $since)`; Schlüssel `site/type/id/user`, kennt keine Artikel |
| `src/EditLock.php` | Bearbeitungssperre aus der Präsenz: Inhaber, Prüfung beim Speichern (423), Übernehmen |
| `src/PresenceApi.php` | Anbindung: Endpunkt `/fluid-presence`, Rechte, „zuletzt gespeichert“, Attribute für die Leiste |
| `assets/editor/presence.js` | Oberfläche, nur über data-Attribute und Ereignisse gekoppelt |
| `Live` | Kanal `presence:default` – Kommen und Gehen sofort statt nach 15 Sekunden |

Schema (wie in Studio):

```
POST /fluid-presence  {type: "article", id: "{sprache}:{artikel}", label?, url?, leave?, peek?, _csrf?}
POST /fluid-presence  {…, take: 1}   Bearbeitungssperre übernehmen (Administration)
                      → {on, me, here: [Person], last: Stand|null, lock: {on, by: Person|null, mine, canTake}, live: Abo}
GET  /fluid-presence  → {on, me, items: [{type, id, label, url, …Person}], live: Abo}
Person = {user, name, initials, avatar, since, at, self}     Stand = {user, name, at, self}
```

- `[data-presence-here]` mit `data-presence-endpoint/-type/-id/-label/-url/-csrf/-live/-texts/-editing` – meldet sich
  alle 15 Sekunden (im Ansehen-Modus nur `peek`), beim Verlassen per `sendBeacon` ab.
- `[data-presence-list]` mit `data-presence-type` und `-prefix`; Einträge `[data-id]` bekommen ein Kürzel in `[data-presence-slot]`.
- `[data-presence-board]` – Liste „Gerade aktiv“, `[data-presence-board-box]` wird ohne Einträge ausgeblendet.
- Später eingefügte Listen (Seitenleisten): Ereignis `cms:presence-scan` am `document`.
- Konflikt: Der Editor löst vor schreibenden Aktionen `cms:before-save` aus (`detail.waitUntil(promise)`; `false` bricht ab).
  Die Rückfrage läuft über `window.FluidEditor.ask`. Ereignis `cms:presence` am `document`: `{here, last, conflict, lock}`.
- Gesperrt: `[data-presence-here]` trägt `data-presence-locked="1"`, die Hinweiszeile `.cms-lock-note` (mit
  `[data-presence-take]`) liegt in derselben Wurzel wie die Leiste.

Einbau in andere Systeme: `Presence.php` und `presence.js` kopieren, einen Endpunkt nach dem Schema oben schreiben
(Rechte prüfen, `beat`/`leave`/`list`, „zuletzt gespeichert“ aus der eigenen Historie) und die Attribute ausgeben.
Ohne Live-Kanal funktioniert es auch, dann mit 15 Sekunden Verzögerung.

## Konsole

| Befehl | |
|---|---|
| `fluid:demo --set=redaxo6` | Demo-Website anlegen (nur in einer leeren Installation; YForm-Beispieldaten gleich mit) |
| `… --media` | Demo-Bilder des Kits in den Medienpool übernehmen |
| `… --design=redaxo` | Design-Vorlage setzen (`redaxo` zusätzlich mit REDAXO-Logo aus dem Core); andere: `kanzlei`, `handwerk`, `praxis`, `aurora` … – auf einer Website mit Seiten nur die Vorlage |
| `… --design=native --kit=native` | Design-Vorlage für ein bestimmtes Kit setzen (Standard: das gewählte) |
| `… --replace` | vorher **alle** Seiten löschen – nur Testinstallationen |
| `… --page=slug` | nur eine Demo-Seite anhängen, z. B. `--page=projekte` |
| `… --yform` | nur die Beispielzeilen der YForm-Tabellen schreiben |
| `fluid:kit:create name` | eigenes Kit im Projekt anlegen (`--label`, `--parent`, `--view=hero,cards`, `--template`) |
| `fluid:kit:ncss-update --from=…` | NativeCSS im Kit „NativeCSS“ aktualisieren – siehe [NativeCSS aktualisieren](#nativecss-aktualisieren) |
| `fluid:search-index` | Suchindex neu aufbauen (sonst automatisch nach dem Veröffentlichen) |
| `fluid:selftest` | Live-Aktualisierung, Präsenz, Bearbeitungssperre, Blöcke (Views ohne Code hinter `//`, Inhaltsverzeichnis, Video-Schalter …), Rechte, Listen-Vorlagen, Menü, Glossar und Wissen prüfen |
| `fluid:upgrade:defaults` | geänderte Standardwerte in bestehende Blöcke schreiben (läuft auch bei `migrate`; `--dry-run` zählt nur) |
| `fluid:upgrade:slices` | Blöcke älterer REDAXO-6-Datenbanken in die Spalte `data` übernehmen (`--drop-old` entfernt die alten Spalten) |

## Rechte

fluid nutzt die Rechte des Cores – eine Rolle wirkt auf der Website genau wie im Backend:

- **Kategorien** (Strukturrecht) und **Module** (welche Blöcke) bestimmen, was jemand bearbeiten und einfügen darf.
- **Optionen** der Rolle schalten Aktionen frei: `version[live_version]` Veröffentlichen (ohne: „Entwurf – wartet auf
  Freigabe“), `moveSlice[]` Blöcke verschieben, `publishSlice[]` Blöcke online/offline, `addArticle[]`/`addCategory[]`
  neue Seiten bzw. Menüpunkte, `editArticle[]`/`editCategory[]` Seiteneinstellungen, `moveArticle[]`/`moveCategory[]`,
  `publishArticle[]`/`publishCategory[]`, `deleteArticle[]`/`deleteCategory[]`, `article2category[]` (Menüpunkt ja/nein),
  `copyContent[]` (Inhalt aus anderer Sprache). Die Leiste zeigt nur, was erlaubt ist; die API prüft jede Aktion.
- **Erlaubte Blöcke** sind die Modulrechte der Rolle – fluid hat dafür kein eigenes Recht. Die Blockauswahl zeigt nur erlaubte
  Blöcke; Blöcke anderer Module stehen im Editor als „Kein Recht“ (verschiebbar, nicht änderbar); die API prüft Einfügen, Speichern,
  Online-Schalter und Löschen.
- **Gestaltung in zwei Stufen** (Optionen der Rolle, `Klxm\Fluid\Perm`): `fluid[design]` – Abschnitt eines Blocks (Hintergrund,
  Abstände auch per Greifer, Sprungmarke, Einblend-Effekt); `fluid[design_full]` – zusätzlich Blöcke sperren und entsperren, gesperrte
  Blöcke ändern und löschen, Listen-Vorlagen verwalten. Ohne Recht bleiben die gespeicherten Werte (`Lock::tunes()`), die Seitenleiste
  zeigt den Abschnitt nicht. `migrate` gibt bestehenden Rollen einmal beide Optionen (`Perm::migrateRoles()`), neue Rollen haben sie nicht.
- **Gesperrte Blöcke** (`Klxm\Fluid\Lock`, Abschnitts-Option `lock` im Slice): sichtbar und verschiebbar, ändern, ausblenden und löschen
  nur mit `fluid[design_full]` – geprüft in der API, im MCP-Server und im Backend des Cores (`SliceMenu`, `SliceUpdating`,
  `SliceDeleting`). `Lock::reason($user, $slice)` liefert `''`, `'perm'` oder `'lock'`; der Editor bekommt es als `data-readonly`.
- Design und Website-Einstellungen: Admins. YForm-Tabellen: Rechte von YForm (Tabellen ansehen/bearbeiten).

## Gastzugang (für AddOns)

fluid selbst kennt nur angemeldete Backend-Benutzer. Ein AddOn kann Besucher ohne Anmeldung als **Gäste** zulassen,
zum Beispiel [`fluid_demo`](https://github.com/KLXM/fluid_demo), die Demo zum Ausprobieren. Ohne ein solches AddOn gibt es keine Gäste.

- `FLUID_GUEST_USER` (Subjekt `null`): Liefert ein AddOn einen `User`, arbeitet der Besucher mit dessen Rechten.
  Admins werden abgewiesen. `Editing::isGuest()` ist dann `true`.
- `Editing::guestRevision(int)`: Revision, in der Gäste arbeiten. `fluid_demo` nutzt die Live-Fassung, aber nur in
  einer Transaktion, die immer zurückgerollt wird.
- `FLUID_API_ACTION` (Parameter `action`, `article`, `user`, `guest`, `run`, `state`): Ein AddOn kann jede Aktion des
  Editors übernehmen und `['result' => [...], 'state' => [...]]` zurückgeben. `run()` führt die Aktion mit dem
  normalen Code aus (`Api::dispatch()`), `state()` liefert den Stand des Artikels. **Aktionen von Gästen führt fluid
  nie selbst aus.** Übernimmt kein AddOn, antwortet die API mit 403.
- Für Gäste aus: Präsenz, Versionen-Vorschau, Blöcke in YForm-Datensätzen, YForm-Links, Bildeditor, Medienpool,
  Postfach, Design, Website-Einstellungen, Seitenbaum, Verlauf, Backend-Links. Die Beitragsliste zeigt keine Entwürfe.
  Die Sprachwahl zeigt nur Sprachen, in denen die Seite online ist. Der Suchindex wird nicht als veraltet markiert.
- Editor: AddOns hängen sich über `FLUID_EDITOR_CONFIG` ein:
  - `scripts`: Skripte, die vor dem Editor laden.
  - `notice`: `{tag, text, buttons: [{label, event, hidden}]}`, ein Hinweis in der Leiste. Die Knöpfe lösen ihr
    Ereignis am `document` aus.
  - Im Browser: `window.fluidEditorWait` (Promises, auf die der Editor beim Start wartet), `fluid:api-request`
    (`detail.fd` ergänzen), `fluid:api-done` (`detail.json`), `fluid:notice` (Meldung zeigen),
    `window.FluidEditor.ask/discard`.
  - `window.fluidPickerOff` (Text): Statt Medienpool oder Linkmap erscheint nur dieser Hinweis.
- Interne Felder, die Gäste nicht sehen sollen, nennt `Search::NO_FIELDS` bzw. `'search' => false` am Feld. Die Demo
  leert sie, bevor Gäste etwas zu sehen bekommen.

## Bausteine (später eigene AddOns)

fluid ist aus Bausteinen gebaut, die sich später einzeln als eigene AddOns herauslösen lassen – so wie der Bildeditor,
der schon ein eigenes AddOn ist ([image_editor](https://github.com/KLXM/image_editor)). Damit das ohne
Umbau geht, gelten feste Regeln:

1. **Abhängigkeiten zeigen nur in eine Richtung:** Bausteine nutzen den Kern von fluid und das Routing, aber das
   Routing kennt keinen Baustein, und der Kern kennt Bausteine nur über ihren `boot()`-Aufruf in `FluidAddon::boot()`.
2. **Anmelden statt Einbauen:** Ein Baustein meldet seine Adressen, Sitemap-Einträge und Kopf-Angaben in `boot()` an
   (Haken unten bzw. Extension Points). Nichts davon steht fest im Router oder im Template.
3. **Eigene Tabellen, eigener Namespace:** Jeder Baustein hat seinen Ordner unter `src/`, eigene Tabellen (`rex_fluid_…`)
   und keine Abfragen auf Tabellen anderer Bausteine.

| Baustein | Ordner | Meldet an | Braucht | Stand |
|---|---|---|---|---|
| **Routing** (schöne Adressen, Quellen, Domains, Weiterleitungen, 404-Protokoll, sitemap.xml, robots.txt, Seitenkopf) | AddOn `klxm/routes` | ArticleUrl, Strukturänderungen, `PACKAGES_INCLUDED` (alles per `#[AsExtension]`) | nur den Core | herauslösbar – kennt nichts von fluid |
| SEO von fluid (SEO-Felder, Bild für soziale Netzwerke, schema.org) | `src/Seo/`, `PageSettings` | `ArticleMeta`, `PageMetaResolved` | Routing, Einstellungen von fluid | bleibt im Kern |
| Suche (Loupe) | `src/Search/` | `RoutesRebuilt` | Routing, Block-Inhalte | herauslösbar nach dem Routing |
| Karten (MapLibre, eigener Proxy) | `src/Maps/` | Endpunkt `/proxy/*`, Geo in schema.org | Routing, Einstellungen | herauslösbar |
| Videos und Untertitel | AddOn video_editor (optional) | – | – | ausgelagert |
| Datenlisten, Formulare, Postfach (YForm) | `src/Data/` | Resolver Detailseiten, Sitemap-Einträge | Routing, Blöcke, YForm | bleibt vorerst im Kern |
| Blog | `src/Blog/` | Resolver `feed.xml`, RSS im Kopf (`PageMetaResolved`), schema.org | Routing, Seiteneinstellungen | herauslösbar |
| MCP-Server | fluid_plus `src/Mcp/` | Endpunkt `/fluid-mcp` | Kern (Blöcke, Rechte) | ausgelagert (fluid_plus) |
| E-Mail (Status, erneut senden, Layout, Aufbewahrung) | `src/Mail/` | Cronjob `fluid_mail_archive_purge` | Core-Mailer, Einstellungen, Kit (Farben) | herauslösbar |
| Live, Präsenz | `src/Live.php`, `src/PresenceApi.php` | Endpunkte | Kern | bleibt im Kern |
| Demo | eigenes AddOn [fluid_demo](https://github.com/KLXM/fluid_demo) | Gastzugang | Kern | eigenständig |
| Bildeditor | eigenes AddOn [image_editor](https://github.com/KLXM/image_editor) | – | Core | eigenständig |

**Haken des Routings** (`Klxm\Routes`) – Attribute werden über die Klassenerkennung des Cores gefunden,
die Aufrufe gehen in `boot()` jedes AddOns (aufgelöst wird erst bei `PACKAGES_INCLUDED`):

```php
#[AsRoutesEndpoint('/mein-dienst')]                 // an einer statischen Methode fn (string $path, string $rest): void
#[AsRoutesEndpoint('/dateien/*')]                   // Präfix, Rest als $rest
#[AsRoutesEndpoint('/mcp', early: true, param: 'mcp')]   // vor der Domain-Umleitung, auch als ?mcp=…
#[AsRoutesSource('news')]                      // Quelle eigener Adressen (RouteSource/TableSource)
Router::endpoint('/x', fn (string $path, string $rest) => …);               // dasselbe ohne Attribut
Router::resolver(fn (string $path, int $lang, array $query): ?RouteMatch => …);   // dynamische Adressen
Router::onPage(fn (int $id, int $lang, array $query) => …);               // Seite gefunden (z. B. alte Parameter umleiten)
Router::gate(fn (string $path) => …);                                       // vor der Seitensuche
Router::keep('mein_param');                                                 // ?article_id=… mit diesem Parameter nicht umleiten
Sources::add(new MeineQuelle());                                            // Quelle ohne Attribut
```

Antworten schicken Bausteine mit `Router::respond($body, $contentType)`, Weiterleitungen mit `Router::redirectTo($url, 301)`.

**Herauslösen eines Bausteins** (Ablauf): Ordner in ein eigenes Paket verschieben (Namespace bleibt oder bekommt einen
eigenen), `boot()` aus `FluidAddon::boot()` in die Addon-Klasse des neuen Pakets, Tabellen über `getOwnedSchema()` des
neuen AddOns melden, Abhängigkeit in `composer.json` eintragen. Beim Routing: `Router::boot()` und `Schema::install()` in die
Addon-Klasse, `Schema::TABLES` in `getOwnedSchema()`; alles andere hängt schon per Attribut am Core.

## Aufbau des AddOns

| Pfad | Inhalt |
|---|---|
| `src/` | Namespace `Klxm\Fluid`: Editor-API (`Api`), Blöcke (`BlockModule`, `Block`, `BlockData`), Routing, Blog, Daten (YForm), Medien, Suche |
| `src/Data/` | YForm-Anbindung: `YFormBridge`, Formular-Baukasten `BuiltForm`, Feld `FluidBlocks`, `RecordBlocks`, `Detail`, Postfach |
| `src/Field/` | Felder: gleichnamige Unterklassen der Felder des Cores mit Ergänzungen, Felder nur von fluid (`RichText`, `Link` …), `AsFluidBlock`, `BlockSchema` (Schema für fluid aus den Attributen) |
| `src/Kit.php`, `src/AsFluidKit.php`, `src/BareKit.php` | Kits: Anmeldung, Auswahl (`Kit::active()`, Standard `Kit::DEFAULT` = `native`), Vererbung, Assets; Betrieb ohne Kit |
| `assets/` | Editor (`editor/`), Formulare (`form.js`), Text-Editor-Plugin für TipTap (`tiptap-fluid.js`), CSS für Karten und Rechtstexte (`css/`), Schriften, MapLibre |

fluid selbst hat keine Kits. Das Kit „NativeCSS“ liegt in fluid_plus unter `kits/native/`: `src/Module/` (Blockklassen mit
Feld-Attributen), `views/` (Ausgaben), `kit.php` (Assets, Hintergründe), `design.php` (Design-Tokens, Vorlagen), `functions.php`,
`lang/`, `demo/media/`, `template.view.php`, NativeCSS in `assets/ncss/`, `src/NcssUpdate.php` (Aktualisierung).
| `examples/` | Vorlagen für eigene Blöcke und YForm-Tabellen |
| `pages/` | Backend-Seite AddOns → fluid |
| `tools/video/` | Aufnahme von Demo-Video und Trailer (Playwright + ffmpeg) |

## Mitentwickeln

```bash
git clone https://github.com/KLXM/fluid.git
FLUID_SOURCE=$PWD/fluid bash fluid/install-dev.sh fluid-dev
```

`FLUID_SOURCE` (ebenso `YFORM_SOURCE`, `IMAGE_EDITOR_SOURCE`) bindet die lokale Arbeitskopie als Composer-Pfad-Repository
ein – als **Kopie** (`symlink: false`). Nach Änderungen: `composer reinstall klxm/fluid && php bin/console migrate`.

> Vorsicht mit Symlinks: Ist `public/assets/addons/fluid` ein Symlink auf die Arbeitskopie, löscht `console migrate` beim
> Neukopieren der Assets die Originale. Entweder kopieren lassen (wie oben) oder vor `migrate` den Symlink entfernen.

**Upstream-Wächter** (`.github/workflows/upstream.yml`): Prüft täglich `redaxo/core` 6.x und `yakamara/yform` 6.x. Bei
neuen Commits kommt ein Kommentar ins offene Issue „Neu in …“ (Label `upstream`). Gibt es kein offenes, entsteht ein
neues. Darin stehen die Commits mit Links. Wer benachrichtigt werden will, beobachtet das Repo oder trägt sich in der
Repo-Variable `UPSTREAM_NOTIFY` ein (GitHub-Namen, mit Leerzeichen getrennt). Ein Issue schließen heißt: gelesen. Starten
lässt sich der Wächter auch von Hand (Actions → Upstream-Wächter → Run workflow).

- PHPStan (Stufe 5): mit der PHPStan-Installation des Cores, Pfad `src`.
- Ohne REDAXO (auch in der CI): `php tools/check-optional.php` (Klassen auf Basis von YForm mit Guard). Die Prüfung der Views
  (`tools/check-views.php`) und das Aktualisieren von NativeCSS (`tools/ncss-update.php`, siehe
  [NativeCSS aktualisieren](#nativecss-aktualisieren)) liegen mit dem Kit in fluid_plus.
- Video: `node tools/video/trailer.mjs` bzw. `redaxo6-demo.mjs` – braucht Playwright, ffmpeg und eine lokale Anmelde-Hilfe
  (`LOGIN=…`), siehe Kopf der Skripte. Nur gegen Testinstallationen.
