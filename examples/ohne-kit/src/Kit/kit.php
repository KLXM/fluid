<?php

// What the style editor may change – each value becomes a CSS variable that public/css/site.css uses.
return [
    'design' => [
        'groups' => [
            ['id' => 'farben', 'label' => 'Farben', 'tokens' => [
                ['name' => 'accent', 'label' => 'Akzent', 'type' => 'color', 'var' => '--accent', 'default' => '#2f6b3b',
                    'contrast' => ['with' => 'surface', 'min' => 4.5]],
                ['name' => 'ink', 'label' => 'Überschriften', 'type' => 'color', 'var' => '--ink', 'default' => '#1f2a1f'],
                ['name' => 'text', 'label' => 'Text', 'type' => 'color', 'var' => '--text', 'default' => '#3d4a3d',
                    'contrast' => ['with' => 'paper', 'min' => 4.5]],
                ['name' => 'paper', 'label' => 'Hintergrund', 'type' => 'color', 'var' => '--paper', 'default' => '#f4f1ea'],
                ['name' => 'surface', 'label' => 'Flächen', 'type' => 'color', 'var' => '--surface', 'default' => '#ffffff'],
            ]],
            ['id' => 'form', 'label' => 'Form', 'tokens' => [
                ['name' => 'radius', 'label' => 'Ecken', 'type' => 'range', 'var' => '--radius', 'unit' => 'px', 'min' => 0, 'max' => 32, 'step' => 2, 'default' => 14],
            ]],
        ],
    ],
];
