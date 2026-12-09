# Usability test: before and after Sprint 5 (U12, Task #146)

The professor's brief for Sprint 5 was "the best UI, not like Neptun". This test shows it with numbers:
the same eight timed tasks, run by the same kind of people on the app **before** Sprint 5 (`dev` at
`77b91cc`) and **after** it (`feature/sprint5`), and the System Usability Scale (SUS) for Campus Engage
and, for the students, for Neptun.

Five users find most problems in a round of testing, so a round is **5 students and 3 teachers**
(UX plan, source 19). The average SUS score across products is 68; the aim is **80 or more**, and
above the same students' Neptun score (UX plan, source 17).

The team runs it; nothing here needs a developer once the app is up.

## 1. Before the sessions

- **Two copies of the app** with the same data: `dev` at `77b91cc` and `feature/sprint5`, each with
  `php artisan migrate:fresh --seed` and `php artisan db:seed --class=Sprint4DemoSeeder`
  (`docs/sprint4-demo.md`). Reseed between participants, so everyone starts from the same state.
- **Over https** (`docs/demo-over-https.md`): the camera and passkeys need it on a phone.
- **Students** use their own phone; **teachers** a laptop with Chrome.
- **Accounts** (password `password`): students `sprint2.anna@example.test` (and the other demo
  students, one per participant), teachers `sprint2.ivan@example.test`, `sprint4.rita@example.test`,
  `sprint3.greta@example.test`.
- **For the check-in task** a second laptop shows the live check-in code of a running event (Today,
  "Start check-in" as Ivan), and the student's phone is locked at the start.
- **For the import task** send the teacher an e-mail with three Neptun codes of the demo students
  (for example `ANNA01, BENC02, CSIL03`) before the session.
- A stopwatch, this page printed once per participant, and the SUS sheets (section 5).
- Half the participants start with the old version, half with the new one; between the two, a short
  break. The tasks are the same in both.

## 2. Consent (read aloud, then ask for a yes)

> We are testing the app, not you. We will time a few tasks and take notes; we do not record your
> face or voice, and your name is not written next to your answers. You can stop at any time.
> Is that all right?

> Az alkalmazást teszteljük, nem téged. Néhány feladatot időre végzel, mi jegyzetelünk; az arcodat és
> a hangodat nem rögzítjük, és a nevedet nem írjuk a válaszaid mellé. Bármikor abbahagyhatod.
> Rendben van így?

Write a participant code (S1 to S5, T1 to T3) on the sheet, never a name.

## 3. The script

1. "Please think aloud as you go: say what you are looking for and what you expect to happen."
2. Read the task card aloud, then hand it over. **Start the watch** when you finish reading.
3. Do not help. If they ask, say "What would you do if you were on your own?"
4. **Stop the watch** when the success check in the table is true. Stop the task, and count it as not
   done, at **three times the target** or when they give up.
5. Write the time, done or not done, and anything that went wrong (a wrong tap, a dead end, a question).
6. After the eight tasks: the SUS sheet for Campus Engage, and for students also the one for Neptun.
7. Last question: "What was the hardest moment, and what would you change first?"

## 4. The eight tasks

| # | Who | Task (read aloud) | Target | Done when | Helped by |
|---|---|---|---|---|---|
| 1 | Student | Find an event this week with free places and apply to it. | under 45 s | The app says they applied or are in | U5, U9, U11 |
| 2 | Student | Your phone is locked. Check in at the running event with the code on that screen. | under 15 s | "Checked in" with the points shows | U1, U4, U7 |
| 3 | Student | How many points do you need for the next place on your course board, and which event would get them? | under 20 s | They say the number and name an event | U1, U14 |
| 4 | Student | Switch the app to Hungarian. | under 20 s | The page reads in Hungarian | U10, U23 |
| 5 | Teacher | Create a 90-minute lab for tomorrow at 10:00 with QR attendance. | under 2 min | The event is saved (draft or published) | U8 |
| 6 | Teacher | Starting from Home, start check-in for today's event. | under 10 s | The live code shows | U2, U3 |
| 7 | Teacher | Give the points of today's event to the three students whose codes are in your e-mail. | under 1 min | "3 students received" shows | U18 |
| 8 | Teacher | Choose 2 of the 4 applicants of the selection event. | under 1 min | The choice is saved | U3, U19 |

