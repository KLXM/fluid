# fluid – Bearbeiten direkt auf der Website für REDAXO 6

**fluid** ist ein REDAXO-6-Projekt für komplette Websites, die du direkt auf der Seite bearbeitest. Du klickst auf
einen Text und tippst, fügst Blöcke ein, verschiebst sie und änderst das Design, genau dort, wo Besucher die Seite sehen.
Unter der Haube bleibt alles REDAXO: Jeder Block ist ein echter Slice, mit Arbeitsversion, Rechten und Historie des Cores.

**Möglichst ohne weitere AddOns:** fluid bringt fast alles selbst mit. Das einzige externe AddOn ist derzeit
**[YForm](https://github.com/yakamara/yform)**, für Formulare, Datenlisten und das Postfach. Auch ohne YForm läuft fluid,
dann fehlen nur diese Teile. Alles andere ist eingebaut:

| Eingebaut in fluid | statt eines eigenen AddOns für |
|---|---|
| Schöne Adressen, mehrere Websites und Domains (auch je Sprache), Weiterleitungen, Sitemap, robots.txt, llms.txt, schema.org, Hinweise „SEO & KI“ – über [klxm/routes](https://github.com/KLXM/routes) | URL-Verwaltung, Kurzlinks, SEO und GEO |
| Suche mit Tippfehler-Toleranz ([Loupe](https://github.com/loupe-php/loupe), per Composer) | Volltextsuche |
| News mit Schlagworten und RSS (fluid_plus) | News und Blog |
| Design-Vorlagen, Farben, Schriften (selbst gehostet) | Theme-Verwaltung |
| Karten ohne Einwilligung (Proxy), Videos mit Vorschaubild und Untertiteln | Karten und Medien |
| Mehrsprachigkeit für Inhalte und Website-Texte | Sprach-Werkzeuge |
| Entwurf, Versionen mit Vorschau und Vergleich, Aktivität | Versionierung |
| Formulare in Schritten, Datenlisten, Postfach (auf Basis von YForm) | Formulare |
| MCP-Server für KI-Werkzeuge | Schnittstellen |

Optional dazu gibt es [image_editor](https://github.com/KLXM/image_editor), ebenfalls von KLXM,
zum Zuschneiden und Drehen von Bildern direkt auf der Website, mit Fokuspunkt und eigenem Ausschnitt je Bildformat.
Für Videos gibt es [video_editor](https://github.com/KLXM/video_editor): Web-Fassungen, Poster und Standbild, Untertitel
(auch SRT) und Text zum Video. fluid läuft auch ohne beide.

![Die Demo-Website mit fluid](docs/bilder/website.jpg)

> **Status: Prototyp.** fluid baut auf REDAXO 6 auf, das noch in Entwicklung ist (`redaxo/core` Branch 6.x). Zum
> Ausprobieren, Mitmachen und für eigene Experimente – noch nicht für Kundenseiten.

---


> **Seit 1.0.0-beta.26:** fluid ist der Kern. Die Kits „fluid“ und „NativeCSS“ mit allen Elementen liegen in
> [fluid_plus](https://github.com/KLXM/fluid_plus) (Namensraum `Klxm\FluidPlus\Kit\…`). Ohne fluid_plus bearbeitet
> fluid die Module und Templates des Projekts.
## Inhalt

1. [Was fluid kann](#was-fluid-kann)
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

**Für Redakteure** – alles auf der Website, über eine Leiste oben:

- **Texte direkt auf der Seite** ändern – formatierter Text mit [TipTap](https://github.com/KLXM/tiptap) (kommt mit fluid,
  eigenes Profil `tiptap.fluid` als Klasse): Klick in den Text, eine schlanke Leiste schwebt darüber, seltene Werkzeuge
  hinter „⋯“; alle Felder eines Blocks in der Seitenleiste
- **Textformate aus dem Kit:** Absatz- und Überschriftenstile, Farben, Listen und Links als Button – genau die, die das
  Kit gestaltet, in seiner echten Optik. Alles andere verwirft der Editor, auch beim Einfügen aus Word
- **Blöcke** einfügen, verschieben (ziehen oder ↑ ↓), verdoppeln, kopieren, online/offline – 30 Blöcke im Kit,
  vom Einstieg über Text + Bild, Zahlen, Fragen & Antworten, Preise und Karten bis zu Video & Audio, Vorher/Nachher und
  **Interaktives Bild** (Markierungen als Punkt, Kreis, Rechteck oder Fläche – im Bild setzen, ziehen, mit Pfeiltasten schieben)
- **Layout und Greifer:** Spalten, Abstände, Textbreite und Aufteilung Bild/Text mit der Maus ziehen
- **Entwurf und Veröffentlichen:** Änderungen erst im Entwurf, dann „Veröffentlichen“; ältere Stände wiederherstellen
- **Wer arbeitet gerade wo:** In der Leiste und im Seitenbaum steht, wer eine Seite gerade bearbeitet. Hat jemand
  anderes inzwischen gespeichert, fragt fluid vor dem Speichern nach.
- **Seiten:** Seitenbaum mit Ziehen, neue Seiten (leer, als Kopie, aus einer Vorlage), Adresse und SEO-Angaben
- **Adressen und Kurzlinks:** Endung wählen (ohne, `/`, `.html`, gemischt, eigene) unter Website → Adressen; je Seite eine
  eigene Adresse ohne Elternseiten oder den Menüpunkt in den Adressen der Unterseiten ausblenden; Kurzlinks für Druck und
  soziale Medien (Wunschadresse oder Code, Klicks, Ablaufdatum) – alte Adressen leiten immer weiter. Erweiterbar über
  Extension Points wie im Core (Entwickler-Referenz).
- **Bild an dieser Stelle:** je Verwendung Effekt, Darstellung (Rahmen füllen, ganzes Bild mit unscharfem Hintergrund,
  Akzent- oder eigener Farbe, Originalgröße) und Ausschnitt mit Zoom – das Bild im Medienpool bleibt unverändert.
- **Design:** fertige Design-Vorlagen (u. a. „REDAXO · Blau“) oder Farben, Schriften und Formen einzeln – mit
  Kontrastprüfung, live auf der Seite
- **Kits:** zwei Gestaltungen zur Wahl – „Fluid“ und „NativeCSS“ (auf Basis von [NativeCSS](https://github.com/skerbis/nativecss)),
  umschaltbar unter Website → Kit; die Inhalte bleiben. Eigene Kits erben von „Fluid“ (Entwickler-Referenz).
  Im Kit „NativeCSS“ zusätzlich: Video- und Audio-Player mit Kapiteln und Playlist, Kennzahlen, die hochzählen, und je
  Abschnitt ein **Einblend-Effekt** (Keiner · Sanft einblenden · Von unten · Kreis · Vorhang) – NativeCSS lädt nur, was
  die Seite braucht; aktualisieren mit `fluid:kit:ncss-update` (danach `php bin/console migrate`). Stand: NativeCSS 1.4.0. Nur im Kit „NativeCSS“ außerdem:
  „Text + Bild“ mit der Darstellung **Morphing beim Scrollen** (das Bild startet groß und rückt zur Seite, der Text
  erscheint daneben; bei „Bewegung reduzieren“ statisch) – ebenso „Video & Audio“ mit stummem Video in Schleife und
  Pause-Schalter. Karten lassen sich in beiden Kits **hervorheben** (Rahmen und Hinweis wie „Empfohlen“) und **nach
  Kategorie filtern** (ebenso die Datenliste); Datenlisten als Tabelle sind **sortierbar**, Pakete gibt es auch als
  **Preisliste (Speisekarte)**. Im Kit „NativeCSS“ erscheinen Preistabelle, Zeitleiste und Kundenstimmen im Stil von
  NativeCSS.
- **Darstellung für Besucher** (beide Kits, Website → Kopf, Fuß & Hinweis → „Darstellungs-Knopf für Besucher anzeigen“,
  Standard aus): ein Knopf „Darstellung“ im Kopf, mit dem Besucher Farbschema, Kontrast, Bewegung, Schriftgröße, eine
  Lese-Schrift (Atkinson Hyperlegible, Lexend, OpenDyslexic – abschaltbar), Textabstände, unterstrichene Links und einen
  kräftigeren Fokus-Rahmen wählen. Gespeichert im Browser, ohne Wahl gilt das Gerät; Deutsch/Englisch nach Sprache
  der Seite. Kein „Barrierefreiheits-Overlay“: ergänzt eine barrierearme Website, ersetzt sie nicht.
- **Mehrsprachig:** Sprachwahl in der Leiste, Inhalte einer Sprache übernehmen und übersetzen, Sprachwahl für Besucher
- **News** (fluid_plus) mit Schlagworten, RSS und „Neuer Beitrag“ direkt in der Übersicht, sortiert nach Datum
- **Formulare** zum Zusammenklicken – auch mehrstufig, speichern und/oder per E-Mail (im Stil der Website), mit Bestätigung (YForm);
  Prüfregeln (Länge, Zahlen- und Datumsbereich) und Datei-Upload als Mailanhang; ein Mailfehler verwirft keine Eingabe
- **Daten aus YForm** als Karten oder Liste mit eigener Adresse je Eintrag, auf Wunsch mit Suchfeld für Besucher (YForm-Suche) – und Blöcke auch in Datensätzen; Termine mit
  „In den Kalender“ (.ics) in der Detailansicht; **Listen-Vorlagen**: Darstellungen je Tabelle speichern und per Kachel wählen
- **Einträge im Menü:** Datensätze mit Detailseite als Unterpunkte ihrer Übersicht (eine oder zwei Ebenen)
- **Glossar:** Fachbegriffe automatisch erklären (Hinweisfenster beim ersten Vorkommen, Standard aus), Übersicht A–Z mit
  Detailseiten, Quick-Glossar im Editor (Alt+G)
- **Wissensbereich:** Handbuch oder Satzung als YForm-Tabelle der Art „Wissen“ – Inhaltsverzeichnis, Kapitelnavigation mit Suche,
  Nummern, Schlagworten, verwandten Kapiteln und Begriffen; Stil „Magazin“ oder „Sachlich“
- **Rollen:** erlaubte Blöcke über die Modulrechte von REDAXO, **gesperrte Blöcke** (sichtbar und verschiebbar, nicht änderbar) und
  Gestaltung in zwei Stufen als Optionen der Rolle
- **Fußbereich:** eigener Handlungsaufruf (Website → Kopf, Fuß & Hinweis), Dichte „Kompakt“ (Design) – auf dem Telefon etwa
  halbe Höhe; der haftende Kopf gleitet am Seitenende mit dem Fuß weg
- **Video-Links in der Lightbox** (Website → Kopf, Fuß & Hinweis, Standard aus): Links und Buttons auf YouTube oder Vimeo
  öffnen nach Einwilligung (AddOn consent_kit oder „Videos künftig direkt laden“) den Player auf der Seite – ohne Einwilligung
  bleibt es ein normaler Link
- **Demo zum Ausprobieren** (eigenes AddOn [`fluid_demo`](https://github.com/KLXM/fluid_demo), getrennt zu installieren): Besucher starten per Knopf eine
  Demo und bearbeiten die Website – gespeichert wird nichts
- **Videos und Audio** mit automatischem Vorschaubild, Untertiteln, Kapiteln und Transkript, **Vorher/Nachher** mit
  Regler, **Karten** ohne Einwilligung, **Suche** mit Tippfehler-Toleranz und Treffern beim Tippen – findet nur, was
  öffentlich auf der Website steht

**Für Besucher:** schnelle, barrierearme Seiten, Blättern, Filtern und Suchen ohne Seitenwechsel, schöne Adressen, Sitemap, strukturierte Daten, keine Cookies für Karten.

**Für Entwickler:** Blöcke sind kleine PHP-Klassen mit Feld-Attributen (wie Module des Cores) und einer Ausgabe, Extension Points an allen wichtigen
Stellen, YForm-Tabellen und -Formulare als Klassen, Textformate als kurze Liste in der `kit.php` des Kits, Formate anderer
AddOns per `#[AsTiptapStyles]` ([Textformate im Kit](docs/entwickler.md#textformate-im-kit)) – mehr in der [Entwickler-Referenz](docs/entwickler.md).

| Textformate im Kit „fluid“ | Listen und Buttons im Kit „NativeCSS“ |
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
fluid, navigation_array (Menü), meta_extras (Alternativtexte) und TipTap (Text-Editor) kommen von Packagist, YForm 6
direkt von GitHub:

```bash
composer config repositories.yform '{"type": "vcs", "url": "https://github.com/yakamara/yform", "no-api": true}'
composer require yakamara/yform:6.x-dev@dev klxm/fluid_plus:^1.0@beta   # alles: fluid, Kits, routes …
# oder nur der Kern (Bearbeiten auf der Website, eigene Module und Templates):
# composer require klxm/fluid:^1.0@beta

php bin/console migrate
```

YForm ist das einzige externe AddOn, das fluid nutzt, und auch das ist optional: Ohne YForm fehlen nur Formulare,
Datenlisten und das Postfach. Adressen, Domains und SEO kommen aus [klxm/routes](https://github.com/KLXM/routes).
Die Bearbeitung auf der Website baut darauf auf, etwa beim Domainwechsel, bei der Anmeldung über alle Domains und bei
den SEO-Hinweisen. routes und yrewrite erfüllen dieselbe Aufgabe und lassen sich deshalb nicht gemeinsam installieren.
Ein Projekt mit yrewrite kann fluid daher erst nach einem Wechsel zu routes nutzen. Mehr dazu steht unter
[routes und yrewrite](https://github.com/KLXM/routes/blob/main/README.de.md#routes-und-yrewrite). Für die Bildbearbeitung auf der
Website gibt es das AddOn [image_editor](https://github.com/KLXM/image_editor) (optional, das
Installationsskript nimmt es mit), für Videos das AddOn [video_editor](https://github.com/KLXM/video_editor) (optional,
braucht für Web-Fassungen und Standbilder ffmpeg):

```bash
composer require klxm/image_editor:^1.0@beta && php bin/console migrate
composer require klxm/video_editor:^1.0@beta && php bin/console migrate
```

Danach entweder auf der Website „Erste Schritte“ nutzen oder in der Konsole:

```bash
# Beispiel-Tabellen der Demo (optional, für Daten/Presse/Projekte)
mkdir -p src/YForm && cp vendor/klxm/fluid/examples/yform/*.php src/YForm/ && php bin/console migrate

# Beispiel-Module ohne fluid-Felder und derselbe Hinweis als Block (optional, für die Seite „Native Module“)
mkdir -p src/Module src/Block && cp vendor/klxm/fluid/examples/module/*.php src/Module/ \
  && cp vendor/klxm/fluid/examples/block/Hinweis.php src/Block/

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

fluid bringt einen **MCP-Server** mit (Model Context Protocol). Damit können KI-Werkzeuge wie Claude, ChatGPT oder
Cursor deine Website lesen und, wenn du es erlaubst, Inhalte bearbeiten. Alles ist zunächst **aus**.

1. Im Backend **AddOns → fluid → MCP** öffnen und **„MCP-Server einschalten“**.
2. Unter **Zugangsschlüssel** einen Schlüssel erzeugen:
   - **Handelt als Benutzer:** Dessen Rechte gelten (Struktur, Module, Veröffentlichen). Am besten legst du dafür
     einen eigenen REDAXO-Benutzer mit passender Rolle an.
   - **Darf:** „nur lesen“ oder „lesen und ändern“. Änderungen landen immer im **Entwurf**. Live geht erst
     „Veröffentlichen“, entweder durch dich auf der Website oder durch einen Schlüssel mit **„darf veröffentlichen“**.
   - Der Schlüssel erscheint nur einmal, zusammen mit dem fertigen Befehl für Claude Code
     (`claude mcp add --transport http fluid https://…/fluid-mcp --header "Authorization: Bearer …"`) und einer
     JSON-Vorlage für andere Programme.
3. **Datentabellen** (YForm) gibst du einzeln frei: kein Zugriff, lesen, oder lesen und ändern.
4. **Öffentlicher Zugang** (optional, ohne Schlüssel): Du entscheidest, was jeder lesen darf:
   - veröffentlichte Seiten,
   - die Suche,
   - den Blog,
   - einzelne Tabellen.
   Entwürfe und Schreiben gibt es dort nie, und je IP sind höchstens 60 Anfragen in 5 Minuten möglich.

Werkzeuge:

| Werkzeug | Was es tut | Wer |
|---|---|---|
| `site_overview` | Name, Adresse, Sprachen, Blogs, Tabellen, Rechte des Zugangs | alle |
| `list_pages` · `get_page` | Seitenbaum · Seite mit Blöcken (Entwurf oder live) | alle (öffentlich: nur online/live) |
| `search` · `list_posts` | Suche · Blog-Beiträge | alle, wenn freigegeben |
| `list_block_types` | Blocktypen mit Feldern | Schlüssel |
| `list_entries` · `get_entry` | Einträge freigegebener Tabellen | Schlüssel, öffentlich nur freigegebene Tabellen |
| `update_block` · `add_block` · `move_block` · `set_block_online` · `delete_block` | Blöcke bearbeiten (im Entwurf) | Schlüssel „lesen und ändern“ |
| `create_page` · `save_entry` | Seite anlegen (offline) · Eintrag anlegen/ändern | Schlüssel „lesen und ändern“ |
| `publish_page` | Entwurf veröffentlichen | Schlüssel mit „darf veröffentlichen“ |

Jede Änderung erscheint im **Verlauf** (Aktivität und Versionen) wie eine Änderung auf der Website. Rich-Text läuft
durch denselben Filter wie die Ausgabe, Bilder im Fließtext gibt es nicht.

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
- **MCP darauf aufbauen:** Langfristig nutzt der MCP-Server von fluid dieselben Routen, statt eine zweite
  Schnittstelle zu pflegen.

**Todo**

- [ ] Verträglichkeit prüfen: `yakamara/api` lokal installieren; erreichen `/api/…`-Adressen das AddOn, obwohl das
      Routing von fluid alle Pfade der Website auflöst? (Die API greift bei `PACKAGES_INCLUDED` und `YREWRITE_PREPARE`.)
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
- [ ] MCP-Server: Werkzeuge schrittweise auf die API-Routen umstellen; danach prüfen, was vom eigenen Zugang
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
- eigene Kits: erben vom Kit fluid und ersetzen nur CSS, Views oder Template (`fluid:kit:create`), Auswahl unter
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

**Navigation:** fluid baut sein Menü mit [navigation_array](https://github.com/KLXM/navigation_array)
(Branch 6.x) – im eigenen Template genauso nutzbar. Auf einer eigenen Website (klxm/routes) beginnt das Menü bei ihrem Startpunkt –
über den Extension Point `NavigationStart`.

```php
use Klxm\NavigationArray\Navigation;
use Klxm\NavigationArray\NavigationItem;

echo '<ul>' . new Navigation(depth: 1)->walk(static fn (NavigationItem $item, Closure $children): string
    => '<li><a href="' . escape($item->url) . '">' . escape($item->name) . '</a>'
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
- Symbole: [Phosphor Icons](https://phosphoricons.com) (MIT) · Schriften: SIL Open Font License (Lizenzen in `assets/fonts/`)
- Demo-Medien: Kurzfilm, Untertitel, Kapitel und Musik (`ncss-*` in `kits/fluid/demo/media/` in fluid_plus) aus der Demo von
  [NativeCSS](https://github.com/skerbis/nativecss) – für NativeCSS erzeugt (gerenderte Szenen, synthetisierte Musik,
  eigene Untertitel), MIT, © Thomas Skerbis / KLXM Crossmedia; Herkunft in `demo/assets/media/README.md` von NativeCSS; Foto Wohnzimmer: Curtis Adams,
  [Pexels](https://www.pexels.com/photo/empty-living-room-6835103/) (Pexels-Lizenz), „Vorher“ für die Demo flau bearbeitet
- Karten: [MapLibre GL JS](https://maplibre.org) (BSD-3), [OpenFreeMap](https://openfreemap.org), Daten © OpenStreetMap-Mitwirkende (ODbL)
- Suche: [Loupe](https://github.com/loupe-php/loupe) (MIT)
- Kit „NativeCSS“: [NativeCSS](https://github.com/skerbis/nativecss) von Thomas Skerbis / KLXM Crossmedia (MIT, unverändert in `kits/native/assets/ncss/`, Stand in `VERSION.txt` – 1.4.0, aktualisieren mit `fluid:kit:ncss-update`; Schriften der Darstellungs-Einstellungen unter SIL Open Font License, `ncss/fonts/*/OFL.txt`)
- Das REDAXO-Logo in der Demo gehört dem REDAXO-Projekt; es kommt aus dem Core und wird nur in der Demo verwendet.
