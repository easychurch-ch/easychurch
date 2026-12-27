<?php

use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\DesignController;
use App\Http\Controllers\Admin\FieldController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\MigrationController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\People\PersonController;
use App\Http\Controllers\People\PersonPartsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::get('/syslogin', [AuthController::class, 'sysLogin'])->name('syslogin');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:60,1');
    Route::get('/login/code', [AuthController::class, 'codeForm'])->name('login.code');
    Route::post('/login/code', [AuthController::class, 'code'])->middleware('throttle:30,1')->name('login.code.check');
    Route::post('/login/help', [AuthController::class, 'help'])->name('login.help');
    Route::get('/logged-out', [AuthController::class, 'loggedOut'])->name('logged-out');
    // Single Sign-On (OIDC): Weiterleitung zum Anbieter und Rückkehr (Redirect-URI: /auth/callback)
    Route::get('/auth/sso', [\App\Http\Controllers\SsoController::class, 'start'])->name('auth.sso');
    Route::get('/auth/callback', [\App\Http\Controllers\SsoController::class, 'callback'])->name('auth.callback');
    Route::get('/register', [\App\Http\Controllers\Admin\RegistrationController::class, 'form'])->name('register');
    Route::post('/register', [\App\Http\Controllers\Admin\RegistrationController::class, 'submit'])->name('register.submit')->middleware('throttle:5,10');
});

