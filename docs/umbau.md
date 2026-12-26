> **Historisch.** Plan des Umbaus vom November 2026. Seit fluid 1.0.0-beta.50 kommen Adressen von yrewrite, routes ist eine Ergänzung dazu.

# Umbau: fluid auf den Kern

Stand 28.11.2026 · Umbau läuft (Phase 0 fertig, Phase 1 begonnen). Zielbild seit 28.11. abends: **zwei AddOns**, fluid und fluid_plus.

## Vorgaben

1. **Zwei AddOns:**
   - **fluid** ist der Kern: Bearbeiten auf der Website für alle, die nur das wollen.
   - **fluid_plus** bringt alles, was wir für die heutige Funktionalität und unsere Projekte brauchen, zusammen mit
     routes als Rewriter.
2. **Eigene AddOns nur, wenn sie der Allgemeinheit nützen:** tiptap, image_editor, video_editor, vector_maps, routes,
   navigation_array, meta_extras. Sie funktionieren auch ohne fluid. Alles andere kommt in fluid_plus.
3. **Möglichst wenige AddOns.**
4. **YForm: allgemein im Kern, fertige Lösungen in fluid_plus** (Entscheidung Thomas 29.11.: „in fluid muss es
   allgemein sein für alle YForm-Tabellen, in plus können wir fertige Lösungen liefern“). Im Kern bleiben, optional mit
   YForm: Feld „Fluid-Blöcke“, Blöcke und Felder eines Datensatzes auf der Website (`RecordBlocks`, `RecordInline`),
   Feld „Status“ mit Planung, Versionen, neuer Eintrag, Detailansicht (`Detail`, EP `FLUID_DETAIL_CONFIG`), `YFormBridge`.
   Nach fluid_plus ziehen die fertigen Lösungen: Formular-Baukasten, Datenliste, Postfach, Wissensbereich, News als
   Datensätze.
5. **Adressen sind austauschbar:** fluid läuft ohne Adress-AddOn, mit routes und später mit yrewrite oder einem
   URL-AddOn, ohne Konflikt.
6. **fluid ist erweiterbar,** etwa durch Dialoge wie beim Bild- und Video-Editor, durch Elemente, Felder, Panels und
   Einstellungen.
7. **Backend nur mit den Styles des Cores.** Eigene Elemente und eigenes CSS im Backend nur, wenn es unbedingt
   nötig ist. Das gilt für alle AddOns. Vorhandenes eigenes Backend-CSS wird beim Umbau geprüft. Das Backend des
   Cores ist noch in Entwicklung: nur seine öffentlichen Komponenten nutzen, eigene Ergänzungen klein und an einer
   Stelle halten, Fehlendes eher dem Core vorschlagen. Nach Core-Updates die Backend-Seiten kurz prüfen.
   **Aus einem Guss und minimalistisch:** Unsere AddOns sind im Backend klar als Familie erkennbar, mit den Mitteln
   des Cores. REDAXO 6 versteht sich minimalistisch:
   - **Keine Übersichtsseiten.** Die erste Seite ist gleich die Aufgabe, also die Liste oder das Formular.
   - **Grundeinstellungen im Code:** Klassen und Konfiguration im Projekt (`Project::configure`, Attribut-Klassen). Im
     Backend steht nur, was Redakteure und Admins im laufenden Betrieb tun dürfen: Inhalte pflegen, Weiterleitungen,
     Themes, wenige Schalter. Was im Code festgelegt ist, zeigt das Backend nur lesbar.
   - **Technische Prüfungen** laufen auf der Konsole (`…:check`). Im Backend erscheinen nur Hinweise, die jemand
     selbst beheben kann.
   - **Gleiche Begriffe und Meldungen,** gleiche Reihenfolge der Unterseiten, Einstellungen über `Form` und
     `ConfigStorage`. Hilfe nur als Link zur Doku. Rechte nach dem Schema `addon[]`, `addon[bereich]`.

8. **Wahl bei der Installation:** nur den Kern oder alles, also die heutige Funktionalität.

## Pakete

