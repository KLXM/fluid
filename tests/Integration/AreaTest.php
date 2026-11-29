<?php

namespace Klxm\Fluid\Tests\Integration;

use Klxm\Fluid\Area;
use Klxm\Fluid\FluidAddon;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Content\Article;
use Redaxo\Core\Content\Category;

/**
 * Own style for a page or category (Area): which entry applies, saving and removing.
 * Works on the first category with a sub page; restores the configuration "areas" afterwards.
 */
final class AreaTest extends TestCase
{
    private mixed $before = null;
    private ?Article $start = null;
    private ?Article $child = null;

    protected function setUp(): void
    {
        $this->before = FluidAddon::instance()->getConfig('areas');
        foreach (Category::getRootCategories() as $cat) {
            foreach ($cat->getChildren() as $sub) {
                $this->start = $cat->getStartArticle();
                $this->child = $sub->getStartArticle();
                break 2;
            }
        }
        if (null === $this->child) {
            self::markTestSkipped('No category with a sub category.');
        }
        FluidAddon::instance()->setConfig('areas', []);
        Area::reset();
        Area::use(null);
    }

    protected function tearDown(): void
    {
        null === $this->before ? FluidAddon::instance()->removeConfig('areas') : FluidAddon::instance()->setConfig('areas', $this->before);
        Area::reset();
        Area::use(null);
    }

    public function testNothingStoredMeansWebsite(): void
    {
        self::assertNull(Area::for($this->child));
        self::assertNull(Area::design('native', $this->child));
    }

    public function testAreaWithSubAppliesToPagesBelow(): void
    {
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], true);

        self::assertSame($this->start->id, Area::for($this->start)['id'] ?? null);
        self::assertSame($this->start->id, Area::for($this->child)['id'] ?? null);
        self::assertSame(['accent' => '#2563EB'], Area::design('native', $this->child)['values'] ?? null);
        self::assertNull(Area::design('other', $this->child));
    }

    public function testPageAloneDoesNotInherit(): void
    {
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], false);

        self::assertSame($this->start->id, Area::for($this->start)['id'] ?? null);
        self::assertNull(Area::for($this->child));
    }

    public function testNearestEntryWins(): void
    {
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], true);
        Area::save($this->child->id, 'native', ['accent' => '#16A34A'], false);

        self::assertSame($this->child->id, Area::for($this->child)['id'] ?? null);
        self::assertSame('#16A34A', Area::design('native', $this->child)['values']['accent'] ?? null);
    }

    public function testEmptyEntryIsRemoved(): void
    {
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], true);
        Area::save($this->start->id, 'native', [], true, '', '');

        self::assertNull(Area::get($this->start->id));
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], true);
        Area::remove($this->start->id);
        self::assertSame([], Area::all());
    }

    public function testUnknownLogoIsDropped(): void
    {
        Area::save($this->start->id, 'native', ['accent' => '#2563EB'], true, 'gibt-es-nicht.svg');

        self::assertNull(Area::logo(false, $this->child));
    }

    public function testScopesOfASubPage(): void
    {
        $scopes = Area::scopes($this->child);

        self::assertSame($this->child->id, $scopes['page']['id']);
        self::assertSame($this->start->id, $scopes['area']['id']);
    }

    public function testEditorScopesShowTheOwnValues(): void
    {
        $kit = \Klxm\Fluid\Kit::get('native') ?? \Klxm\Fluid\Kit::active();
        $design = $kit->design();
        Area::save($this->start->id, $kit->key(), ['accent' => '#2563EB'], true);
        Area::use($this->child);

        $schema = $design->schema($this->child);
        $byKey = array_column($schema['scopes'], null, 'key');
        self::assertSame('area', $schema['scope']);
        self::assertSame('#2563EB', $byKey['area']['values']['accent'] ?? null);
        self::assertNull($byKey['page']['values']);
        self::assertSame('#2563EB', $design->values()['accent']);
        self::assertNotSame($design->values(), $design->siteValues());

        // start article of the main category: page and area are one entry, 'sub' decides
        $schema = $design->schema($this->start);
        $byKey = array_column($schema['scopes'], null, 'key');
        self::assertSame('area', $schema['scope']);
        self::assertNull($byKey['page']['values']);
    }
}
