<?php

declare(strict_types=1);

/**
 * OKG: words swapped in every text the game shows (through the translator),
 * so modules written for a forest read as the O1 plant.
 *
 * Whole words only, case as written, longest first. Addresses such as
 * forest.php and setting names such as forestchance are never touched.
 * Add lines to re-theme more ("village" => "...").
 */

return [
    'the forest floor' => 'the plant floor',
    'the forest paths' => 'the corridors',
    'the forest path' => 'the corridor',
    'the Forest' => 'O1',
    'The Forest' => 'O1',
    'the forest' => 'O1',
    'The forest' => 'O1',
    'a forest' => 'an O1',
    'A forest' => 'An O1',
    'forest paths' => 'corridors',
    'forest path' => 'corridor',
    'forest floor' => 'plant floor',
    'Forests' => 'Plants',
    'forests' => 'plants',
    'Forest' => 'O1',
    'forest' => 'O1',
];
