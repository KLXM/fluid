# Erweiterungs-API

So docken andere AddOns an fluid an, ohne dass fluid sie kennen muss und ohne dass sie fluid brauchen.

## Grundsätze

1. **Attribute oder Guard.** Die ClassDiscovery des Cores lädt jede Klasse. Erweitert eine Klasse eine fluid-Klasse,
   steht vor ihr `if (!class_exists(FluidBlock::class)) { return; }`, wie bei YForm (`tools/check-optional.php`).
   Wo es ohne Vererbung geht, reichen Attribute, denn unbekannte Attribute stören nicht.
2. **Methoden nach Vertrag:** Die Klasse hinter einem Attribut hat feste statische Methoden mit festen Signaturen.
   fluid prüft sie beim Einlesen. Fehlt eine, erscheint auf der Statusseite ein Hinweis, und die Erweiterung bleibt aus.
3. **fluid zeichnet die Oberfläche, mit Mitteln des Cores.** Panels sind Meta-Schemas des Cores
   (`#[AsMetaSchema(MetaEntity::Article)]`), Einstellungen typisierte Klassen mit den Feld-Attributen des Cores und
   `ConfigStorage`. fluid baut daraus das Formular auf der Website. So sieht alles gleich aus, ist übersetzt und barrierefrei. Eigenes JavaScript gibt es nur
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
| `#[AsFluidDialog]` (**umgesetzt**) | Dialog an Bild, Video oder Datei | `config()`, optional `thumb()` |
| `#[AsFluidPanel]` (optional, an einem Meta-Schema, **umgesetzt**) | Bereich in den Seiteneinstellungen | Meta-Schema des Cores (`label`, `permission`, `order`, `hidden`) |
| `#[AsFluidSettings]` (*geplant*) | Reiter in den Website-Einstellungen | Klasse mit Feld-Attributen des Cores, `storage()` |
| `#[AsFluidAction]` (*geplant*) | Eintrag in Toolbar oder Menü ⋯ | `available()`, optional `url()` |
| `#[AsFluidFieldType]` (**umgesetzt**) | eigener Feldtyp mit eigenem Editor | `schema()`, `control()`, `normalize()` |
| `#[AsFluidDemo]` (**umgesetzt**) | Inhalts-Set für `fluid:demo --set=…` | `file()`, optional `media()`, `mediaTexts()` |
| `#[AsFluidApi]` (an einer Methode, **umgesetzt**) | Aktion der Editor-API | `(Article, User): array` |
| `#[AsFluidProvider]` (*geplant*) | Adressen, SEO, Domains, Anmeldung über Domains | je Art feste Methoden |

## Dialoge

**Umgesetzt seit fluid 1.0.0-beta.23.** Beispiel image_editor (`src/FluidDialog.php`, `assets/fluid-dialog.js`):

```php
namespace Klxm\ImageEditor;

use Klxm\Fluid\Extension\AsFluidDialog;   // nur das Attribut – ohne fluid nie gelesen, kein Guard nötig

#[AsFluidDialog('image_editor', targets: ['image'])]   // image | video | file, optional permission: 'addon[]'
final class FluidDialog
{
    /** null = für diesen Benutzer nicht anbieten; sonst script, actions und alles, was das Skript braucht */
    public static function config(User $user): ?array
    {
        return ImageEditorAddon::config() + [
            'script' => …/fluid-dialog.js,
            'actions' => [
                ['key' => 'edit', 'label' => …, 'hint' => …, 'icon' => 'fa-solid fa-crop-simple', 'symbol' => '✎'],
                ['key' => 'crop', 'label' => …, 'needs' => 'ratio'],   // nur für Bilder mit festem Format
            ],
        ];
    }

    /** optional: Vorschau so, wie die Datei auf der Website erscheint */
    public static function thumb(string $file, int $width): ?string { … }
}
```

```js
// assets/fluid-dialog.js – lädt den eigentlichen Editor erst beim ersten Öffnen
window.fluid.registerDialog('image_editor', {
  async run(action, ctx) {   // ctx: {file, ratio, element, config, layer, addStyle(url)}
    …
    return item;             // null = nichts geändert; sonst lädt fluid Vorschau oder Element neu (item.thumb)
  },
});
```

fluid zeigt die Aktionen an zwei Stellen:
- **Medienfelder** (Seitenleiste auf der Website, Formulare im Backend): Knöpfe neben „Wählen“, im Backend als Icon
  mit den Klassen des Cores. Aktionen mit `needs` gibt es hier nicht.
- **Am Bild auf der Seite:** Knöpfe beim Darüberfahren, zusammen mit „Hier anpassen“ von fluid.

Im Editor auf der Website laufen Dialoge in dessen Shadow DOM (`ctx.layer`, `ctx.addStyle`). Im Backend kommen sie
ins Dokument. Gäste der Demo bekommen keine Dialoge. Die Statusseite listet alle Dialoge und Verstöße gegen den
Vertrag.

## Panels und Einstellungen

