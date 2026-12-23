<?php

namespace Klxm\Fluid\Console;

use Klxm\Fluid\Address;
use Klxm\Fluid\Data\Detail;
use Override;
use Redaxo\Core\Cache\Cache;
use Redaxo\Core\Console\AbstractCommand;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\ArticleCache;
use Redaxo\Core\Database\Sql;
use Redaxo\Core\Database\Table;
use Redaxo\Core\Language\Language;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Yakamara\YRewrite\YRewrite;

use function count;
use function parse_url;
use function preg_match;
use function rtrim;
use function sprintf;
use function trim;

use const PHP_URL_PATH;

/**
 * Takes over the data of klxm/routes (tables rex_routes_*, they stay unchanged): domain with hidden start language, SEO
 * values, redirects, old addresses → yrewrite. Can run several times.
 *
 * @internal
 */
#[AsCommand('fluid:import:routes', 'Takes over domain, SEO values, redirects and old addresses of klxm/routes into yrewrite')]
final class YRewriteImportCommand extends AbstractCommand
{
    #[Override]
    protected function configure(): void
    {
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED, 'Host of the website, e.g. www.example.org (default: primary domain of routes)');
        $this->addOption('show-start-language', null, InputOption::VALUE_NONE, 'Keep the prefix of the start language (/de/)');
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report');
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!Address::yrewrite()) {
            $io->error('yrewrite is not installed.');

            return 1;
        }
        if (!Table::get('rex_routes_path')->exists()) {
            $io->error('No tables of klxm/routes.');

            return 1;
        }
        $dry = (bool) $input->getOption('dry-run');
        $sql = Sql::factory();

        // ----- domain
        $host = trim((string) $input->getOption('domain'));
        if ('' === $host) {
            $row = $sql->getArray("SELECT host FROM rex_routes_domain WHERE site = 'main' AND role = 'primary' ORDER BY id LIMIT 1");
            $host = (string) ($row[0]['host'] ?? '');
        }
        if ('' === $host) {
            $io->error('routes has no primary domain – give it with --domain=www.example.org');

            return 1;
        }
        $languages = Language::getAllIds();
        $hidden = !$input->getOption('show-start-language');
        $existing = $sql->getArray('SELECT id FROM rex_yrewrite_domain WHERE domain = ?', [$host]);
        $domainId = (int) ($existing[0]['id'] ?? 0);
        if (0 === $domainId && !$dry) {
            $sql->setQuery('INSERT INTO rex_yrewrite_domain (domain, mount_id, start_id, notfound_id, clangs, clang_start, clang_start_auto, clang_start_hidden, robots, title_scheme, description, auto_redirect, auto_redirect_days)
                VALUES (?, 0, ?, ?, ?, ?, "", ?, ?, "%T", "", "|1|", 0)', [$host, Article::getSiteStartArticleId(), Article::getNotfoundArticleId(),
                '|' . implode('|', $languages) . '|', Language::getStartId(), $hidden ? '|1|' : '', "User-agent: *\nDisallow:"]);
            $domainId = (int) $sql->getLastId();
        }
        $io->writeln(sprintf('Domain %s: %s, start language %s', $host, [] === $existing ? 'created' : 'exists', $hidden ? 'without prefix' : 'with prefix'));

        // ----- SEO values: yrewrite keeps them per language version (rex_article_translation)
        $seo = 0;
        foreach ($sql->getArray('SELECT * FROM rex_routes_page') as $row) {
            $id = (int) $row['article_id'];
            $lang = (int) $row['language_id'];
            $now = $sql->getArray('SELECT yrewrite_title, yrewrite_description, yrewrite_image, yrewrite_canonical_url, yrewrite_index FROM rex_article_translation WHERE article_id = ? AND language_id = ?', [$id, $lang]);
            $values = array_filter([
                'yrewrite_title' => (string) $row['title'], 'yrewrite_description' => (string) $row['description'], 'yrewrite_image' => (string) $row['image'],
                'yrewrite_canonical_url' => str_starts_with((string) $row['canonical'], 'http') ? (string) $row['canonical'] : '',
                'yrewrite_index' => 1 === (int) $row['noindex'] ? (1 === (int) $row['nofollow'] ? -1 : 2) : 0,
            ], static fn (mixed $v, string $k): bool => '' !== $v && 0 !== $v && '' === trim((string) ($now[0][$k] ?? ''), '0'), ARRAY_FILTER_USE_BOTH);
            if ([] !== $now && [] !== $values) {
                ++$seo;
                if (!$dry) {
                    $sql->setTable('rex_article_translation')->setWhere(['article_id' => $id, 'language_id' => $lang])->setValues($values)->update();
                    ArticleCache::delete($id);
                }
            }
        }
        $io->writeln($seo . ' pages with SEO values');
        if ($dry) {
            $io->writeln(count($sql->getArray('SELECT 1 FROM rex_routes_redirect WHERE active = 1')) . ' redirects, addresses are compared after the domain exists');

            return 0;
        }

        // addresses of yrewrite with the new domain
        Cache::delete();
        YRewrite::generateConfig();
        YRewrite::deleteCache();
        YRewrite::init();

        // ----- old addresses and redirects → forwards
        $startLanguage = Language::getStartId();
        $forwards = $same = 0;
        $skipped = [];
        foreach ($sql->getArray("SELECT * FROM rex_routes_path WHERE site = 'main'") as $row) {
            $id = (int) $row['article_id'];
            $lang = (int) $row['language_id'];
            if (null === Article::get($id, $lang)) {
                continue;
            }
            $old = ($lang === $startLanguage ? '' : Language::require($lang)->code . '/') . $row['path'];
            $new = trim((string) parse_url(Address::canonical($id, $lang), PHP_URL_PATH), '/');
            if (trim($old, '/') === $new) {
                ++$same;
            } elseif (self::forward($domainId, trim($old, '/'), $id, $lang, '')) {
                ++$forwards;
            }
        }
        // records and feeds had addresses below their page
        foreach ($sql->getArray("SELECT * FROM rex_routes_path WHERE site = 'main'") as $row) {
            $id = (int) $row['article_id'];
            $lang = (int) $row['language_id'];
            $old = trim(($lang === $startLanguage ? '' : Language::require($lang)->code . '/') . $row['path'], '/');
            if (null === Article::get($id, $lang)) {
                continue;
            }
            $config = Detail::config($id, $lang);
            $page = Address::url($id, $lang);
            foreach (null !== $config ? Detail::entries($config) : [] as [$entry, $title]) {
                $slug = Address::slugify($title);
                $forwards += self::forward($domainId, ltrim($old . '/' . ('' !== $slug ? substr($slug, 0, 80) . '-' : '') . $entry, '/'), 0, 0, Detail::url($page, $title, $entry, $config)) ? 1 : 0;
            }
            $forwards += self::forward($domainId, ltrim($old . '/feed.xml', '/'), 0, 0, $page . (str_contains($page, '?') ? '&' : '?') . 'feed=rss') ? 1 : 0;
        }
        // with klxm/routes installed the rules simply stay there; those of the former main website apply to all domains
        $sql->setQuery("UPDATE rex_routes_redirect SET site = '' WHERE site = 'main'");
        foreach (class_exists(\Klxm\Routes\Redirects::class) ? [] : $sql->getArray("SELECT * FROM rex_routes_redirect WHERE active = 1 AND (expires IS NULL OR expires > NOW()) AND site IN ('', 'main')") as $row) {
            $source = trim((string) $row['source'], '/');
            $target = (string) $row['target'];
            if (1 === (int) $row['wildcard'] || 410 === (int) $row['code'] || '' === $source) {
                $skipped[] = $row['source'] . (410 === (int) $row['code'] ? ' (410)' : ' (wildcard)');
            } elseif (1 === preg_match('~^redaxo://(\d+)(?:@(\d+))?~', $target, $m)) {
                $lang = (int) ($m[2] ?? 0) ?: self::language($source);
                if (null !== Article::get((int) $m[1], $lang) && self::forward($domainId, $source, (int) $m[1], $lang, '')) {
                    ++$forwards;
                }
            } elseif (1 === preg_match('~^(https?://|/)~', $target)) {
                $forwards += self::forward($domainId, $source, 0, 0, Address::absolute($target)) ? 1 : 0;
            } else {
                $skipped[] = $row['source'] . ' → ' . $target;
            }
        }
        YRewrite::deleteCache();
        $io->writeln($same . ' addresses unchanged, ' . $forwards . ' forwards added');
        if ([] !== $skipped) {
            $io->warning("Not possible in yrewrite, please check:\n" . implode("\n", $skipped));
        }
        $io->success('Done. The tables of routes are unchanged.');

        return 0;
    }

    private static function forward(int $domainId, string $url, int $article, int $language, string $extern): bool
    {
        $sql = Sql::factory();
        if ('' === $url || [] !== $sql->getArray('SELECT id FROM rex_yrewrite_forward WHERE domain_id = ? AND url = ?', [$domainId, $url])
            || null !== Address::find($url)) {   // a page lives there: no forward
            return false;
        }
        if ($article > 2147483647) {   // column article_id of yrewrite is a signed int
            $extern = Address::url($article, $language);
            [$article, $language] = [0, 0];
        }
        $sql->setTable('rex_yrewrite_forward')->setValues(['domain_id' => $domainId, 'status' => 1, 'url' => $url, 'type' => '' !== $extern ? 'extern' : 'article',
            'article_id' => $article, 'clang' => $language, 'extern' => $extern, 'media' => '', 'movetype' => '301'])->insert();

        return true;
    }

    /** Language of an old address from its prefix */
    private static function language(string $path): int
    {
        foreach (Language::getAll() as $l) {
            if ($l->id !== Language::getStartId() && ($path === $l->code || str_starts_with($path, $l->code . '/'))) {
                return $l->id;
            }
        }

        return Language::getStartId();
    }
}
