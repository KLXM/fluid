<?php

namespace Klxm\Fluid\Console;

use DateTimeImmutable;
use Klxm\Fluid\BlockModule;
use Klxm\Fluid\Data\FluidLanguage;
use Klxm\Fluid\Data\YFormBridge;
use Klxm\Fluid\FluidAddon;
use Klxm\Fluid\Kit;
use Klxm\Fluid\PageSettings;
use Klxm\Fluid\Settings;
use Klxm\Meta\Alt;
use Redaxo\Core\Cache\Cache;
use Redaxo\Core\Console\AbstractCommand;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Content\ArticleHandler;
use Redaxo\Core\Content\ArticleRevision;
use Redaxo\Core\Content\Category;
use Redaxo\Core\Content\CategoryHandler;
use Redaxo\Core\Content\ContentHandler;
use Redaxo\Core\Content\Module;
use Redaxo\Core\Core;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Filesystem\Path;
use Redaxo\Core\Language\Language;
use Redaxo\Core\Language\LanguageHandler;
use Redaxo\Core\MediaPool\Media;
use Redaxo\Core\MediaPool\MediaHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\File\File;
use Yakamara\YForm\Field\Date;
use Yakamara\YForm\Table\Tables;

use function count;
use function dirname;
use function in_array;
use function is_array;
use function is_string;
use function sprintf;

use const PATHINFO_FILENAME;

/**
 * Creates the demo pages of a kit (start article + categories for the menu + blocks).
 * Block types the kit does not offer (yet) are skipped.
 *
 * @internal
 */
