# Erweiterungs-API – Entwurf

Stand 28.11.2026 · Entwurf zur Freigabe (Phase 0 aus [umbau.md](umbau.md))

So docken andere AddOns an fluid an, ohne dass fluid sie kennen muss und ohne dass sie fluid brauchen.

## Grundsätze

1. **Nur Attribute, keine Vererbung.** Ein allgemeines AddOn erweitert keine fluid-Klasse und implementiert kein
   fluid-Interface. Die ClassDiscovery des Cores lädt jede Klasse, ohne fluid würde das abbrechen. Unbekannte
   Attribute stören dagegen nicht.
2. **Methoden nach Vertrag:** Die Klasse hinter einem Attribut hat feste statische Methoden mit festen Signaturen.
   fluid prüft sie beim Einlesen. Fehlt eine, erscheint auf der Statusseite ein Hinweis, und die Erweiterung bleibt aus.
3. **fluid zeichnet die Oberfläche.** Panels und Einstellungen liefern Felder im selben Format wie Elemente, fluid
   baut daraus das Formular. So sieht alles gleich aus, ist übersetzt und barrierefrei. Eigenes JavaScript gibt es nur
   für Dialoge und eigene Feldtypen.
4. **Rechte prüft fluid zuerst, das AddOn danach selbst.** Das Attribut nennt das Recht. fluid zeigt nur, was der
   Benutzer darf. Bei jedem Aufruf prüft das AddOn noch einmal.
5. **Gäste der Demo** (fluid_demo) ändern nie etwas dauerhaft. Schreibende Aufrufe sind für sie gesperrt, außer das
   Attribut erlaubt es ausdrücklich.
6. **Version:** `Klxm\Fluid\FluidAddon::API` (Ganzzahl). AddOns sichern sich über `conflict` in `composer.json` ab.

## Übersicht

| Attribut | Ziel | Vertrag |
|---|---|---|
| `#[AsFluidBlock(requires: [...])]` | Element (gibt es, `requires` neu) | wie heute |
| `#[AsFluidKit]` | Kit (gibt es) | wie heute |
| `#[AsFluidDialog]` | Dialog an Bild, Video, Medium, Text, Element oder Seite | `config()` |
| `#[AsFluidPanel]` | Bereich in Seiteneinstellungen oder Seitenleiste | `fields()`, `values()`, `save()` |
| `#[AsFluidSettings]` | Reiter in den Website-Einstellungen | `fields()`, `values()`, `save()` |
| `#[AsFluidAction]` | Eintrag in Toolbar oder Menü ⋯ | `available()`, optional `url()` |
| `#[AsFluidFieldType]` | eigener Feldtyp mit eigenem Editor | `normalize()`, Skript |
| `#[AsFluidApi]` (an einer Methode) | Aktion der Editor-API | die Methode selbst |
| `#[AsFluidProvider]` | Adressen, SEO, Domains, Anmeldung über Domains | je Art feste Methoden |

## Dialoge

Beispiel image_editor, in dessen eigenem Code:

```php
namespace Klxm\ImageEditor;

use Klxm\Fluid\Extension\AsFluidDialog;   // nur das Attribut – ohne fluid nie geladen
use Redaxo\Core\Security\User;
use Redaxo\Core\Translation\Translatable;

#[AsFluidDialog(
    key: 'image_editor',
    label: new Translatable('image_editor_edit'),
    target: 'image',                       // image | video | media | text | block | page
    icon: 'crop',
    script: 'image-editor.js',             // in den Assets des AddOns, wird erst beim ersten Öffnen geladen
    style: 'image-editor.css',             // kommt in den Shadow DOM des Editors
    entry: 'ImageEditor.open',             // Funktion, die das Skript bereitstellt (oder registerDialog, s. u.)
    permission: 'image_editor[]',
)]
final class FluidDialog
{
    /** Daten für das Skript, etwa die API-Adresse; null heißt: für diesen Benutzer nicht anbieten */
    public static function config(User $user): ?array
    {
        return ImageEditorAddon::config();
    }
}
```

fluid zeigt den Dialog überall, wo ein Bild bearbeitet wird: im Medienfeld, im Picker und direkt am Bild auf der
Seite. Beim Öffnen ruft fluid `entry` mit einem Kontext auf:

```js
// Kontext, den fluid übergibt
{ file: 'bild.jpg', element: <img>, config: { …aus config() }, layer: shadowRoot, t: (key) => '…', signal: AbortSignal }
// Rückgabe (Promise): null = abgebrochen, sonst ein Objekt; fluid lädt dann Vorschau oder Element neu
```

Ein Skript, das nur für fluid gebaut ist, meldet sich stattdessen selbst an:

```js
window.fluid.registerDialog('video_editor', async (ctx) => { … return { changed: true }; });
```

Damit fällt weg, was heute fest verdrahtet ist: `imageEditor` in `Toolbar.php` und `Form/Picker.php`,
`BlocksPick.imageEditor()` in `form.js` und der Knopf „Video bearbeiten“.

## Panels und Einstellungen

Beispiel routes, SEO in den Seiteneinstellungen:

```php
#[AsFluidPanel(key: 'routes.seo', label: new Translatable('routes_seo'), area: 'page', permission: 'routes[seo]', order: 20)]
final class FluidSeoPanel
{
    /** Felder im Format der Elemente (Text, Textarea, Medium, Auswahl, Ja/Nein …) */
    public static function fields(Article $article): array { … }

    /** @return array<string, mixed> aktuelle Werte */
    public static function values(Article $article): array { … }

    /** Speichern; Fehler als UserMessageException mit verständlichem Text */
    public static function save(Article $article, array $values, User $user): void { … }

    /** optional: Hinweise unter dem Formular (z. B. SEO-Wertung) als Liste von {level, text} */
    public static function notes(Article $article): array { … }
}
```

