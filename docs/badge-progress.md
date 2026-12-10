# Progress toward the next badge (spike, Task #141)

A design for the team and the professor. It builds nothing; it says what exists, what could come, and
what to ask before building.

## The question

The UX plan (U13) asked for a line such as "5 more points to your next badge" with a progress bar. A
bar needs something to count toward. Today a badge hangs on **one event** and is given with that event's
points (Task #103), so there is no "next badge" made of points to count. What can a student see instead,
and what would it take to show real progress?

## Today

- **A badge is one event's.** Credited for the event, the student holds the badge once. It never changes
  points or rank, and there is no badge leaderboard (`docs/badges.md`).
- **Home shows "Next badge to earn"** (`StudentHome::nextBadge`, `Home/NextBadge.vue`): the badge of an
  event the student has a place at, or else of one they may still apply to. Two states only, "take part"
  and "apply". There is no bar.
- **The gallery** (`/badges`, `BadgeGalleryController`) lists the badges won, with the day, and the
  badges still to win from the events the student can see (soonest first, at most 24), each with its
  event and how rare it is ("12% of the students of the area have it").
- **Other progress on Home**, already: the first-steps list (U23), the semester goal ring (U26) and "20
  pts to #1" on a board box (U14). A badge bar would be a fourth.

## What the research of the UX plan asks for

The UX plan (sources 1, 5 to 9) is where these come from; the figures are the studies' and were not
re-checked here.

- **A head start and a near goal move people** (Nunes and Drèze, and the reward-card studies, sources 7
  and 8). So: count the first step already taken, and show how close the goal is.
- **Choice, information and no pressure** (Nicholson, source 9; the leaderboard studies, sources 5 and
  6, found that public ranks pressure the middle and the bottom). So: progress is private to the
  student, never compared, and the student may switch it off.
- **Gamification helps a little, and the design decides** (source 1: a small effect on intrinsic
  motivation). So: few devices, each clear.

The rules that follow: progress is private; a first step counts; Home shows one progress device at a time;
every bar has a text ("3 of 5 events"); a badge never changes points or rank; no badge leaderboard; no
streaks (the plan left them out).

## The ways to give a badge a next step

| | What counts | Data it needs | Effort | Good | Watch out |
|---|---|---|---|---|---|
| **A. Steps to an event's badge** | Apply, get a place, check in: 1 of 3, 2 of 3, 3 of 3 | Exists: `event_applications.status` and the credit | 3 | No new model. The head start is real: applying is step 1. | Progress is only ever 3 steps. |
| **B. Events attended** | "Regular: 5 events" | A new kind of badge with a threshold, optionally limited to an area, a category or the semester. Counting credits: `PointTransaction::counting()`. The award hook exists (`BadgeAwards`, called by `PointLedger::write` and `reverse`). | 8 to 11 | Easy to say and to check. A 2-point talk counts like a 20-point workshop. Matches the outcome the plan wants to measure (students with two or more events). | The count restarts after "Reset all points", like points do. Which board shows its icon? |
| **C. Points in a category** | "50 points in Skills" | A threshold and a category. Totals per category exist (`PointLedger::totals`). | 8 to 11 | The "5 more points" line of the plan. | Points inflate, so badges inflate. A reset or a reversal can take the points away again. Depends on the points scale of each organiser. |
| **D. A series** | All sessions of a course | Session events (#99, not built) | later | The natural bar: 4 of 6 sessions. | Waits for #99. |

For B and C a badge no longer hangs on an event, so one rule of the leaderboards needs a decision: a
board shows the badges of the events whose points count on it (`docs/badges.md`). A badge of B or C
belongs to an area instead.

## Recommendation

1. **Now, no decision needed (A):** the next-badge card shows the three steps, so a student who applied
   already sees "1 of 3". About 3 points.
2. **Before any new kind of badge**, ask the professor the questions below. They are the same questions
   whichever kind is chosen.
3. **If the answer to the first question is yes, build B, not C.** It does not depend on how many points
   each organiser hands out, it is the simplest rule to explain ("3 of 5 events"), and a points reset
   hurts it less than it hurts a points threshold.
4. **Put the bar where it already fits:** the next-badge card and the gallery, not a new box on Home.

## Questions for the professor

Answers are written here, with the date, when we have them.

| # | Question | Our suggestion | Answer |
|---|---|---|---|
| Q1 | May a badge come from a condition across events? Decision N10 of 9 November says it "can follow". | Yes | |
| Q2 | Count events attended, or points? | Events attended | |
| Q3 | After "Reset all points" or a reversal, does the count restart, and does a badge already earned stay? | The count follows the ledger, as points do; a badge earned stays after a reset, and a reversal that takes the count below the threshold takes the badge, as it does for an event's badge | |
| Q4 | Who makes a badge that counts across events? | The area admin of the area it counts in (the top area admin for the whole university); organisers keep the badge of their own event | |
| Q5 | Does every student see progress, or only for the badges they choose to follow? | The next badge is shown, small, and a student can switch it off in Profile | |

## Follow-up tasks (for the backlog, points on the workbook's scale)

| Task | Points | Needs |
|---|---|---|
| The next-badge card shows the three steps (apply, place, check in), with a text for screen readers | 3 | nothing |
| A badge kind that counts events attended: migration, threshold and scope, the award in `BadgeAwards`, a form for area admins, tests, a rollback that refuses to lose data | 8 | Q1 to Q4 |
| Progress "3 of 5 events" on the card and in the gallery, with a text and a switch in Profile | 3 | the task above and Q5 |
| A series badge, with session events | later | #99 |

## Where to start in the code

- `app/Services/StudentHome.php` (`nextBadge`), `resources/js/Components/Home/NextBadge.vue`
- `app/Http/Controllers/BadgeGalleryController.php`, `resources/js/Pages/Badges/Index.vue`
- `app/Services/BadgeAwards.php`: who holds what, called when a credit is written or reversed
- `app/Models/PointTransaction.php` (`counting`), `app/Models/PointReset.php`: what counts after a reset
- `app/Services/PointCalculationService.php` (`studentTotals`): points per category

## Sources (as the UX plan lists them)

- Nunes and Drèze, [The Endowed Progress Effect](https://msbfile03.usc.edu/digitalmeasures/jnunes/intellcont/Endowed%20Progress%20Effect-1.pdf) (2006), and the [summary of the reward-card studies](https://siliconcanals.com/t-car-wash-loyalty-cards-endowed-progress/)
- Nicholson, [A RECIPE for Meaningful Gamification](https://link.springer.com/10.1007/978-3-319-10208-5_1) (2015)
- [Absolute and relative leaderboards in online classes](https://hub.hku.hk/bitstream/10722/368255/1/content.pdf) (University of Hong Kong) and [High and low leaderboard positions and learner effort](https://www.emerald.com/insight/content/doi/10.1108/intr-12-2021-0897/full/html)
- [Gamification and intrinsic motivation, a meta-analysis](https://link.springer.com/article/10.1007/s11423-023-10337-7) (ETR&D, 2023)
