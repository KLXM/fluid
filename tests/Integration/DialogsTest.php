<?php

namespace Klxm\Fluid\Tests\Integration;

use Klxm\Fluid\Extension\AsFluidDialog;
use Klxm\Fluid\Extension\Dialogs;
use Klxm\Fluid\Form\Picker;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Core;
use Redaxo\Core\Security\User;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function array_column;
use function array_map;
use function class_exists;

/** Dialogs of other addons (#[AsFluidDialog]): reading, contract, offer per user and target, buttons in media fields */
final class DialogsTest extends TestCase
{
    protected function setUp(): void
    {
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        Core::setRequest($request);
        Dialogs::reset();
    }

    protected function tearDown(): void
    {
        Core::setRequest(null);
    }

    public function testRegisteredDialogsKeepTheContract(): void
    {
        Dialogs::all();

        self::assertSame([], Dialogs::$problems);
        foreach (Dialogs::all() as $attribute) {
            self::assertInstanceOf(AsFluidDialog::class, $attribute);
            self::assertNotSame('', $attribute->key);
        }
    }

    public function testNoDialogsWithoutUser(): void
    {
        self::assertSame([], Dialogs::forUser(null));
    }

    public function testImageAndVideoEditorAreOfferedToAdmins(): void
    {
        $admin = $this->admin();
        $keys = array_column(Dialogs::forUser($admin), 'key');
        if (class_exists(\Klxm\FluidPlus\Dialog\ImageEditorDialog::class)) {
            self::assertContains('image_editor', $keys);
            self::assertSame(['image_editor'], array_column(Dialogs::forUser($admin, 'image'), 'key'));
        }
        if (class_exists(\Klxm\FluidPlus\Dialog\VideoEditorDialog::class)) {
            self::assertContains('video_editor', $keys);
            self::assertNotContains('video_editor', array_column(Dialogs::forUser($admin, 'image'), 'key'));
        }
        self::assertSame([], Dialogs::$problems);
    }

    public function testMediaFieldGetsButtonsWithoutRatioActions(): void
    {
        $group = new ReflectionMethod(Picker::class, 'group');
        $dialogs = [['key' => 'demo', 'targets' => ['image'], 'config' => ['script' => 'x.js', 'actions' => [
            ['key' => 'edit', 'label' => 'Bearbeiten', 'icon' => 'fa-solid fa-pen'],
            ['key' => 'crop', 'label' => 'Ausschnitt', 'needs' => 'ratio'],
        ]]]];

        foreach ([true, false] as $backend) {
            $html = (string) $group->invoke(null, $backend, '<input>', 'Wählen', 'rex-icon-open-mediapool', 'Wählen', $dialogs);
            self::assertStringContainsString('data-fluid-dialog="demo" data-fluid-action="edit" data-fluid-target="image"', $html);
            self::assertStringNotContainsString('data-fluid-action="crop"', $html);
        }
    }

    private function admin(): User
    {
        foreach (array_map(static fn (array $r) => User::get((int) $r['id']), \Redaxo\Core\Database\Sql::factory()->getArray('SELECT id FROM rex_user WHERE admin = 1 AND status = 1 LIMIT 1')) as $user) {
            if (null !== $user) {
                return $user;
            }
        }
        self::markTestSkipped('No active admin in this installation.');
    }
}