// Kein anonymer Zugriff: ausser der Anmeldung und dem Dienstplan-Abo (geheimer Token) braucht jede Seite ein Konto.
Route::get('/rota/ical/{token}.ics', [\App\Http\Controllers\Rota\IcalController::class, 'feed'])->name('rota.ical.feed')->where('token', '[A-Za-z0-9]{40}');
// Bestätigungslink aus dem E-Mail (signiert, funktioniert auch auf einem anderen Gerät)
Route::get('/register/complete/{id}', [\App\Http\Controllers\Admin\RegistrationController::class, 'complete'])->middleware(['signed', 'throttle:20,1'])->name('register.complete');
Route::post('/register/complete/{id}', [\App\Http\Controllers\Admin\RegistrationController::class, 'completeSave'])->middleware(['signed', 'throttle:10,1'])->name('register.complete.save');
Route::get('/verify-email/{id}/{hash}', [\App\Http\Controllers\EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:20,1'])->name('verification.verify');
Route::middleware(['auth', 'access'])->group(function () {
    // E-Mail bestätigen (vor dem Zugriff auf die Seiten)
    $ev = \App\Http\Controllers\EmailVerificationController::class;
    Route::get('/verify-email', [$ev, 'notice'])->name('verification.notice');
    Route::post('/verify-email/send', [$ev, 'send'])->name('verification.send');
    Route::put('/verify-email', [$ev, 'change'])->name('verification.change');

    // Besucher (frisch registriert, noch nicht als Person verknüpft) sehen nur den öffentlichen Kalender und die Raumreservierung (Middleware «access»)
    Route::get('/events', [\App\Http\Controllers\Events\EventController::class, 'index'])->name('events.index');
    Route::get('/events.ics', [\App\Http\Controllers\Events\EventController::class, 'ical'])->name('events.ical');
    Route::get('/reservations', [\App\Http\Controllers\Reservations\ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/', HomeController::class)->name('home');

    Route::get('/overview', [HomeController::class, 'overview'])->name('overview');
    // Chat: Kanäle wie in Teams
    // Private Unterhaltungen (Rückfragen, freie Chats): nur Beteiligte, auch Besucher; neu beginnen mit chat.use (im Controller geprüft)
    $pc = \App\Http\Controllers\PrivateChatController::class;
    Route::get('/chat/privat', [$pc, 'index'])->name('chat.private.index');
    Route::get('/chat/privat/neu', [$pc, 'create'])->name('chat.private.create');
    Route::get('/chat/privat/personen', [$pc, 'contacts'])->middleware('throttle:120,1')->name('chat.private.contacts');
    Route::post('/chat/privat', [$pc, 'store'])->middleware('throttle:20,1')->name('chat.private.store');
    Route::get('/chat/privat/{id}', [$pc, 'show'])->whereUuid('id')->name('chat.private.show');
    Route::get('/chat/privat/{id}/messages', [$pc, 'messages'])->whereUuid('id')->name('chat.private.messages');
    Route::post('/chat/privat/{id}', [$pc, 'post'])->whereUuid('id')->middleware('throttle:30,1')->name('chat.private.post');
    Route::get('/chat/privat/{id}/personen', [$pc, 'mentions'])->whereUuid('id')->middleware('throttle:120,1')->name('chat.private.mentions');
    Route::put('/chat/privat/{id}/name', [$pc, 'rename'])->whereUuid('id')->middleware('throttle:20,1')->name('chat.private.rename');
    Route::put('/chat/privat/{id}/archive', [$pc, 'archive'])->whereUuid('id')->name('chat.private.archive');
    Route::get('/chat', [\App\Http\Controllers\ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/mentions', [\App\Http\Controllers\ChatController::class, 'mentions'])->name('chat.mentions');
    Route::get('/chat/refs', [\App\Http\Controllers\ChatController::class, 'refs'])->middleware('throttle:120,1')->name('chat.refs');
    // Ideen und Support-Tickets
    Route::get('/chat/items/{id}', [\App\Http\Controllers\ChatItemController::class, 'show'])->name('chat.items.show');
    Route::post('/chat/items/{id}/comments', [\App\Http\Controllers\ChatItemController::class, 'comment'])->middleware('throttle:30,1')->name('chat.items.comment');
    Route::post('/chat/items/{id}/vote', [\App\Http\Controllers\ChatItemController::class, 'vote'])->middleware('throttle:60,1')->name('chat.items.vote');
    Route::put('/chat/items/{id}/status', [\App\Http\Controllers\ChatItemController::class, 'status'])->name('chat.items.status');
    Route::put('/chat/items/{id}/move', [\App\Http\Controllers\ChatItemController::class, 'move'])->name('chat.items.move');
    Route::put('/chat/categories/{id}', [\App\Http\Controllers\ChatItemController::class, 'updateCategory'])->name('chat.categories.update');
    Route::delete('/chat/categories/{id}', [\App\Http\Controllers\ChatItemController::class, 'destroyCategory'])->name('chat.categories.destroy');
    Route::post('/chat/{slug}/items', [\App\Http\Controllers\ChatItemController::class, 'store'])->middleware('throttle:20,1')->name('chat.items.store');
    Route::post('/chat/{slug}/categories', [\App\Http\Controllers\ChatItemController::class, 'storeCategory'])->name('chat.categories.store');
    Route::get('/chat/{slug}/tickets', [\App\Http\Controllers\ChatItemController::class, 'list'])->name('chat.tickets.list');

    Route::post('/chat/channels', [\App\Http\Controllers\ChatController::class, 'storeChannel'])->name('chat.channels.store');
    Route::put('/chat/channels/{id}', [\App\Http\Controllers\ChatController::class, 'updateChannel'])->name('chat.channels.update');
    Route::delete('/chat/channels/{id}', [\App\Http\Controllers\ChatController::class, 'destroyChannel'])->name('chat.channels.destroy');
    Route::get('/chat/{slug}', [\App\Http\Controllers\ChatController::class, 'show'])->name('chat.show');
    Route::get('/chat/{slug}/messages', [\App\Http\Controllers\ChatController::class, 'messages'])->name('chat.messages');
    Route::post('/chat/{slug}', [\App\Http\Controllers\ChatController::class, 'post'])->middleware('throttle:30,1')->name('chat.post');
    Route::delete('/chat/messages/{id}', [\App\Http\Controllers\ChatController::class, 'destroyMessage'])->name('chat.messages.destroy');
    Route::get('/search/people', [\App\Http\Controllers\People\PersonSearchController::class, 'index'])->middleware('throttle:40,1')->name('persons.search');
    // Personen: Liste für Mitarbeiter mit Leserecht, sonst nur die Personensuche (gleiche Adresse für alle)
    Route::get('/people', [PersonController::class, 'index'])->name('people.index');
    Route::get('/people/groups', [\App\Http\Controllers\People\GroupController::class, 'index'])->name('people.groups');   // Leser: alle Gruppen, Leiter: ihre Gruppen
    Route::post('/search/people/nda', [\App\Http\Controllers\People\PersonSearchController::class, 'acceptNda'])->name('persons.nda');
    Route::post('/search/people/{id}/request', [\App\Http\Controllers\People\PersonSearchController::class, 'request'])->middleware('throttle:10,1')->name('persons.contact-request');
    Route::post('/search/people/{id}/invite', [\App\Http\Controllers\People\PersonSearchController::class, 'invite'])->middleware('throttle:10,1')->name('persons.invite');
    Route::get('/info/{slug}', [\App\Http\Controllers\InfoController::class, 'show'])->name('info.show');
    // Hilfe für Anwender: ganze Hilfe und ein Thema als Fenster (Kontexthilfe, blaues i)
    Route::get('/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('help.index');
    Route::get('/help/{topic}', [\App\Http\Controllers\HelpController::class, 'show'])->where('topic', '[a-z0-9-]+')->name('help.show');
    // Tutorial durch das Portal beim ersten Login: gesehen
    Route::post('/tour/seen', [\App\Http\Controllers\TourController::class, 'seen'])->name('tour.seen');
    // Plugins: Rahmen-Seite mit dem eingebetteten Plugin (Recht plugin.<id>.view, Prüfung im Controller)
    Route::get('/apps/{id}/{path?}', [\App\Http\Controllers\PluginAppController::class, 'show'])->where('id', '[a-z][a-z0-9-]{1,39}')->where('path', '.*')->name('apps.show');
    // Synology-Dienste (Anmeldung & SSO → «Synology-Dienste einbetten»): Rahmen-Seite mit dem Dienst der Synology
    Route::get('/seiten/{item}/{tab?}', [\App\Http\Controllers\LinkPageController::class, 'show'])->where(['item' => '[a-z0-9-]+', 'tab' => '[a-z0-9-]+'])->name('links.show');
    Route::get('/synology/{service}', [\App\Http\Controllers\SynologyController::class, 'show'])->where('service', '[a-z]+')->name('synology.show');
    Route::get('/rota', [\App\Http\Controllers\Rota\RotaController::class, 'index'])->name('rota.index');
    // Dienstplan einteilen (rota.write) – Prüfung im Controller
    $rota = \App\Http\Controllers\Rota\RotaController::class;
    Route::post('/rota/assign', [$rota, 'assign'])->name('rota.assign');
    Route::delete('/rota/slots/{id}', [$rota, 'unassign'])->name('rota.unassign');
    Route::post('/rota/toggle', [$rota, 'toggle'])->name('rota.toggle');
    Route::post('/rota/draft', [$rota, 'draftPlan'])->name('rota.draft');
    Route::post('/rota/draft/accept', [$rota, 'draftAccept'])->name('rota.draft.accept');
    Route::delete('/rota/draft', [$rota, 'draftDiscard'])->name('rota.draft.discard');
    Route::post('/rota/events/{event}/duties', [$rota, 'eventDuty'])->name('rota.events.duties');

    // Terminfinder (alle Angemeldeten)
    $f = \App\Http\Controllers\Finder\FinderController::class;
    Route::get('/finder', [$f, 'index'])->name('finder.index');
    Route::post('/finder', [$f, 'store'])->name('finder.store');
    Route::post('/finder/{id}/vote', [$f, 'vote'])->name('finder.vote');
    Route::post('/finder/{id}/close', [$f, 'close'])->name('finder.close');
    Route::post('/finder/{id}/reopen', [$f, 'reopen'])->name('finder.reopen');
    Route::delete('/finder/{id}', [$f, 'destroy'])->name('finder.destroy');
    Route::post('/finder/absences', [$f, 'addAbsence'])->name('finder.absences.store');
    Route::delete('/finder/absences/{id}', [$f, 'deleteAbsence'])->name('finder.absences.destroy');

    // Termine bearbeiten (events.write)
    $lp = \App\Http\Controllers\ListPageController::class;
    Route::get('/events/list', [$lp, 'show'])->defaults('key', 'events')->name('events.list');
    Route::get('/events/list/export', [$lp, 'export'])->defaults('key', 'events')->name('events.list.export');
    Route::get('/reservations/list', [$lp, 'show'])->defaults('key', 'reservations')->name('reservations.list');
    Route::get('/reservations/list/export', [$lp, 'export'])->defaults('key', 'reservations')->name('reservations.list.export');
    // Dienstbörse: Ersatz suchen, übernehmen, abtauschen (nur Beteiligte, Prüfung im Controller)
    $sw = \App\Http\Controllers\Rota\SwapController::class;
    Route::get('/rota/swaps', [$sw, 'index'])->name('rota.swaps');
    Route::get('/rota/swaps/new/{slot}', [$sw, 'create'])->whereUuid('slot')->name('rota.swaps.create');
    Route::post('/rota/swaps/new/{slot}', [$sw, 'store'])->whereUuid('slot')->middleware('throttle:10,1')->name('rota.swaps.store');
    Route::post('/rota/swaps/{id}/take', [$sw, 'take'])->whereUuid('id')->name('rota.swaps.take');
    Route::post('/rota/swaps/{id}/decline', [$sw, 'decline'])->whereUuid('id')->name('rota.swaps.decline');
    Route::delete('/rota/swaps/{id}', [$sw, 'cancel'])->whereUuid('id')->name('rota.swaps.cancel');
    $ic = \App\Http\Controllers\Rota\IcalController::class;
    Route::get('/rota/ical-links', [$ic, 'index'])->name('rota.ical');
    Route::post('/rota/ical-links/{person}', [$ic, 'link'])->name('rota.ical.link');
    $sc = \App\Http\Controllers\Rota\SettingsController::class;
    Route::get('/rota/settings', [$sc, 'show'])->name('rota.settings');
    Route::put('/rota/settings/user', [$sc, 'saveUser'])->name('rota.settings.user');
    Route::put('/rota/settings/global', [$sc, 'saveGlobal'])->name('rota.settings.global');
    $cc = \App\Http\Controllers\Rota\ConsensusController::class;
    Route::get('/rota/consensus', [$cc, 'index'])->name('rota.consensus');
    Route::post('/rota/consensus', [$cc, 'answer'])->name('rota.consensus.answer');
    Route::post('/rota/consensus/preference', [$cc, 'preference'])->name('rota.consensus.preference');
    $dc = \App\Http\Controllers\Rota\DutyController::class;
    Route::get('/rota/duties', [$dc, 'index'])->name('rota.duties');
    Route::get('/rota/duties/export', [$dc, 'export'])->name('rota.duties.export');
    Route::get('/rota/duties/new', [$dc, 'create'])->name('rota.duties.create');
    Route::post('/rota/duties', [$dc, 'store'])->name('rota.duties.store');
    Route::get('/rota/duties/{id}', [$dc, 'edit'])->name('rota.duties.edit');
    Route::put('/rota/duties/{id}', [$dc, 'update'])->name('rota.duties.update');
    Route::delete('/rota/duties/{id}', [$dc, 'destroy'])->name('rota.duties.destroy');
    Route::post('/rota/duties/{id}/people', [$dc, 'addPerson'])->name('rota.duties.people.add');
    Route::delete('/rota/duties/{id}/people/{person}', [$dc, 'removePerson'])->name('rota.duties.people.remove');
    Route::get('/rota/list', [$lp, 'show'])->defaults('key', 'rota')->name('rota.list');
    Route::get('/rota/list/export', [$lp, 'export'])->defaults('key', 'rota')->name('rota.list.export');
    Route::get('/events/new', [\App\Http\Controllers\Events\EventController::class, 'create'])->name('events.create');
    Route::post('/events', [\App\Http\Controllers\Events\EventController::class, 'store'])->name('events.store');
    Route::get('/events/{id}/edit', [\App\Http\Controllers\Events\EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{id}', [\App\Http\Controllers\Events\EventController::class, 'update'])->name('events.update');
    Route::delete('/events/{id}', [\App\Http\Controllers\Events\EventController::class, 'destroy'])->name('events.destroy');

    // Reservationen erfassen (Anfrage), bestätigen/ablehnen (reservations.manage)
    Route::get('/reservations/new', [\App\Http\Controllers\Reservations\ReservationController::class, 'create'])->name('reservations.create');
    Route::get('/reservations/busy', [\App\Http\Controllers\Reservations\ReservationController::class, 'busy'])->name('reservations.busy');   // Belegung zur gewählten Zeit (Raumauswahl)
    // Räume als Haus und Seite pro Raum (Verantwortliche, Raumordnung, Pläne)
    $rc = \App\Http\Controllers\Reservations\RoomController::class;
    Route::get('/rooms', [$rc, 'index'])->name('rooms.index');
    Route::get('/rooms/people', [$rc, 'people'])->name('rooms.people');   // Personen zum Eintragen als Verantwortliche
    Route::get('/rooms/{id}', [$rc, 'show'])->name('rooms.show');
    Route::put('/rooms/{id}', [$rc, 'update'])->name('rooms.update');
    Route::put('/rooms/{id}/notify', [$rc, 'notify'])->name('rooms.notify');
    Route::post('/rooms/{id}/files', [$rc, 'addFiles'])->name('rooms.files.store');
    Route::get('/rooms/{id}/files/{file}', [$rc, 'file'])->name('rooms.files.show');
    Route::post('/rooms/{id}/icon', [$rc, 'icon'])->name('rooms.icon');
    Route::delete('/rooms/{id}/files/{file}', [$rc, 'deleteFile'])->name('rooms.files.destroy');
    Route::put('/rooms/{id}/owner', [$rc, 'owner'])->name('rooms.owner');
    Route::get('/reservations/people', [\App\Http\Controllers\People\GroupController::class, 'lookup'])->middleware(['can:reservations.behalf', 'throttle:120,1'])->name('reservations.people');   // Personensuche für «Gebucht von»
    Route::post('/reservations', [\App\Http\Controllers\Reservations\ReservationController::class, 'store'])->name('reservations.store');
    Route::put('/reservations/{id}/status', [\App\Http\Controllers\Reservations\ReservationController::class, 'status'])->name('reservations.status');
    Route::post('/reservations/{id}/inquiry', [\App\Http\Controllers\Reservations\ReservationController::class, 'inquiry'])->middleware('throttle:10,1')->name('reservations.inquiry');   // Rückfrage (Couvert), auch Besucher
    Route::delete('/reservations/{id}', [\App\Http\Controllers\Reservations\ReservationController::class, 'destroy'])->name('reservations.destroy');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/impersonate/stop', [\App\Http\Controllers\Admin\ImpersonationController::class, 'stop'])->name('impersonate.stop');
    $ac = \App\Http\Controllers\AccountController::class;
    Route::get('/account', [$ac, 'show'])->name('account');
    Route::put('/account', [$ac, 'update'])->name('account.update');
    $av = \App\Http\Controllers\AvatarController::class;
    Route::post('/account/avatar', [$av, 'store'])->middleware('throttle:20,1')->name('account.avatar');
    Route::delete('/account/avatar', [$av, 'destroy'])->name('account.avatar.destroy');
    Route::get('/avatar/{user}/{key}', [$av, 'show'])->whereNumber('user')->where('key', '[a-f0-9]{24}')->name('avatar');
    Route::put('/account/person', [$ac, 'personChange'])->name('account.person');
    Route::post('/account/membership', [$ac, 'membershipRequest'])->name('account.membership');
    Route::put('/account/password', [$ac, 'password'])->name('account.password');
    $tf = \App\Http\Controllers\TwoFactorController::class;
    Route::get('/account/second-factor', [$tf, 'setup'])->name('account.second-factor');
    Route::post('/account/second-factor', [$tf, 'enable'])->name('account.second-factor.enable');
    Route::delete('/account/second-factor', [$tf, 'disable'])->name('account.second-factor.disable');
    Route::put('/account/notify', [$ac, 'notify'])->name('account.notify');
    Route::post('/account/contact-requests/{id}/{decision}', [$ac, 'contactRequest'])->whereIn('decision', ['approve', 'reject', 'revoke'])->name('account.contact-request');

    $vc = \App\Http\Controllers\ViewController::class;
    Route::post('/views', [$vc, 'store'])->name('views.store');
    Route::put('/views/{id}', [$vc, 'update'])->name('views.update');
    Route::post('/views/{id}/share', [$vc, 'share'])->name('views.share');
    Route::post('/views/{id}/withdraw', [$vc, 'withdraw'])->name('views.withdraw');
    Route::delete('/views/{id}', [$vc, 'destroy'])->name('views.destroy');

    // Personen (Routen englisch, wie myChurchPortal: /people, /people/{id}, /people/new, /people/trash)
    Route::middleware(['tier:staff', 'people.access'])->prefix('people')->name('people.')->group(function () {
        Route::get('/export', [PersonController::class, 'export'])->name('export');
        Route::get('/export/emails', [PersonController::class, 'exportEmails'])->name('export.emails');
        Route::get('/new', [PersonController::class, 'create'])->name('create');
        Route::post('/', [PersonController::class, 'store'])->name('store');
        $g = \App\Http\Controllers\People\GroupController::class;
        Route::get('/groups/export', [$g, 'export'])->name('groups.export');
        Route::get('/groups/teams', [$g, 'kind'])->defaults('kind', 'teams')->name('groups.teams');
        Route::get('/groups/teams/export', [$g, 'export'])->defaults('kind', 'teams')->name('groups.teams.export');
        Route::get('/groups/mine', [$g, 'mine'])->name('groups.mine');
        $mr = \App\Http\Controllers\People\MemberRequestController::class;
        Route::get('/groups/requests', [$mr, 'index'])->name('groups.requests');
        Route::post('/groups/requests/{id}/approve', [$mr, 'approve'])->name('groups.requests.approve');
        Route::post('/groups/requests/{id}/reject', [$mr, 'reject'])->name('groups.requests.reject');
        Route::get('/groups/changes', [$g, 'changes'])->name('groups.changes');
        Route::post('/groups/changes/{id}/approve', [$g, 'approveChange'])->name('groups.changes.approve');
        Route::post('/groups/changes/{id}/reject', [$g, 'rejectChange'])->name('groups.changes.reject');
        // Kleingruppen: eigener Gruppentyp (nicht verschachtelt), vor /groups/{id}
        $sg = \App\Http\Controllers\People\SmallGroupController::class;
        Route::get('/groups/small', [$sg, 'index'])->name('groups.small');
        Route::get('/groups/small/export', [$sg, 'export'])->name('groups.small.export');
        Route::get('/groups/small/new', [$sg, 'create'])->name('small.create');
        Route::post('/groups/small', [$sg, 'store'])->name('small.store');
        Route::get('/groups/small/{id}', [$sg, 'show'])->name('small.show');
        Route::put('/groups/small/{id}', [$sg, 'update'])->name('small.update');
        Route::delete('/groups/small/{id}', [$sg, 'destroy'])->name('small.destroy');
        Route::get('/groups/small/{id}/emails', [$sg, 'emails'])->name('small.emails');
        Route::post('/groups/small/{id}/members', [$sg, 'addMember'])->name('small.members.add');
        Route::put('/groups/small/{id}/members/{person}', [$sg, 'setRole'])->name('small.members.role');
        Route::delete('/groups/small/{id}/members/{person}', [$sg, 'removeMember'])->name('small.members.remove');
        Route::get('/groups/new', [$g, 'create'])->name('groups.create');
        Route::post('/groups', [$g, 'store'])->name('groups.store');
        Route::get('/groups/{id}', [$g, 'show'])->name('groups.show');
        Route::put('/groups/{id}', [$g, 'update'])->name('groups.update');
        Route::put('/groups/{id}/advanced', [$g, 'advanced'])->name('groups.advanced');
        Route::delete('/groups/{id}', [$g, 'destroy'])->name('groups.destroy');
        Route::get('/groups/{id}/emails', [$g, 'emails'])->name('groups.emails');
        Route::post('/groups/{id}/members', [$g, 'addMember'])->name('groups.members.add');
        Route::put('/groups/{id}/members/{person}', [$g, 'setRole'])->name('groups.members.role');
        Route::delete('/groups/{id}/members/{person}', [$g, 'removeMember'])->name('groups.members.remove');
        Route::get('/lookup', [$g, 'lookup'])->name('lookup');
        $pc = \App\Http\Controllers\People\PersonChangeController::class;
        Route::get('/changes', [$pc, 'index'])->name('changes');
        Route::post('/changes/{id}/approve', [$pc, 'approve'])->name('changes.approve');
        Route::post('/changes/{id}/reject', [$pc, 'reject'])->name('changes.reject');
        $crc = \App\Http\Controllers\People\ContactRequestController::class;
        Route::get('/contact-requests', [$crc, 'index'])->name('contact-requests');
        Route::post('/contact-requests/{id}/{decision}', [$crc, 'decide'])->whereIn('decision', ['approve', 'reject'])->name('contact-requests.decide');
        Route::get('/trash', [PersonController::class, 'trash'])->name('trash');
        Route::get('/trash/export', [PersonController::class, 'trashExport'])->name('trash.export');
        Route::post('/trash/{id}/restore', [PersonController::class, 'restore'])->name('restore');
        Route::put('/{id}/access', [PersonController::class, 'access'])->name('access');
        Route::get('/{id}', [PersonController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [PersonController::class, 'edit'])->name('edit');
        Route::put('/{id}', [PersonController::class, 'update'])->name('update');
        Route::delete('/{id}', [PersonController::class, 'destroy'])->name('destroy');

        Route::post('/{id}/contacts', [PersonPartsController::class, 'storeContact'])->name('contacts.store');
        Route::delete('/{id}/contacts/{contact}', [PersonPartsController::class, 'destroyContact'])->name('contacts.destroy');
        Route::post('/{id}/addresses', [PersonPartsController::class, 'storeAddress'])->name('addresses.store');
        Route::delete('/{id}/addresses/{address}', [PersonPartsController::class, 'destroyAddress'])->name('addresses.destroy');
        Route::put('/{id}/household', [PersonPartsController::class, 'updateHousehold'])->name('household.update');
        Route::post('/{id}/relationships', [PersonPartsController::class, 'storeRelationship'])->name('relationships.store');
        Route::delete('/{id}/relationships/{relationship}', [PersonPartsController::class, 'destroyRelationship'])->name('relationships.destroy');
    });

    // Schlüssel: wer welchen hat, ausgeben und zurücknehmen (Rechte keys.view und keys.assign, Prüfung im Controller)
    Route::prefix('keys')->name('keys.')->controller(\App\Http\Controllers\KeyController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/people-export', 'exportPeople')->name('people.export');
        Route::get('/issued', 'issued')->name('issued');
        Route::get('/export', 'export')->name('export');
        Route::get('/people', 'people')->name('people');
        Route::get('/issue', 'create')->name('create');
        Route::post('/issue', 'issue')->name('issue');
        Route::post('/return', 'takeBack')->name('return');
        Route::post('/{id}/primary', 'makePrimary')->name('primary');
        Route::get('/{id}', 'show')->name('show');
    });

    // Infrastruktur: ohne Mindeststufe, damit auch ein Team aus Mitgliedern sie mit dem Recht reservations.resources betreuen kann (Prüfung im Controller)
    Route::prefix('admin')->name('admin.')->group(function () {
        // Räume und Material: gleiche Seiten, die Art steht als Vorgabe an der Route
        $res = \App\Http\Controllers\Admin\ResourceController::class;
        foreach (['resources' => 'room', 'material' => 'material'] as $path => $kind) {
            Route::get("/{$path}", [$res, 'index'])->defaults('kind', $kind)->name($path);
            Route::get("/{$path}/list", [$res, 'list'])->defaults('kind', $kind)->name("{$path}.list");
            Route::get("/{$path}/list/export", [$res, 'export'])->defaults('kind', $kind)->name("{$path}.export");
            Route::get("/{$path}/new", [$res, 'create'])->defaults('kind', $kind)->name("{$path}.create");
            Route::post("/{$path}", [$res, 'store'])->defaults('kind', $kind)->name("{$path}.save");
            Route::put("/{$path}/{id}", [$res, 'update'])->defaults('kind', $kind)->name("{$path}.update");
            Route::delete("/{$path}/{id}", [$res, 'destroy'])->defaults('kind', $kind)->name("{$path}.destroy");
        }
        Route::post('/resources/plans', [$res, 'plans'])->name('resources.plans');   // Pläne und Symbole vieler Räume auf einmal
        // Buchungseinheiten: was man reserviert, aus einem oder mehreren Räumen
        $unit = \App\Http\Controllers\Admin\UnitController::class;
        Route::get('/units', [$unit, 'index'])->name('units');
        Route::get('/units/export', [$unit, 'export'])->name('units.export');
        Route::get('/units/new', [$unit, 'create'])->name('units.create');
        Route::post('/units', [$unit, 'store'])->name('units.save');
        Route::get('/units/{id}', [$unit, 'edit'])->name('units.edit');
        Route::put('/units/{id}', [$unit, 'update'])->name('units.update');
        Route::delete('/units/{id}', [$unit, 'destroy'])->name('units.destroy');
        Route::post('/units/{id}/material', [$unit, 'material'])->name('units.material');
        // Schliessgruppen: welche Gruppen und Teams im Schliesssystem worauf berechtigt sind
        $access = \App\Http\Controllers\Admin\AccessGroupController::class;
        Route::get('/access-groups', [$access, 'index'])->name('access-groups');
        Route::get('/access-groups/export', [$access, 'export'])->name('access-groups.export');
        Route::get('/access-groups/new', [$access, 'create'])->name('access-groups.create');
        Route::get('/access-groups/example', [$access, 'example'])->name('access-groups.example');
        Route::post('/access-groups', [$access, 'store'])->name('access-groups.save');
        Route::post('/access-groups/file', [$access, 'file'])->name('access-groups.file');
        Route::post('/access-groups/grants', [$access, 'grant'])->name('access-groups.grant');
        Route::post('/access-groups/grants/{grant}', [$access, 'connect'])->name('access-groups.connect');
        Route::delete('/access-groups/grants/{grant}', [$access, 'revoke'])->name('access-groups.revoke');
        Route::get('/access-groups/{id}', [$access, 'show'])->name('access-groups.show');
        Route::put('/access-groups/{id}', [$access, 'update'])->name('access-groups.update');
        Route::delete('/access-groups/{id}', [$access, 'destroy'])->name('access-groups.destroy');
        // Schlüsselverwaltung: welche Schlüssel es gibt; ausgegeben wird unter /keys
        $key = \App\Http\Controllers\Admin\KeyController::class;
        Route::get('/keys', [$key, 'index'])->name('keys');
        Route::get('/keys/export', [$key, 'export'])->name('keys.export');
        Route::get('/keys/people', [$key, 'people'])->name('keys.people');
        Route::get('/keys/new', [$key, 'create'])->name('keys.create');
        Route::post('/keys', [$key, 'store'])->name('keys.save');
        Route::get('/keys/name', [$key, 'name'])->name('keys.name');
        Route::put('/keys/name', [$key, 'saveName'])->name('keys.name.save');
        Route::get('/keys/{id}', [$key, 'edit'])->name('keys.edit');
        Route::put('/keys/{id}', [$key, 'update'])->name('keys.update');
        Route::post('/keys/{id}/merge', [$key, 'merge'])->name('keys.merge');
        Route::delete('/keys/{id}', [$key, 'destroy'])->name('keys.destroy');
        Route::post('/resource-groups', [$res, 'saveGroup'])->name('resource-groups.save');
        Route::delete('/resource-groups/{id}', [$res, 'deleteGroup'])->name('resource-groups.destroy');
    });

    // Administration: Stufe Mitarbeiter plus das jeweilige Recht (Prüfung im Controller); Migration nur Admins
    Route::middleware('tier:staff')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
        Route::get('/users/synology', [UserController::class, 'synology'])->name('users.synology');
        Route::get('/users/synology/export', [UserController::class, 'synologyExport'])->name('users.synology.export');
        Route::post('/users/bulk', [UserController::class, 'bulk'])->name('users.bulk');
        Route::post('/users/synology/invite', [UserController::class, 'synologyInvite'])->name('users.synology.invite');
        Route::post('/users/synology/delete', [UserController::class, 'synologyDelete'])->name('users.synology.delete');
        Route::delete('/users/synology', [UserController::class, 'synologyDestroy'])->name('users.synology.destroy');
        Route::post('/users/synology/sync', [UserController::class, 'synologySync'])->name('users.synology.sync');
        Route::get('/users/{id}', [UserController::class, 'show'])->name('users.show');
        Route::post('/users/{id}/impersonate', [\App\Http\Controllers\Admin\ImpersonationController::class, 'start'])->name('users.impersonate');
        Route::post('/users/{id}/link-person', [UserController::class, 'linkPerson'])->name('users.link-person');
        Route::put('/users/{id}/lock', [UserController::class, 'lock'])->name('users.lock');
        Route::put('/users/{id}/admin', [UserController::class, 'admin'])->name('users.admin');
        Route::delete('/users/{id}/second-factor', [UserController::class, 'resetSecondFactor'])->name('users.second-factor');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::put('/users/{id}/email', [UserController::class, 'email'])->name('users.email');
        Route::put('/users/{id}/roles', [UserController::class, 'roles'])->name('users.roles');

        Route::get('/roles', [RoleController::class, 'index'])->name('roles');
        Route::post('/roles/matrix', [RoleController::class, 'matrix'])->name('roles.matrix');
        Route::put('/roles/rule/{level}', [RoleController::class, 'rule'])->name('roles.rule');
        Route::post('/roles/special', [RoleController::class, 'specialAdd'])->name('roles.special.add');
        Route::put('/roles/special/{id}', [RoleController::class, 'specialSave'])->name('roles.special.save');
        Route::delete('/roles/special/{id}', [RoleController::class, 'specialRemove'])->name('roles.special.remove');
        Route::post('/roles/kept/{id}', [RoleController::class, 'keptAssign'])->whereNumber('id')->name('roles.kept.assign');
        Route::delete('/roles/kept/{id}', [RoleController::class, 'keptDiscard'])->whereNumber('id')->name('roles.kept.discard');
        Route::post('/roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('/roles/{id}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('/roles/{id}', [RoleController::class, 'destroy'])->name('roles.destroy');

        $c = \App\Http\Controllers\Admin\CatalogController::class;
        Route::get('/support', [\App\Http\Controllers\ChatItemController::class, 'categories'])->name('support');
        Route::get('/event-groups', [$c, 'eventGroups'])->name('event-groups');
        Route::get('/event-groups/tones', [$c, 'eventGroupTones'])->name('event-groups.tones');
        Route::post('/event-groups', [$c, 'saveEventGroup'])->name('event-groups.save');
        Route::delete('/event-groups/{id}', [$c, 'deleteEventGroup'])->name('event-groups.destroy');

        $pg = \App\Http\Controllers\Admin\PageController::class;
        Route::get('/pages', [$pg, 'index'])->name('pages');
        Route::get('/pages/export', [$pg, 'export'])->name('pages.export');
        Route::get('/pages/new', [$pg, 'create'])->name('pages.create');
        Route::post('/pages', [$pg, 'save'])->name('pages.store');
        Route::post('/pages/preview', [$pg, 'preview'])->name('pages.preview');
        Route::get('/pages/{id}', [$pg, 'edit'])->name('pages.edit');
        Route::put('/pages/{id}', [$pg, 'save'])->name('pages.update');
        Route::delete('/pages/{id}', [$pg, 'destroy'])->name('pages.destroy');
        Route::post('/links', [$pg, 'saveLink'])->name('links.save');
        Route::delete('/links/{id}', [$pg, 'destroyLink'])->name('links.destroy');

        $n = \App\Http\Controllers\Admin\NewsController::class;
        Route::get('/news', [$n, 'index'])->name('news');
        Route::post('/news', [$n, 'save'])->name('news.save');
        Route::delete('/news/{id}', [$n, 'destroy'])->name('news.destroy');

        $reg = \App\Http\Controllers\Admin\RegistrationController::class;
        Route::get('/registrations', [$reg, 'index'])->name('registrations');
        Route::post('/registrations/{id}/approve', [$reg, 'approve'])->name('registrations.approve');
        Route::post('/registrations/{id}/reject', [$reg, 'reject'])->name('registrations.reject');

        $a = \App\Http\Controllers\Admin\AuthSettingsController::class;
        Route::get('/auth', [$a, 'index'])->name('auth');
        Route::put('/auth', [$a, 'save'])->name('auth.save');

        $v = \App\Http\Controllers\Admin\ViewAdminController::class;
        Route::get('/views', [$v, 'index'])->name('views');
        Route::post('/views/{id}/approve', [$v, 'approve'])->name('views.approve');
        Route::post('/views/{id}/reject', [$v, 'reject'])->name('views.reject');
        Route::post('/views/{id}/unpublish', [$v, 'unpublish'])->name('views.unpublish');
        Route::delete('/views/{id}', [$v, 'destroy'])->name('views.destroy');

        Route::get('/audit', [AuditController::class, 'index'])->name('audit');
        Route::put('/audit/retention', [AuditController::class, 'retention'])->name('audit.retention');

        Route::get('/system', [SystemController::class, 'index'])->name('system');
        Route::post('/system/update-check', [SystemController::class, 'updateCheck'])->name('system.update-check');
        Route::post('/system/update-install', [SystemController::class, 'updateInstall'])->name('system.update-install');
        Route::put('/system/maintenance',[SystemController::class, 'maintenance'])->name('system.maintenance');
        Route::post('/system/backups', [SystemController::class, 'backup'])->name('system.backup');
        $sch = \App\Http\Controllers\Admin\ScheduleController::class;
        Route::get('/schedule', [$sch, 'index'])->name('schedule');
        Route::post('/schedule/renew', [$sch, 'renew'])->name('schedule.renew');
        Route::post('/schedule/{key}/run', [$sch, 'run'])->name('schedule.run');
        $sec = \App\Http\Controllers\Admin\SecurityController::class;
        Route::get('/security', [$sec, 'index'])->name('security');
        Route::post('/security/run', [$sec, 'run'])->name('security.run');
        Route::post('/security/external', [$sec, 'external'])->name('security.external');
        Route::put('/security/hosting', [$sec, 'hosting'])->name('security.hosting');
        Route::put('/security/checklist', [$sec, 'confirm'])->name('security.confirm');
        Route::get('/system/backups/{name}', [SystemController::class, 'download'])->name('system.backup.download');
        Route::get('/settings', [SystemController::class, 'settings'])->name('settings');
        Route::put('/settings', [SystemController::class, 'saveSettings'])->name('settings.save');
        Route::put('/settings/mail', [SystemController::class, 'saveMail'])->name('settings.mail');
        Route::post('/settings/mail/test', [SystemController::class, 'testMail'])->middleware('throttle:10,1')->name('settings.mail.test');
        Route::post('/settings/logo', [SystemController::class, 'saveLogo'])->name('settings.logo');
        Route::delete('/settings/logo', [SystemController::class, 'resetLogo'])->name('settings.logo.reset');
        Route::get('/fields', [FieldController::class, 'index'])->name('fields');
        Route::post('/fields', [FieldController::class, 'save'])->name('fields.save');
        Route::put('/fields/{id}/archive', [FieldController::class, 'archive'])->name('fields.archive');
        Route::post('/fields/{id}/move', [FieldController::class, 'move'])->name('fields.move');
        Route::delete('/fields/{id}', [FieldController::class, 'destroy'])->name('fields.destroy');

        Route::get('/import', [ImportController::class, 'index'])->name('import');
        Route::get('/import/templates/{file?}', [ImportController::class, 'templates'])->name('import.templates');
        Route::post('/import/check', [ImportController::class, 'check'])->name('import.check');
        Route::get('/import/runs/{id}', [ImportController::class, 'show'])->name('import.show');
        Route::post('/import/runs/{id}/execute', [ImportController::class, 'execute'])->name('import.execute');
        Route::post('/import/runs/{id}/discard', [ImportController::class, 'discard'])->name('import.discard');
        Route::post('/import/runs/{id}/undo', [ImportController::class, 'undo'])->name('import.undo');
        Route::get('/import/profiles/new', [ImportController::class, 'editProfile'])->name('import.profiles.create');
        Route::get('/import/profiles/{id}/edit', [ImportController::class, 'editProfile'])->name('import.profiles.edit');
        Route::post('/import/profiles', [ImportController::class, 'saveProfile'])->name('import.profiles.save');
        Route::delete('/import/profiles/{id}', [ImportController::class, 'deleteProfile'])->name('import.profiles.destroy');
        Route::get('/import/profiles/{id}/download', [ImportController::class, 'downloadProfile'])->name('import.profiles.download');
        Route::post('/import/wizard', [ImportController::class, 'wizardUpload'])->name('import.wizard');
        Route::get('/import/wizard/{token}', [ImportController::class, 'wizardMap'])->name('import.wizard.map');
        Route::post('/import/wizard/{token}', [ImportController::class, 'wizardSave'])->name('import.wizard.save');

        $pl = \App\Http\Controllers\Admin\PluginController::class;
        Route::get('/plugins', [$pl, 'index'])->name('plugins');
        Route::get('/plugins/export', [$pl, 'export'])->name('plugins.export');
        Route::post('/plugins/stage', [$pl, 'stage'])->name('plugins.stage');
        Route::post('/plugins/catalog', [$pl, 'refreshCatalog'])->name('plugins.catalog');
        Route::get('/plugins/staged/{token}', [$pl, 'confirm'])->name('plugins.confirm');
        Route::post('/plugins/staged/{token}', [$pl, 'install'])->name('plugins.install');
        Route::delete('/plugins/staged/{token}', [$pl, 'discard'])->name('plugins.discard');
        Route::get('/plugins/{id}', [$pl, 'show'])->name('plugins.show');
        Route::put('/plugins/{id}/config', [$pl, 'saveConfig'])->name('plugins.config');
        Route::put('/plugins/{id}/scopes', [$pl, 'saveScopes'])->name('plugins.scopes');
        Route::put('/plugins/{id}/active', [$pl, 'active'])->name('plugins.active');
        Route::put('/plugins/{id}/menu', [$pl, 'saveMenu'])->name('plugins.menu');
        Route::post('/plugins/{id}/keys', [$pl, 'rotate'])->name('plugins.keys');
        Route::post('/plugins/{id}/check', [$pl, 'check'])->name('plugins.check');
        Route::post('/plugins/{id}/update', [$pl, 'updateFromGit'])->name('plugins.update');
        Route::delete('/plugins/{id}', [$pl, 'destroy'])->name('plugins.destroy');

        Route::get('/design', [DesignController::class, 'index'])->name('design');
        Route::get('/menu', [\App\Http\Controllers\Admin\MenuController::class, 'index'])->name('menu');
        Route::put('/menu', [\App\Http\Controllers\Admin\MenuController::class, 'save'])->name('menu.save');
        Route::put('/design', [DesignController::class, 'save'])->name('design.save');

        Route::middleware('tier:admin')->group(function () {
            Route::get('/migration', [MigrationController::class, 'index'])->name('migration');
            Route::post('/migration', [MigrationController::class, 'run'])->name('migration.run');
            Route::get('/reset', [\App\Http\Controllers\Admin\FactoryResetController::class, 'index'])->name('reset');
            Route::post('/reset', [\App\Http\Controllers\Admin\FactoryResetController::class, 'run'])->name('reset.run');
        });
    });
});
