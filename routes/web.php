<?php

use App\Http\Controllers\AppearanceController;
use App\Http\Controllers\ApplicantController;
use App\Http\Controllers\AreaLeaderboardController;
use App\Http\Controllers\Auth\ChangePasswordController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SetPasswordController;
use App\Http\Controllers\BadgeGalleryController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChallengeController;
use App\Http\Controllers\EventApplicationController;
use App\Http\Controllers\EventBadgeController;
use App\Http\Controllers\EventCalendarController;
use App\Http\Controllers\EventCheckinController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventCreditController;
use App\Http\Controllers\EventEditController;
use App\Http\Controllers\EventPointsImportController;
use App\Http\Controllers\EventQrCodeController;
use App\Http\Controllers\EventQrController;
use App\Http\Controllers\EventStatusController;
use App\Http\Controllers\EventTemplateController;
use App\Http\Controllers\FirstStepsController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PassportController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecapController;
use App\Http\Controllers\RoleAssignmentController;
use App\Http\Controllers\RoleDefinitionController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SemesterGoalController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TopicGeneralController;
use App\Http\Controllers\TopicImportController;
use App\Http\Controllers\TopicInvitationController;
use App\Http\Controllers\TopicTagRequestController;
use Illuminate\Support\Facades\Route;

