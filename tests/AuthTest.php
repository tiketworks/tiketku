<?php
// Role-based access rules (helpers/Auth.php). No database needed.
require_once __DIR__ . '/../helpers/Auth.php';

function as_session(array $s): void { $_SESSION = $s; }

as_session([]);
t_eq('guest', Auth::role(), 'no session -> guest');
t_ok(!Auth::isLoggedIn(), 'guest is not logged in');
t_ok(!Auth::isEventManager(), 'guest cannot manage events');

as_session(['user_id' => 5, 'role' => 'user']);
t_ok(Auth::isLoggedIn(), 'student is logged in');
t_ok(!Auth::isAdmin(), 'student is not admin');
t_ok(!Auth::isEventManager(), 'student cannot create events');
t_ok(!Auth::canManageEvent(1), 'student cannot manage any event');

as_session(['user_id' => 1, 'role' => 'admin']);
t_ok(Auth::isAdmin(), 'admin is admin');
t_ok(Auth::isEventManager(), 'admin can create events');
t_ok(Auth::canManageEvent(1) && Auth::canManageEvent(2), 'admin can manage every event');

as_session(['user_id' => 2, 'role' => 'organizer', 'organizer_id' => 1]);
t_ok(Auth::isOrganizer(), 'organizer with organization is organizer');
t_ok(Auth::canManageEvent(1), 'organizer can manage own organization event');
t_ok(!Auth::canManageEvent(2), 'organizer cannot manage another organization event');

as_session(['user_id' => 3, 'role' => 'organizer']);
t_ok(!Auth::isOrganizer(), 'organizer without organization_id is denied');
t_ok(!Auth::canManageEvent(1), 'organizer without organization_id manages nothing');

$_SESSION = [];
