# fluid – Bearbeiten direkt auf der Website für REDAXO 6

**fluid** ist ein AddOn für REDAXO 6, mit dem du Websites direkt auf der Seite bearbeitest. Du klickst auf einen Text
und tippst, fügst Elemente ein, verschiebst sie und änderst das Design, genau dort, wo Besucher die Seite sehen.
Unter der Haube bleibt alles REDAXO: Jedes Element ist ein echter Slice, mit Arbeitsversion, Rechten und Historie des Cores.

**Zwei Pakete:** fluid ist der Kern – das Bearbeiten auf der Website, für alle, die ihre eigenen Module und
Templates behalten. [fluid_plus](https://github.com/KLXM/fluid_plus) setzt darauf auf und bringt alles für komplette
Websites ohne eigene Module mit.

| Paket | Für wen | Was drin ist |
|---|---|---|
| **`klxm/fluid`** | Projekte mit eigenen Modulen und Templates | Bearbeiten auf der Website: Texte, Elemente, Layout, Entwurf und Versionen, Seitenbaum, Rollen, Design-Editor, Mehrsprachigkeit, Adressen und SEO über yrewrite – [mehr](#fluid-allein) |
| **`klxm/fluid_plus`** (zieht fluid mit) | komplette Websites aus fertigen Elementen | Kit „NativeCSS“ mit rund 30 Elementen und Design-Vorlagen, Formulare und Datenlisten (YForm), News, Suche, Diagramme, MCP-Server, Glossar – [mehr](#was-fluid_plus-dazu-bringt) |

fluid kennt fluid_plus nicht; fluid_plus dockt über die [Erweiterungs-API](docs/erweiterungs-api.md) an.

**Allgemeine AddOns:** Sie laufen auch ohne fluid und sind für jedes REDAXO-6-Projekt nutzbar.

| AddOn | Wofür | bei fluid |
|---|---|---|
| [yrewrite](https://github.com/yakamara/yrewrite) (Yakamara) | Adressen, Domains, SEO-Felder, Sitemap | Pflicht nur in fluid plus, in fluid optional und empfohlen (ohne: Adressen des Cores, keine SEO-Felder) |
| [routes](https://github.com/KLXM/routes) | ergänzt yrewrite um GEO, Kurzlinks, Weiterleitungen mit Platzhaltern, 404-Protokoll und Hinweise | optional |
| [tiptap](https://github.com/KLXM/tiptap) | Text-Editor | Pflicht |
| meta_extras | Alternativtexte und weitere Metadaten | Pflicht nur in fluid plus, in fluid optional (ohne: Titel des Mediums) |
| [nav](https://github.com/KLXM/nav) | Navigation | Pflicht nur in fluid plus, in fluid optional (Einträge von Datenlisten im Menü, „nicht im Menü“ im Seitenbaum) |
| [YForm](https://github.com/yakamara/yform) (Yakamara) | Tabellen und Formulare | optional, für die YForm-Funktionen von fluid_plus |
| [image_editor](https://github.com/KLXM/image_editor) | Bilder zuschneiden und drehen, Fokuspunkt, Ausschnitt je Format | optional |
| [video_editor](https://github.com/KLXM/video_editor) | Web-Fassungen, Poster, Untertitel (auch SRT), Text zum Video | optional |
| [glossary](https://github.com/KLXM/glossary) | Fachbegriffe erklären, Übersicht A–Z | optional, Anbindung in fluid_plus |
| [consent_kit](https://github.com/KLXM/consent_kit) | Cookie-Einwilligung, 2-Klick-Platzhalter | optional |

![Die Demo-Website mit fluid](docs/bilder/website.jpg)

> **Status: Prototyp.** fluid baut auf REDAXO 6 auf, das noch in Entwicklung ist (`redaxo/core` Branch 6.x). Zum
> Ausprobieren, Mitmachen und für eigene Experimente – noch nicht für Kundenseiten.

---


## Inhalt

1. [Was fluid kann](#was-fluid-kann) – [fluid allein](#fluid-allein) · [was fluid_plus dazu bringt](#was-fluid_plus-dazu-bringt)
2. [Schnellstart: in fünf Minuten zur eigenen Demo-Website](#schnellstart)
3. [Erste Schritte auf der Website](#erste-schritte-auf-der-website)
4. [Was in der Demo steckt](#was-in-der-demo-steckt)
5. [fluid in ein bestehendes REDAXO-6-Projekt einbauen](#fluid-in-ein-bestehendes-projekt-einbauen)
6. [Webserver: schöne Adressen](#webserver-schöne-adressen)
7. [KI-Werkzeuge anbinden (MCP)](#ki-werkzeuge-anbinden-mcp)
8. [Geplant: Anbindung an das API-AddOn](#geplant-anbindung-an-das-api-addon)
9. [Häufige Probleme](#häufige-probleme)
10. [Für Entwickler](#für-entwickler)
11. [Lizenz und Danke](#lizenz-und-danke)

---

## Was fluid kann

### fluid allein

Mit `klxm/fluid` bearbeitest du die **Module und Templates deines Projekts** direkt auf der Website. Ein Kit ist
nicht nötig; eigene Elemente sind Module mit Feld-Attributen (siehe [Für Entwickler](#für-entwickler)). Alles über eine
Leiste oben auf der Seite:

- **Texte direkt auf der Seite** ändern – formatierter Text mit [TipTap](https://github.com/KLXM/tiptap) (Profil
  `tiptap.fluid` als Klasse): Klick in den Text, eine schlanke Leiste schwebt darüber, seltene Werkzeuge hinter „⋯“;
  alle Felder eines Elements in der Seitenleiste
- **Textformate:** Absatz- und Überschriftenstile, Farben, Listen und Links als Button – nur die, die das Kit oder das
  Projekt festlegt, in ihrer echten Optik. Alles andere verwirft der Editor, auch beim Einfügen aus Word
- **Elemente** einfügen, verschieben (ziehen oder ↑ ↓), verdoppeln, kopieren, online/offline
- **Layout und Greifer:** Spalten, Abstände und Breiten mit der Maus ziehen
- **Entwurf und Veröffentlichen:** Änderungen erst im Entwurf, dann „Veröffentlichen“; **Versionen** mit Vorschau,
  Vergleich und Wiederherstellen
- **Wer arbeitet gerade wo:** In der Leiste und im Seitenbaum steht, wer eine Seite gerade bearbeitet. Hat jemand
  anderes inzwischen gespeichert, fragt fluid vor dem Speichern nach.
- **Seiten:** Seitenbaum mit Ziehen, neue Seiten (leer, als Kopie, aus einer Vorlage), Seiteneinstellungen
- **Adressen und SEO** über [yrewrite](https://github.com/yakamara/yrewrite): eigene Adresse, Titel, Beschreibung, Bild und
  „nicht indexieren“ in den Seiteneinstellungen auf der Website – gespeichert in den Feldern von yrewrite
- **Adressen von Datensätzen** frei festlegen (URL-Profil, Muster mit Trigger, eigene Klasse) – im Code oder im Backend unter
  fluid → Adressen; Standard ist `?eintrag=ID`. **Vorläufig**, bis es eine allgemeine Lösung gibt, bevorzugt das URL-AddOn ([Bild](docs/screenshots/adressen.jpg))
- **Bild an dieser Stelle:** je Verwendung Effekt, Darstellung und Ausschnitt mit Zoom – das Bild im Medienpool bleibt
  unverändert; mit [image_editor](https://github.com/KLXM/image_editor) auch Zuschneiden und Drehen auf der Website
- **Design-Editor:** Farben, Schriften (alle Google Fonts mit Suche und Live-Vorschau, bei Bedarf geladen und selbst gehostet) und Formen mit Kontrastprüfung, live auf der Seite; auch ein
  **eigener Stil je Seite oder Hauptkategorie** (mit eigenem Logo)
- **Mehrsprachig:** Sprachwahl in der Leiste, Inhalte einer Sprache übernehmen und übersetzen, Sprachwahl für Besucher
- **Rollen:** erlaubte Elemente über die Modulrechte von REDAXO, **gesperrte Elemente** (sichtbar und verschiebbar,
  nicht änderbar) und Gestaltung in zwei Stufen als Optionen der Rolle
- **Video-Links in der Lightbox** (Standard aus): Links auf YouTube oder Vimeo öffnen nach Einwilligung (AddOn
  consent_kit oder „Videos künftig direkt laden“) den Player auf der Seite
- **Kits:** fluid bringt das Kit-System mit – ein Kit liefert Elemente, Ansichten und Design. Das Kit „NativeCSS“
  kommt mit fluid_plus; eigene Kits erben davon (`fluid:kit:create`, [Entwickler-Referenz](docs/entwickler.md))

### Was fluid_plus dazu bringt

Mit `klxm/fluid_plus` entsteht eine **komplette Website ohne eigene Module** – so wie die Demo auf
[fluid.klxm.de](https://fluid.klxm.de):

- **Kit „NativeCSS“** (auf Basis von [NativeCSS](https://github.com/skerbis/nativecss), Stand 1.5.2) mit rund 30
  Elementen: vom Einstieg über Text + Bild, Zahlen, Fragen & Antworten, Preise, Zeitleiste, Kundenstimmen und Karten bis
  zu **Video & Audio** (Player mit Kapiteln, Untertiteln, Playlist und Transkript), **Vorher/Nachher** und
  **Interaktives Bild** (Markierungen als Punkt, Kreis, Rechteck oder Fläche). Je Abschnitt ein **Einblend-Effekt**,
  „Text + Bild“ mit **Morphing beim Scrollen**, Karten zum **Hervorheben** und **Filtern**, sortierbare Tabellen,
  Pakete als **Preisliste (Speisekarte)**. NativeCSS lädt nur, was die Seite braucht
- **Design-Vorlagen** (u. a. „REDAXO · Blau“) und die Textformate des Kits
- **Kopf und Fuß:** eigener Handlungsaufruf, Dichte „Kompakt“, haftender Kopf; ein Knopf **„Darstellung“** für
  Besucher (Farbschema, Kontrast, Bewegung, Schriftgröße, Lese-Schrift, Textabstände, Fokus-Rahmen – kein
  „Barrierefreiheits-Overlay“, sondern Ergänzung einer barrierearmen Website)
- **Funktionen auf Basis von YForm** (YForm ist optional – ohne fehlen nur diese):
  - **Formulare** zum Zusammenklicken – auch in Schritten, speichern und/oder per E-Mail, mit Bestätigung, Prüfregeln
    und Datei-Upload; ein Mailfehler verwirft keine Eingabe; **Postfach** für Anfragen
  - **Datenlisten** als Karten, Liste oder sortierbare Tabelle mit eigener Adresse je Eintrag, Suchfeld für Besucher,
    **Listen-Vorlagen**, Termine mit „In den Kalender“ (.ics), Einträge als Unterpunkte im Menü
  - **Elemente in Datensätzen:** Datensätze, deren Inhalt aus Elementen besteht, direkt auf der Website bearbeiten
  - **Wissensbereich:** Handbuch oder Satzung mit Inhaltsverzeichnis, Kapitelnavigation und Suche
- **News** als Seiten oder als Datensätze, mit Schlagworten, RSS und „Neuer Beitrag“ direkt in der Übersicht
- **Suche** mit Tippfehler-Toleranz und Treffern beim Tippen – findet nur, was öffentlich auf der Website steht. Das
  eigene AddOn [search](https://github.com/KLXM/search) liest die Elemente von fluid und die Felder normaler Module
- **Diagramme** (ECharts) und der **MCP-Server** für KI-Werkzeuge
- **Glossar** auf der Website mit dem AddOn [glossary](https://github.com/KLXM/glossary): Quick-Glossar im Editor
  (Alt+G), Hinweise im Text
- **Demo zum Ausprobieren** (AddOn [`fluid_demo`](https://github.com/KLXM/fluid_demo), getrennt zu installieren): Besucher
  starten per Knopf eine Demo und bearbeiten die Website – gespeichert wird nichts

> Die YForm-Anbindung, Hotspots und Karten liegen technisch noch im Kern und ziehen schrittweise nach fluid_plus um;
> nutzbar sind sie über die Elemente von fluid_plus.

**Für Besucher:** schnelle, barrierearme Seiten, Blättern, Filtern und Suchen ohne Seitenwechsel, schöne Adressen, Sitemap, strukturierte Daten, keine Cookies für Karten.

**Für Entwickler:** Blöcke sind kleine PHP-Klassen mit Feld-Attributen (wie Module des Cores) und einer Ausgabe, Extension Points an allen wichtigen
Stellen, YForm-Tabellen und -Formulare als Klassen, Textformate als kurze Liste in der `kit.php` des Kits, Formate anderer
AddOns per `#[AsTiptapStyles]` ([Textformate im Kit](docs/entwickler.md#textformate-im-kit)) – mehr in der [Entwickler-Referenz](docs/entwickler.md).

| Textformate im Kit „NativeCSS“: Blockformate und Hinweise | Listen und Buttons von NativeCSS |
|---|---|
| ![Blockformate mit großer Überschrift, Hinweis-Boxen und Dachzeile direkt auf der Seite](docs/bilder/text-formate.jpg) | ![Listenformate Punkte, Striche und Trennlinien von NativeCSS](docs/bilder/text-native.jpg) |

| Formular in Schritten | Blöcke in einem YForm-Datensatz |
|---|---|
| ![Mehrstufiges Formular](docs/bilder/formular-schritte.jpg) | ![Blöcke eines Datensatzes bearbeiten](docs/bilder/bearbeiten-datensatz.jpg) |

---

## Schnellstart

Mit einem Befehl entsteht eine komplette Website: REDAXO 6, YForm 6, fluid, die Bildbearbeitung
[image_editor](https://github.com/KLXM/image_editor) und – wenn du möchtest – die Demo mit
allen Seiten, Beispieldaten, Bildern und dem Design „REDAXO · Blau“.

### 1. Das brauchst du

| | Version | So bekommst du es |
|---|---|---|
| **PHP** | 8.5 mit `pdo_mysql`, `pdo_sqlite`, `intl`, `mbstring`, `fileinfo`, `gd` oder `imagick` | Mac: [Herd](https://herd.laravel.com) oder `brew install php` · Windows: [Laragon](https://laragon.org) · Linux: Paketverwaltung |
| **MySQL oder MariaDB** | MySQL 8.4 / MariaDB 10.11 oder neuer | in Herd/Laragon/MAMP enthalten, sonst [DBngin](https://dbngin.com) (Mac) |
| **git** | beliebig | meist schon da: `git --version` |
| Composer | 2.9 oder neuer | **lädt das Skript selbst**, wenn deins fehlt oder älter ist |
| ffmpeg | optional | nur mit dem AddOn video_editor: Web-Fassungen und Standbilder als Vorschaubild |

Prüfen kannst du PHP mit `php -v` – dort sollte `8.5` stehen.

### 2. Installieren

Im Terminal in den Ordner wechseln, in dem die Website entstehen soll, dann:

```bash
curl -fsSLO https://raw.githubusercontent.com/KLXM/fluid/main/install-dev.sh
bash install-dev.sh meine-seite
```

Das Skript fragt nach der Datenbank, falls es sich nicht mit `root` ohne Passwort verbinden kann. Du kannst sie auch
gleich mitgeben:

```bash
bash install-dev.sh meine-seite --db mysql://root:geheim@127.0.0.1:3306/meine_seite
```

Die Datenbank legt das Skript selbst an. Nach etwa einer Minute erscheint:

```
  Website:   http://127.0.0.1:8000/
  Backend:   http://127.0.0.1:8000/redaxo/
  Anmelden:  admin  /  (Passwort)
```

**Notier dir das Passwort** – es wird nirgends gespeichert. Der Server läuft dann schon; beenden mit `Strg + C`.

### Mit oder ohne Demo-Inhalte

| Befehl | Ergebnis |
|---|---|
| `bash install-dev.sh meine-seite` | **mit Demo:** alle Beispielseiten, Blog, Presse, Projekte, Formular, Bilder, Design „REDAXO · Blau“ |
| `bash install-dev.sh meine-seite --empty` | **ohne Inhalte:** die Website zeigt „Erste Schritte“ – dort legst du mit einem Klick eine leere Startseite **oder** doch die Beispielseiten an |
| `bash install-dev.sh meine-seite --core` | **nur fluid**, ohne fluid plus und ohne Inhalte: fluid bearbeitet die Module und Templates deines Projekts (Beispiele in `vendor/klxm/fluid/examples`) |
| `bash install-dev.sh meine-seite --bulma` | **nur fluid mit dem Beispiel-Kit [Bulma](https://github.com/KLXM/fluid_kit_bulma):** ein eigenes Kit mit zwölf Elementen, Beispielseiten und der Anleitung „Eigenes Kit in acht Schritten“ |

Weitere Optionen: `--port 8080` (anderer Port), `--admin name` (anderer Benutzername), `--no-start` (Server nicht
starten). Alle Optionen: `bash install-dev.sh --help`.

### 3. Später wieder starten

```bash
cd meine-seite
php -S 127.0.0.1:8000 -t public dev-router.php
```

Dann im Browser http://127.0.0.1:8000/ öffnen. Nutzt du Herd, Laragon, MAMP oder Apache, kannst du auch dort einen
Host auf den Ordner `public` zeigen lassen (siehe [Webserver](#webserver-schöne-adressen)).

---

## Erste Schritte auf der Website

1. **Anmelden:** http://127.0.0.1:8000/redaxo/ öffnen und mit `admin` und deinem Passwort anmelden.
2. **Zur Website:** Oben im Backend auf den Namen der Website klicken – oder http://127.0.0.1:8000/ öffnen. Weil du
   angemeldet bist, siehst du oben die **Leiste von fluid**.
3. **Bearbeiten:** In der Leiste auf **„Bearbeiten“**. Jetzt kannst du in jeden Text klicken und tippen. Über einem Block
   erscheint seine Leiste: **Bearbeiten** öffnet alle Felder in der Seitenleiste, ↑ ↓ verschiebt, ⋯ verdoppelt oder kopiert.
   Ganz oben in der Seitenleiste blendet **„Auf der Website sichtbar“** den Block aus oder ein. Umschalt+Enter macht im
   Text einen Zeilenumbruch ohne neuen Absatz.
4. **Block einfügen:** Mit der Maus über einen Block fahren, unten auf das runde **+** klicken und einen Block wählen.
   Oben stehen die auf deiner Website **häufig verwendeten** Blöcke, darunter alle nach Bereich; die Suche filtert über alle.
5. **Notizen für die Redaktion:** `[# Text #]` im Text ist nur für die Redaktion sichtbar. Ein Klick darauf im
   Bearbeiten-Modus fragt: **„Als Text übernehmen“** (wird normaler Text) oder **„Notiz löschen“**.
6. **Speichern und veröffentlichen:** **„Speichern“** legt die Änderungen im Entwurf ab – Besucher sehen noch die alte
   Fassung. **„Veröffentlichen“** bringt alles live.
7. **Design:** **„Design“** öffnet die Vorlagen und alle Einstellungen. Ein Klick auf eine Vorlage zeigt sie sofort;
   „Speichern“ übernimmt sie für die ganze Website.
8. **Mehr im Menü ⋯:** Seiten (Seitenbaum), Neue Seite, Seiteneinstellungen, Website (Name, Logo, Kontakt, Sprachen,
   Domains), Verlauf, Anfragen.
9. **Versionen:** Menü ⋯ → **Verlauf & Entwürfe** → **„Zeitleiste mit Vorschau öffnen“**. Die Ansicht zeigt dir:
   - links jeden gespeicherten Stand der Seite, nach Tagen sortiert,
   - rechts die Seite so, wie sie damals aussah, am Desktop oder am Handy.
   - **„Änderungen hervorheben“** markiert neue und geänderte Blöcke.
   - **„Gegenüberstellen“** zeigt die Live-Fassung daneben; beide scrollen gemeinsam.
   - **„Wiederherstellen“** holt einen Stand in den Entwurf. Live ändert sich erst mit „Veröffentlichen“, und der
     bisherige Entwurf bleibt als Version erhalten.

### Tastenkürzel

Auf der Website, im Bearbeiten-Modus. Mac mit ⌘ (Cmd), Windows und Linux mit Strg.

| Aktion | Mac | Windows / Linux |
| --- | --- | --- |
| Speichern (Entwurf) bzw. Seitenleiste übernehmen | ⌘ S | Strg + S |
| Seitenleiste oder Auswahl schließen, ohne zu übernehmen | Esc | Esc |
| Zeilenumbruch ohne neuen Absatz | ⇧ Enter | Umschalt + Enter |
| Ins Glossar mit dem markierten Text (fluid plus) | ⌥ G | Alt + G |
| Fett, kursiv, unterstrichen | ⌘ B, I, U | Strg + B, I, U |
| Link | ⌘ K | Strg + K |
| Absatz, Überschrift 2–4 | ⌘ ⌥ 0, ⌘ ⌥ 2–4 | Strg + Alt + 0, Strg + Alt + 2–4 |
| Aufzählung, nummerierte Liste, Zitat | ⌘ ⇧ 8, ⌘ ⇧ 7, ⌘ ⇧ B | Strg + Umschalt + 8, 7, B |
| Einrücken / ausrücken (Liste), nächste Zelle (Tabelle) | Tab / ⇧ Tab | Tab / Umschalt + Tab |
| Rückgängig, wiederholen im Text | ⌘ Z, ⌘ ⇧ Z | Strg + Z, Strg + Y |
| Rückgängig, wiederholen für Elemente (außerhalb eines Textes; auch ↶ ↷ in der Leiste) | ⌘ Z, ⌘ ⇧ Z | Strg + Z, Strg + Y |
| In die Werkzeugleiste des Texteditors, zurück in den Text | ⌥ F10, Esc | Alt + F10, Esc |

Die Kürzel im Text kommen vom Texteditor [tiptap](https://github.com/KLXM/tiptap); dort steht die vollständige Liste
(Durchgestrichen, Markieren, hoch-/tiefgestellt, Kontextmenü …). Ein Kürzel wirkt nur, wenn das Feld das Werkzeug hat.

Im Backend findest du unter **AddOns → fluid** eine Statusseite, die prüft, ob alles richtig eingerichtet ist.

![Statusseite im Backend](docs/bilder/backend-status.jpg)

---

## Was in der Demo steckt

| Seite | Zeigt |
|---|---|
| **Start** | Einstieg, Merkmale, Zahlen, Layout mit Text und Zitat in Spalten, Handlungsaufruf |
| **Technik**, **Was sich ändert**, **Bearbeiten** | Schritte, Fließtext, Fragen & Antworten, Merkmale, Zitat, Spalten |
| **Elemente** | weitere Elemente des Kits: Logos, Bento, Reiter, Preise, Vorher/Nachher (mit Einblend-Effekt im Kit NativeCSS) |
| **Video** | eigenes Video mit Kapiteln und Untertiteln, Audio mit Playlist und Transkript |
| **Daten** | YForm: Termine als Datenliste, Kontaktformular mit Postfach |
| **Presse** | Kurzmeldungen aus YForm – nach Datum, mit Blättern und eigener Adresse je Meldung |
| **Projekte** | Fallstudien: YForm-Einträge, deren Inhalt aus Blöcken besteht – direkt auf der Website bearbeitbar |
| **Neuigkeiten** | Blog mit Beiträgen, Schlagworten und RSS |
| **Anmeldung** | Formular mit drei Schritten (nicht im Menü: `/anmeldung`) |
| **Suche** | Suche über alle Seiten |

Die Beispiel-Tabellen (Termine, Anfragen, Meldungen, Projekte) liegen als YForm-Klassen in `src/YForm/` deines Projekts –
du kannst sie ändern oder löschen. Im Backend stehen sie unter „Daten“.

**Neu anfangen:** Willst du die Demo-Inhalte wieder loswerden, lösch die Seiten im Seitenbaum – oder setz die ganze
Installation neu auf (Ordner und Datenbank löschen, Skript erneut starten).

---

## fluid in ein bestehendes Projekt einbauen

Du hast schon ein REDAXO-6-Projekt (`composer create-project redaxo/project:6.x-dev`)? Dann reichen drei Schritte.
fluid und TipTap (Text-Editor) kommen von Packagist, YForm 6
direkt von GitHub:

```bash
composer config repositories.yform '{"type": "vcs", "url": "https://github.com/yakamara/yform", "no-api": true}'
composer require yakamara/yform:6.x-dev@dev klxm/fluid_plus:^1.0@beta   # alles: fluid, Kits …
# oder nur der Kern (Bearbeiten auf der Website, eigene Module und Templates):
# composer require klxm/fluid:^1.0@beta

php bin/console migrate
```

**fluid** verlangt nur REDAXO 6 und TipTap, alles andere ist optional. **fluid plus** ist das volle Paket: yrewrite, YForm, nav,
meta_extras, glossary, image_editor, video_editor und routes kommen mit. Adressen, Domains und SEO-Felder kommen von
[yrewrite](https://github.com/yakamara/yrewrite) 3 (fluid plus bringt es mit, für fluid allein: `composer require yakamara/yrewrite:^3.0@dev`). Nach der Installation in yrewrite die Domain
anlegen, die `.htaccess` setzen und bei Bedarf „Startsprache ausblenden“ wählen – dann entfällt z. B. `/de/`. Projekte mit
klxm/routes übernehmen ihre Daten mit `php bin/console fluid:import:routes` (Domain, SEO-Angaben, Weiterleitungen, alte
Adressen; `--dry-run` zeigt es vorher, die Tabellen von routes bleiben). Für fluid allein gibt es Bild- und
Videobearbeitung auf der Website als eigene AddOns (video_editor braucht für Web-Fassungen und Standbilder ffmpeg):

```bash
composer require klxm/image_editor:^1.0@beta && php bin/console migrate
composer require klxm/video_editor:^1.0@beta && php bin/console migrate
```

Danach entweder auf der Website „Erste Schritte“ nutzen oder in der Konsole:

```bash
# Beispiel-Tabellen der Demo (optional, für Daten/Presse/Projekte)
mkdir -p src/YForm && cp vendor/klxm/fluid/examples/yform/*.php src/YForm/ && php bin/console migrate

# Beispiel-Module ohne fluid-Felder, derselbe Hinweis als Block (Seite „Native Module“) und ein Markdown-Block (Seite „fluid-Projekt“), optional
mkdir -p src/Module src/Block && cp vendor/klxm/fluid/examples/module/*.php src/Module/ \
  && cp vendor/klxm/fluid/examples/block/{Hinweis,Markdown}.php src/Block/

# komplette Demo mit Bildern und Design „REDAXO · Blau“
php bin/console fluid:demo --set=redaxo6 --media --design=redaxo
```

`fluid:demo` legt Inhalte nur in einer **leeren** Installation an. In der Konsole kannst du mit `--page=projekte`
einzelne Demo-Seiten anhängen, auch mehrere auf einmal (`--page=redaxo-6,backend,projekt`); Unterseiten finden ihre
Elternseite auch, wenn sie schon existiert.

**Mail:** Formulare und Benachrichtigungen nutzen den Mailer des Cores – `MAILER_DSN` und `REX_MAILER_FROM` in
`.env.local` (das Installationsskript setzt `null://null`: Mails werden dann nicht verschickt).

**Nach Updates** (`composer update`): immer `php bin/console migrate` – das aktualisiert Tabellen und kopiert die
Assets neu. Bei Datenbanken von REDAXO 6 vor Oktober 2026 (Spalten `value1` … im Slice) einmal
`php bin/console fluid:upgrade:slices` – das übernimmt die Blöcke in die Spalte `data` des Cores.

---

## Webserver: schöne Adressen

fluid löst Adressen wie `/projekte/stadtwerke-musterstadt-1` selbst auf. Der Webserver muss deshalb alle Anfragen, zu
denen es keine Datei gibt, an `public/index.php` geben. Die Wurzel des Webservers ist immer der Ordner **`public`**.

**Eingebauter PHP-Server** (Entwicklung): `php -S 127.0.0.1:8000 -t public dev-router.php` – `dev-router.php` legt das
Installationsskript an.

**Apache** (`public/.htaccess` – das Skript ergänzt die Regeln):

```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [L]
```

**nginx:**

```nginx
root /pfad/zum/projekt/public;
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

**Herd / Valet / Laragon:** einen Host auf den Ordner `public` zeigen lassen – Rewrites sind dort schon eingerichtet.

---

## KI-Werkzeuge anbinden (MCP)

Der **MCP-Server** (Model Context Protocol, Endpunkt `/fluid-mcp`) gehört seit 1.0.0-beta.27 nicht mehr zu fluid,
sondern zu [fluid_plus](https://github.com/KLXM/fluid_plus) (`Klxm\FluidPlus\Mcp`). Eingeschaltet und mit
Zugangsschlüsseln versehen wird er dort im Backend unter **fluid plus → MCP**. Ohne fluid_plus gibt es keinen MCP-Server.

## Geplant: Anbindung an das API-AddOn

> [!NOTE]
> Noch nicht umgesetzt – Plan und Stand der Arbeit.

[yakamara/api](https://github.com/yakamara/api) (Branch `2.x`) ist die REST-API für REDAXO 6: Token mit Scopes je
Route, dieselben Routen unter `/api/backend/…` mit der Sitzung und den Rechten des Backends, OpenAPI-Beschreibung,
Endpunkte für Struktur, Slices, Medien, Sprachen, Benutzer und Metadaten. fluid soll dort seine eigenen Routen
anmelden, damit Integrationen, Skripte und KI-Werkzeuge fluid über denselben Zugang ansprechen wie den Rest von
REDAXO.

**Grundsätze**

- **Optional:** `yakamara/api` nur unter `suggest` in der `composer.json`. Ohne das AddOn läuft fluid wie bisher; mit
  ihm meldet fluid seine Routen an (`RouteCollection::registerRoutePackage()`, wenn die Klasse vorhanden ist).
- **In die API gehört, was von außen genutzt wird:** Blöcke einer Seite lesen und schreiben, Entwurf und
  Veröffentlichen, Versionen, Design, Blöcke in Datensätzen. Rechte über Scopes bzw. die Rechte des Backends.
- **fluid behält seine eigene Editor-API:** Vorschau und Ausgabe der Blöcke im Kontext der Seite, Präsenz, Live,
  Gastzugang (`fluid_demo`). Das ist Technik der Oberfläche, keine Schnittstelle für Integrationen.
- **Blöcke werden gegen das Feldschema von fluid geprüft.** Die Slice-Endpunkte der API kennen die Felder von
  fluid-Blöcken nicht (sie stehen im Kit, nicht als Feld-Attribute des Cores) und schreiben `data` ungeprüft – die
  fluid-Routen prüfen wie der Editor.
- **MCP darauf aufbauen:** Langfristig nutzt der MCP-Server (in fluid_plus) dieselben Routen, statt eine zweite
  Schnittstelle zu pflegen.

**Todo**

- [ ] Verträglichkeit prüfen: `yakamara/api` lokal installieren; erreichen `/api/…`-Adressen das AddOn, obwohl das
      Routing von fluid alle Pfade der Website auflöst? (Die API greift bei `AddonsBooted` und `YREWRITE_PREPARE`.)
      Falls nötig: Präfix `RouteCollection::$preRoute` im Routing von fluid durchlassen.
- [ ] `composer.json`: `yakamara/api` unter `suggest`; Anmeldung der Routen nur, wenn das AddOn aktiv ist.
- [ ] Route-Paket `fluid`, zuerst lesend: Blöcke einer Seite (Typ, Felder, Abschnitts-Optionen, Status, Reihenfolge),
      Versionen einer Seite, Design-Werte und Vorlagen, Blocktypen mit Feldschema (wie `modules/{key}` der API).
- [ ] Schreibend: Block anlegen, ändern, verschieben, löschen, online/offline – im Entwurf, mit Versionen und Aktivität
      wie im Editor; Entwurf veröffentlichen oder verwerfen; Version wiederherstellen.
- [ ] Datensätze: Blöcke im Feld „Fluid-Blöcke“ eines YForm-Eintrags lesen und schreiben.
- [ ] Scopes sinnvoll schneiden (z. B. `fluid/blocks/list`, `fluid/blocks/edit`, `fluid/publish`) und in der
      OpenAPI-Beschreibung beschreiben; Varianten unter `/api/backend/…` mit den Rechten des Benutzers (Struktur,
      Module, „darf veröffentlichen“).
- [ ] Gewöhnliche REDAXO-Module bleiben bei den Slice-Endpunkten der API (die prüfen wie das Backend).
- [ ] MCP-Server (fluid_plus): Werkzeuge schrittweise auf die API-Routen umstellen; danach prüfen, was vom eigenen Zugang
      (`/fluid-mcp`, eigene Schlüssel) übrig bleibt.
- [ ] Doku: Abschnitt „API“ in dieser README und in der Entwickler-Referenz; Changelog.

## Häufige Probleme

**„PHP … ist zu alt“** – REDAXO 6 braucht PHP 8.5. Hast du mehrere PHP-Versionen, gib die richtige an:
`PHP=/pfad/zu/php8.5 bash install-dev.sh meine-seite`.

**„Keine Verbindung zur Datenbank“** – Läuft MySQL/MariaDB? Stimmen Benutzer, Passwort und Port? MAMP nutzt z. B.
Port 8889 und `root`/`root`: `--db mysql://root:root@127.0.0.1:8889/meine_seite`.

**Die Website hat keine Farben/Schriften** – Der Webserver zeigt nicht auf `public`. Beim PHP-Server `-t public`
nicht vergessen.

**Unterseiten liefern „404“, die Startseite geht** – Die Rewrite-Regeln fehlen (siehe [Webserver](#webserver-schöne-adressen)).

**„Could not authenticate against github.com“** – Composer fragt GitHub über die API ab. Das Skript nutzt deshalb
`"no-api": true`; trägst du die Repositories selbst ein, nimm dieselbe Schreibweise wie oben.

**„This is an invalid domain“ in der Browser-Konsole** – kommt von der Passkey-Anmeldung im Backend auf einer
IP-Adresse und ist harmlos. Mit `http://localhost:8000/` verschwindet die Meldung.

**Nach `composer update` sieht etwas alt aus** – `php bin/console migrate` ausführen (kopiert die Assets neu).

**Passwort vergessen** – `php bin/console user:set-password admin`.

---

## Für Entwickler

Alles Technische steht in der **[Entwickler-Referenz](docs/entwickler.md)**:

- eigene Blöcke wie Module des Cores: Feld-Attribute des Cores (`#[Text]`, `#[MediaPicker]`, `#[Collection]` …), dazu
  Felder nur von fluid (`#[RichText]`, `#[Link]` …) und `output()` – alle Felder und Block-Optionen
- eigene Kits: erben vom Kit „NativeCSS“ (`parent: 'native'`) und ersetzen nur CSS, Views oder Template (`fluid:kit:create`), Auswahl unter
  Website → Kit, Inhalte bleiben beim Wechsel
- Extension Points (`FLUID_BLOCK_DEFINITION`, `FLUID_BLOCK_VIEW`, `FLUID_SETTINGS_SCHEMA` …)
- YForm: Formulare in Schritten, Datenliste, YForm-Feld „Fluid-Blöcke“, Postfach
- Routing, Domains, SEO, Sprachen, Videos, Blog, Karten, Rechte, Konsole
- Suche (was in den Index kommt, `'search' => false`), Live-Aktualisierung per SSE, „Neu laden auf Aktion“
  (`Live::region`, `data-live-nav`), Präsenz der Redaktion – Live und Präsenz wie in KLXM Studio

Ein eigener Block in Kürze – ein Modul des Cores mit anderer Basisklasse:

```php
// src/Block/Teaser.php
#[AsModule('fluid.teaser', 'Teaser')]
#[AsFluidBlock(icon: 'star', group: 'Inhalt')]
final class Teaser extends FluidBlock
{
    #[Text('Überschrift', required: true)]
    public string $title = '';

    #[Textarea('Text')]
    public string $text = '';

    public function output(): string
    {
        return '<div class="wrap"><h2' . $this->edit('title') . '>' . escape($this->title) . '</h2>'
            . '<p' . $this->edit('text', 'lines') . '>' . nl2br(escape($this->text), false) . '</p></div>';
    }
}
```

`$this->edit('feld')` macht das Feld direkt auf der Website bearbeitbar – fertig ist der Block, mit Seitenleiste,
Entwurf, Rechten und Historie.

**Eigenes Template:** Bearbeiten auf der Website und normale Module funktionieren mit jedem Template. Für die Elemente
und das Design von fluid kommen zwei Zeilen dazu – `<html <?= KitHead::htmlAttributes() ?>>` und im Kopf
`<?= KitHead::render() ?>` (Titel, SEO, Styles und Skripte des Kits; Entwickler-Referenz → „Eigenes Template“).

**Navigation:** fluid plus baut sein Menü mit [nav](https://github.com/KLXM/nav) – im eigenen Template genauso nutzbar
(`new Nav(depth: 1)->walk(…)`). Je Domain (yrewrite) beginnt das Menü bei ihrem Startpunkt, die anderen
Domains fehlen; Einträge von Datenlisten mit „Einträge im Menü zeigen“ stehen unter ihrer Übersichtsseite.

```php
use Klxm\Nav\Nav;
use Klxm\Nav\NavItem;

echo '<ul>' . new Nav(depth: 1)->walk(static fn (NavItem $item, Closure $children): string
    => '<li><a href="' . escape($item->url) . '">' . escape($item->label) . '</a>'
    . ($item->hasChildren() ? '<ul>' . $children() . '</ul>' : '') . '</li>') . '</ul>';
```

**Mitmachen:** Fehler und Ideen gern als [Issue](https://github.com/KLXM/fluid/issues), Pull Requests
willkommen. Zum Entwickeln: Repo klonen und `FLUID_SOURCE=$PWD/fluid bash fluid/install-dev.sh fluid-dev`
(siehe [Mitentwickeln](docs/entwickler.md#mitentwickeln)).

---

## Lizenz und Danke

MIT – siehe [LICENSE](LICENSE).

- Konzept und Teile des Codes aus [KLXM Studio](https://github.com/KLXM-Opensource/studio) (MIT)
- [REDAXO](https://redaxo.org) und [YForm](https://github.com/yakamara/yform) von Yakamara und der REDAXO-Community
- Symbole: [Phosphor Icons](https://phosphoricons.com) (MIT) · Schriften: lädt [klxm/fonts](https://github.com/KLXM/fonts) bei Bedarf (Lizenz je Schrift in `assets/fonts/{id}/LICENSE.txt`)
- Demo-Medien: Kurzfilm, Untertitel, Kapitel und Musik (`ncss-*` in `kits/native/demo/media/` in fluid_plus) aus der Demo von
  [NativeCSS](https://github.com/skerbis/nativecss) – für NativeCSS erzeugt (gerenderte Szenen, synthetisierte Musik,
  eigene Untertitel), MIT, © Thomas Skerbis / KLXM Crossmedia; Herkunft in `demo/assets/media/README.md` von NativeCSS; Foto Wohnzimmer: Curtis Adams,
  [Pexels](https://www.pexels.com/photo/empty-living-room-6835103/) (Pexels-Lizenz), „Vorher“ für die Demo flau bearbeitet
- Suche: AddOn [search](https://github.com/KLXM/search) mit [Loupe](https://github.com/loupe-php/loupe) (MIT)
- Kit „NativeCSS“: [NativeCSS](https://github.com/skerbis/nativecss) von Thomas Skerbis / KLXM Crossmedia (MIT, in `kits/native/assets/ncss/` von fluid_plus, Stand in `VERSION.txt` – 1.5.0, bis auf eine lokale Änderung an `js/video-player.js` unverändert; aktualisieren mit `fluid:kit:ncss-update`; Schriften der Darstellungs-Einstellungen unter SIL Open Font License, `ncss/fonts/*/OFL.txt`)
- Das REDAXO-Logo in der Demo gehört dem REDAXO-Projekt; es kommt aus dem Core und wird nur in der Demo verwendet.