**Panels sind umgesetzt seit fluid 1.0.0-beta.31** (`Klxm\Fluid\Extension\Panels`): Jedes Meta-Schema für Artikel
und – bei Startartikeln – Kategorien erscheint in den Seiteneinstellungen auf der Website, mit den Feldern Text,
Textarea, Checkbox, Auswahl, Zahl, E-Mail, URL, Datum, Zeit und Medium. Gespeichert wird über `ArticleHandler::edit()`
und `CategoryHandler::edit()`. `isFieldAllowed()` des Schemas gilt auch hier.

**Panels sind Meta-Schemas des Cores.** Ein AddOn legt Felder für Artikel so an wie für das Backend auch. fluid zeigt
sie auf der Website in den Seiteneinstellungen. Gespeichert wird über `ArticleHandler::edit(…, $meta)`, also mit
allen Extension Points des Cores. Beispiel (AddOn für SEO):

```php
#[AsMetaSchema(MetaEntity::Article)]
#[AsFluidPanel(label: new Translatable('routes_seo'), permission: 'routes[seo]', order: 20)]   // optional: Titel, Recht, Reihenfolge
final class SeoMeta extends MetaSchema
{
    #[Text(new Translatable('routes_seo_title'))] #[Translated] public string $seoTitle = '';
    #[Textarea(new Translatable('routes_seo_description'))] #[Translated] public string $seoDescription = '';
    #[Checkbox(new Translatable('routes_noindex'))] public bool $noindex = false;
}
```

Ohne `#[AsFluidPanel]` zeigt fluid ein Meta-Schema trotzdem, unter dem Namen des AddOns. Nur wenn es ausgeblendet
werden soll, steht `#[AsFluidPanel(hidden: true)]` daran. Hinweise unter dem Formular, etwa die SEO-Wertung, liefert
eine statische Methode `notes(Article $article): array` (Liste aus `{level, text}`).

**Geplant, noch nicht umgesetzt:** Einstellungen als typisierte Klassen mit den Feld-Attributen des Cores und `ConfigStorage`, so wie man sie auch
für eine Backend-Seite schreibt. `#[AsFluidSettings]` macht daraus einen Reiter in den Website-Einstellungen:

```php
#[AsFluidSettings(key: 'lupe', label: new Translatable('lupe_title'), permission: 'lupe[]')]
final class LupeSettings
{
    #[Checkbox(new Translatable('lupe_enabled'))] public bool $enabled = true;
    #[Number(new Translatable('lupe_results'))] public int $perPage = 10;

    public static function storage(): ConfigStorage { return new ConfigStorage('lupe'); }
}
```

Damit gibt es dieselbe Klasse für das Backend des AddOns (`Form` des Cores) und für die Website (fluid).

## Aktionen

**Geplant, noch nicht umgesetzt.** Bis dahin fügen AddOns Einträge über den Extension Point `FLUID_MENU_ENTRIES` ein.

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

**Umgesetzt mit `#[AsFluidFieldType]`.** Ein AddOn bringt ein Feld-Attribut des Cores mit (eine Unterklasse von
`Redaxo\Core\Form\Field\Field`) und sagt fluid, wie es in der Seitenleiste und im Backend aussieht. Die Klasse
dahinter braucht keine Klasse von fluid – ohne fluid wird das Attribut einfach nie gelesen, ein Guard ist nicht nötig.

```php
// im AddOn data_picker: src/Fluid/FluidDataPicker.php
#[AsFluidFieldType('data_picker', field: DataPicker::class)]
final class FluidDataPicker
{
    /** Einstellungen des Felds für control() und normalize() */
    public static function schema(Field $field): array { … }

    /** HTML des Bedienelements; $id gehört an das Element, auf das das Label zeigt */
    public static function control(array $field, mixed $value, string $name, string $id, bool $backend): string { … }

    /** gesendeter Wert → gespeicherter Wert; fluid speichert, was hier zurückkommt – also prüfen */
    public static function normalize(array $field, mixed $value): mixed { … }
}

// im Element:
#[DataPicker('Orte', source: 'meine_orte', multiple: true)] public array $places = [];
```

Skripte für das Bedienelement kommen über `FLUID_EDITOR_CONFIG` (Schlüssel `scripts`) in den Editor.

## Inhalts-Sets

