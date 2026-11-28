<?php

namespace Klxm\Fluid\Tests\Unit;

use Klxm\Fluid\Field\BlockSchema;
use Klxm\Fluid\Field\Design;
use Klxm\Fluid\Field\VisibleIf;
use PHPUnit\Framework\TestCase;
use Redaxo\Core\Form\Field\Checkbox;
use Redaxo\Core\Form\Field\Choice;
use Redaxo\Core\Form\Field\Text;
use Redaxo\Core\Form\Fieldset;

/** Gliederung (#[Fieldset], #[Design]) und Bedingungen (#[VisibleIf]) im Feldschema */
final class BlockSchemaTest extends TestCase
{
    public function testGroupsTabsAndConditions(): void
    {
        $fields = array_column(BlockSchema::fields(SchemaFixture::class), null, 'name');

        self::assertArrayNotHasKey('group', $fields['kind']);
        self::assertSame([['field' => 'kind', 'is' => ['video']]], $fields['video']['visible_if']);
        self::assertSame('Button', $fields['button_label']['group']);
        self::assertSame($fields['button_label']['group_id'], $fields['button_link']['group_id']);
        self::assertSame([['field' => 'button_label', 'filled' => true]], $fields['button_link']['visible_if']);
        self::assertSame([['field' => 'kind', 'not' => ['image', 'video']], ['field' => 'shadow', 'filled' => false]], $fields['note']['visible_if']);
        self::assertSame('Gestaltung', $fields['align']['group']);
        self::assertSame('design', $fields['align']['tab']);
        self::assertSame('design', $fields['shadow']['tab'], 'the group carries #[Design] for all its fields');
        self::assertArrayNotHasKey('tab', $fields['button_link']);
        self::assertArrayNotHasKey('group', $fields['last'], 'a fieldset without legend ends the group');
    }
}

/** @internal */
final class SchemaFixture
{
    #[Choice('Medium', choices: ['image' => 'Bild', 'video' => 'Video', 'none' => 'Nichts'])]
    public string $kind = 'image';

    #[Text('Video')]
    #[VisibleIf('kind', is: 'video')]
    public string $video = '';

    #[Fieldset('Button')]
    #[Text('Button-Text')]
    public string $buttonLabel = '';

    #[Text('Button-Link')]
    #[VisibleIf('button_label')]
    public string $buttonLink = '';

    #[Text('Hinweis')]
    #[VisibleIf('kind', not: ['image', 'video'])]
    #[VisibleIf('shadow', filled: false)]
    public string $note = '';

    #[Fieldset('Gestaltung')]
    #[Design]
    #[Choice('Ausrichtung', choices: ['left' => 'Links'])]
    public string $align = 'left';

    #[Checkbox('Schatten')]
    public bool $shadow = false;

    #[Fieldset]
    #[Text('Zuletzt')]
    public string $last = '';
}
