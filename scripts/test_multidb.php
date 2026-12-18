<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use VoxDroid\EMS\AdminService;
use VoxDroid\EMS\AuthService;
use VoxDroid\EMS\CalendarService;
use VoxDroid\EMS\CommentService;
use VoxDroid\EMS\Config;
use VoxDroid\EMS\Database;
use VoxDroid\EMS\EventService;
use VoxDroid\EMS\Router;

$cfg = Config::fromArray(getenv(), dirname(__DIR__));
$driver = $cfg->dbDriver;
$pdo = Database::connect($cfg);

// 1. Idempotent migrations & default seeding
Database::migrate($pdo);
Database::migrate($pdo);

$now = '2026-12-18 09:00:00';
Database::seedDefaults($pdo, $now);
Database::seedDefaults($pdo, $now);

$auth = new AuthService($pdo);
$events = new EventService($pdo);
$comments = new CommentService($pdo);
$calendar = new CalendarService($pdo);
$admin = new AdminService($pdo);

// 2. Auth register + login
$reg = $auth->register('dbtester', 'dbtester@ems.local', 'StrongPass123', $now);
if (!$reg['ok']) {
    throw new RuntimeException("Register failed on {$driver}: " . json_encode($reg));
}
$login = $auth->login('dbtester', 'StrongPass123');
if (!$login['ok']) {
    throw new RuntimeException("Login failed on {$driver}: " . json_encode($login));
}
$uid = (int) $login['user']['id'];

// 3. Event request, approval, conflict detection, voting
$ev = $events->createRequest($uid, 'Live DB Event', 'Testing ' . $driver, 'Main Auditorium', '2027-02-10 10:00:00', '2027-02-10 11:30:00', $now);
if (!$ev['ok']) {
    throw new RuntimeException("createRequest failed on {$driver}: " . json_encode($ev));
}
$eid = (int) $ev['event_id'];

$rev = $events->reviewEvent($eid, 'active', 'Approved on ' . $driver);
if (!$rev['ok']) {
    throw new RuntimeException("reviewEvent failed on {$driver}: " . json_encode($rev));
}

if (!$events->hasFacilityConflict('Main Auditorium', '2027-02-10 10:30:00', '2027-02-10 12:00:00')) {
    throw new RuntimeException("Expected facility conflict on {$driver}");
}

$vote = $events->vote($eid, $uid, 'like');
if (!$vote['ok'] || $vote['likes'] !== 1) {
    throw new RuntimeException("Event vote failed on {$driver}: " . json_encode($vote));
}

// 4. Comments add, edit, vote
$cAdd = $comments->add($eid, $uid, 'Great venue on ' . $driver, $now);
if (!$cAdd['ok']) {
    throw new RuntimeException("Comment add failed on {$driver}: " . json_encode($cAdd));
}
$cid = (int) $cAdd['comment_id'];
$cEdit = $comments->edit($cid, $uid, 'Edited comment on ' . $driver, $now);
if (!$cEdit['ok']) {
    throw new RuntimeException("Comment edit failed on {$driver}: " . json_encode($cEdit));
}
$cVote = $comments->vote($cid, $uid, 'like');
if (!$cVote['ok'] || $cVote['likes'] !== 1) {
    throw new RuntimeException("Comment vote failed on {$driver}: " . json_encode($cVote));
}

// 5. RFC 5545 ICS export + escaped LIKE search
$ics = $calendar->exportIcs($now);
if (!str_contains($ics, 'BEGIN:VCALENDAR') || !str_contains($ics, 'Live DB Event')) {
    throw new RuntimeException("ICS export missing event on {$driver}");
}
$found = $events->listEvents(null, 'Live DB');
if (count($found) < 1) {
    throw new RuntimeException("Search failed on {$driver}");
}

// 6. Backup export, transactional restore, and post-restore inserts (sequence / AUTO_INCREMENT check)
$backupJson = $admin->exportBackupJson($now);
$restored = $admin->restoreBackupJson($backupJson);
if (!$restored['ok']) {
    throw new RuntimeException("Backup restore failed on {$driver}: " . json_encode($restored));
}

$reg2 = $auth->register('postrestore', 'postrestore@ems.local', 'StrongPass123', $now);
if (!$reg2['ok']) {
    throw new RuntimeException("Post-restore register failed on {$driver}: " . json_encode($reg2));
}
$ev2 = $events->createRequest((int) $reg2['user_id'], 'Post-Restore Event', 'Sequence check', 'Media Lab', '2027-02-12 14:00:00', '2027-02-12 15:00:00', $now);
if (!$ev2['ok']) {
    throw new RuntimeException("Post-restore event insert failed on {$driver}: " . json_encode($ev2));
}

// 7. Router dispatch check
$router = new Router($pdo, dirname(__DIR__) . '/templates', 'EMS');
$session = [];
$home = $router->dispatch('GET', '/', [], [], $session, $now);
if ($home['status'] !== 200) {
    throw new RuntimeException("Router GET / failed on {$driver}");
}

echo "PASS [{$driver}]: migrate x2, seed x2, auth, events, conflict, votes, comments, search, ICS, backup+restore, post-restore inserts, router\n";
