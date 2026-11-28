<?php

namespace Klxm\Fluid\Field;

use Attribute;

/**
 * Puts the field – or, next to a core `#[Fieldset]`, the whole group – into the „Darstellung“ tab of the sidebar,
 * next to the display (variant) of the block. Without it a field belongs to „Inhalt“. A marker like the core's
 * `#[Translated]`:
 *
 * ```php
 * #[Choice(label: 'Spalten', choices: ['2' => '2', '3' => '3'])]
 * #[Design]
 * public string $cols = '3';
 * ```
 *
 * The tabs appear only on the website and only when there is more than one; in the backend the fields stay one list.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Design {}
