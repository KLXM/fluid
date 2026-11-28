# Umbau: fluid auf den Kern

Stand 28.11.2026 · Entscheidungen getroffen, Phase 0 beginnt

## Vorgaben

1. **fluid ist nur der Kern:** Bearbeiten auf der Website und das Kit-System. Alles Weitere kommt aus anderen AddOns.
2. **Alles, was wir bauen oder erweitern, ist auch ohne fluid nutzbar.** Nur was wirklich nicht ohne fluid geht, kommt
   in ein Zusatz-AddOn (fluid_extras). Das gibt es erst, wenn es nötig wird.
3. **Möglichst wenige AddOns.** Lieber ein AddOn mit klarer Aufgabe als drei kleine.
4. **Die YForm-Funktionen** kommen aus **yform_extras**.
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
| **fluid** | Kern | Editor, Toolbar, Seitenleiste, Picker, Live, Anwesenheit, Sperre, Versionen, Rechte, Seitenbaum, Seiteneinstellungen (Grundgerüst), Elemente-System (FluidBlock, Felder, Layout), Kit-System, RichText über tiptap, Erweiterungs-API. Ohne Kit nutzbar |
| **fluid_kit_nativecss** | Kit | das einzige mitgelieferte Kit: alle Elemente, Ansichten, Design, Blog; ersetzt das bisherige Kit „fluid“ |
| **fluid_kit_tailwind** | Kit | später, mit Tailwind-Demo; erbt die Elemente von fluid_kit_nativecss und bringt eigene Ansichten mit |
| **fluid_demo** | nur mit fluid | Gastzugang (wie heute) plus die Demo-Inhalte von fluid.klxm.de |
| **yform_extras** | allgemein | Formulare aus Feldern, Postfach (Formulareingänge), sichere Mails, Listen-Vorlagen, Datensätze auf der Website bearbeiten, das Feld „Fluid-Blöcke“ (nur mit fluid aktiv); später die Rolle von „fields“ aus REDAXO 5 und Usability-Funktionen wie gespeicherte Filter |
| **lupe** | allgemein | Website-Suche auf Basis von Loupe, mit Element „Suche“ |
| **glossary** | allgemein | Glossar mit Markierung im Text, Detailseiten, schema.org |
| **echarts** | allgemein | Diagramme mit Apache ECharts, Datenquellen per Attribut |
| **vector_maps** | allgemein | REDAXO-6-Fassung von [FriendsOfREDAXO/vector_maps](https://github.com/FriendsOfREDAXO/vector_maps) als neues Paket **bei KLXM** (`klxm/vector_maps`): MapLibre, Proxy, Stile ohne API-Key, Routen, Picker; nimmt `src/Maps` aus fluid auf. **Backend schlank:** Einstellungen und **Theme-Editor** bleiben; Regionen auch als Klassen und Dateien, die Demos in die Doku |
| **hotspots** | allgemein | interaktive Bilder: Datenformat wie KLXM Studio, Editor für Markierungen |
| **routes** | allgemein | wie heute; bringt seine Anbindung an fluid selbst mit (SEO-Panel, Domainwechsel, SSO) |
| **image_editor**, **video_editor** | allgemein | wie heute; werden auf die Erweiterungs-API umgestellt |
| **klxm_meta** | allgemein | wie heute (Alternativtexte, „dekorativ“); bekommt später weitere Meta-Funktionen. Name bleibt, weil das Paket schon auf Packagist ist |
| **consent_kit** | allgemein | später; übernimmt die YouTube-/Vimeo-Lightbox (`VideoLinks`) und nutzt `Legal::url()` von fluid für die Links zum Datenschutz |

**Kein fluid_extras für den Anfang:**
- Der Blog kommt mit dem Kit.
- Das Feld „Fluid-Blöcke“ kommt mit yform_extras.
- Die MCP-Werkzeuge bleiben in fluid (siehe Phase 6).

Ziel für fluid: etwa 15.000 statt 36.000 Zeilen PHP. Pflicht bleiben nur Core und tiptap.

### Installation: nur Kern oder alles

| Variante | Befehl | Ergebnis |
|---|---|---|
| **Alles** | `composer require klxm/fluid_full` | Metapaket (`"type": "metapackage"`) mit fluid, fluid_kit_nativecss, routes, yform_extras, lupe, glossary, echarts, vector_maps, hotspots, image_editor, video_editor, navigation_array, klxm_meta: die heutige Funktionalität |
| **Nur Kern** | `composer require klxm/fluid` | fluid ohne Kit; bearbeitet die Module des Projekts |
| **Dazwischen** | `composer require klxm/fluid klxm/fluid_kit_nativecss …` | genau die Pakete, die man will |

Das Metapaket enthält keinen Code, nur die Liste der Pakete mit passenden Versionen. Damit hält es auch die
Versionen zusammen. Das Installationsskript fragt „Kern oder alles?“ und nimmt das passende Paket. Später lässt sich
daraus mit redaxo-distro eine fertige ZIP-Datei bauen.

## Grundregel für die Anbindung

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
| `#[AsFluidKit]` (gibt es) | Kit | fluid_kit_nativecss |
| `#[AsFluidField]` | Feldtyp im Seitenleisten-Formular | YForm-Tabelle, Markierungen, Geo-Punkt |
| `#[AsFluidDialog]` | Dialog an einem Inhalt: Bild, Video, Text, Seite, Element; nennt JS-Modul, Konfiguration und Recht | Bild-Editor, Video-Editor, Alt-Texte (klxm_meta) |
| `#[AsFluidPanel]` | Bereich in der Seitenleiste oder den Seiteneinstellungen | SEO und GEO (routes) |
| `#[AsFluidAction]` | Eintrag in Toolbar oder Menü ⋯ | Domain wechseln (routes), Postfach (yform_extras) |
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

**Kits sind Composer-Pakete** und heißen `fluid_kit_<name>`. Ein Kit erweitert fluid um Elemente, Varianten, Felder,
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
- `suggest` für AddOns, deren Elemente es nur dann anbietet, etwa hotspots, vector_maps, lupe, glossary, echarts
  und yform_extras.
- `conflict` für die Mindestversion der Erweiterungs-API.

**Elemente nur, wenn das nötige AddOn da ist:**
- `#[AsFluidBlock(requires: ['klxm/hotspots'])]`. fluid prüft das, bevor es Felder oder Attribute des Elements liest.
  Fehlt das AddOn, erscheint das Element nicht im Picker. Attribute aus dem fehlenden AddOn werden nie instanziert.
- Dasselbe gilt für Varianten und Funktionen in `kit.php`.
- **Vorhandene Inhalte** eines Elements, dessen AddOn entfernt wurde, bleiben in der Datenbank. Besucher sehen nichts,
  Redakteure einen Hinweis „AddOn hotspots fehlt“. Nichts wird gelöscht.
- Die Statusseite zeigt je Kit, welche vorgeschlagenen AddOns fehlen und welche Elemente dadurch nicht angeboten
  werden.

**Erben:** fluid_kit_tailwind erbt Elemente und Felder von fluid_kit_nativecss und liefert eigene Ansichten, CSS und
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

**Was yform_extras wirklich liefern muss** (Lücken in YForm 6):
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
- **Adressen von Datensätzen:** nicht in yform_extras, sondern über den Provider `urls` (routes, später URL-AddOn).

## Phasen

Jede Phase endet mit Selbsttest, PHPUnit für die berührten Teile, allen drei Aufbauten (ab Phase 2), Release und
Deploy auf fluid.klxm.de. Die Demo nutzt alle Pakete. Bis auf den Wechsel zu NativeCSS in Phase 3 muss sie danach
aussehen wie vorher.

| Phase | Inhalt | Ergebnis |
|---|---|---|
| **0 Grundlagen** | PHPUnit in fluid einrichten; Tests für die Kernpfade (Element speichern, Rechte, Live, Versionen); Entwurf der Erweiterungs-API mit Beispielen | Sicherheitsnetz, API-Entwurf zur Freigabe |
| **1 Erweiterungs-API** | Attribute, JS-Vertrag, `#[AsFluidApi]`, `requires`; image_editor und video_editor darauf umstellen, das `class_exists`-Geflecht in Toolbar und Picker fällt weg | Nachweis an zwei echten AddOns |
| **2 Adressen** | Endpunkte auf `AsApiFunction`, Adressen nur noch über den Core, Provider für SEO, Domains und SSO; die Anbindung an fluid wandert nach routes; Provider für yrewrite; `conflict` raus | fluid ohne routes lauffähig |
| **3 Kit und Demo** | Kit „fluid“ in NativeCSS aufgehen lassen, fluid_kit_nativecss als Paket, fluid.klxm.de auf NativeCSS; Demo-Inhalte nach fluid_demo; fluid ohne Kit lauffähig; Metapaket fluid_full | ~11.000 Zeilen weniger in fluid |
| **4 YForm** | yform_extras: Formulare, Postfach, SafeMail, Listen-Vorlagen, Datensätze inline, Detailseiten über Provider, YForm-Felder aus fluid (`YFormField`, `YFormForm`, `YFormTable`), Feld „Fluid-Blöcke“; Spamschutz später über upkeep | fluid ohne YForm-Code |
| **5 Fachfunktionen** | lupe, glossary, echarts, vector_maps, hotspots als allgemeine AddOns | fluid nur noch Kern |
| **6 MCP** | PR an yakamara/api (Tokens gehasht, an Benutzer gebunden); danach die Werkzeuge als `#[McpTool]`-Methoden in fluid (aktiv nur mit ai_platform), der eigene Server fällt weg | kein Protokoll-Code in fluid |
| **7 Aufräumen** | Pflicht-Abhängigkeiten auf Core und tiptap; Sprachdateien ausdünnen; Doku, Prüfseite „Alle Elemente“; Weg zu 1.0 | schlanker Kern |

Reihenfolge: 0 → 1 → 3 → 2 → 4 → 5 → 6 → 7. Die Phasen 0, 1 und 3 hängen nicht von Yakamara ab. Phase 2 ist der
größte Schritt, und der yrewrite-Teil darin wartet auf PR #640.

## Was bleibt in fluid

| Bereich | heute | künftig |
|---|---|---|
| Editor, Toolbar, Seitenleiste, Picker, Live, Anwesenheit, Sperre, Versionen | ✓ | ✓ |
| Elemente-System, Felder (ohne YForm), Layout | ✓ | ✓ |
| Kit-System, Design | ✓ | ✓ |
| Seiteneinstellungen | SEO, Blog, Weiterleitung | nur Grundgerüst, Panels aus Providern |
| Website-Einstellungen | alles | Grundgerüst, Reiter aus `#[AsFluidSettings]` |
| `src/Seo`, `SiteAdmin` | ✓ | → routes |
| `src/Data`, `src/Form`, `src/Mail`, YForm-Felder | ✓ | → yform_extras |
| `src/Search` | ✓ | → lupe |
| `src/Glossary` | ✓ | → glossary |
| `src/Chart` | ✓ | → echarts |
| `src/Maps` | ✓ | → vector_maps |
| `src/Hotspots.php`, Feld `Hotspots` | ✓ | → hotspots; Element im Kit, nur wenn hotspots da ist |
| `src/Blog` | ✓ | → Kit |
| `kits/fluid` | ✓ | geht in NativeCSS auf, entfällt |
| `kits/native` | ✓ | → fluid_kit_nativecss |
| Demo-Inhalte, `DemoCommand --set=redaxo6` | ✓ | → fluid_demo |
| `src/Mcp` | ✓ | Werkzeuge bleiben, Server fällt in Phase 6 weg |
| `src/Legal` (270 Zeilen: Seiten für Impressum, Datenschutz und Barrierefreiheit je Sprache, Datenschutz als Dialog) | ✓ | **bleibt in fluid**; der Endpunkt `/_legal/*` wird eine API-Funktion des Cores |
| `VideoLinks` | ✓ | bleibt, bis consent_kit kommt |
| Willkommen, Tour, Selbsttest | ✓ | ✓ |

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
video_editor, navigation_array, klxm_meta. Neue Namen gelten nur für neue Pakete.