| Paket | Art | Inhalt |
|---|---|---|
| **fluid** | Kern | Editor, Toolbar, Seitenleiste, Picker, Live, Anwesenheit, Sperre, Versionen, Rechte, Seitenbaum, Seiteneinstellungen (Meta-Schemas des Cores), Elemente-System (FluidBlock, Felder, Layout), Kit-System, RichText über tiptap, Rechtstexte, Erweiterungs-API. Ohne Kit nutzbar: Man bearbeitet die normalen Module und Templates des Projekts. Kein Rewriter, keine Abhängigkeit von routes oder YForm |
| **fluid_plus** | Erweiterung | alles Weitere für die heutige Funktionalität: **Kits** (NativeCSS als Standard, später Tailwind mit Vite), News (vorher Blog), Funktionen auf Basis von YForm (Formulare in Schritten, Listen und Detailseiten, Postfach, Datensätze auf der Website, Feld „Fluid-Blöcke“), Suche mit Loupe, Diagramme (ECharts), interaktive Bilder (Hotspots), Anbindung an routes (Websites und Domains, Domainwechsel, Anmeldung über alle Domains, SEO-Hinweise), MCP-Werkzeuge. Verlangt fluid, routes, tiptap, navigation_array, meta_extras |
| **Minimal-Kit und kleine Demo in fluid** | Kern, optional | Ein Minimal-Kit mit wenigen Elementen (Text, Bild, Text mit Bild, Überschrift) und einem schlichten Template. Dazu eine kleine Demo (`fluid:demo`) mit ein paar Menüpunkten, die Funktion und Einstellungen erklärt und zum direkten Bearbeiten einlädt. Hat nichts mit den Inhalten von fluid.klxm.de zu tun |
| **fluid_demo** | nur mit fluid | Gastzugang plus die Demo-Inhalte von fluid.klxm.de |
| **routes** | allgemein | Rewriter, Websites, SEO, GEO, unabhängig von fluid |
| **tiptap** | allgemein | Text-Editor |
| **image_editor**, **video_editor** | allgemein | bleiben autark und kennen fluid nicht; ihre Dialoge (`#[AsFluidDialog]`) zieht fluid_plus in Phase 2 zu sich |
| **glossary** | allgemein | Glossar mit Markierung im Text, Detailseiten, schema.org; aus `src/Glossary` |
| **vector_maps** | allgemein | REDAXO-6-Fassung von FriendsOfREDAXO/vector_maps, neues Paket bei KLXM, mit Theme-Editor; nimmt `src/Maps` aus fluid auf |
| **navigation_array**, **meta_extras** | allgemein | wie heute |
| **consent_kit** | allgemein | später; übernimmt die YouTube-/Vimeo-Lightbox (`VideoLinks`) |

Entfallen gegenüber dem früheren Plan: yform_extras, lupe, glossary, echarts, hotspots, fluid_extras, eigene
Kit-Pakete und das Metapaket. Alles davon steckt jetzt in fluid_plus.

### Installation

| Variante | Befehl |
|---|---|
| **Nur Bearbeiten auf der Website** | `composer require klxm/fluid` |
| **Alles (heutige Funktionalität)** | `composer require klxm/fluid_plus` (zieht fluid, routes, tiptap … mit) |

Das Installationsskript fragt „Kern oder alles?“.

## Grundregel für die Anbindung

**fluid_plus bedient sich der anderen AddOns, nicht umgekehrt** (Entscheidung 28.11.). Allgemeine AddOns bleiben
autark und enthalten keinen Code für fluid. Die Anbindung an routes, YForm, vector_maps, image_editor und video_editor
steckt in fluid_plus. Wer nur fluid nimmt, bekommt keine Anbindung an andere AddOns. Die Erweiterungs-API von fluid
bleibt trotzdem offen für AddOns von Dritten.

Die ClassDiscovery des Cores lädt jede Klasse eines AddOns (`class_exists` mit Autoload, `src/ClassDiscovery.php`).
Erweitert eine Klasse eine fluid-Klasse und fluid fehlt, bricht die ganze Discovery ab. Dafür gibt es schon ein
erprobtes Muster, nämlich das von YForm (seit fluid beta.7, geprüft von `tools/check-optional.php`):