On the old version some tasks cannot be done the same way (there is no Hungarian, no paste box): time
them anyway until they give up or reach three times the target. That difference is the point.

## 5. System Usability Scale

Each statement on a scale of 1 to 5: **1 strongly disagree, 5 strongly agree**. Fill in one sheet
for Campus Engage, and students a second one for Neptun.

| # | English | Magyar |
|---|---|---|
| 1 | I think that I would like to use this system frequently. | Azt hiszem, szívesen használnám gyakran ezt a rendszert. |
| 2 | I found the system unnecessarily complex. | A rendszert feleslegesen bonyolultnak találtam. |
| 3 | I thought the system was easy to use. | Úgy gondolom, a rendszer könnyen használható. |
| 4 | I think that I would need the support of a technical person to be able to use this system. | Azt hiszem, egy technikai szakember segítségére volna szükségem a rendszer használatához. |
| 5 | I found the various functions in this system were well integrated. | Úgy találtam, hogy a rendszer funkciói jól illeszkednek egymáshoz. |
| 6 | I thought there was too much inconsistency in this system. | Úgy gondolom, túl sok következetlenség van a rendszerben. |
| 7 | I would imagine that most people would learn to use this system very quickly. | Úgy képzelem, a legtöbben nagyon gyorsan megtanulnák használni ezt a rendszert. |
| 8 | I found the system very cumbersome to use. | A rendszert nagyon nehézkesnek találtam. |
| 9 | I felt very confident using the system. | Nagyon magabiztosnak éreztem magam a rendszer használata közben. |
| 10 | I needed to learn a lot of things before I could get going with this system. | Sok mindent meg kellett tanulnom, mielőtt használni tudtam volna a rendszert. |

Scale words in Hungarian: 1 egyáltalán nem értek egyet, 5 teljesen egyetértek. The Hungarian lines
are our translation, read once more by a native speaker before the first session.

**Score:** for items 1, 3, 5, 7 and 9 take the answer minus 1; for items 2, 4, 6, 8 and 10 take 5
minus the answer; add the ten numbers and multiply by 2.5. The score runs from 0 to 100; 68 is the
average across products.

## 6. Results sheet

One row per participant and version. Times in seconds; `x` for not done.

| Code | Version | T1 | T2 | T3 | T4 | T5 | T6 | T7 | T8 | SUS Campus Engage | SUS Neptun | Notes |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| S1 | before | | | | | – | – | – | – | | | |
| S1 | after | | | | | – | – | – | – | | | |
| T1 | before | – | – | – | – | | | | | | – | |
| T1 | after | – | – | – | – | | | | | | – | |

**Summary per version:** for each task the median time and how many reached the target; the mean SUS
for Campus Engage; for students, the mean SUS for Neptun. "Better than Neptun" holds when the mean SUS
of the new version is 80 or more and above the students' Neptun score, and most tasks reach their
target on the new version.

## 7. After launch: four signals from our own data

No tracking scripts; the database already holds what we need (run on the server, read only):

```sql
-- Students active each week: people who got points that week.
SELECT YEARWEEK(created_at, 3) AS week, COUNT(DISTINCT student_id) AS active
FROM point_transactions GROUP BY week ORDER BY week;

-- Share of accepted students who check in, per event.
SELECT a.event_id, COUNT(*) AS accepted, COUNT(p.id) AS checked_in
FROM event_applications a
LEFT JOIN point_transactions p ON p.event_id = a.event_id AND p.student_id = a.student_id AND p.type = 'credit'
WHERE a.status = 'accepted' GROUP BY a.event_id;

-- Students with two or more events this semester.
SELECT COUNT(*) FROM (SELECT student_id FROM point_transactions
  WHERE type = 'credit' AND semester_id = (SELECT id FROM semesters WHERE status = 'active')
  GROUP BY student_id HAVING COUNT(DISTINCT event_id) >= 2) AS regulars;

-- Time from publishing an event to its first application.
SELECT e.id, TIMESTAMPDIFF(HOUR, e.published_at, MIN(a.applied_at)) AS hours
FROM events e JOIN event_applications a ON a.event_id = e.id
WHERE e.published_at IS NOT NULL GROUP BY e.id, e.published_at;
```
