<?php

namespace Klxm\Fluid;

use Redaxo\Core\Filesystem\File;
use Redaxo\Core\Filesystem\Path;

use function is_file;

/**
 * Pretty addresses on Apache: the project's public/.htaccess must pass requests without a file to index.php.
 * The REDAXO 6 project template ships a .htaccess without rewrite rules – then only the start page works and every
 * subpage returns 404. Without a .htaccess (nginx, other servers) nothing can be checked here.
 */
final class Rewrite
{
    /** .htaccess in the document root exists, but has no rewrite rule */
    public static function missing(): bool
    {
        $file = Path::frontend('.htaccess');

        return is_file($file) && !str_contains((string) File::get($file), 'RewriteRule');
    }

    /** The .htaccess of yrewrite (sitemap.xml, robots.txt, media manager, pretty addresses) – null without yrewrite */
    public static function yrewriteHtaccess(): ?string
    {
        $file = Path::addon('yrewrite', 'setup/.htaccess');

        return is_file($file) ? $file : null;
    }

    /** Sets the .htaccess of yrewrite (like YRewrite → Setup); the previous file is kept as .htaccess.bak */
    public static function setYrewriteHtaccess(): bool
    {
        $source = self::yrewriteHtaccess();
        if (null === $source) {
            return false;
        }
        $target = Path::frontend('.htaccess');
        if (is_file($target)) {
            File::copy($target, $target . '.bak');
        }

        return File::copy($source, $target);
    }
}