```php
use Klxm\Fluid\FluidBlock;

// Nur mit fluid
if (!class_exists(FluidBlock::class)) {
    return;
}

#[AsModule('vector_maps.map', 'Karte')]
#[AsFluidBlock(icon: 'map')]
final class MapBlock extends FluidBlock { … }
```

Daraus folgt:
- **Allgemeine AddOns dürfen fluid-Klassen erweitern,** also Elemente, Felder und Dialoge direkt liefern, wenn die
  Datei vor der Klasse diesen Guard hat. Ohne fluid gibt es die Klasse einfach nicht.
- Jedes AddOn mit optionalen Paketen bekommt `tools/check-optional.php` (aus fluid übernommen) in die CI. Die Liste
  der optionalen Namensräume enthält dann `Klxm\Fluid\` und `Yakamara\YForm\`.
- **Attribute ohne Vererbung** (Dialoge, Panels, Aktionen, Provider) brauchen keinen Guard. Unbekannte Attribute
  stören nicht.
- **Fremde AddOns** wie yrewrite oder URL: Deren kleine Anbindung liefert fluid selbst mit, ebenfalls mit Guard.

## Erweiterungs-API von fluid

Alles als Attribut-Klasse wie im Core. Die Attribute stehen in fluid und werden nur gelesen, wenn fluid installiert
ist.

| Attribut / Schnittstelle | Wofür | Beispiel |
|---|---|---|
| `#[AsFluidBlock]` (gibt es), neu mit `requires:` | Element | Suche, Karte, Diagramm, Formular |
| `#[AsFluidKit]` (gibt es) | Kit | NativeCSS, Tailwind (in fluid_plus) |
| `#[AsFluidField]` | Feldtyp im Seitenleisten-Formular | YForm-Tabelle, Markierungen, Geo-Punkt |
| `#[AsFluidDialog]` | Dialog an einem Inhalt: Bild, Video, Text, Seite, Element; nennt JS-Modul, Konfiguration und Recht | Bild-Editor, Video-Editor, Alt-Texte (meta_extras) |
| `#[AsFluidPanel]` | Bereich in der Seitenleiste oder den Seiteneinstellungen | SEO und GEO (routes) |
| `#[AsFluidAction]` | Eintrag in Toolbar oder Menü ⋯ | Domain wechseln, Postfach (fluid_plus) |
| `#[AsFluidSettings]` | Reiter in den Website-Einstellungen | Suche, Glossar, Karten |
| `#[AsFluidApi]` | Aktion der Editor-API mit Rechteprüfung; ersetzt das große `switch` in `Api.php` | jedes AddOn mit Daten im Editor |
| Provider-Schnittstellen | Adressen, SEO-Daten, Domains, Anmeldung über Domains | Core (Standard), routes, yrewrite |
| Extension Points als Klassen | Element gerendert, Seite gespeichert, Inhalte geändert … | Suchindex, IndexNow |

**JavaScript:** ein festes, dokumentiertes Objekt `window.fluid`:
- `registerDialog(name, loader)`, `api(action, data)`, `notice()`, `t()`.
- Events wie heute (`fluid:rendered`, `fluid:api-done` …), aber als Vertrag mit Versionsnummer.
- Dialoge laden ihr Modul erst beim ersten Öffnen.

**Endpunkte** (Live, Anwesenheit, Editor-API) laufen über `#[AsApiFunction]` des Cores. Damit hängen sie an keinem
Rewriter. Geprüft am 28.11.: Der Core ruft API-Funktionen im Frontend direkt nach dem Booten der AddOns und vor dem
Rendern auf (`boot/frontend.php`). Das reicht auch für SSE.

## Kits

**Ein Kit statt zwei:** Das bisherige Kit „fluid“ entfällt. NativeCSS übernimmt alle Elemente und wird eigenständig.
Die beiden waren sich zu ähnlich, um beide zu pflegen. fluid.klxm.de wird auf NativeCSS umgestellt.