`area`: `page` (Seiteneinstellungen), `sidebar` (Seitenleiste neben den Elementen), `media` (Medien-Details).

`#[AsFluidSettings]` funktioniert genauso, nur ohne `Article`. Es ergibt einen Reiter in den Website-Einstellungen,
etwa für Suche, Glossar oder Karten.

## Aktionen

```php
#[AsFluidAction(key: 'routes.domains', label: new Translatable('routes_switch_domain'), place: 'toolbar', icon: 'globe')]
final class FluidDomainSwitch
{
    public static function available(User $user): bool { … }

    /** Liste für ein Auswahlmenü: [{label, url, current}] – oder url() für einen einfachen Link */
    public static function items(User $user, Article $article): array { … }
}
```

`place`: `toolbar` oder `menu` (Menü ⋯).

## Eigene Feldtypen

Ein allgemeines AddOn kann keine Feld-Attribute für Elemente liefern, denn die erweitern `FluidField`. Deshalb gibt es
in fluid ein allgemeines Feld, und das AddOn liefert den Editor dazu:

```php
// im Element (Kit):
#[Custom('hotspots', label: 'Markierungen')] public array $markers = [];

// im AddOn hotspots:
#[AsFluidFieldType('hotspots', script: 'hotspots-editor.js')]
final class FluidField
{
    /** Eingabe prüfen und in das gespeicherte Format bringen */
    public static function normalize(mixed $value): mixed { return Hotspots::normalize($value); }
}
```

Das Skript meldet sich mit `window.fluid.registerField('hotspots', { mount(el, value, ctx), value() })` an.

## Editor-API

Heute geht jede Aktion des Editors durch ein großes `switch` in `Api.php`. Künftig meldet jedes AddOn seine Aktionen
an einer Methode an:

```php
final class GlossaryApi
{
    #[AsFluidApi('glossary.terms', permission: 'glossary[]')]
    public static function terms(array $input, User $user): array { … }

    #[AsFluidApi('glossary.save', permission: 'glossary[edit]', write: true)]
    public static function save(array $input, User $user): array { … }
}
```

fluid prüft Anmeldung, CSRF-Token, Recht und Gastmodus (`write: true` ist für Gäste gesperrt). Danach ruft es die
Methode auf und liefert die Antwort als JSON. Im Skript: `await window.fluid.api('glossary.terms', { q })`. Die
Adresse läuft über `#[AsApiFunction]` des Cores, nicht über einen Rewriter.

## Provider

| Art | Methoden | Wer liefert |
|---|---|---|
| `seo` | wie ein Panel (`fields`, `values`, `save`, `notes`) | routes, yrewrite-Anbindung in fluid |
| `sites` | `sites(): list<{key, name, domains: list<{host, url, current}>}>`, `current()` | routes, yrewrite-Anbindung |
| `sso` | `switchUrl(string $host, User $user): ?string` | routes |
| `urls` | `record(string $table, int $id, ?int $language): ?string` | routes, später ein URL-AddOn |

Gibt es mehrere Provider derselben Art, gewinnt der mit der höchsten `priority`. Ohne Provider blendet fluid den
Bereich aus.

## JavaScript-Vertrag

```js
window.fluid = {
  version: 1,
  api(action, data),                  // Editor-API, CSRF und Fehlertexte inklusive
  registerDialog(key, open),
  registerField(type, impl),
  notice(text, { level }),            // Hinweis in der Leiste
  t(key, params),                     // Übersetzung in der Sprache der Redakteurin
  reload(target),                     // Element, Seite oder Menü neu laden
};
```

Events (`fluid:rendered`, `fluid:api-request`, `fluid:api-done`, `fluid:nav-updated`, `cms:before-save` …) bleiben
erhalten und werden mit ihrem `detail` dokumentiert. Neue Events heißen immer `fluid:…`.

## Was fluid daraus macht

- **Einlesen** einmal je Cache über die ClassDiscovery: Attribute lesen, Verträge prüfen, Rechte merken.
- **Statusseite:** alle Erweiterungen mit Herkunft (Paket), Ziel und Zustand (aktiv, kein Recht, Vertrag verletzt,
  fehlendes AddOn).
- **Selbsttest:** je Erweiterung ein Aufruf von `config()`, `fields()` usw. ohne Speichern.

## Umsetzung in Phase 1

1. Attribute und Einlesen in `src/Extension/`, Statusseite, Selbsttest.
2. `window.fluid` in `editor.js`, die bisherigen Events bleiben erhalten.
3. image_editor und video_editor umstellen; die festen Verweise in `Toolbar.php`, `Form/Picker.php`,
   `Picker/MediaLibrary.php`, `form.js` und `editor.js` fallen weg.
4. `#[AsFluidApi]` für die Aktionen von image_editor (falls nötig) und als Muster für eine Aktion aus `Api.php`.

## Offene Fragen

- **Feldtyp `Custom`:** Reicht ein allgemeines Feld, oder brauchen Kits für Feldtypen fremder AddOns eigene
  Feld-Attribute? Kits dürfen fluid-Klassen erweitern, deshalb gingen auch eigene.
- **Panels mit eigener Oberfläche:** Erlauben wir `script:` für Panels, die mehr als Felder brauchen, etwa die
  SEO-Vorschau wie bei Google? Vorschlag: ja, als Ergänzung unter den Feldern.