#[AsCommand(name: 'fluid:demo', description: 'Creates demo pages of the "fluid" kit (--set=fluid|redaxo6, --replace replaces all content – test installations only)')]
final class DemoCommand extends AbstractCommand
{
    /** Title and alt text of the demo images (screenshots from docs/bilder) */
    private const array MEDIA_TEXTS = [
        'fluid-website.jpg' => ['Startseite der Demo', 'Startseite der fluid-Demo mit blauem Kopf und großer Überschrift „REDAXO im Frontend, einfach.“'],
        'fluid-bearbeiten-datensatz.jpg' => ['Blöcke in einem Datensatz', 'Projekt-Detailseite im Bearbeiten-Modus: Block „Kennzahlen“ gewählt, rechts die Seitenleiste mit seinen Feldern'],
        'fluid-formular-schritte.jpg' => ['Formular in Schritten', 'Anmeldeformular mit drei Schritten: Kontakt, Teilnahme, Abschluss'],
        'fluid-blog.jpg' => ['Blog-Übersicht', 'Blog-Übersicht mit großem Aufmacher, Schlagworten und Beitragskarten'],
        'fluid-yform-maske.jpg' => ['Eingabemaske von YForm', 'Eingabemaske eines Projekts im REDAXO-Backend (YForm) mit Bild, Kurztext und den Blöcken der Fallstudie'],
        'fluid-backend-status.jpg' => ['Statusseite im Backend', 'Statusseite von fluid im REDAXO-Backend mit Prüfungen und Wartung'],
        'fluid-design.jpg' => ['Design-Leiste', 'Startseite im Bearbeiten-Modus, rechts die Design-Leiste mit den Vorlagen zum Wechseln'],
        'fluid-trailer-redaxo6.mp4' => ['Trailer: fluid für REDAXO 6', ''],
        'fluid-trailer-redaxo6.jpg' => ['Trailer: Vorschaubild', 'Schriftzug „fluid“ auf dunkelblauem Grund, darunter „In-place editing :: REDAXO like ;-)“'],
        'fluid-trailer-redaxo6.de.vtt' => ['Trailer: deutsche Untertitel', ''],
        'kaetzchen.mp4' => ['Kätzchen spielt', ''],
        'fluid-video-panel.jpg' => ['Video-Editor: Panel im Medienpool', 'Panel des Video-Editors: Vorschau des Kätzchens, Web-Tauglichkeit 100, Angaben zu Dauer, Auflösung und Codec, darunter die Knöpfe Optimieren, Schneiden und Poster wählen'],
        'fluid-video-optimieren.jpg' => ['Video-Editor: Video optimieren', 'Dialog „Video optimieren“: Web 1080p, 720p und 480p angekreuzt, darunter „als neue Fassung speichern“ und der Hinweis „3 Aufträge, sie laufen nacheinander“'],
        'fluid-video-schneiden.jpg' => ['Video-Editor: Schneiden', 'Schnitt-Editor mit Video, Zeitleiste aus Vorschaubildern und einem entfernten, schraffierten Abschnitt'],
        'fluid-video-schnell.jpg' => ['Video-Editor: schneller Schnitt', 'Zeitleiste im Modus „Schnell“ mit Markierungen der Schlüsselbilder und einem gelb markierten Vorlauf'],
        'fluid-video-untertitel.jpg' => ['Video-Editor: Untertitel', 'Untertitel-Editor: Video mit eingeblendetem Untertitel, daneben die Einträge mit Anfang, Ende und Text'],
        'fluid-video-poster.jpg' => ['Video-Editor: Poster wählen', 'Dialog „Poster wählen“ mit dem Video und Knöpfen für eine Sekunde und ein Bild vor und zurück'],
        'fluid-video-warteschlange.jpg' => ['Video-Editor: Warteschlange', 'Medienliste mit dem Hinweis „Video-Editor: ein Auftrag läuft (71 %)“ über den neuen Fassungen des Videos'],
        'fluid-backend-raster.jpg' => ['Backend: Layout als Raster', 'Slice-Liste im Backend: Block „Layout (Spalten)“ mit zwei Spalten nebeneinander, links Fließtext, rechts ein Ring-Diagramm, je Spalte „+ Block in Spalte“'],
        'fluid-backend-baum.jpg' => ['Backend: Layout als Baum', 'Slice-Liste im Backend in der Ansicht „Baum“: Layout mit Rasterskizze, darunter die Spalten-Blöcke eingerückt an einer orangen Linie'],
        'fluid-backend-menue.jpg' => ['Backend: Menü eines Spalten-Blocks', 'Schwebende Leiste über einem Spalten-Block mit geöffnetem Menü: Verdoppeln, Kopieren, Ausschneiden, Einfügen darunter, löschen, online'],
        'fluid-backend-overlay.jpg' => ['Backend: Spalten-Block im Overlay bearbeiten', 'Formular des Blocks „Diagramm“ aus Spalte 2 in einem Dialog über der Slice-Liste, unten Abbrechen, Block speichern, Block übernehmen'],
        'redaxo6-backend-struktur.jpg' => ['Backend: Struktur', 'Strukturverwaltung im Backend von REDAXO 6 mit Kategorien, Artikeln, Status und Funktionen'],
        'redaxo6-backend-inhalte.jpg' => ['Backend: Artikel bearbeiten', 'Artikel im Backend von REDAXO 6: Arbeitsversion, „Block hinzufügen“ und ein Block mit seiner Leiste, rechts die Metadaten'],
        'redaxo6-backend-block-hell.jpg' => ['Backend: Block bearbeiten (hell)', 'Formular eines Blocks im Backend von REDAXO 6 im hellen Farbschema'],
        'redaxo6-backend-block-dunkel.jpg' => ['Backend: Block bearbeiten (dunkel)', 'Formular eines Blocks im Backend von REDAXO 6 im dunklen Farbschema'],
        'redaxo6-backend-medienpool.jpg' => ['Backend: Medienpool im Overlay', 'Medienpool als Overlay über dem Backend von REDAXO 6, mit Sprachumschaltung und Medienliste'],
        'redaxo6-backend-linkmap.jpg' => ['Backend: Linkmap', 'Linkmap als Overlay mit Kategorien links und Artikeln rechts'],
        'redaxo6-backend-mobil.jpg' => ['Backend auf dem Telefon', 'Strukturverwaltung von REDAXO 6 auf einem schmalen Bildschirm mit eingeklapptem Menü'],
        'fluid-kit-bulma-start.jpg' => ['Bulma-Kit', 'Startseite des Bulma-Kits: „Dein Framework, dein Kit“ in Türkis, daneben das Foto eines hellen Wohnzimmers'],
        'redaxo6-kit-nature.jpg' => ['Kit „Nature“: Handlungsaufruf', 'Handlungsaufruf im Beispiel-Kit „Nature“ mit sandfarbenem Hintergrund und Blatt über der Dachzeile'],
        // From the demo of NativeCSS (MIT, Thomas Skerbis / KLXM) – video, subtitles, chapters, audio
        'ncss-film.mp4' => ['Kurzfilm: Vier Stimmungen', ''],
        'ncss-film-poster.jpg' => ['Kurzfilm: Vorschaubild', 'Gezeichnete Hügellandschaft im Morgenlicht mit Wolken und Nadelbäumen'],
        'ncss-film.de.vtt' => ['Kurzfilm: deutsche Untertitel', ''],
        'ncss-film.en.vtt' => ['Kurzfilm: englische Untertitel', ''],
        'ncss-film-kapitel.de.vtt' => ['Kurzfilm: Kapitel (deutsch)', ''],
        'ncss-film-kapitel.en.vtt' => ['Kurzfilm: Kapitel (englisch)', ''],
        'ncss-gezeiten.m4a' => ['Gezeiten', ''],
        'ncss-morgenrot.m4a' => ['Morgenrot', ''],
        'ncss-gezeiten-kapitel.de.vtt' => ['Gezeiten: Kapitel', ''],
        'ncss-gezeiten-cover.svg' => ['Gezeiten: Cover', 'Stilisierte Wellen in Blau und Türkis'],
        // Pexels licence: Curtis Adams, https://www.pexels.com/photo/empty-living-room-6835103/ (before = the same photo, edited dull)
        'pexels-wohnzimmer-vorher.jpg' => ['Wohnzimmer vorher (Foto: Curtis Adams, Pexels)', 'Leeres Wohnzimmer mit Deckenventilator und Holzboden, flau und gelbstichig'],
        'pexels-wohnzimmer-nachher.jpg' => ['Wohnzimmer nachher (Foto: Curtis Adams, Pexels)', 'Dasselbe Wohnzimmer mit klaren, hellen Farben: weiße Wände, warmer Holzboden, Licht durch das Fenster'],
        'addon-fluid-1.jpg' => ['fluid: Design-Leiste: Vorlagen direkt auf der Seite wechseln', 'Design-Leiste: Vorlagen direkt auf der Seite wechseln'],
        'addon-fluid-2.jpg' => ['fluid: Element gewählt, rechts die Seitenleiste mit seinen Feldern', 'Element gewählt, rechts die Seitenleiste mit seinen Feldern'],
        'addon-fluid-3.jpg' => ['fluid: Im Backend: Layout mit Spalten – echte Slices', 'Im Backend: Layout mit Spalten – echte Slices'],
        'addon-fluid-plus-1.jpg' => ['fluid_plus: Elemente aus dem Kit NativeCSS', 'Elemente aus dem Kit NativeCSS'],
        'addon-fluid-plus-2.jpg' => ['fluid_plus: Formular in Schritten mit YForm', 'Formular in Schritten mit YForm'],
        'addon-fluid-plus-3.jpg' => ['fluid_plus: News: Übersicht mit Aufmacher und Schlagworten', 'News: Übersicht mit Aufmacher und Schlagworten'],
        'addon-fluid-demo-1.jpg' => ['fluid_demo: „Demo starten“: Besucher bearbeiten, gespeichert wird nichts', '„Demo starten“: Besucher bearbeiten, gespeichert wird nichts'],
        'addon-fluid-kit-bulma-1.jpg' => ['fluid_kit_bulma: Startseite des Bulma-Kits', 'Startseite des Bulma-Kits'],
        'addon-tiptap-1.jpg' => ['tiptap: Der Editor mit Werkzeugleiste', 'Der Editor mit Werkzeugleiste'],
        'addon-tiptap-2.jpg' => ['tiptap: Inline: die Seite selbst wird zum Editor', 'Inline: die Seite selbst wird zum Editor'],
        'addon-tiptap-3.jpg' => ['tiptap: Toolbar-Builder für Profile', 'Toolbar-Builder für Profile'],
        'addon-image-editor-1.jpg' => ['image_editor: Zuschneiden, Drehen und Anpassen – das Original bleibt', 'Zuschneiden, Drehen und Anpassen – das Original bleibt'],
        'addon-image-editor-2.jpg' => ['image_editor: Bearbeiten direkt im Medienpool', 'Bearbeiten direkt im Medienpool'],
        'addon-video-editor-1.jpg' => ['video_editor: Panel im Medienpool mit Bewertung der Web-Tauglichkeit', 'Panel im Medienpool mit Bewertung der Web-Tauglichkeit'],
        'addon-video-editor-2.jpg' => ['video_editor: Schneiden auf der Zeitleiste', 'Schneiden auf der Zeitleiste'],
        'addon-video-editor-3.jpg' => ['video_editor: Untertitel mit Live-Vorschau', 'Untertitel mit Live-Vorschau'],
        'addon-search-1.jpg' => ['search: Treffer aus Datensätzen mit Art und Datum', 'Treffer aus Datensätzen mit Art und Datum'],
        'addon-search-2.jpg' => ['search: Tippfehler: „elemnte“ findet „Elemente“', 'Tippfehler: „elemnte“ findet „Elemente“'],
        'addon-routes-1.jpg' => ['routes: „SEO & KI“: Hinweise für die Redaktion', '„SEO & KI“: Hinweise für die Redaktion'],
        'addon-routes-2.jpg' => ['routes: Weiterleitungen mit Platzhaltern', 'Weiterleitungen mit Platzhaltern'],
        'addon-routes-3.jpg' => ['routes: Domains und Einstellungen', 'Domains und Einstellungen'],
        'addon-nav-1.jpg' => ['nav: Menü aus nav – das Markup bleibt im Template', 'Menü aus nav – das Markup bleibt im Template'],
        'addon-maps-1.jpg' => ['maps: Karte in den Farben der Website', 'Karte in den Farben der Website'],
        'addon-maps-2.jpg' => ['maps: Eigene Symbole und Legende', 'Eigene Symbole und Legende'],
        'addon-maps-3.jpg' => ['maps: Theme-Editor im Backend', 'Theme-Editor im Backend'],
        'addon-videojs-1.jpg' => ['videojs: Video im Element von fluid plus', 'Video im Element von fluid plus'],
        'addon-videojs-2.jpg' => ['videojs: Gestaltung mit Live-Vorschau', 'Gestaltung mit Live-Vorschau'],
        'addon-videojs-3.jpg' => ['videojs: YouTube erst nach Einwilligung', 'YouTube erst nach Einwilligung'],
        'addon-consent-kit-1.jpg' => ['consent_kit: Der Hinweis – „Alle ablehnen“ gleichwertig', 'Der Hinweis – „Alle ablehnen“ gleichwertig'],
        'addon-consent-kit-2.jpg' => ['consent_kit: Einstellungen je Dienst', 'Einstellungen je Dienst'],
        'addon-glossary-1.jpg' => ['glossary: Erklärung beim Darüberfahren', 'Erklärung beim Darüberfahren'],
        'addon-glossary-2.jpg' => ['glossary: Übersicht A–Z', 'Übersicht A–Z'],
        'addon-glossary-3.jpg' => ['glossary: Begriffe im Backend', 'Begriffe im Backend'],
        'addon-meta-extras-1.jpg' => ['meta_extras: Alternativtext je Sprache und „dekorativ“ im Medienpool', 'Alternativtext je Sprache und „dekorativ“ im Medienpool'],
        'addon-quickbar-1.jpg' => ['quickbar: Befehlspalette mit ⌘K', 'Befehlspalette mit ⌘K'],
        'addon-quickbar-2.jpg' => ['quickbar: Strukturbaum in der Kopfleiste', 'Strukturbaum in der Kopfleiste'],
        'addon-quickbar-3.jpg' => ['quickbar: Live-Suche im Medienpool', 'Live-Suche im Medienpool'],
        'addon-fonts-1.jpg' => ['fonts: Schriften unter System', 'Schriften unter System'],
        'addon-fonts-2.jpg' => ['fonts: Schriftsuche im Style-Editor von fluid', 'Schriftsuche im Style-Editor von fluid'],
        'addon-proxy-1.jpg' => ['proxy: Quellen unter System › Proxy', 'Quellen unter System › Proxy'],
        'addon-pdf-1.jpg' => ['pdf: Beispiel-PDF mit SVG-Karten: Anfahrt zum Dom', 'Beispiel-PDF mit SVG-Karten: Anfahrt zum Dom'],
    ];

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Create even if articles already exist')] bool $force = false,
        #[Option(description: 'Delete all categories, articles and slices first (test installations only!)')] bool $replace = false,
        #[Option(description: 'Content: fluid (sample agency) or redaxo6 (site about REDAXO 6)')] string $set = 'fluid',
        #[Option(description: 'Reset the kit design to its defaults')] bool $resetDesign = false,
        #[Option(description: 'Only append these demo pages (slugs, comma-separated), e.g. daten or redaxo-6,projekt – existing content stays')] string $page = '',
        #[Option(description: 'Only write sample rows into the demo YForm tables (tables are classes in the project)')] bool $yform = false,
        #[Option(description: 'Import the kit demo images into the media pool (existing ones stay)')] bool $media = false,
        #[Option(name: 'media-dir', description: 'Import further files from this folder into the media pool (existing ones stay), e.g. a trailer that is not in the kit')] string $mediaDir = '',
        #[Option(description: 'Set a design preset, e.g. redaxo (with REDAXO logo from the core), kanzlei, handwerk …; on a website with pages only the preset')] string $design = '',
        #[Option(name: 'kit', description: 'Kit that --design applies to (default: the selected one), e.g. native')] string $designKit = '',
        #[Option(description: 'With --page: refill existing pages (their blocks in the start language are replaced, page and URL stay)')] bool $update = false,
        #[Option(name: 'lang', description: 'Create a translation of the existing demo pages (language code, e.g. en; texts from demo-{set}.{code}.php)')] string $translate = '',
    ): int {
        if ($media) {
            $io->note(self::media());
        }
        if ('' !== $mediaDir) {
            if (!is_dir($mediaDir)) {
                $io->error('Folder not found: ' . $mediaDir);

                return Command::FAILURE;
            }
            $io->note(self::media($mediaDir));
        }
        if ($yform) {
            $demo = require self::demoFile($set);
            if (!isset($demo['yform']) || !YFormBridge::available()) {
                $io->error('No YForm tables in this demo, or YForm is missing.');

                return Command::FAILURE;
            }
            $io->success(self::yform($demo['yform']));

            return Command::SUCCESS;
        }
        if ($resetDesign) {
            FluidAddon::instance()->removeConfig('design.' . Kit::active()->key());
            $io->note('Design reset.');
        }
        $sql = Sql::factory();
        if ('' !== $page || '' !== $translate) {
            $force = true;
            $replace = false;
        }
        if ($replace) {
            // Structure has foreign keys (article ↔ category): briefly disable them to empty the test installation
            $sql->setQuery('SET FOREIGN_KEY_CHECKS = 0');
            foreach (['rex_article_slice_history', 'rex_article_slice', 'rex_article_translation', 'rex_category_translation', 'rex_article', 'rex_category'] as $table) {
                $sql->setQuery('DELETE FROM ' . $table);
            }
            $sql->setQuery('SET FOREIGN_KEY_CHECKS = 1');
            Cache::delete();
            $io->note('All content deleted.');
        } elseif (!$force && $sql->getArray('SELECT id FROM rex_article LIMIT 1')) {
            // Website with pages: only set the design preset
            if ('' !== $design) {
                $io->note(self::design($design, $designKit));

                return Command::SUCCESS;
            }
            // only media imported (--media, --media-dir): done, the pages stay
            if ($media || '' !== $mediaDir) {
                return Command::SUCCESS;
            }
            $io->error('Articles already exist. Use --force to create anyway, --replace to delete everything first.');

            return Command::FAILURE;
        }

        // Editing on the website works in the working version (draft → publish)
        Core::setConfig('article_work_version', true);

        $kit = Kit::active();
        $kit->definition();
        // demo pages come with a kit (fluid_plus: kit "NativeCSS") – fluid alone has none
        if (!self::available($set)) {
            $io->error('No demo content: the active kit brings no ' . basename(self::demoFile($set)) . '. Demo pages come with a kit, e.g. "NativeCSS" from klxm/fluid_plus.');

            return Command::FAILURE;
        }
        /** @var array{pages: list<array<string, mixed>>} $demo */
        $demo = require self::demoFile($set);
        $lang = Language::getStartId();
        $ids = [];
        $kept = [];   // existing pages (only moved): do not create blocks
        // Create pages that need an AddOn (e.g. YForm) only if it is available
        $demo['pages'] = array_values(array_filter($demo['pages'], static fn (array $p) => 'yform' !== ($p['requires'] ?? null) || YFormBridge::available()));
        // All pages of the demo (for pages and links that already exist: found by title)
        $all = $demo['pages'];
        if ('' !== $page) {
            $slugs = array_map('trim', explode(',', $page));
            $demo['pages'] = array_values(array_filter($demo['pages'], static fn (array $p) => in_array($p['slug'], $slugs, true)));
            if (count($demo['pages']) !== count($slugs)) {
                $io->error('Not all demo pages found: ' . $page . ' (or a required AddOn is missing).');

                return Command::FAILURE;
            }
        }
        if (isset($demo['yform']) && YFormBridge::available()) {
            $io->note(self::yform($demo['yform']));
        }

        // Page of an earlier run (e.g. parent page when appending with --page): by its title
        // 'renamed_from' => ['Alter Titel']: a renamed page is found by its previous titles (start language) and renamed below
        $existing = static function (string $slug) use ($all): ?int {
            $def = array_find($all, static fn (array $p) => $p['slug'] === $slug);
            if (null === $def) {
                return null;
            }
            foreach ([(string) $def['title'], ...(array) ($def['renamed_from'] ?? [])] as $title) {
                $row = Sql::factory()->getArray('SELECT article_id FROM rex_article_translation WHERE name = ? AND language_id = ? ORDER BY article_id LIMIT 1',
                    [$title, Language::getStartId()]);
                if (isset($row[0])) {
                    return (int) $row[0]['article_id'];
                }
            }

            return null;
        };
        // existing page with a previous title: new name, address from it (the old one redirects automatically)
        $rename = static function (int $id, array $def) use ($lang, $io): void {
            $article = Article::get($id, $lang);
            $title = (string) $def['title'];
            if (null === $article || $article->name === $title) {
                return;
            }
            // like PageSettings::save(): the article name and, for a menu item, the category name
            ArticleHandler::edit($id, $lang, ['name' => $title, 'template' => $article->templateKey]);
            if (null !== Category::get($id, $lang)) {
                CategoryHandler::edit($id, $lang, ['name' => $title]);
            }
            $io->note('"' . $article->name . '" is now called "' . $title . '".');
        };
        if ('' !== $translate) {
            return self::translate($io, $set, $translate, $demo['pages'], $all, $existing, $kit, (array) ($demo['yform'] ?? []));
        }

        // 1. Pages: menu items as categories, all others as articles on the top level
        $prio = 1 + (int) ($sql->getArray('SELECT MAX(priority) AS p FROM rex_category')[0]['p'] ?? 0);
        foreach ($demo['pages'] as $def) {
            $slug = (string) $def['slug'];
            // Start page and pages outside the menu (imprint, privacy): articles on the top level;
            // 'parent' => 'slug': page inside a menu page (e.g. posts of a blog, details under 'post')
            if (!empty($def['is_home']) || empty($def['menu'])) {
                // with --page: reuse an existing page (start page = start article of the website) instead of creating a second one
                $old = '' !== $page ? (!empty($def['is_home']) ? (int) Core::getConfig('start_article_id', 0) : (int) $existing($slug)) : 0;
                if ($old > 0 && null !== Article::get($old, $lang)) {
                    $rename($old, $def);
                    $ids[$slug] = $old;
                    if ($update) {
                        Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$old, $lang]);
                        // posts: excerpt, image, date, author and tags as in the definition as well
                        if (isset($def['post']) && ($art = Article::get($old, $lang))) {
                            $post = (array) $def['post'];
                            PageSettings::save($art, $art->name, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                            self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
                        }
                        $io->note('"' . $def['title'] . '" is refilled.');
                    } else {
                        $kept[$slug] = true;
                    }
                    continue;
                }
                $parent = isset($def['parent']) ? ($ids[(string) $def['parent']] ?? $existing((string) $def['parent'])) : null;
                // Template „fluid“ (FluidTemplate) – styled by the chosen kit
                $ids[$slug] = ArticleHandler::add(['category_id' => $parent, 'priority' => !empty($def['is_home']) ? 1 : 99, 'name' => (string) $def['title'], 'template' => 'fluid'])->id;
                ArticleHandler::changeStatus($ids[$slug], $lang, 1);
                if (isset($def['post']) && ($art = Article::get($ids[$slug], $lang))) {
                    $post = (array) $def['post'];
                    PageSettings::save($art, $art->name, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                    self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
                }
                if (!empty($def['is_home'])) {
                    Core::setConfig('start_article_id', $ids[$slug]);
                    Core::setConfig('notfound_article_id', $ids[$slug]);
                }
                continue;
            }
            // 'parent' => 'slug' on a menu page: subpage in the menu (category in the category)
            $parentCat = isset($def['parent']) ? ($ids[(string) $def['parent']] ?? $existing((string) $def['parent'])) : null;
            // Menu page only exists as a page without menu entry (formerly „aus dem Menü genommen“): turn it back into a menu item
            // instead of creating a second one – content and address stay
            if ('' !== $page && null !== ($old = $existing($slug)) && null === Category::get($old)) {
                ArticleHandler::convertToCategory($old);
                Category::clearInstancePool();
                Category::clearInstanceListPool();
                Article::clearInstancePool();
                Article::clearInstanceListPool();
                $io->note('"' . $def['title'] . '" is back in the menu.');
            }
            // Page already exists (e.g. from an earlier run on the top level): move it to the new place with --page,
            // content stays – with --update the blocks are replaced
            if ('' !== $page && null !== ($old = $existing($slug)) && null !== ($oldCat = Category::get($old))) {
                if (null !== $parentCat && $oldCat->parentId !== $parentCat) {
                    CategoryHandler::move($old, $parentCat);
                    $io->note('"' . $def['title'] . '" moved (existing content stays).');
                }
                $rename($old, $def);
                $ids[$slug] = $old;
                if ($update) {
                    Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$old, $lang]);
                    $io->note('"' . $def['title'] . '" is refilled.');
                } else {
                    $kept[$slug] = true;
                }
                continue;
            }
            $id = CategoryHandler::add(['parent_id' => $parentCat, 'priority' => null !== $parentCat ? 99 : $prio++, 'name' => (string) $def['title'], 'status' => 1])->id;
            $sql->setQuery('UPDATE rex_article_translation SET template = ?, status = 1 WHERE article_id = ?', ['fluid', $id]);
            $ids[$slug] = $id;
            if (!empty($def['blog'])) {
                self::newsArea($id);
            }
        }

        // Subpages in the menu in the order of the demo (pages moved with --page or new ones would otherwise end up last)
        if ('' !== $page) {
            $parents = array_unique(array_filter(array_map(static fn (array $p): ?string => !empty($p['menu']) ? ($p['parent'] ?? null) : null, $demo['pages'])));
            foreach ($parents as $parentSlug) {
                $priority = 1;
                foreach ($all as $p) {
                    if (empty($p['menu']) || ($p['parent'] ?? null) !== $parentSlug) {
                        continue;
                    }
                    $cid = $ids[(string) $p['slug']] ?? $existing((string) $p['slug']);
                    if (null !== $cid && Category::get($cid)) {
                        CategoryHandler::edit($cid, $lang, ['priority' => $priority++]);
                    }
                }
            }
        }

        // 2. Blocks – links to demo pages (/kontakt) become redaxo://ID
        $mapLinks = static function (mixed $v) use (&$mapLinks, $ids, $existing): mixed {
            if (is_array($v)) {
                return array_map($mapLinks, $v);
            }
            if (is_string($v) && preg_match('~^/([a-z0-9-]+)(#[\w-]+)?$~', $v, $m) && null !== ($target = $ids[$m[1]] ?? $existing($m[1]))) {
                return 'redaxo://' . $target . ($m[2] ?? '');
            }
            if (is_string($v) && str_contains($v, 'href="/')) {   // links in texts: follow the page when its address changes
                return (string) preg_replace_callback('~href="/([a-z0-9-]+)(#[\w-]+)?"(?![^>]*data-link)~', static fn (array $m): string => null !== ($target = $ids[$m[1]] ?? $existing($m[1]))
                    ? $m[0] . ' data-link="redaxo://' . $target . ($m[2] ?? '') . '"' : $m[0], $v);
            }

            return $v;
        };
        // Module for the block type: the kit's own module ({kit}.{typ}), else fluid's (the modules belong to no kit)
        $moduleKey = static fn (string $type): ?string => array_find([$type, $kit->key() . '.' . $type, 'fluid.' . $type], static fn (string $k) => null !== BlockModule::classFor($k));
        $count = 0;
        $skipped = [];
        foreach ($demo['pages'] as $def) {
            if (isset($kept[(string) $def['slug']])) {
                continue;
            }
            $articleId = $ids[(string) $def['slug']];
            foreach ($def['blocks'] ?? [] as $block) {
                // ordinary REDAXO module ('native' => module key, 'values' => fields) – only if it exists in the project
                if (isset($block['native'])) {
                    if (!Module::exists((string) $block['native'])) {
                        $skipped[$block['native']] = true;
                        continue;
                    }
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($articleId, $lang, 1, (string) $block['native'], (array) ($block['values'] ?? []), revision: $rev);
                    }
                    ++$count;
                    continue;
                }
                $key = $moduleKey((string) $block['type']);
                if (null === $key) {
                    $skipped[$block['type']] = true;
                    continue;
                }
                // Layout: followed by its column blocks ('children' => [[column, block], …]) as separate slices with tunes.col
                $slices = [[$key, $block['data'] ?? [], $block['tunes'] ?? []]];
                foreach ($block['children'] ?? [] as [$col, $child]) {
                    $slices[] = [$moduleKey((string) $child['type']) ?? 'fluid.' . $child['type'], $child['data'] ?? [], ['col' => $col] + ($child['tunes'] ?? [])];
                }
                foreach ($slices as [$k, $data, $tunes]) {
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($articleId, $lang, 1, $k, BlockModule::store($mapLinks($data), $tunes), revision: $rev);
                    }
                    ++$count;
                }
            }
            ArticleCache::delete($articleId);
        }

        // Website settings of the demo (only empty fields) – links to demo pages become redaxo://ID.
        // A link to a deleted page also counts as empty: a new import creates the pages with new IDs.
        if (isset($demo['settings']) && '' === $page) {
            $site = Settings::all();
            $gone = static fn (mixed $v): bool => is_string($v) && 1 === preg_match('~^redaxo://(\d+)~', $v, $m) && null === Article::get((int) $m[1]);
            foreach ((array) $mapLinks($demo['settings']) as $k => $v) {
                if (!isset($site[$k]) || '' === $site[$k] || [] === $site[$k] || $gone($site[$k])) {
                    $site[$k] = $v;
                }
            }
            FluidAddon::instance()->setConfig(Settings::CONFIG, $site);
        }

        if ('' !== $design) {
            $io->note(self::design($design, $designKit));
        }
        $io->success(sprintf('%d pages with %d blocks created.%s', count($ids) - count($kept), $count, $skipped ? ' Skipped (not ported yet): ' . implode(', ', array_keys($skipped)) : ''));

        return Command::SUCCESS;
    }

    /** Demo content of the chosen kit (or its parent kit): demo.php or demo-redaxo6.php */
    /**
     * Translation of the existing demo pages (--lang=en): create the language if needed, set the title per page and put
     * it online (via the core, so that addresses are created), recreate the blocks of this language – texts from
     * demo-{set}.{code}.php (German → translation). Technical values (variants, links, code, field names …) stay.
     *
     * @param list<array<string, mixed>> $pages
     * @param list<array<string, mixed>> $all
     * @param callable(string): ?int $existing
     * @param array<string, array{rows?: list<array<string, mixed>>}> $yform Sample records: tables with a field „Sprache“ (FluidLanguage) get
     *                                                                    translated entries; existing ones without language the start language
     */
    private static function translate(SymfonyStyle $io, string $set, string $code, array $pages, array $all, callable $existing, Kit $kit, array $yform = []): int
    {
        $file = dirname(self::demoFile($set)) . '/demo-' . ('redaxo6' === $set ? 'redaxo6' : 'fluid') . '.' . $code . '.php';
        if (!is_file($file)) {
            $io->error('No translation: ' . $file);

            return Command::FAILURE;
        }
        /** @var array<string, string> $map */
        $map = require $file;
        $language = array_find(Language::getAll(), static fn (Language $l) => $l->code === $code)
            ?? LanguageHandler::add(['code' => $code, 'name' => 'en' === $code ? 'English' : $code, 'status' => true]);
        $lang = $language->id;
        $skip = ['type', 'variant', 'icon', 'image', 'link', 'button_link', 'button2_link', 'more_link', 'ratio', 'split', 'size', 'lang', 'code', 'file', 'name',
            'title_field', 'image_field', 'text_field', 'sort_field', 'filter_field', 'sort_dir', 'meta_field', 'filter_value', 'mail_to', 'form_name', 'options',
            'module', 'value', 'client', 'place', 'date', 'year', 'background', 'online'];
        $tr = static function (mixed $v, string $key = '') use (&$tr, $map, $skip): mixed {
            if (is_array($v)) {
                $out = [];
                foreach ($v as $k => $x) {
                    $out[$k] = $tr($x, is_string($k) ? $k : $key);
                }

                return $out;
            }

            return is_string($v) && !in_array($key, $skip, true) && isset($map[$v]) ? $map[$v] : $v;
        };
        $ids = [];
        foreach ($all as $p) {
            // Start page: the start article of the website (not by title – it may already be translated)
            $id = !empty($p['is_home']) && ($start = (int) Core::getConfig('start_article_id', 0)) > 0 ? $start : $existing((string) $p['slug']);
            if (null !== $id) {
                $ids[(string) $p['slug']] = $id;
            }
        }
        $mapLinks = static function (mixed $v) use (&$mapLinks, $ids): mixed {
            if (is_array($v)) {
                return array_map($mapLinks, $v);
            }

            if (is_string($v) && str_contains($v, 'href="/')) {
                return (string) preg_replace_callback('~href="/([a-z0-9-]+)(#[\w-]+)?"(?![^>]*data-link)~', static fn (array $m): string => isset($ids[$m[1]])
                    ? $m[0] . ' data-link="redaxo://' . $ids[$m[1]] . ($m[2] ?? '') . '"' : $m[0], $v);
            }

            return is_string($v) && preg_match('~^/([a-z0-9-]+)(#[\w-]+)?$~', $v, $m) && isset($ids[$m[1]]) ? 'redaxo://' . $ids[$m[1]] . ($m[2] ?? '') : $v;
        };
        $moduleKey = static fn (string $type): ?string => array_find([$type, $kit->key() . '.' . $type, 'fluid.' . $type], static fn (string $k) => null !== BlockModule::classFor($k));
        $pagesDone = 0;
        $count = 0;
        foreach ($pages as $def) {
            $id = $ids[(string) $def['slug']] ?? null;
            if (null === $id) {
                $io->note('Page "' . $def['title'] . '" does not exist – skipped.');
                continue;
            }
            $title = $map[(string) $def['title']] ?? (string) $def['title'];
            // article name and, for a menu item, the category name (otherwise <title> keeps the start language's name)
            $art = Article::get($id, $lang);
            ArticleHandler::edit($id, $lang, ['name' => $title, 'template' => $art?->templateKey ?? 'fluid']);
            if (Category::get($id, $lang)) {
                CategoryHandler::edit($id, $lang, ['name' => $title]);
                CategoryHandler::changeStatus($id, $lang, 1);
            } else {
                ArticleHandler::changeStatus($id, $lang, 1);
            }
            // Address from the translated title (otherwise the German part the language took over on creation would remain)
            // replace existing blocks of this language (both versions)
            Sql::factory()->setQuery('DELETE FROM rex_article_slice WHERE article_id = ? AND language_id = ?', [$id, $lang]);
            foreach ($def['blocks'] ?? [] as $block) {
                if (isset($block['native'])) {
                    if (Module::exists((string) $block['native'])) {
                        foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                            ContentHandler::addSlice($id, $lang, 1, (string) $block['native'], (array) $tr((array) ($block['values'] ?? [])), revision: $rev);
                        }
                        ++$count;
                    }
                    continue;
                }
                $key = $moduleKey((string) $block['type']);
                if (null === $key) {
                    continue;
                }
                $slices = [[$key, $block['data'] ?? [], $block['tunes'] ?? []]];
                foreach ($block['children'] ?? [] as [$col, $child]) {
                    $slices[] = [$moduleKey((string) $child['type']) ?? 'fluid.' . $child['type'], $child['data'] ?? [], ['col' => $col] + ($child['tunes'] ?? [])];
                }
                foreach ($slices as [$k, $data, $tunes]) {
                    foreach (array_unique([ArticleRevision::LIVE, FluidAddon::revision()]) as $rev) {
                        ContentHandler::addSlice($id, $lang, 1, $k, BlockModule::store($mapLinks($tr($data)), $tunes), revision: $rev);
                    }
                    ++$count;
                }
            }
            if (isset($def['post']) && ($art = Article::get($id, $lang))) {
                $post = (array) $tr($def['post']);
                PageSettings::save($art, $title, true, (string) ($post['excerpt'] ?? ''), (string) ($post['image'] ?? ''), false);
                self::newsMeta($art, (string) ($post['date'] ?? date('Y-m-d')), (string) ($post['author'] ?? ''), (string) ($post['tags'] ?? ''));
            }
            ArticleCache::delete($id);
            ++$pagesDone;
        }
        // Sample records (YForm): create entries in the language
        $notes = [];
        if ([] !== $yform && YFormBridge::available()) {
            $startCode = Language::get(Language::getStartId())?->code ?? '';
            foreach ($yform as $name => $t) {
                $table = Tables::find((string) $name);
                $langField = $table ? array_find($table->getFields(), static fn ($f) => $f instanceof FluidLanguage) : null;
                if (!$table || !$langField || [] === ($t['rows'] ?? [])) {
                    continue;
                }
                $col = $langField->name;
                // existing entries without language belong to the start language (otherwise they would appear in every language)
                Sql::factory()->setQuery('UPDATE `' . $table->name . '` SET `' . $col . '` = ? WHERE `' . $col . '` = \'\' OR `' . $col . '` IS NULL', [$startCode]);
                if ($table::query()->where($col, $code)->exists()) {
                    continue;
                }
                foreach ($t['rows'] as $row) {
                    $rec = $table->newRecord();
                    foreach ((array) $tr($row) as $k => $v) {
                        $rec->set((string) $k, $table->getField((string) $k) instanceof Date && is_string($v) ? new DateTimeImmutable($v) : $v);
                    }
                    $rec->set($col, $code);
                    $rec->save();
                }
                $notes[] = count($t['rows']) . ' in ' . $name;
            }
        }

        Cache::delete();
        $io->success(sprintf('%s: %d pages with %d blocks translated.%s', $language->name, $pagesDone, $count, $notes ? ' Records: ' . implode(', ', $notes) . '.' : ''));

        return Command::SUCCESS;
    }

    /** Whether the active kit (or the default kit) brings demo content – false with fluid alone (no kit) */
    public static function available(string $set = 'redaxo6'): bool
    {
        return is_file(self::demoFile($set));
    }

    private static function demoFile(string $set): string
    {
        $name = 'redaxo6' === $set ? 'demo-redaxo6.php' : 'demo.php';

        return Kit::active()->file($name) ?? Kit::get(Kit::DEFAULT)?->path($name) ?? $name;
    }

    /** Folder with demo images: demo/media of the chosen kit or its parent kit */
    private static function demoMediaDir(): string
    {
        foreach (Kit::active()->lineage() as $kit) {
            if (is_dir($kit->path('demo/media'))) {
                return $kit->path('demo/media');
            }
        }

        return '';
    }

    /** Demo images (demo/media of the kit or another folder) into the media pool – only missing ones */
    private static function media(?string $dir = null): string
    {
        $dir ??= self::demoMediaDir();
        $added = [];
        foreach (glob($dir . '/*') ?: [] as $file) {
            $name = basename($file);
            if ($existing = Media::get($name)) {
                // existing demo images: add missing alt text (meta_extras)
                $alt = self::MEDIA_TEXTS[$name][1] ?? '';
                if ('' !== $alt && class_exists(Alt::class)) {
                    foreach (Language::getAllIds() as $languageId) {
                        if (null === Alt::of($name, $languageId) && !Alt::isDecorative($existing)) {
                            MediaHandler::edit($name, $languageId, [], ['alt' => $alt]);
                        }
                    }
                }
                continue;
            }
            $tmp = self::tmpFile($name);
            copy($file, $tmp);
            [$title, $alt] = self::MEDIA_TEXTS[$name] ?? [pathinfo($name, PATHINFO_FILENAME), ''];
            // Alt text (meta_extras, per language – all languages get the text) for screen readers and img()/picture()
            $res = MediaHandler::add(['category_id' => null, 'title' => $title, 'file' => new File($tmp)], '' !== $alt && class_exists(Alt::class) ? ['alt' => $alt] : [], subindexing: false);
            @unlink($tmp);
            Media::clearInstances($name);   // forget „not present“ from the check above
            $added[] = $name;
        }

        return $added ? 'Media pool: ' . implode(', ', $added) : 'Media pool: demo images already present.';
    }

    /** Set the design preset; „redaxo“ additionally with the REDAXO logo from the core (grey and white) if no logo is set yet */
    private static function design(string $preset, string $kitKey = ''): string
    {
        $kit = '' !== $kitKey ? Kit::get($kitKey) : Kit::active();
        if (null === $kit) {
            return 'Kit "' . $kitKey . '" does not exist (' . implode(', ', array_keys(Kit::all())) . ').';
        }
        $presets = (array) ($kit->design()->def()['presets'] ?? []);
        if (!isset($presets[$preset])) {
            return 'Design preset "' . $preset . '" does not exist (' . implode(', ', array_keys($presets)) . ').';
        }
        $kit->design()->save((array) $presets[$preset]['values']);
        $msg = 'Design preset "' . $presets[$preset]['label'] . '" set.';
        // directly from the configuration (Settings::all() buffers the state before the demo's settings)
        $site = (array) FluidAddon::instance()->getConfig(Settings::CONFIG, []);
        $logo = Path::core('assets/redaxo-logo.svg');
        if ('redaxo' === $preset && '' === (string) ($site['logo'] ?? '') && is_file($logo)) {
            $svg = (string) file_get_contents($logo);
            foreach (['redaxo-logo.svg' => $svg, 'redaxo-logo-weiss.svg' => preg_replace('~fill="#[0-9A-Fa-f]{6}"~', 'fill="#FFFFFF"', $svg)] as $name => $content) {
                if (!Media::get($name)) {
                    $tmp = self::tmpFile($name);
                    file_put_contents($tmp, $content);
                    MediaHandler::add(['category_id' => null, 'title' => 'REDAXO-Logo', 'file' => new File($tmp)], subindexing: false);
                    @unlink($tmp);
                    Media::clearInstances($name);
                }
            }
            $site['logo'] = 'redaxo-logo.svg';
            $site['logo_dark'] = 'redaxo-logo-weiss.svg';
            FluidAddon::instance()->setConfig(Settings::CONFIG, $site);
            $msg .= ' Logo: REDAXO.';
        }

        return $msg;
    }

    /**
     * Sample rows into the demo's YForm tables (only empty tables). The tables themselves are classes in the project
     * (#[AsTable], template: vendor/klxm/fluid/examples/yform) – YForm creates them on `console migrate`.
     *
     * @param array<string, array{rows: list<array<string, mixed>>}> $tables
     */
    private static function yform(array $tables): string
    {
        $out = [];
        foreach ($tables as $name => $t) {
            $table = Tables::find($name);
            if (!$table) {
                $out[] = $name . ' missing – copy the class from examples/yform into the project and run `console migrate`';
                continue;
            }
            if ([] === ($t['rows'] ?? []) || $table::query()->exists()) {
                continue;
            }
            foreach ($t['rows'] as $row) {
                $rec = $table->newRecord();
                foreach ($row as $k => $v) {
                    $rec->set($k, $table->getField($k) instanceof Date && is_string($v) ? new DateTimeImmutable($v) : $v);
                }
                $rec->save();
            }
            $out[] = count($t['rows']) . ' sample rows in ' . $name;
        }

        return $out ? 'YForm: ' . implode(', ', $out) : 'YForm: sample data already present.';
    }

    /** Temporary file with the name of the file in the media pool (the media pool takes over the file name) */
    private static function tmpFile(string $name): string
    {
        $dir = Path::cache('fluid-demo');
        if (!is_dir($dir)) {
            mkdir($dir, 0o775, true);
        }

        return $dir . '/' . $name;
    }

    /** News of fluid_plus (demo sets with posts); without fluid_plus the posts stay normal pages */
    private static function newsMeta(\Redaxo\Core\Content\Article $art, string $date, string $author, string $tags): void
    {
        $news = 'Klxm\\FluidPlus\\News\\News';
        if (class_exists($news)) {
            $news::saveMeta($art, $date, $author, $tags);
        }
    }

    private static function newsArea(int $id): void
    {
        $news = 'Klxm\\FluidPlus\\News\\News';
        if (class_exists($news)) {
            $news::setArea($id, true);
        }
    }
}