**Unsere Kits liegen in fluid_plus** (NativeCSS, später Tailwind). Kits von Dritten können eigene Composer-Pakete
sein, mit dem Namen `fluid_kit_<name>`. Ein Kit erweitert fluid um Elemente, Varianten, Felder,
Ansichten, Assets, Design-Tokens und Blog und meldet sich mit `#[AsFluidKit]` an.

**Drei Wege, fluid zu nutzen** (kombinierbar):

| Weg | Was man macht | Was fluid bearbeitet |
|---|---|---|
| Klassisch | eigene Module und Templates im REDAXO-Stil, kein Kit | die Module des Projekts auf der Website, Seitenbaum, Medien |
| Kit laden | ein Kit-Paket installieren und in den Website-Einstellungen wählen | dessen Elemente, Varianten und Design, dazu die Module des Projekts |
| Eigenes Kit | `fluid:kit:create`, erbt von einem Kit-Paket, im Projekt oder als eigenes Paket | wie „Kit laden“, mit eigenen Ansichten und Elementen |

Normale Module laufen in jedem Fall mit. Ein Kit ersetzt sie nicht, sondern ergänzt sie.

**Abhängigkeiten bringt das Kit mit:**
- `require` für das, was es unbedingt braucht, etwa fluid, tiptap oder navigation_array.
- `suggest` für AddOns, deren Elemente es nur dann anbietet, etwa vector_maps oder YForm.
- `conflict` für die Mindestversion der Erweiterungs-API.

**Elemente nur, wenn das nötige AddOn da ist:**
- `#[AsFluidBlock(requires: ['klxm/hotspots'])]`. fluid prüft das, bevor es Felder oder Attribute des Elements liest.
  Fehlt das AddOn, erscheint das Element nicht im Picker. Attribute aus dem fehlenden AddOn werden nie instanziert.
- Dasselbe gilt für Varianten und Funktionen in `kit.php`.
- **Vorhandene Inhalte** eines Elements, dessen AddOn entfernt wurde, bleiben in der Datenbank. Besucher sehen nichts,
  Redakteure einen Hinweis „AddOn hotspots fehlt“. Nichts wird gelöscht.
- Die Statusseite zeigt je Kit, welche vorgeschlagenen AddOns fehlen und welche Elemente dadurch nicht angeboten
  werden.

**Erben:** Das Tailwind-Kit erbt Elemente und Felder von NativeCSS und liefert eigene Ansichten, CSS und
Tokens. Ein Kit kann geerbte Elemente ausblenden und eigene ergänzen.

**Demo-Inhalte:** Das Kit-Paket bringt eigene Demo-Inhalte mit. fluid_demo spielt die des aktiven Kits ein und
bringt die Inhalte von fluid.klxm.de selbst mit.

**Klassen-basierte Frameworks wie Tailwind:**
- Der Build muss alle Klassen finden, also Ansichten, Varianten und Design-Optionen. Klassen, die erst im Editor
  gewählt werden, kommen auf eine Safelist, die das Kit aus seinen Varianten und Tokens erzeugt (Konsole, etwa
  `fluid:kit:safelist`).
- Design-Optionen des Editors werden auf Klassen abgebildet, nicht nur auf CSS-Variablen.
- Gebaut wird im Kit-Paket wie bei Tailwind üblich, mit **Vite** und `@tailwindcss/vite` (Tailwind 4). Vite baut
  auch das JavaScript des Kits. `npm run dev` arbeitet mit Hot Reload gegen die lokale Instanz, `npm run build`
  schreibt nach `assets/dist`. Die fertigen Dateien liegen im Release, auf dem Server läuft kein npm.
- Die Safelist kommt als `@source inline(…)` aus `fluid:kit:safelist` (Tailwind 4), dazu `@source` auf die Ansichten
  des Kits und die Varianten in `kit.php`.