/*
| Login, activation and passwords (Tasks #14 and #15: UC-1.1, UC-2.1)
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:login')
        ->name('password.email');
});

// The invitation emails (Tasks #23 and #26) and the reset email link here.
// Not "guest" only: the link must work even when someone else is logged in
// in the same browser (e.g. the admin who imported the students). The
// controller logs that person out first.
Route::get('/auth/activate/{token}', [SetPasswordController::class, 'create'])->name('password.setup');
Route::post('/auth/set-password', [SetPasswordController::class, 'store'])->name('password.setup.store');

// Task #89: what the hall screen (#56) reads, without login. Only the leaderboards the system admin switched on.
Route::get('/hall/leaderboards', [AreaLeaderboardController::class, 'hall'])
    ->middleware('throttle:60,1')
    ->name('hall.leaderboards');

// Task #56: the hall screen itself, also without login. It reads the feed above.
Route::get('/hall', [AreaLeaderboardController::class, 'hallScreen'])
    ->middleware('throttle:60,1')
    ->name('hall');

// Sprint 5 (U17): a person's calendar feed. No login, so a calendar app can read it; the secret
// link is the key, and Profile makes a new one or turns it off.
Route::get('/calendar/{token}.ics', [EventCalendarController::class, 'feed'])
    ->where('token', '[A-Za-z0-9]+')
    ->middleware('throttle:60,1')
    ->name('calendar.feed');

// Sprint 5 (U10): English or Hungarian, for guests (the login page) and signed-in people alike.
Route::put('/locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

Route::middleware('auth')->group(function () {
    Route::get('/password/change', [ChangePasswordController::class, 'edit'])->name('password.change');
    Route::put('/password/change', [ChangePasswordController::class, 'update'])->name('password.change.update');

    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Light / dark theme from the user menu
    Route::put('/appearance', [AppearanceController::class, 'update'])->name('appearance.update');

    // Everything below needs a permanent password first.
    Route::middleware('password.changed')->group(function () {
        // Sprint 5 (U28): confirm the password before adding or removing a passkey, for every
        // signed-in person. The package laravel/passkeys registers the passkey routes themselves
        // (/passkeys/..., /user/passkeys); Laravel's password.confirm middleware sends people here.
        Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
        Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])
            ->middleware('throttle:6,1')->name('password.confirm.store');

        // Home page: students get their home page (Task #92), teachers the Leaderboard
        // (UC-1.2) until #54/#89. No role check here on purpose:
        // refused visits are redirected to "/", so it must open for every user.
        Route::get('/', [LeaderboardController::class, 'index'])->name('home');

        // The event list and one event's page (Task #40) are open to every account type, the system
        // admin included (Task #165, N1): what each person sees follows the catalog and EventPolicy::view,
        // which let the system admin see every event. The other event pages stay with teachers and students.
        Route::get('/events', [EventController::class, 'index'])
            ->middleware('permission:events.view')
            ->name('events.index');
        Route::get('/events/{event}', [EventController::class, 'show'])
            ->whereNumber('event')
            ->middleware('permission:events.view')
            ->name('events.show');

        // "Add to calendar" (Sprint 5, U17): the event as an .ics file, for whoever may see it
        Route::get('/events/{event}/calendar', [EventCalendarController::class, 'show'])
            ->whereNumber('event')
            ->middleware('permission:events.view')
            ->name('events.calendar');

        // Main menu of teachers and students (AppLayout sidebar)
        Route::middleware('role:teacher|student')->group(function () {
            // Student Home: close the first-steps list for good (Sprint 5, U23)
            Route::post('/home/first-steps/dismiss', [FirstStepsController::class, 'dismiss'])
                ->name('home.first-steps.dismiss');

            // Sprint 5 (U26): a student's own points goal for the semester.
            Route::put('/home/goal', [SemesterGoalController::class, 'store'])->name('home.goal.store');
            Route::delete('/home/goal', [SemesterGoalController::class, 'destroy'])->name('home.goal.destroy');

            // Student apply to an event (Task #39, UC-2.3)
            Route::post('/events/{event}/apply', [EventApplicationController::class, 'store'])
                ->middleware('permission:events.apply')
                ->name('events.apply');

            // Student undo straight after applying (Task #94)
            Route::post('/events/{event}/apply/undo', [EventApplicationController::class, 'undo'])
                ->middleware('permission:events.apply')
                ->name('events.apply.undo');

            // Student withdraw from an event (Task #50, UC-2.3)
            Route::post('/events/{event}/withdraw', [EventApplicationController::class, 'withdraw'])
                ->middleware('permission:events.apply')
                ->name('events.withdraw');

            // Organizer: applicants list and selection (Task #41, UC-1.6)
            Route::get('/events/{event}/applicants', [ApplicantController::class, 'index'])
                ->middleware('permission:applications.manage')
                ->name('events.applicants');
            Route::post('/events/{event}/applicants/select', [ApplicantController::class, 'select'])
                ->middleware('permission:applications.manage')
                ->name('events.applicants.select');
            Route::post('/events/{event}/applicants/{application}/reject', [ApplicantController::class, 'reject'])
                ->middleware('permission:applications.manage')
                ->name('events.applicants.reject');
            // Sprint 5 (U19): the list as a CSV file, and one e-mail to every accepted student.
            Route::get('/events/{event}/applicants/export', [ApplicantController::class, 'export'])
                ->middleware('permission:applications.manage')
                ->name('events.applicants.export');
            Route::post('/events/{event}/applicants/email', [ApplicantController::class, 'email'])
                ->middleware(['permission:applications.manage', 'throttle:20,1'])
                ->name('events.applicants.email');

            // Organizer: QR Passport scanner and attendance crediting (Task #43, UC-1.7)
            Route::get('/events/{event}/scan', [EventCreditController::class, 'showScan'])
                ->name('events.scan');
            Route::post('/events/{event}/credit', [EventCreditController::class, 'credit'])
                ->name('events.credit');

            // Organizer: give an event's points to an imported list of students (Task #85).
            // EventPolicy::credit is checked in the controller, like the routes above.
            Route::get('/events/{event}/points-import', [EventPointsImportController::class, 'show'])
                ->whereNumber('event')->name('events.points-import');
            Route::post('/events/{event}/points-import/preview', [EventPointsImportController::class, 'preview'])
                ->whereNumber('event')->name('events.points-import.preview');
            Route::post('/events/{event}/points-import', [EventPointsImportController::class, 'store'])
                ->whereNumber('event')->name('events.points-import.store');

            // Event Form: create an event as a draft or publish it (Task #38, UC-1.3)
            // Creating events follows the events.create capability at a topic (Task #65),
            // checked in the controller and the form request, not an account-wide permission.
            Route::get('/events/create', [EventController::class, 'create'])
                ->name('events.create');
            Route::post('/events', [EventController::class, 'store'])
                ->name('events.store');

            // Sprint 5 (U8): an organiser's own event templates ("Save as template" on the form).
            Route::post('/event-templates', [EventTemplateController::class, 'store'])->name('event-templates.store');
            Route::delete('/event-templates/{template}', [EventTemplateController::class, 'destroy'])
                ->whereNumber('template')->name('event-templates.destroy');

            // Making, drawing and revoking event QR codes (Tasks #45, #46). EventPolicy::manageQr checks the
            // qr_codes.manage capability at the owning topic.
            Route::post('/events/{event}/qr-tokens', [EventQrController::class, 'store'])
                ->whereNumber('event')->name('events.qr.store');
            Route::get('/events/{event}/qr-tokens/{token}/image.{format}', [EventQrController::class, 'image'])
                ->whereNumber(['event', 'token'])->whereIn('format', ['svg', 'png'])->name('events.qr.image');
            Route::post('/events/{event}/qr-tokens/{token}/revoke', [EventQrController::class, 'revoke'])
                ->whereNumber(['event', 'token'])->name('events.qr.revoke');

            // Live attendance check-in (Task #80): the code that changes every few seconds. EventPolicy::manageQr
            // is checked in the service; students only ask whether check-in is open.
            Route::prefix('events/{event}/checkin')->whereNumber('event')->name('events.checkin.')->group(function () {
                Route::get('/', [EventCheckinController::class, 'state'])->name('state');
                Route::post('/open', [EventCheckinController::class, 'open'])->name('open');
                Route::post('/pause', [EventCheckinController::class, 'pause'])->name('pause');
                Route::post('/stop', [EventCheckinController::class, 'stop'])->name('stop');
                Route::get('/image.svg', [EventCheckinController::class, 'image'])->name('image');

                // The organiser's full-screen "Show attendance QR" view (Task #81), and the card's button
                // that opens check-in and goes there.
                Route::get('/screen', [EventCheckinController::class, 'screen'])->name('screen');
                Route::post('/screen', [EventCheckinController::class, 'openScreen'])->name('screen.open');
            });
            Route::get('/events/{event}/checkin/status', [EventCheckinController::class, 'status'])
                ->whereNumber('event')->middleware('permission:events.view')->name('events.checkin.status');

            // The organiser's QR page: make, print and withdraw printed single-use slips (Tasks #44, #84).
            // A batch prints on its own; "earlier" is the slips made before batches.
            Route::prefix('events/{event}/qr-codes')->whereNumber('event')->name('events.qr-codes.')->group(function () {
                Route::get('/', [EventQrCodeController::class, 'index'])->name('index');
                Route::post('/', [EventQrCodeController::class, 'store'])->name('store');
                Route::post('/{token}/revoke', [EventQrCodeController::class, 'revoke'])->whereNumber('token')->name('revoke');
                Route::get('/print/{batch}', [EventQrCodeController::class, 'print'])
                    ->where('batch', '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}|earlier')->name('print');
            });

            // Edit an event after it was created (Task #68, UC-1.3). EventPolicy::update checks
            // the capability at the owning topic; EventEditor decides which fields are open.
            Route::get('/events/{event}/edit', [EventEditController::class, 'edit'])
                ->whereNumber('event')->name('events.edit');
            Route::put('/events/{event}', [EventEditController::class, 'update'])
                ->whereNumber('event')->name('events.update');

            // The badge of an event (Task #103, N10), made, changed and removed by whoever may edit the
            // event. EventPolicy::update is checked in the form request and the controller.
            Route::put('/events/{event}/badge', [EventBadgeController::class, 'update'])
                ->whereNumber('event')->name('events.badge.update');
            Route::delete('/events/{event}/badge', [EventBadgeController::class, 'destroy'])
                ->whereNumber('event')->name('events.badge.destroy');

            // Lifecycle actions on "Organized by me" (Task #37, UC-1.3). EventPolicy::manage
            // checks the events.manage capability at the owning topic (Task #65).
            Route::prefix('events/{event}')->whereNumber('event')->group(function () {
                Route::post('/publish', [EventStatusController::class, 'publish'])->name('events.publish');
                Route::post('/hold', [EventStatusController::class, 'hold'])->name('events.hold');
                Route::post('/restore', [EventStatusController::class, 'restore'])->name('events.restore');
                Route::post('/cancel', [EventStatusController::class, 'cancel'])->name('events.cancel');
                Route::delete('/', [EventStatusController::class, 'destroy'])->name('events.destroy');
            });

            // In-app notifications, e.g. "You were selected for ..." (Task #53)
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
            Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])
                ->whereUuid('notification')->name('notifications.read');

            // Teacher: events I organize (UC-1.3). Student: events I applied to (UC-2.3).
            Route::get('/my-events', [EventController::class, 'mine'])->name('events.mine');

            // Teacher topic tag requests (UC-1.9, Task #47)
            Route::get('/topic-tag-requests', [TopicTagRequestController::class, 'index'])
                ->middleware('permission:topic_tags.request')
                ->name('topic-tag-requests.index');
            Route::post('/topic-tag-requests', [TopicTagRequestController::class, 'store'])
                ->middleware('permission:topic_tags.request')
                ->name('topic-tag-requests.store');

            // Students redeem attendance QR codes (UC-2.3). Opening a code only shows the
            // page; points are given by the POST, which is limited per student.
            Route::middleware('permission:qr_codes.redeem')->group(function () {
                // The student's QR passport, shown to an organiser's "Scan attendance" (Task #52)
                Route::get('/passport', [PassportController::class, 'show'])->name('passport');
                Route::get('/scan', [ScanController::class, 'show'])->name('scan');
                Route::get('/qr/redeem/{code}', [ScanController::class, 'show'])
                    ->where('code', '[A-Za-z0-9.]+')->name('qr.show');
                Route::post('/qr/redeem', [ScanController::class, 'redeem'])
                    ->middleware('throttle:qr-redeem')->name('qr.redeem');
            });

            // Sprint 5 (U24, U25, P4): the semester recap and the activity summary to print.
            Route::get('/recap', [RecapController::class, 'recap'])->name('recap');
            Route::get('/activity-summary', [RecapController::class, 'summary'])->name('activity-summary');
            Route::put('/activity-summary/{event}/reflection', [RecapController::class, 'reflect'])
                ->whereNumber('event')->name('activity-summary.reflect');

            // Sprint 5 (U13): the badges won and the ones still to win.
            Route::get('/badges', [BadgeGalleryController::class, 'index'])->name('badges.index');

            // Profile Settings: profile data, change password, appearance
            Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
            Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
            Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
            Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');
            // Sprint 5 (U16): which kinds of message also come by e-mail.
            Route::put('/profile/notifications', [ProfileController::class, 'updateNotifications'])->name('profile.notifications.update');
            // Sprint 5 (U17): make a new calendar feed link, or turn the feed off.
            Route::post('/profile/calendar-feed', [EventCalendarController::class, 'renew'])->name('profile.calendar.renew');
            Route::delete('/profile/calendar-feed', [EventCalendarController::class, 'disable'])->name('profile.calendar.disable');
        });

        // Topics: the explorer, reusable roles and role assignments. Open to every
        // signed-in account: what a person sees and may do is decided per topic by
        // TopicAccess and the policies, never by the account type.
        Route::prefix('topics')->name('topics.')->group(function () {
            Route::get('/', [TopicController::class, 'index'])->name('index');
            Route::post('/', [TopicController::class, 'storeRoot'])->name('store');
            Route::get('/search', [TopicController::class, 'search'])->name('search');

            Route::get('/roles', [RoleDefinitionController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RoleDefinitionController::class, 'store'])->name('roles.store');
            Route::put('/roles/{role}', [RoleDefinitionController::class, 'update'])->whereNumber('role')->name('roles.update');
            Route::post('/roles/{role}/archive', [RoleDefinitionController::class, 'archive'])->whereNumber('role')->name('roles.archive');
            Route::get('/roles/{role}/usage', [RoleDefinitionController::class, 'usage'])->whereNumber('role')->name('roles.usage');

            Route::post('/assignments/{assignment}/prepare', [RoleAssignmentController::class, 'prepare'])->whereNumber('assignment')->name('assignments.prepare');
            Route::post('/assignments/execute', [RoleAssignmentController::class, 'execute'])->name('assignments.execute');

            Route::get('/archived', [TopicController::class, 'archived'])->name('archived');
            Route::post('/delete/execute', [TopicController::class, 'deleteExecute'])->name('delete.execute');

            Route::get('/{topic}', [TopicController::class, 'show'])->whereNumber('topic')->name('show');
            Route::put('/{topic}', [TopicController::class, 'update'])->whereNumber('topic')->name('update');
            Route::get('/{topic}/children', [TopicController::class, 'children'])->whereNumber('topic')->name('children');
            Route::post('/{topic}/children', [TopicController::class, 'storeChild'])->whereNumber('topic')->name('children.store');
            Route::get('/{topic}/destinations', [TopicController::class, 'destinations'])->whereNumber('topic')->name('destinations');
            Route::post('/{topic}/archive', [TopicController::class, 'archive'])->whereNumber('topic')->name('archive');
            Route::post('/{topic}/restore', [TopicController::class, 'restore'])->whereNumber('topic')->name('restore');
            Route::post('/{topic}/delete/prepare', [TopicController::class, 'deletePrepare'])->whereNumber('topic')->name('delete.prepare');
            Route::post('/{topic}/move/preview', [TopicController::class, 'movePreview'])->whereNumber('topic')->name('move.preview');
            Route::post('/{topic}/move', [TopicController::class, 'move'])->whereNumber('topic')->name('move');
            Route::get('/{topic}/candidates', [RoleAssignmentController::class, 'candidates'])->whereNumber('topic')->name('candidates');
            Route::post('/{topic}/assignments', [RoleAssignmentController::class, 'store'])->whereNumber('topic')->name('assignments.store');
            // Task #72: give a role to a list of students from a file of Neptun codes.
            Route::post('/{topic}/imports', [TopicImportController::class, 'store'])->whereNumber('topic')->name('imports.store');
            // Task #133: every student who becomes active joins this area with a role.
            Route::put('/{topic}/general', [TopicGeneralController::class, 'update'])->whereNumber('topic')->name('general.update');
            // Task #104: invite one student or organiser without an account, with a role here.
            Route::post('/{topic}/invitations', [TopicInvitationController::class, 'store'])->whereNumber('topic')->name('invitations.store');
            Route::post('/{topic}/invitations/{person}/resend', [TopicInvitationController::class, 'resend'])->whereNumber(['topic', 'person'])->name('invitations.resend');
            // Task #89: a new leaderboard for this topic.
            Route::post('/{topic}/leaderboards', [AreaLeaderboardController::class, 'store'])->whereNumber('topic')->name('leaderboards.store');
            // Task #132: whether its students see their own place in "Where am I?".
            Route::put('/{topic}/own-place', [TopicController::class, 'ownPlace'])->whereNumber('topic')->name('own-place.update');
        });

        // The category list (Task #116). Open to every signed-in account: CategoryPolicy lets in the
        // system admin and the area admin of the University root, like the Topics routes above.
        Route::prefix('categories')->name('categories.')->group(function () {
            Route::get('/', [CategoryController::class, 'index'])->name('index');
            Route::post('/', [CategoryController::class, 'store'])->name('store');
            Route::put('/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('update');
            Route::post('/{category}/retire', [CategoryController::class, 'retire'])->whereNumber('category')->name('retire');
            Route::post('/{category}/restore', [CategoryController::class, 'restore'])->whereNumber('category')->name('restore');

            // Tags and tag requests next to the categories (Task #175), for the same people.
            Route::post('/tags', [TagController::class, 'store'])->name('tags.store');
            Route::put('/tags/{tag}', [TagController::class, 'update'])->whereNumber('tag')->name('tags.update');
            Route::post('/tags/{tag}/retire', [TagController::class, 'retire'])->whereNumber('tag')->name('tags.retire');
            Route::post('/tags/{tag}/restore', [TagController::class, 'restore'])->whereNumber('tag')->name('tags.restore');
            Route::post('/tag-requests/{tagRequest}/approve', [TagController::class, 'approve'])->whereNumber('tagRequest')->name('tag-requests.approve');
            Route::post('/tag-requests/{tagRequest}/reject', [TagController::class, 'reject'])->whereNumber('tagRequest')->name('tag-requests.reject');
        });

        // Area leaderboards (Task #89). Open to every signed-in account: AreaLeaderboards decides
        // per leaderboard and per topic, like the Topics routes above. A leaderboard is for the
        // people who can open its topic (D4, 7 November).
        Route::prefix('leaderboards')->name('leaderboards.')->group(function () {
            Route::get('/', [AreaLeaderboardController::class, 'index'])->name('index');
            Route::get('/{leaderboard}', [AreaLeaderboardController::class, 'show'])->whereNumber('leaderboard')->name('show');
            Route::put('/{leaderboard}', [AreaLeaderboardController::class, 'update'])->whereNumber('leaderboard')->name('update');
            // D6: a person's own star on a leaderboard they can see.
            Route::post('/{leaderboard}/highlight', [AreaLeaderboardController::class, 'highlight'])->whereNumber('leaderboard')->name('highlight');
            Route::delete('/{leaderboard}/highlight', [AreaLeaderboardController::class, 'removeHighlight'])->whereNumber('leaderboard')->name('unhighlight');
            Route::delete('/{leaderboard}', [AreaLeaderboardController::class, 'destroy'])->whereNumber('leaderboard')->name('destroy');
        });

        // Sprint 5 (U27, P5): course challenges, set and ended on the Leaderboards page.
        Route::post('/challenges', [ChallengeController::class, 'store'])->name('challenges.store');
        Route::delete('/challenges/{challenge}', [ChallengeController::class, 'destroy'])->whereNumber('challenge')->name('challenges.destroy');

        // The previous "My courses" pages now live in Topics.
        Route::redirect('/my-courses', '/topics');
        Route::get('/my-courses/{any}', fn () => redirect('/topics'))->where('any', '.*');
    });
});
