<?php

declare(strict_types=1);

use Lotgd\Http;
use Lotgd\Nav;
use Lotgd\Serialization;
use Lotgd\Accounts;
use Lotgd\Modules\HookHandler;
use Lotgd\Output;
use Lotgd\Settings;
use Lotgd\DebugLog;
use Lotgd\Redirect;

$output = Output::getInstance();
$settings = Settings::getInstance();

$config = Serialization::safeUnserialize($session['user']['donationconfig']);
$expense = round(($session['user']['level'] * (10 + log($session['user']['level']))), 0);
$pay = Http::get('pay');
if ($pay) {
    if (
        $pay == 2 || $session['user']['gold'] >= $expense ||
            $session['user']['boughtroomtoday']
    ) {
        if ($session['user']['loggedin']) {
            if (!$session['user']['boughtroomtoday']) {
                if ($pay == 2) {
                    $fee = $settings->getSetting('innfee', '5%');
                    if (strpos($fee, "%")) {
                        $expense += round($expense * $fee / 100, 0);
                    } else {
                        $expense += $fee;
                    }
                    $session['user']['goldinbank'] -= $expense;
                } else {
                    $session['user']['gold'] -= $expense;
                }
                $session['user']['boughtroomtoday'] = 1;
                DebugLog::add("spent $expense gold on an inn room");
            }
            $session['user']['location'] = $iname;
            $session['user']['loggedin'] = 0;
            $session['user']['restorepage'] = "inn.php?op=strolldown";
            // Waking up at the inn is the one way back in: without it in the stored
            // links, logging in again ended on badnav.php ("Your navs are corrupted").
            $session['allowednavs'] = ['inn.php?op=strolldown' => true];
            Accounts::saveUser();
        }
        $session = array();
        Redirect::redirect('index.php');
    } else {
        $output->output("\"Aah, so that's how it is,\" %s`0 says as he puts the key he had retrieved back on to its hook behind his counter.", $barkeep);
        $output->output("Perhaps you'd like to get sufficient funds before you attempt to engage in local commerce.");
    }
} else {
    Nav::add("Actions");
    if ($session['user']['boughtroomtoday']) {
        $output->output("You already paid for a room for the day.");
        Nav::add("Go to room", "inn.php?op=room&pay=1");
    } else {
        HookHandler::hook('innrooms');
        $output->output("You stroll over to the bartender and request a room.");
        $output->output("He eyes you up and says, \"It will cost `\$%s`0 gold for the night in a standard room.", $expense);
        $fee = $settings->getSetting('innfee', '5%');
        if (strpos($fee, "%")) {
            $bankexpense = $expense + round($expense * $fee / 100, 0);
        } else {
            $bankexpense = $expense + $fee;
        }
        if ($session['user']['goldinbank'] >= $bankexpense && $bankexpense != $expense) {
            $output->output("And since you are such a fine person, I'll even offer you a rate of `\$%s`0 gold if you pay direct from the bank.", $bankexpense);
            if (strpos($fee, "%")) {
                $output->output("That includes a %s transaction fee.", $fee);
            } else {
                $output->output(
                    "That includes a transaction fee of %s gold.",
                    $fee
                );
            }
        }
        $output->output("`n`n\"And don't worry about your door,\" he says, and nods at the corner table. Something you took for a stack of fish crates moves.");
        $output->output("It is a man: a very large Polish fisherman called Bogdan, in a wool sweater that has seen the Baltic in January, eating a whole smoked mackerel, bones and all.");
        $output->output("\"Bogdan sleeps in the corridor upstairs. Anyone who picks the lock of a guest's room meets Bogdan first. Bogdan hauled cod nets by hand off Hel for twenty years. People who meet Bogdan in the dark usually change their plans.\"");
        $output->output("Bogdan raises his mackerel at you in greeting. A cat under the table watches the mackerel.");
        $output->output("`n`nNot wanting to part with your money when the lunch room has a perfectly good bench, you debate the issue.");
        $output->output("You realize, however, that the inn is a considerably safer place to sleep.");
        $output->output("Nobody gets past Bogdan.");
        Nav::add(["Give him %s gold", $expense], "inn.php?op=room&pay=1");
        if ($session['user']['goldinbank'] >= $bankexpense) {
            Nav::add(["Pay %s gold from bank", $bankexpense], "inn.php?op=room&pay=2");
        }
    }
}