- **Abgewandelte Kits für Tailwind-Nutzer, so einfach wie möglich:** `fluid:kit:create meinkit --from=tailwind` legt
  im Projekt ein erbendes Kit an, mit `package.json`, `vite.config.js` und einer CSS-Datei. Die importiert das CSS
  des Eltern-Kits und ändert nur Tokens (`@theme { --color-primary: … }`), Schriften oder einzelne Klassen. Eigene
  Ansichten überschreiben einzelne Elemente, alle anderen kommen vom Eltern-Kit. `@source` erfasst automatisch die
  Ansichten beider Kits und die Safelist. Dann reichen `npm install` und `npm run build`.

**Vorlage für neue Kits:** `fluid:kit:create` legt ein Kit-Paket mit `composer.json` an, nicht nur ein Kit im
Projekt.

## Adressen ohne Bindung

| fluid braucht | Quelle |
|---|---|
| Adresse einer Seite | `Article::getUrl()` (Core). Jeder Rewriter hängt sich dort ein. |
| Endpunkte | `#[AsApiFunction]` |
| SEO-Felder im Panel | Provider: routes, yrewrite (nach PR #640), sonst keiner (Panel ausgeblendet) |
| Websites und Domains (Wechsel, Toolbar) | Provider: routes, yrewrite (`YRewrite::getDomains()`), sonst die aktuelle Domain |
| Anmeldung über alle Domains | Provider (routes `Sso`); ohne gibt es keinen Domainwechsel mit Anmeldung |
| Seitenkopf | nur Kit-Assets (`KitHead`); Titel, Meta und schema.org macht das Adress-AddOn |

`conflict: yakamara/yrewrite` fliegt aus fluid. routes behält ihn, denn zwei Rewriter vertragen sich nicht. Getestet
wird in drei Aufbauten: **ohne Adress-AddOn**, **mit routes**, **mit yrewrite** (Instanz `redaxo6-yrw`).

## Was Core und YForm schon können

Geprüft am 28.11.2026: Core-Stand der lokalen Instanz, YForm 6 `1e871dd`. Grundsatz: Was es dort gibt, nutzen wir.
Eigener Code nur für echte Lücken.

### Core: nutzen statt selbst bauen

| Bedarf | Core | Folge für den Umbau |
|---|---|---|
| Endpunkte | `#[AsApiFunction]`, `published`, CSRF, `Response::sendJson()`; im Frontend nach dem Booten der AddOns | Editor-API (`Api.php`, 1.085 Zeilen) und `PresenceApi` darauf umstellen, wie `LinkApi` schon. `#[AsFluidApi]` wird nur eine dünne Verteilung auf Methoden (`discoverByMethodAttribute`) |
| Einstellungen | `Form` mit Feld-Attributen und `ConfigStorage` | `Settings.php` (Array-Schema) wird eine typisierte Klasse. **`#[AsFluidSettings]` nimmt solche Klassen**, fluid zeichnet sie auf der Website |
| SEO und Seiteneinstellungen | `#[AsMetaSchema(MetaEntity::Article)]` mit `#[Translated]` (je Sprache), Spalten `meta_*`, Speichern über `ArticleHandler::edit(…, $meta)` | **Panels werden Meta-Schemas:** Jedes AddOn mit einem Schema für Artikel erscheint in den Seiteneinstellungen auf der Website. Die Tabellen `rex_fluid_page` und `rex_routes_page` können entfallen (routes stellt um) |
| Struktur, Rechte | `ArticleHandler`, `CategoryHandler`, `getComplexPerm()` | `Structure.php` nutzt sie schon. `Perm.php` prüfen |
| Inhalte | `ContentHandler::addSlice/editSlice/moveSlice/deleteSlice/changeSliceStatus`, Revisionen | `BlockOps.php` schreibt Priorität und Daten noch direkt per SQL (8 Stellen) → auf die Handler umstellen, damit Extension Points und Cache greifen |
| Module | `#[AsModule]`, `input()`, `output()`, `validate()` | bleibt die Basis; FluidBlock ergänzt nur Markierungen fürs Bearbeiten, Bereiche, Varianten, Layout, Kit-Ansichten |
| Formularfelder | Feld-Attribute des Cores (Text, Choice, Media …) | eigene gleichnamige Unterklassen in `src/Field` nur behalten, wo die Zusatzoptionen gebraucht werden |
| Mail | `Mailer`, Umleitung und Archiv über `.env`, `mailer:test` | `src/Mail` auf das Nötige kürzen |
| Cronjobs, Konsole, Log, Config, Env, Übersetzungen, CSRF, Backend-Anmeldung im Frontend | vorhanden | nutzen |
| Seitenleisten im Backend | `ContentPageSidebar`, `MediaDetailSidebar` (Text anhängen) | genügt für das Backend, eine Panel-Verwaltung gibt es nicht |

**Lücken im Core** (bleiben eigener Code):
- Rate-Limit (gehört später zu upkeep).
- Sperre und Anwesenheit beim Bearbeiten, SSE.
- Übersetzungen für Besucher.
- Werkzeugleiste im Frontend.
- srcset und Fokuspunkt.
- Stände der Arbeitsversion: Der Core sichert nur die Live-Version (`ArticleSliceHistory`), deshalb gibt es `Versions.php`. Ein Kandidat für einen Vorschlag an den Core.

### YForm 6: nutzen statt selbst bauen

| Bedarf | YForm 6 | Folge |
|---|---|---|
| Formulare als Klassen | `#[AsForm]`, `FormDefinition` (`fields`, `layout`, `actions`, `validate`, `honeypot`, `run`), Themes | nutzen; `YFormBridge` schrumpft auf Kit-Theme und Zuordnung der Feldtypen |
| Aktionen | `SaveRecord`, `SendMail` (mit Vorlage als PHP-Datei), `Redirect`, `ShowMessage`, `Log`, `Callback`, `optional()` | **`SafeMail` entfällt**, YForm macht dasselbe |
| Honeypot, CSRF | eingebaut | nichts Eigenes |
| Tabellen, Abfragen, Filter | `#[AsTable]`, `ListConfig`, `Query::paginate()`, Suchfilter je Feld | Grundlage für Listen auf der Website |
| Datensatz bearbeiten | `Form::forRecord()` | Grundlage für das Bearbeiten auf der Website |
| Rechte je Tabelle, Hooks | `TableViewPermission`/`TableEditPermission`, `YFORM_RECORD_*` | nutzen |

**Was fluid_plus für YForm wirklich liefern muss** (Lücken in YForm 6; Issues an YForm: #1611 Extension Points für alle Formulare, #1612 Formulare in Schritten):
- **Spamschutz** über den Honeypot hinaus (Zeit, Rate-Limit, Proof-of-Work). Es gibt keinen Extension Point, der in jedes
  Formular greift (`YFORM_GENERATE` ist weg). Darum zuerst **YForm vorschlagen, einen solchen Punkt einzubauen**
  (nützt allen). Sonst eine Basisklasse oder ein Trait.
- **Mehrstufige Formulare** (Weiter/Zurück) auf Basis der Tabs (`activeTab()`).
- **Listen auf der Website:** Filter, Sortierung, Seiten, Listen-Vorlagen und Menü-Einträge auf `Query` und den Suchfiltern.
- **Bearbeiten auf der Website** (inline, Overlay, Frame) auf `Form::forRecord()`, Medien auch außerhalb des Backends.
- **Feldtypen:** Sprache, Veröffentlichungszeitraum, Zeitraum, Wiederholgruppe. Geo bringt vector_maps.
- **Postfach** (Status der Eingänge).
- **Später** (laut YForm-README noch offen): gespeicherte Filter, Sortieren per Drag-and-drop, Bearbeiten mehrerer
  Datensätze, Verlauf, Import/Export als CSV, im Backend bearbeitbare Mail-Vorlagen. Vorher bei Yakamara nachfragen,
  ob das in YForm kommt.
- **Adressen von Datensätzen:** über routes (Quellen), später ggf. ein URL-AddOn.

## Phasen

Jede Phase endet mit Selbsttest, PHPUnit für die berührten Teile, Release und Deploy auf fluid.klxm.de (dort mit
fluid_plus). Bis auf den Wechsel zu NativeCSS muss die Demo danach aussehen wie vorher.

| Phase | Inhalt | Stand |
|---|---|---|
| **0 Grundlagen** | PHPUnit, Tests für die Kernpfade, Entwurf der Erweiterungs-API | ✓ beta.23 |
| **1 Erweiterungs-API** | Dialoge ✓ (beta.23), Editor-API über `AsApiFunction` mit `#[AsFluidApi]` ✓ (beta.24); dazu Panels als Meta-Schemas, Einstellungen als Klassen, Aktionen, Provider, schlankes Backend | läuft |
| **2 fluid_plus anlegen** | neues Paket `klxm/fluid_plus`; Kits (Kit „fluid“ geht in NativeCSS auf), Blog, YForm-Funktionen, Suche, Glossar, Diagramme, Hotspots, Anbindung an routes (`SiteAdmin`, `src/Seo`), MCP-Werkzeuge ziehen um und docken über die Erweiterungs-API an; fluid.klxm.de auf NativeCSS | offen |
| **2b Minimal-Kit und kleine Demo** | Minimal-Kit und kleine Demo in fluid (siehe Pakete); `fluid:demo` ohne fluid_plus nutzt sie | offen |
| **3 fluid ohne routes** | übrige Endpunkte (Live, Anwesenheit, Rechtstexte) auf `AsApiFunction`, Adressen nur über den Core, Provider für Websites und Domains; `require klxm/routes` und `conflict yrewrite` raus aus fluid; Test mit yrewrite | offen |
| **4 maps** | REDAXO-6-Fassung von vector_maps als `klxm/maps`, nimmt `src/Maps` auf | läuft (Dezember 2026) |
| **5 MCP** | nach dem Token-PR an yakamara/api: Werkzeuge als `#[McpTool]` in fluid_plus, eigener Server fällt weg | wartet auf Yakamara |
| **6 Aufräumen** | Sprachdateien ausdünnen, Doku, Weg zu 1.0 | offen |

## Was bleibt in fluid

| Bereich | künftig |
|---|---|
| Editor, Toolbar, Seitenleiste, Picker, Live, Anwesenheit, Sperre, Versionen, Seitenbaum, Rechte | fluid |
| Elemente-System, Felder (ohne YForm), Layout, Kit-System, Design | fluid |
| Seiteneinstellungen, Website-Einstellungen | fluid (Grundgerüst; Panels als Meta-Schemas, Reiter über `#[AsFluidSettings]`) |
| `src/Legal`, Willkommen, Tour, Selbsttest | fluid |
| `kits/fluid`, `kits/native` | fluid_plus (Kit „fluid“ geht in NativeCSS auf) |
| `src/Blog` | fluid_plus als **News** ✓ (beta.33/plus beta.7): Meta-Felder des Cores, Sortierung über `ArticleListOrder` |
| `src/Data`, `src/Form/Stored`, `src/Mail`, YForm-Felder | fluid_plus |
| `src/Glossary` | ✓ eigenes AddOn `glossary` (beta.28), Anbindung an den Editor in fluid_plus (`GlossaryBridge`) |
| `src/Search`, `src/Hotspots.php` | fluid_plus |
| `src/Chart` | fluid_plus ✓ (beta.27) |
| `src/Seo`, `SiteAdmin`, Domainwechsel, SSO | fluid_plus (Anbindung an routes) |
| `src/Mcp` | fluid_plus |
| `src/Maps` | maps (`klxm/maps`); in fluid bleibt `src/Geo.php` |
| `VideoLinks` | bis consent_kit in fluid_plus |
| Demo-Inhalte, `DemoCommand --set=redaxo6` | fluid_demo |

## Risiken

- **Viele Pakete:** mehr Releases und mehr Abstimmung. Gegenmittel: das Metapaket hält die Versionen zusammen, dazu
  ein gemeinsames Deploy-Skript, Versionen über `conflict` absichern und die Erweiterungs-API früh stabil halten.
- **Wechsel auf NativeCSS:** fluid.klxm.de sieht danach anders aus. Seiten mit Varianten, die es nur im Kit „fluid“
  gab, brauchen eine Zuordnung. Vorher eine Liste erstellen.
- **Brüche in der Beta:** Projekte mit eigenen Elementen müssen `use`-Zeilen anpassen. Bisher nutzt nur
  fluid.klxm.de fluid. Jeder Bruch steht im Changelog.
- **yrewrite:** SEO je Sprache erst nach PR #640. Bis dahin zeigt fluid mit yrewrite das SEO-Panel nur für einsprachige
  Websites.
- **YForm 6 bewegt sich noch:** In Phase 4 mit Anpassungen rechnen.

## Namen

Pakete, die schon auf Packagist stehen, werden nicht umbenannt: fluid, fluid_demo, routes, tiptap, image_editor,
video_editor, navigation_array, meta_extras. Neue Namen gelten nur für neue Pakete.

## Idee: normale Module auf der Seite bearbeiten

**Gebaut am 26.12.** (`ModuleInline`, Doku in `docs/entwickler.md` → „Gewöhnliche Module direkt auf der Seite“).
Abweichend vom Plan: Bearbeitbare Stellen heißen `data-edit` wie bei den Elementen, gespeichert wird über `save` der
Editor-API, und das TipTap-Feld `Editor` ist gleich dabei (Editor startet mit dem gespeicherten Wert).

Module in REDAXO 6 sind Klassen: Ihre Felder sind Eigenschaften mit Feld-Attributen, `output()` liest sie
(`Redaxo\Core\Content\Module`). Damit lassen sich **ganz normale Module ohne Anpassung** auf der Seite bearbeiten:

1. **Im Bearbeiten-Modus** gibt fluid ein Modul ein zweites Mal aus. Jede nicht leere Eigenschaft mit `Text` oder
   `Textarea` bekommt dabei unsichtbare Marken aus dem Unicode-Bereich für private Nutzung, also Marke + Feldname +
   Wert + Endmarke. `escape()` lässt diese Zeichen in Ruhe.
2. **Danach** werden Marken innerhalb von Tags (Attribute wie `alt` oder `href`) entfernt, ohne sie bearbeitbar zu
   machen. Marken im Text werden zu `<span data-fluid-inline="feld">…</span>`. Abgeschnittene oder umgebaute Werte
   (etwa durch `substr`) fallen weg, und das Feld bleibt im Formular der Seitenleiste.
3. **Speichern** geht über das vorhandene `module_save` (`ModuleForm::save`) mit dem geänderten Feld.

Grenzen:
- Nur freie Texte. Auswahl, Zahlen und Medien bleiben in der Seitenleiste, denn Module vergleichen solche Werte.
- Leere Felder werden nicht markiert, damit sich die Ausgabe nicht ändert.
- Rich Text erst in einem zweiten Schritt (tiptap am Element).
- Für Besucher ändert sich nichts. Die zweite Ausgabe gibt es nur im Bearbeiten-Modus.

## Vorgemerkt: Formulare der Elemente

Wunsch vom 28.11., noch nicht eingeordnet:

1. **Lange Formulare gliedern:** Felder in Reiter oder Akkordeons aufteilen, etwa `#[Text(…, group: 'Inhalt')]` und
   `#[AsFluidBlock(groups: ['Inhalt', 'Darstellung', 'Erweitert'])]`, in der Seitenleiste als Reiter, bei wenigen
   Gruppen als Akkordeon.
2. **Bedingte Felder** („visible if“): `visibleIf: ['variant' => 'video']` oder `visibleIf: ['button' => true]`. Das
   Feld erscheint nur, wenn ein anderes Feld einen bestimmten Wert hat. Geprüft wird im Browser beim Ausfüllen und
   beim Speichern auf dem Server; ausgeblendete Felder behalten ihren Wert.

Vor dem Bau prüfen, was die Formulare des Cores schon können (`Fieldset`, `Collection`), damit es dieselbe Schreibweise
wird.
