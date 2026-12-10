<?php

declare(strict_types=1);

/**
 * Wrapper around the old forest() function.
 */

namespace Lotgd;

use Lotgd\Nav as Navigation;
use Lotgd\Nav\VillageNav;
use Lotgd\Output;
use Lotgd\Settings;
use Lotgd\Modules\HookHandler;
use Lotgd\Translator;

class Forest
{
    /**
     * Display the forest navigation and description.
     */
    public static function forest(bool $noshowmessage = false): void
    {
        global $session;

        $settings = Settings::getInstance();

        $translator = Translator::getInstance();
        $translator->setSchema('forest');

        $output = Output::getInstance();

        Navigation::add('Navigation');
        VillageNav::render();
        Navigation::add('Heal');
        Navigation::add('H?First aid kit', 'healer.php');
        Navigation::add('Fight');
        Navigation::add('E?Enter a Room', 'forest.php?op=search');
        if ($session['user']['level'] > 1) {
            Navigation::add('S?Patrol the Safe Areas', 'forest.php?op=search&type=slum');
        }
        Navigation::add('T?Take on the Controlled Area', 'forest.php?op=search&type=thrill');
        if ($settings->getSetting('suicide', 0)) {
            if ($settings->getSetting('suicidedk', 10) <= $session['user']['dragonkills']) {
                Navigation::add("*?Enter the Reactor Hall `\$Suicidally`0", 'forest.php?op=search&type=suicide');
            }
        }
        Navigation::add('Other');
        if ($session['user']['level'] >= $settings->getSetting('maxlevel', 15) && $session['user']['seendragon'] == 0) {
            $isforest = 0;
            $vloc = HookHandler::hook('validforestloc', []);
            foreach ($vloc as $i => $l) {
                if ($session['user']['location'] == $i) {
                    $isforest = 1;
                    break;
                }
            }
            if ($isforest || count($vloc) == 0) {
                Navigation::add('G?`@Seek Out the Green Dragon', 'forest.php?op=dragon');
            }
        }
        if (!$noshowmessage) {
            // OKG: the forest is the decommissioned O1 plant.
            $output->output('`c`7`bOKG O1`b`0`c');
            $output->output('O1, the oldest reactor at OKG, shut down for good and now being taken apart one piece at a time. Nobody is supposed to be in here after the shift ends.`n`n');
            $output->output('Half-cut pipes hang from the ceiling, hazard tape flutters in the draught from the ventilation, and the emergency lighting paints everything a sickly yellow.');
            $output->output('Things have moved in since the workers went home: things that hum, things that glow, and things that file reports.');
            $output->output('You move quietly between the waste containers, careful not to trip over a cable or set off a dosimeter, lest you betray your presence to whatever is lurking in the turbine hall.`n');
            HookHandler::hook('forest-desc');
        }
        HookHandler::hook('forest', []);
        HookHandler::displayEvents('forest', 'forest.php');
        $translator->setSchema();
    }
}
