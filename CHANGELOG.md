# Changelog

OKG: the nuclear decommissioning game, a fork of Sanfeld/LoGD. Each version
here is published as a GitHub release when `VERSION` changes on `master`. The
server's OKG Updater installs it from the game's **Superuser Grotto → Game
updates** page.

## 2026.12.73

- **Bogdan guards the inn.** The inn's bodyguard was there, but always at the weakest level (5%), so nobody noticed him. He is now **Bogdan, a very large Polish fisherman** who sleeps in the corridor upstairs: anyone who breaks into a sleeping player's room meets him first, and the sleeper hits 20% harder while the intruder defends 20% worse. His strength is a new game setting, *Strength of Bogdan the fisherman* (0 to 5), under the inn's settings. The inn's room text is rewritten to match.

## 2026.12.72

- **All four wash options at the O1 scanner.** The bottom menu showed only two of a page's choices and hid the rest behind *More*, so players at the decontamination shower could only see two of the four places to wash. Pages with up to four choices now show them all.

## 2026.12.71

- **Nightly backups.** Every night after 02:00, and before every update, the OKG Updater saves the game database (a consistent snapshot with MariaDB's own dump tool) and the game's settings file as a zip, `okg-<date>-<time>.zip`, in **C:\OKG-backups**, keeping the newest 7. The Game updates page shows the last backup and has **Back up now**; the folder and how many to keep can be changed there (a local folder outside the game, for example on another disk or in OneDrive). A failed backup shows in red on the page. The backup folder is readable by administrators only.

## 2026.12.70

- **The updater can no longer go silent for days.** Time limits on every download; the slow Windows checks (scheduled tasks, IIS) run once an hour instead of every minute, since they can hang while Windows installs updates; a run that died holding the updater's lock no longer blocks the next one. And a new **OKG Updater watchdog** task (SYSTEM, every 10 minutes and after boot) restarts the updater whenever it has been silent for 15 minutes, noting it in the updater log. The updater sets the watchdog up by itself.

## 2026.12.69

- **The Game updates page warns when the updater is not running.** The OKG Updater stopped on the night of 11-12 December and the page kept saying *The game is up to date*. When the updater has not been seen for 10 minutes, the page now says so, with what to do in Task Scheduler, and no longer claims the game is up to date.
- **The updater also starts when the server boots,** and Windows retries it if a run fails. The updater adds this to its own scheduled task the first time it runs; `Install-LoGDUpdater.ps1` sets it up for new installs.

## 2026.12.68

- **On shift now in the menus.** Simpevarp (under Info), O1 and Clab now have an **On shift now (N)** menu entry for anyone who wants to look: a list of who is online with their job, level, where they are and when they were last active, and a way back to where you came from. Both the menu entry and the stats panel list can be turned off in the module's settings.

## 2026.12.67

- **On shift now** (new module *okgonline*, under Stat Display). The stats panel lists the players online right now and where they are: O1, Simpevarp or Clab. Settings: how many minutes counts as online (15), the most names shown (10), whether to show where they are, and whether to include yourself.

## 2026.12.66

- **OKG career titles.** The titles for getting through the O3 outage are now a career at the plant instead of knights and gods: Apprentice, Helper, Fitter, Journeyman, Technician … Supervisor … Outage Manager, Plant Manager, CEO … and after that it gets nuclear: Half-life, Isotope, Fission, Critical Mass, Chain Reaction, Meltdown Survivor and finally The Core. Players who already have an old title get the new one. Titles you have changed yourself in the Title Editor are left alone.

## 2026.12.65

- **The O3 outage fight, reworked.** The fight, the victory and the defeat no longer talk about a dragon: the outage attacks with a mountain of permits, closes with one final signature and, as it dies, tells you next year's outage schedule is already printing. You wake up a new hire on a bench in the changing rooms. Dragon points are now outage points, and the news says you got through the outage (or were buried alive under it).

## 2026.12.64

- **Asbestos and concrete events are now counted.** Both events only left a trace when they went wrong, so a player who walked away or reported it left nothing to see. They now log every time they come up and what was chosen, and their settings show *Times it has come up* and *Last came up for*.

## 2026.12.63

- **Blades and fika coupons.** Gold is now tiger saw blades (never enough of them) and gems are fika coupons, everywhere the game shows them.
- **The Coffee Machine, reworked.** No more gypsy tent: the coffee machine in the break room shares its coin slot with an old phone straight down to Clab, where you can call the dead (for blades).
- **Coloured name badges** (new module *okgbadge*). The label maker next to the Coffee Machine prints your name in colour: 2000 blades for the first badge, 250 after that. Prices, the most colours, bold, italics and the news line are in its settings. Based on the core *Name Colorization* module, which cost donation points in the Lodge.

## 2026.12.62

- **Fixed: "Your navs are corrupted" after sleeping at the inn.** Logging back in after taking a room ended on the bad navs page instead of waking up at the inn. Players already asleep wake up properly too.

## 2026.12.61

- **No hint in the bottom menu.** On pages with several choices (the answers of an HSE special like Chernobyl), the first choice was highlighted, which looked like a hint. Now all choices look the same; only a page's single next step is highlighted.

## 2026.12.60

- **Random scans.** Leaving O1 no longer always means the scanner: each exit has a chance of a scan (35% by default), with at most 4 scans per player per game day; after that everyone is waved through until the next day. Both are in the scanner's settings (*Chance that leaving O1 means the scanner* and *At most this many scans per game day*).

## 2026.12.59

- **Scanner limit per game day.** After a player's 4th scan of the game day, the O1 scanner waves them through until the next day. Adjust the number in the scanner's settings (*Scans per game day*; 0 = no limit).

## 2026.12.58

- **First aid kit texts redone:** band-aids in every size except yours, stitches with suspicious fishing line, and a promise that it will hurt later.

## 2026.12.57

- **First aid kit inside O1.** The healer from O1 is now a first aid kit on the wall: you heal without going through the exit scanner, and leaving O1 from there still means the scanner. It has its own texts (plasters, expired eye-wash and an honesty box), the O1 menu and the bottom menu say First aid. Turn it off in the scanner's settings (*The healer from O1 is a first aid kit*) to have healing go through the scanner again.

## 2026.12.56

- **HR asks about the job change.** Until a player answers, a note from HR at the top of Simpevarp (and a **Change job?** button in the top row of the bottom menu) offers the one job change. **Keep my job** puts the note away; the form stays under Info in the village.
- **Bottom menu after the O1 scanner.** After a clean scan, or after changing work clothes, the bottom menu was gone. Pages that only lead back now show the way back and Places.

## 2026.12.55

- **Job hints.** When picking a job, or making the one job change, each job now shows a vague, funny plus and minus instead of the exact perk. The exact perk is shown once you sign for the job.

## 2026.12.54

- **Fixed: new module settings were off after an update.** When a module updates itself, the game reran its setup but never stored the defaults of settings the new version added, so they could read as off -- the one job change and the new job perks (Demolition's metal, Concrete Cutter's concrete, Asbestos Abatement's PPE) did nothing on an updated server. An update now stores the default of every new setting, and leaves the values you have set alone.

## 2026.12.53

- **New job: Cleaner.** Vacuum cleaners, decontamination baths and buckets, from the lunch-room floor to the most contaminated tools and rooms in O1. At the O1 scanner a Cleaner's risk is **40% lower** (a setting of the scanner) and a wrong wash in the decontamination shower costs nothing; when O1 is sealed with asbestos, a Cleaner's cleanup turns **count double**, like Asbestos Abatement's. Existing players can switch to it with their one job change.

## 2026.12.52

- **New module: the O1 exit scanner** (*O1 exit scanner*, category Forest). Inside and outside are two zones now: whoever goes from O1 to Simpevarp, Health, the shops, the trainer... steps into the contamination scanner first.
  - **The risk builds up during a shift:** a starting 2%, +10% for every box the Waste department sends back, +5% for every piece left unsorted, +2% per SMA and +4% per MLA piece handled since the last scan. Better PPE from the PPE Room takes up to 40% of it off, Radiation Protection half; it never goes over 75%. While in O1 it shows in the stats as **Contamination risk**.
  - **What the scanner finds:** **green light** (through; a clean streak, with a bonus and a news line every 10 in a row) -- **clothing** (off with the coverall: new work clothes for 20 gold per level, or a turn without the gold) -- **skin** (the display says where; wash the right place and you are through, every wrong guess costs a turn and beeps again) -- **over the limit** (quarantine at Radiation Protection: the day's turns are gone, O1 is closed to you until tomorrow, and it makes the news).
  - Clean scans, streaks, contaminations and quarantines are counted per player. Every number, and which pages count as outside, is a setting.

## 2026.12.51

- **The asbestos cleanup is adjustable, and quicker.** In the module's settings (*The packed penetration*): how much cleanup is needed -- **a fixed number of turns** (30 by default, enough for a small crew in an evening) or **turns per active player** (6 by default) -- and the safety net, now in **real hours** (12 by default) instead of game days. Changes count at once, also for an O1 that is already sealed; lower the target below the work already done and O1 reopens straight away.

## 2026.12.50

- **Two new jobs.** **Concrete Cutter** (wire saw, core drill, wall saw): concrete pieces defend 20% less. **Asbestos Abatement** (tents, negative pressure, full PPE): PPE protects 15% better all day. **Demolition** is now the metal job -- pipes, steel, floors and grating: metal pieces defend 20% less, on top of its extra fights. O1 got eight new concrete pieces (machine foundations, the turbine pedestal, pit and pool walls, the drywell floor slab, the fuel pool wall...), so Concrete Cutters have work all the way through.
- **Change job once.** Every player can change job one time: **Change job (once)** under Info in Simpevarp.
- **New O1 event: "Through the wall"** (module *Through the wall*, Forest Specials). A work order to core-drill a concrete wall: scan first (a turn; free for Concrete Cutters with their rebar detector) for a safe cut, or just cut for more -- unless you hit a **live cable** (half your hit points, two turns, and **O1 runs on emergency lighting for everyone** for 30 minutes, with harder fights) or a **water pipe** (a flood: three turns, and a soaked tool until tomorrow). Concrete Cutters cut cleanest, Electricians find the cables.
- **New O1 event: "The packed penetration"** (module *The packed penetration*, Forest Specials). Old packing around a pipe that might be asbestos: build a tent with extra PPE (two turns; one for Asbestos Abatement), walk away and report it, or risk pulling it out without a tent (Asbestos Abatement 85%, Radiation Protection 60%, others 50%). If the risk fails, **O1 is sealed for everyone**: the Plant Gate offers **O1 SEALED: asbestos cleanup**, where every turn of work pays a little and fills a shared bar (Asbestos Abatement counts double); a full bar means a clean air measurement and O1 reopens. If nobody finishes, O1 reopens by itself after two game days. Staff can reopen it at once by unticking **O1 sealed** in the module's settings.
- **HSE course: Asbestos awareness.** Whoever sealed O1 must pass it before working there again: five questions out of seven (what to do first, why fibres are dangerous, mesothelioma, negative pressure, wet removal and the H-class vacuum, hazardous-waste packaging, the air measurement), four right to pass. Fail, and HSE keeps your badge until tomorrow.
- Both new events count towards the daily limit of O1 events, like the other HSE courses.

## 2026.12.49

- **Fixed: iPhone players thrown back to the login page.** The login worked, but the next page arrived without the login cookie. On iPhone and iPad, Safari loses cookies on pages the game's offline helper (its service worker) fetches; it now leaves Safari's page loads alone. iPhones only lose the "no connection" page.

## 2026.12.48

- **Fixed: Revenge said "You are in the middle of a fight" when you were not**, and the page had no way on. The game keeps the last monster stored after every fight, and the check took that for a fight in progress. It now looks at the page you are on: only a real fight page stops the revenge, with a link back to that fight.

## 2026.12.47

- **Fixed: iPhone players could not log in.** iPhones add a space after a word picked from the keyboard's suggestions and capitalise the first letter, so "Issa " matched no account and the login page simply came back (with no failed login noted). The name is now trimmed, and the username field tells phones not to capitalise, autocorrect or spell-check it.
- **Fixed: a login form inside a login form.** The skin's login card had a form of its own inside the game's; it is a plain box now, so Safari's password autofill and the keyboard's Go button always send the right form.

## 2026.12.46

- **iPhone login trace, to find the iPhone login loop.** The Stay signed in module now notes each iPhone and iPad login step in the game log (category **iphone-login**): the login page shown and each login, with the iOS version, Safari or the home-screen app, the address used, and whether the login cookies came back. No passwords or cookie values are kept. It can be turned off in the module's settings.

## 2026.12.45

- **Duel challenges you can't miss.** A challenge now arrives as a pulsing red button in the header (**⚔ Answer**) instead of a line of text, and on phones as a big **⚔ Duel challenge** button in row 1 of the dock, on any page. One tap opens the challenge.
- **A duel menu at the bottom.** On the duelling ground the dock shows **Accept** and **Decline**, and during the duel the round's choices -- **Attack**, **Guard** and **Give up** -- as big buttons. The dock follows the duel as it updates in place.

## 2026.12.44

- **Share the game with a QR code.** A QR button in the header (on every page, the login page too) and a **Share The Dismantling of OKG** row at the top of the Travel menu open a big QR code for the game's address, with **Share link** (phones) and **Copy link** buttons. The code is drawn in the colours of the skin you play with -- lime on Noir, red on Bloodmoon, ice blue on Frost and so on -- dark squares on the light accent, so every phone camera can read it. It always points at the address the game is opened from.

## 2026.12.43

- **Fixed: "Module 'racehuman' was not found" warnings** (and raceelf, racedwarf) in Simpevarp right after updating. When the OKG plant module set itself up again, it asked the old race modules for their towns, and those were archived when the modules were tidied up. It now skips modules that are no longer there.

## 2026.12.42

- **A three-row bottom menu on phones, in three styles to choose from.** Tap the gear at the end of the dock (or use **Bottom menu** at the end of the Travel menu) to pick one; the choice is kept on the phone.
  - **Row 1** appears only when there is something to do right now: the Waste department's boxes after an O1 win, or a waiting **Revenge**.
  - **Row 2** is what this place offers, as before: Hunt and Heal in O1, the shops in Simpevarp, and so on.
  - **Row 3** is the style you choose. **A, Do, go, home** (the default): fixed places such as Simpevarp, O1, Biltema and the PPE Room, plus More. **B, Your places**: the places you open most on this phone, plus More. **C, Tabs**: the Travel menu's sections as tabs; a tab fills row 2 with its places.
  - The page leaves room for however tall the dock is, so nothing hides behind it.

## 2026.12.41

- **Back to work after sorting.** The sorting page now has O1's own links, so the phone dock shows Hunt, Slum, Thrill and Heal again straight after you sort a box -- no detour through "Back to O1".
- **Six village places closed for now**, until they are reworked for OKG: the Name Badge Printer, the Staff Lodge, the Smoking Shelter, the Vehicle Pool, the Veterans' Bench and the Crew Rooms. Their links are gone from Simpevarp. To open one again, take its page out of **Village places closed for now** in the OKG plant module's settings.

## 2026.12.40

- **Revenge button in the "You were killed" mail.** The mail now ends with a red **Revenge on …** button that goes straight to the revenge fight in the game window (and closes the mail window). While you are still dead it says revenge waits until you are back on your feet; mid-fight, it asks you to finish that fight first. Needs the Revenge module; it picks up the change by itself.

## 2026.12.39

- **Quit to the lunch room.** "Quit to the fields" is now "Quit to the lunch room", and the fields are the lunch room everywhere else too (the village menu heading, the news of fights there, the PvP page).
- **New module: Revenge** (install it under Manage Modules, category PVP). Killed in your sleep? For 48 hours you get a **Revenge on …** link in the village: one fight against your killer wherever they sleep and whatever their level, with their defence 15% down. Win and you get extra experience (20 per level of the killer) and the news says you took revenge; either way the chance is used up, and a revenge kill gives no revenge back. It uses one of the day's player fights, and the killer must not be online. All of it can be changed under the module's settings.
- O1 events now come at the default rate: 15% of hunts instead of 5% (changed on the server directly).

## 2026.12.38

- **Sorting from the phone dock.** After an O1 win, the four boxes (Free, DFA, SMA, MLA) get their own row above Hunt and Heal, each in its colour with a short reminder (Recycle, Decon, Tape ends, Extra PPE). For Waste, the right box is marked. One tap sorts the piece, and the row goes away again.
- **Better sized dock buttons in O1.** Hunt is still the biggest, but Slum, Thrill and Heal get room for their names, and the dock no longer runs off the side of the screen when a page has a wide table (staff debug output).

## 2026.12.37

- **Fixed: "your navs are corrupted" when logging in after quitting to the fields and being killed there.** Since 2026.12.29 the login emptied the stored links, so the trip to the village (and on to the Shades) was refused. The stored links are kept again.
- **Fixed: a master could be fought again after logging back in**, with no new day and without the experience. The login sends you back to your last page, and when that was the master fight, the beaten master was still stored and the fight started over. A finished master fight is now cleared, an old fight link says the fight is over, and quitting no longer stores fight pages as the place to return to.

## 2026.12.36

- **Fixed: logging in when a new day had started ended on a "your navs are corrupted" page** (and a dead character could not get out of the shades). The login saved the account through a copy the database layer had already let go of, so the save was silently lost. Logging in now goes straight to the New Day, which brings a dead character back as before.

## 2026.12.35

- **A faster server.** On its next run the updater applies these once (players see a few seconds' pause while the game restarts):
  - **The game stays warm.** The IIS app pool is always running and no longer shuts down after 20 quiet minutes; PHP's workers stay up for a quiet day instead of 5 minutes; and the pool's routine restart moves from every 29 hours to 04:30. Before, the first player after a quiet spell waited while PHP started and compiled the whole game again.
  - **OPcache also keeps compiled code on disk** (`data\opcache`), so even after a restart or an update the game does not start cold.
  - **IIS warms the game up itself** after every start: the updater installs Windows Server's **Application Initialization** feature and has IIS load the home page, so no player is the first.
  - **The game's own data cache is on** (settings, module hooks and similar lookups are kept in `data\cache` instead of read from the database on every page).
- New setups get all of this straight away.

## 2026.12.34

- **A smoother new day.**
  - **Logging in when a new day has started goes straight to the New Day page**, instead of first showing the page you were on and jumping to New Day on your first click. (Continue then takes you on as before.)
  - **The daily work no longer slows down the first player of each game day.** The server's maintenance task started `cron.php` without saying what to do, so it did nothing, and the cleanup and daily runs happened on a player's page load (with a table locked). The updater now repairs the task to run `cron.php 31` every 5 minutes; `cron.php` does the daily work once per game day, on time, and from then on players never wait for it. New setups get the right task straight away.

## 2026.12.33

- **Player List.** New module **Player List** (Manage Modules → Administrative) adds a page under **Superuser Grotto → Editors**: every account with when it was created and when it was last online (with "3 hours ago" style times), whether it is online, dead, staff or locked, and its level, dragon kills, race, specialty, gold (in hand and in the bank), gems, location and clan. Search it, sort it by any column, and tap a name to open the player in the User Editor. Each player is a card, so it reads well on a phone. (In OKG the headings say O3 outages, Job and Work skill.)

## 2026.12.32

- **Fixed: a "DataTables warning" pop-up on Manage Modules** when a list was empty (for example after cleaning up, with no uninstalled modules left). An empty list now just says "No modules here."

## 2026.12.31

- **Clean up unused modules: `okg\Tidy-Modules.ps1`.** Run on the server as
  administrator. It backs up the whole modules folder and the database to
  `C:\inetpub\okg\module-archive\<date>\`, switches on the work skills
  (Cutting, Safety, Rigging), uninstalls every module that is not active
  (OKG's own modules stay), and moves the unused files out of the game.
- The module tool (`bin\legacy-modules`) can now uninstall
  (`uninstall <module>`, inactive modules only).
- Modules the game shipped but OKG does not use (the fantasy races and
  specialties, cities, captchas, examples...) are no longer in the release;
  they are kept in the repository under `okg/module-archive/`.

## 2026.12.30

- **Work skills instead of Dark Arts, Thieving Skills and Mystical Powers.**
  Three new specialties (Manage Modules → Specialties), each with four moves
  in a fight:
  - **Cutting**: Mark Out the Cut, Band Saw, Plasma Arc, Diamond Wire Saw.
  - **Safety**: STARK (Stop, Think, Act, React, Communicate), Toolbox Talk,
    Lockout / Tagout, Stop Work.
  - **Rigging**: Chain Hoist, Call the Crane Operator, Bring the Whole Crew,
    Heavy Lift.
  Installing them switches the fantasy specialties off; everyone picks a work
  skill on their next new day ("What are you best at on the job?").

## 2026.12.29

- **Login box: the radiation symbol sits inside the box.** It stuck out over
  the top edge and covered the end of "Badge in with your name and password".

## 2026.12.28

- **The Navigation section always comes first.** The alphabetical sorting of the Grotto menus also sorted the "Navigation" section (Return to the Grotto, back to the village) in among the categories, under N. It now always stays at the top, on every page and with any menu sorting.

## 2026.12.27

- **No more getting stuck on staff pages on a computer.** On Manage Modules and the other Grotto pages, the desktop menu listed every module category first and put "Return to the Grotto" and the way back to the village at the very bottom. They are now at the top of the menu (and of the pull-out menu).

## 2026.12.26

- **Jobs instead of races.** New module **OKG jobs** (Manage Modules →
  Races): every player picks a job at the plant on their next new day, and
  each job is good at a different part of the work:
  - **Electrician**: isolates the power first; plant systems defend less.
  - **Radiation Protection**: SMA and MLA pieces hit less hard, and a wrong
    sort costs half the dose.
  - **Logistics**: more gold from every fight.
  - **Waste**: is shown the right box after each win, and sorting right pays
    double.
  - **Demolition**: two extra fights in O1 every day.
  Installing it switches the fantasy races off. New characters start with the
  title **New Hire**.
- **Bring LoGD players over.** `okg\Copy-LoGDPlayers.ps1` (run on the server
  as administrator) copies players from LoGD who are not yet in OKG. They keep
  their login, password and name and start as New Hires in Simpevarp; their
  LoGD characters stay as they are.
- Setup: staff land in Simpevarp on their first login instead of the
  "navs are corrupted" page.

## 2026.12.25

- **The phone's bottom bar speaks OKG.** Simpevarp shows **O1** (with a
  radiation symbol instead of the tree), **Fund**, **Inn**, **Biltema** and
  Places; the way back is **Simpevarp** or **O1**; the final boss button is
  **O3**; the dead see **Clab**; the shops are titled Biltema and PPE Room.
- "Nearby some villagers talk" is now "Nearby some colleagues talk".

## 2026.12.24

- **One town for now: Simpevarp, no travel.** The plant module has a new
  setting, "One town only" (on), which switches the multi-town module off and
  keeps everyone in Simpevarp. Biltema and the PPE Room are now in Simpevarp.
  Simpevarp's menu: **The Plant Gate** (O1), **The Main Road** (the simulator,
  the staff lodge), **The Shops** and **Matrum**.
- **The PPE Room** replaces Pegasus Armor: Lena runs it, next to the changing
  rooms. "Mercantile" is **Förråd**.
- Oskarshamn, Figeholm and Äspö have OKG texts of their own, ready for when
  travel is switched on again (setting off).

## 2026.12.23

- **Simpevarp's menu is OKG's.** "Ale Alley" is now **Matrum**, with Simpevarp
  Inn, the Vehicle Pool (mounts), the Smoking Shelter (the gardens), the
  Veterans' Bench (the curious rock) and the Crew Rooms (clan halls). The
  Shops have the Nuclear Waste Fund, the Coffee Machine (the gypsy) and the
  Name Badge Printer (the pavilion). Also the Contractor Office (mercenary
  camp), Ambush a Colleague (PvP), the Staff Lodge, the Health Centre and the
  Crew List.
- **Fixed: menu links kept their old names** (such as "Ye Olde Bank") even
  where the page itself was renamed: word swaps now also work right after a
  menu link's shortcut letter.

## 2026.12.22

- **The game is called The Dismantling of OKG**: in the heading, the browser
  tab, the phone app and the welcome page ("Badge in with your name and
  password"). The heading no longer repeats the name as the page title.
- **Fixed: the update to 2026.12.21 failed in the database step.** Two data
  files of `symfony/string` were left out of the repository by a `.gitignore`
  rule; they are back (also in LoGD 2026.12.20). This release brings
  2026.12.21's changes too.
- The OKG plant module switches the cities module on (travel between the
  towns), and the kept-modules list has no trolls or pirates.

## 2026.12.21

- **Staff pages have a bottom bar on phones**: Grotto, Village and Menu on
  Manage Modules and the other Grotto pages (from LoGD 2026.12.19).
- **Setup fixes**: staff start on a clean page after the first login, and
  `config\async.settings.php` is written (no more warning in the debug output).

## 2026.12.20

- **Waste sorting, as the Waste department does it.** Every piece in O1 is
  now surveyed into one of the real waste classes, and the deeper the room,
  the dirtier it gets:
  - **Free class**: clean, straight to recycling.
  - **DFA**: slightly contaminated, cleaned to free class.
  - **SMA**: contaminated; pipe and tube ends taped shut.
  - **MLA**: very contaminated; extra PPE first. Fighting MLA in less than a
    protective coverall hurts more.
- **After each win you sort the pieces.** Pick the right box and the Waste
  department signs it off (gold and experience). Too careful costs gold;
  not careful enough fails the measurement at the gate, costs experience and
  some dose. Your sorted-right and sent-back counts are kept.

## 2026.12.19

- **The world around the plant.** The capital is **Simpevarp**, the village
  by the plant. The other towns are **Oskarshamn** (humans), **Figeholm**
  (elves) and **Äspö** (dwarves, 450 m underground); trolls and pirates are
  switched off. You travel between them on **M/S Sigrid**: calm crossings
  and rough ones.
- **Clab** replaces the graveyard: the dead cool off in the pools 30 m down,
  and Ramius is the Keeper of the Pools.
- **The Simulator at Simpevarp** replaces the training grounds, and **the
  Nuclear Waste Fund** replaces the bank.
- **The final boss is the O3 Outage**: badge in at O3, the one reactor still
  running, and take on a beast made of work orders, permits and coffee.
- Texts are swapped through `game/config/okg-words.php` (names) and
  `game/config/okg-texts.php` (whole sentences), so the game's own pages stay
  unchanged. Word swaps now also work right after a colour code.

## 2026.12.18 (first OKG release)

- **O1 instead of the forest.** Every level works in its own room of the
  decommissioned reactor O1, from the admin building up to the reactor
  pressure vessel and the biological shield. 46 plant components replace the
  fantasy creatures; the nuclear creatures stay.
- **Surveys before cutting.** Each piece gets a contamination reading (low,
  medium, high), and the VDI (black helmet) says what the system carried.
  Hotter pieces fight harder and pay more.
- **HSE courses.** The nuclear events (Chernobyl, Three Mile Island, Forsmark,
  Barsebäck, Fukushima, Dragon's Tail) are refresher courses HSE (green helmet)
  pulls you into. Fail and HSE keeps your badge until tomorrow.
- **Tools and safety equipment.** Weapons are tools from a screwdriver to an
  oxy-acetylene torch; armor is safety equipment from cotton gloves to a
  Sundström powered mask. The weapon shop is the tool store everyone calls
  Biltema.
- **Simpevarp** is the town, the crew wear dark blue helmets, and the skin is
  Noir made square and radioactive, with the radiation symbol as its icon.
- **Claude connector** (from LoGD 2026.12.18).
- About 75% of the modules are left out to start with (`okg/modules-kept.txt`).

---

LoGD history before the fork:

## 2026.12.17

- **Fixed: the Creature Editor only showed level 1 on a phone.** The level
  links were in a folded "Levels" section of the phone menu. The editor now
  shows a row of level buttons above the creatures, each with its number of
  creatures and the current level highlighted.

## 2026.12.16

- **Nuclear creatures.** A new module, **Nuclear creatures** (Manage Modules →
  Forest). Installing it adds 40 creatures to the forest, all editable in the
  Creature Editor:
  - **Two for every level, 1 to 16** (category "Nuclear"), with that level's
    standard strength: from the Tritium Glowmoth and the Lost Summer Intern up
    to the Elephant's Foot and the Demon Core Specter.
  - **Eight that turn up at any level** (category "Any level"): the Radiation
    Protection Officer, the QA Auditor, the Decommissioning Robot and more.
    Now and then (10% of forest fights, a setting) the forest's creature takes
    on one of their names and messages and keeps its own strength, so they fit
    every level. Give any creature the category "Any level" (with "In forest"
    off) and it joins them.
  - Uninstalling removes the ones nobody has edited.

## 2026.12.15

- **Cedrik's drinks are easy to find.** On a phone the drinks were folded
  away in a closed "Drinks" section of the Travel menu, while the bottom bar
  only offered "Bribe", so they looked missing. The bar page now shows them as
  buttons under Cedrik's greeting ("On tap: Ale · 60 gold ..."), on phones
  and computers. They are still in the menu as well.

## 2026.12.14

- **Fixed: saving in the old editors.** Saving a drink in the **Drinks
  Editor** failed with "Application Error ... SQL syntax ... near 'WHERE
  drinkid='1''". The same bug hit the editors of five other converted
  modules: the gift shop, park prizes, mystical shop buffs, party supplies
  and the dwellings editor. They used the old game's `postparse()`, which
  NB-Core changed. They now use `legacy_postparse()` in the compatibility
  library, which works the old way and escapes what is saved.

## 2026.12.13

- **A maintenance page during updates.** While the game updates, players now
  see a Sanfeld maintenance page in the Noir Dragon style ("The realm is being
  updated") instead of a plain white "503 Service Unavailable". It checks the
  game every 10 seconds and takes them back to where they were as soon as the
  update is done.
  - The updater no longer stops the IIS app pool. It switches on a maintenance
    flag (`game\maintenance.on`), and a web.config rule answers every request
    with the page (a real 503, so nothing caches it). At the end it recycles
    the app pool, which causes no outage, and removes the flag, also when the
    update fails and goes back. A flag left by a crashed run is removed on the
    next run.
  - This update already uses it: the new updater brings the page and the rule
    in first.

## 2026.12.12

- **Stay signed in.** A new module, **Stay signed in** (Manage Modules →
  Administrative). Players no longer have to type their name and password in
  the phone app every time.
  - The login form gets a **Stay signed in on this device** box, ticked by
    itself in the installed app.
  - Next time, the login page shows **Continue as …**: one tap. When the app
    is opened, it continues by itself (except straight after quitting).
  - Characters still go to sleep in the fields when they quit or time out, so
    they can still be attacked. Only the typing is skipped.
  - Each device gets a random token, replaced on every use and expiring after
    60 days without use (a setting). An old copy of it no longer works.
  - **Preferences → Signed-in devices** lists the remembered devices, to
    forget one or all. "Not you? Forget this device" is on the login page.
  - Settings: how many days, whether staff accounts may use it, and whether
    the app continues by itself.

## 2026.12.11

- **Game updates are one tap away.** The Superuser Grotto shows a Game updates
  card with the installed version and **Check for updates**, **Update to …**
  (when a new version is out) and **Details**. The same buttons are in their
  own **Game updates** menu, always at the bottom of the Grotto menu.
- **Sorted Grotto menus.** A new module, **Sorted Grotto menus** (Manage
  Modules → Administrative), sorts the menus of the Grotto and every admin page
  (creature editor, player editor, module manager...) alphabetically: the
  headings and the links under them. Its settings can switch either off.
  Players' pages are not changed.
- Menu sorting (also the players' own Preferences option) now ignores
  capitals and puts numbers in order: "Level 2" before "Level 10".

## 2026.12.10

- **Five more nuclear-history forest events**, joining Chernobyl from
  2026.12.9 (which now runs on the same engine, unchanged). Each one puts the
  player in a real control room at a real moment, with the real decisions, in
  dark-humour style and with the options in a different order each time. Each is realistic:
  the disaster can only be prevented in time, and once too many risky choices
  have been made it happens whatever the player presses.
  - **The Sirens of Unit 4** (Chernobyl, 1986): the turbine test, from 2026.12.9.
  - **The Light That Lied** (Three Mile Island, 1979): the relief valve whose
    lamp said "closed". Losing doesn't kill (nobody died), but it costs all
    your gold and the rest of the day's forest fights.
  - **Twenty Minutes in the Dark** (Forsmark, 2006): the voltage spike and
    the two silent diesels, then how honestly to report it.
  - **The Wool in the Water** (Barsebäck, 1992): insulation in the
    emergency cooling strainers.
  - **The Wall Was Too Low** (Fukushima Daiichi, 2008–2011): decided years
    before the wave, then the condenser, venting and the seawater order.
  - **Tickling the Dragon's Tail** (Los Alamos, 1946): the demon core and
    the screwdriver. Short.

  Preventing it gives permanent extra max hit points (double for a perfect
  run), gems, gold, experience and the Daily News. A disaster kills (except
  Three Mile Island); the last choices decide how much you lose and what the
  news says. **"What really happened?"** compares each choice with history.
  They appear from level 3, and each at most once per game day. Activate
  them under **Manage Modules → Forest Specials**; each has settings for how
  often it appears, the lowest level and how much risk it tolerates.
  - **Nuclear events: daily limit** (also under Forest Specials) sets how
    many of them a player can get per game day: 1 by default, 0 turns them
    all off. Events added later count towards the same limit.
- **Creature Editor on a phone.** The creature list is now a set of cards
  (on a computer too), and every settings form in the game (creatures,
  mounts, module settings) puts the label above a full-width field on a phone.

## 2026.12.9

- **New forest event: The Sirens of Unit 4.** Sirens wail through the trees;
  follow them and it is 25 April 1986, and you are the shift supervisor at
  Chernobyl. Five decisions follow the real ones (the emergency cooling, the
  delay to the night shift, the power drop, the rod margin, the blocked
  trips), in dark-humour style, with the options in a different order each
  time.
  - **Realistic:** the plant can only be saved during the build-up. Reach the
    test after too many risky choices and the reactor goes, whatever you press.
  - **Save it:** permanent extra max hit points (double for a perfect shift),
    4–8 gems, a pile of gold, a big chunk of experience, and the Daily News.
  - **Blow it up:** you die. Three aftermath choices (firefighters,
    evacuating Pripyat, telling Moscow the truth) decide what you lose and
    what the news says.
  - **"What really happened?"** compares each of your choices with 1986.
  - Once per game day, from level 3. Activate it under **Manage Modules →
    Forest Specials**; its settings change how often it appears, the lowest
    level and how many risky choices the reactor tolerates.

## 2026.12.8

- **Only the dragon skins remain.** Noir Dragon and its seven colour versions
  are the game's skins. The older skins (Aurora, Modern, Puritanic, Jade,
  Yarbrough and their variants) are removed: they had no phone buttons, no
  app install and no swipe handling. A player who had one of them now gets
  Noir Dragon, which is also the game's built-in default.
- **The updater can remove files** a new version no longer has
  (`updater/removed-files.txt`), so those skins disappear from the server too.
- **Fix: Preferences crashed** ("explode(): Argument #2 must be of type
  string, array given") when an old module with array-style preferences was
  active.

## 2026.12.7

- **Install the app from the game.** The login page and the village show a
  "Play Green Dragon as an app" card when the game isn't installed yet:
  - **Chrome, Edge, Samsung Internet** (Android and computers): an
    **Install** button that opens the browser's own install question;
  - **iPhone / iPad:** the three steps (Share → Add to Home Screen → Add);
  - **Firefox on Android:** menu → Install.

  "Not now" hides it for 30 days, and it is never shown inside the installed
  app. **Install the app** is also at the bottom of the Travel menu.

## 2026.12.6

- **Swipe back on phones.** The Android back gesture (or back button) now
  fits the game instead of going to an old page and an error:
  - with a menu or panel open (Travel, Character, Skills), it closes it;
  - in a shop, the healer, the bank, the inn, the forest and so on, it goes
    back the way the page offers (Village, Forest, Back);
  - in the village, the Shades or a fight, it shows "Swipe back again to
    leave the game", and a second swipe closes the app.
- Taps no longer add to the phone's back history, so leaving the app is
  always one or two swipes, not one per page visited.

## 2026.12.5

- **Fix: "Whoops, your navigation is broken" in the phone app.** The game's
  redirects guessed https only when the server port is 443. Behind the
  Cloudflare Tunnel IIS uses port 8443, so redirects pointed to `http://`,
  which the installed phone app treats as outside the app: the redirect never
  happened and players were left on the "navigation is broken" page (after a
  new day, dying, and many module actions). Redirects now send just the path,
  so the browser stays on the same https address.

## 2026.12.4

- **Seven new colour versions of Noir Dragon**, each its own skin in
  **Preferences → Skin**: Crimson (red), Amethyst (purple), Sandstone (tan),
  Bloodmoon (dark red), Shadow (silver on black), Frost (ice blue) and
  Ember (orange). Same layout, phone buttons and Travel menu, each with its
  own coloured dragon eye.
- Noir Dragon's colours are now settings, so the colour versions share all
  of its code and every future improvement reaches them too.

## 2026.12.3

- **Updater fix: database step.** Updates failed at "Updating the database"
  with an empty error, and were put back. The game's `bin\doctrine` helper
  needs `passthru()`, which the server's hardened PHP settings switch off,
  and PHP showed no error because error display is off. The updater now runs
  Doctrine's own command directly, which needs no disabled functions, and
  shows the real error text if this step ever fails.
- **The updater updates itself first.** When a release brings a newer updater,
  it replaces itself before installing and then continues. A bug in the
  updater can then no longer block the update that fixes it.

## 2026.12.2

- **Updater fix:** release notes with special characters (such as the ·
  between button names) were garbled a little more every minute, and the
  updater's status file kept growing. The updater now reads its files as
  UTF-8, never lets the notes grow past 4,000 characters, and fetches
  garbled notes again.

## 2026.12.1

- **Game updates from GitHub:** new *Game updates* page in the Superuser
  Grotto. It checks for new versions, installs them with one click
  (with an automatic way back if anything goes wrong), and can update
  nightly (off by default).
- **PvP fix:** a character killed in PvP now stays dead until the next day
  and logs in at the Land of the Shades, without broken navigation.
- **Phone buttons in the Shades:** Graveyard · Haunt · More · News. Log out is
  never offered as a page button.
