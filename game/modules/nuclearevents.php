<?php

declare(strict_types=1);

/**
 * Nuclear events: shared settings for the nuclear-history forest events
 * (see modules/nuclear/engine.php). Has no event of its own.
 */

function nuclearevents_getmoduleinfo(): array
{
    return [
        'name' => 'Nuclear events: daily limit and HSE courses',
        'version' => '1.0',
        'author' => 'Sanfeld',
        'category' => 'Forest Specials',
        'download' => '',
        'settings' => [
            'Nuclear events,title',
            'hse' => 'HSE courses: the events are refresher courses HSE pulls you into; failing sends you home for the day instead of killing you,bool|1',
            'perday' => 'How many nuclear events a player can have per game day (0 = none; each event at most once a day),range,0,20,1|1',
        ],
    ];
}

function nuclearevents_install(): bool
{
    return true;
}

function nuclearevents_uninstall(): bool
{
    return true;
}

function nuclearevents_dohook(string $hookname, array $args): array
{
    return $args;
}