**Umgesetzt seit fluid 1.0.0-beta.68.** Seiten einer Website als Paket, angelegt mit `bin/console fluid:demo --set=<key>`
(auch „Erste Schritte“ auf der Website nutzt das einzige Set, wenn das Kit selbst keine `demo.php` mitbringt). Beispiele:
[fluid_starter](https://github.com/KLXM/fluid_starter) (fluid starter), [fluid_website](https://github.com/KLXM/fluid_website)
(Inhalte von fluid.klxm.de).

```php
use Klxm\Fluid\Extension\AsFluidDemo;   // nur das Attribut – ohne fluid nie gelesen

#[AsFluidDemo('starter')]
final class StarterDemo
{
    /** Seiten (null) oder Übersetzung einer Sprache ('en': deutsche Texte → englische) */
    public static function file(?string $language = null): ?string
    {
        $file = dirname(__DIR__) . '/demo/pages' . (null !== $language ? '.' . $language : '') . '.php';

        return is_file($file) ? $file : null;
    }

    public static function media(): string { return dirname(__DIR__) . '/demo/media'; }   // optional, für --media

    /** @return array<string, array{0: string, 1: string}> Datei => [Titel, Alternativtext], optional */
    public static function mediaTexts(): array { return []; }
}
```

Die Seiten-Datei gibt `['pages' => [...], 'yform' => [...]]` zurück wie die `demo.php` eines Kits. `fluid` ist reserviert
(die `demo.php` des aktiven Kits).

## Editor-API

**Umgesetzt seit fluid 1.0.0-beta.24.** Die Editor-API läuft über die API-Funktion `fluid` des Cores
(`?rex-api-call=fluid&fluid_api={aktion}` auf der Adresse der Seite, `ApiFunction\EditorApi`), also mit jedem Rewriter.
Aktionen meldet man an einer statischen Methode an:

```php
final class GlossaryApi
{
    #[AsFluidApi('glossary.terms', permission: 'glossary[]')]
    public static function terms(Article $article, User $user): array { … Request::post('q', 'string') … }

    #[AsFluidApi('glossary.save', permission: 'glossary[edit]', locked: true)]   // locked: Bearbeitungssperre der Seite
    public static function save(Article $article, User $user): array { … }
}
```

Bevor fluid die Methode aufruft, prüft es Anmeldung, CSRF-Token, Gastmodus, Sperre (`locked`) und Recht. Die Antwort
geht als JSON mit dem Zustand der Seite zurück, Fehler als `Klxm\Fluid\ApiError` oder `UserMessageException`. Gäste der
Demo kommen nur durch, wenn fluid_demo die Aktion über `FLUID_API_ACTION` übernimmt. Im Skript:
`await window.fluid.api('glossary.terms', { q })`. Umgezogen sind bisher `glossary`, `list_template`, `inbox`,
`inbox_state`, `inbox_delete` und `seo_advice`. Die übrigen Aktionen stehen noch in `Api.php` und ziehen nach und nach um.

## Provider

**Geplant, noch nicht umgesetzt.**

| Art | Methoden | Wer liefert |
|---|---|---|
| `seo` | entfällt: SEO-Felder sind Meta-Schemas (Panels) | – |
| `sites` | `sites(): list<{key, name, domains: list<{host, url, current}>}>`, `current()` | yrewrite-Anbindung |
| `sso` | `switchUrl(string $host, User $user): ?string` | routes |
| `urls` | `record(string $table, int $id, ?int $language): ?string` | `RecordUrls`, später ein URL-AddOn |

Gibt es mehrere Provider derselben Art, gewinnt der mit der höchsten `priority`. Ohne Provider blendet fluid den
Bereich aus.

## JavaScript-Vertrag

```js
window.fluid = {
  api(action, data),                  // Editor-API (#[AsFluidApi]), CSRF und Fehlertexte inklusive
  registerDialog(key, { run(action, ctx) }),
  runDialog(dialog, action, ctx),
  layer,                              // Schatten-Ebene des Editors für eigene Oberflächen
};
```

Geplant: `notice(text, { level })`, `t(key, params)`, `reload(target)`.

Events (`fluid:rendered`, `fluid:api-request`, `fluid:api-done`, `fluid:nav-updated`, `cms:before-save` …) bleiben
erhalten und werden mit ihrem `detail` dokumentiert. Neue Events heißen immer `fluid:…`.

## Was fluid daraus macht

- **Einlesen** einmal je Cache über die ClassDiscovery: Attribute lesen, Verträge prüfen, Rechte merken.
- **Statusseite:** alle Erweiterungen mit Herkunft (Paket), Ziel und Zustand (aktiv, kein Recht, Vertrag verletzt,
  fehlendes AddOn).
- **Selbsttest:** je Erweiterung ein Aufruf von `config()`, `fields()` usw. ohne Speichern.

## Umsetzung in Phase 1

1. ✓ `#[AsFluidDialog]` und `Dialogs` in `src/Extension/`, Statusseite, Tests (beta.23).
2. ✓ `window.fluid` mit `registerDialog`/`runDialog`/`layer` in `form.js` (Website und Backend), Editor nutzt es.
3. ✓ image_editor und video_editor umgestellt; die festen Verweise in `Toolbar.php`, `Form/Picker.php`,
   `Picker/MediaLibrary.php`, `form.js` und `editor.js` sind weg.
4. ✓ `#[AsFluidApi]` auf Basis von `#[AsApiFunction]` (beta.24); sechs Aktionen umgezogen, der Rest folgt.
5. Meta-Schemas für Artikel in den Seiteneinstellungen auf der Website anzeigen (Panels).

## Offene Fragen

- **Panels mit eigener Oberfläche:** Erlauben wir `script:` für Panels, die mehr als Felder brauchen, etwa die
  SEO-Vorschau wie bei Google? Vorschlag: ja, als Ergänzung unter den Feldern.
- **Feld-Attribute des Cores auf der Website:** Die Ansichten des Cores sind fürs Backend. fluid überschreibt sie für
  die Website mit `ViewResolver::overrideNamespace()`. Zu prüfen ist, ob das für alle Feldtypen reicht.
