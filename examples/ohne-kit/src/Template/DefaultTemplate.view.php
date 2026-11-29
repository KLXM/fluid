<?php

use Klxm\Fluid\KitHead;
use Redaxo\Core\Content\ArticleContent;
use Redaxo\Core\Content\Category;

use function Redaxo\Core\View\escape;

return static function (ArticleContent $content): void { ?>
    <!DOCTYPE html>
    <html lang="de" <?= KitHead::htmlAttributes() ?>>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <link rel="stylesheet" href="/css/site.css">
        <?= KitHead::render() ?>
    </head>
    <body>
        <header class="site-head">
            <a class="site-name" href="/">Gärtnerei Musterstadt</a>
            <nav>
                <?php foreach (Category::getRootCategories(true) as $category): ?>
                    <a href="<?= escape($category->getUrl()) ?>"><?= escape($category->name) ?></a>
                <?php endforeach ?>
            </nav>
        </header>
        <main id="main">
            <?= $content->renderContent() ?>
        </main>
        <footer class="site-foot">Gärtnerei Musterstadt · Gartenweg 1 · 12345 Musterstadt</footer>
    </body>
    </html>
<?php };
