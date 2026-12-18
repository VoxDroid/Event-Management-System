<?php

declare(strict_types=1);

namespace VoxDroid\EMS;

use PDO;

final class Router
{
    private AuthService $auth;
    private EventService $events;
    private CommentService $comments;
    private AdminService $admin;
    private CalendarService $calendar;

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $templateDir,
        private readonly string $appName = 'EMS — Event Management System',
    ) {
        $this->auth = new AuthService($pdo);
        $this->events = new EventService($pdo);
        $this->comments = new CommentService($pdo);
        $this->admin = new AdminService($pdo);
        $this->calendar = new CalendarService($pdo);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $session
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public function dispatch(string $method, string $path, array $query, array $post, array &$session, string $now): array
    {
        $method = strtoupper($method);
        $cleanPath = '/' . trim((string) parse_url($path, PHP_URL_PATH), '/');
        if ($cleanPath === '/index.php') {
            $cleanPath = '/';
        }

        $this->events->syncStatuses($now);

        $currentUser = null;
        if (isset($session['user_id'])) {
            $currentUser = $this->auth->findById((int) $session['user_id']);
            if ($currentUser === null) {
                $session = [];
            } elseif ((int) $currentUser['is_active'] !== 1 && $cleanPath !== '/logout') {
                return $this->html(403, 'error', [
                    'code' => 403,
                    'heading' => 'Account Suspended',
                    'message' => 'Your account is currently suspended. Contact a system administrator to restore access.',
                ], $currentUser, $session);
            }
        }

        if ($method === 'POST' && !Security::verifyCsrf($session, isset($post['csrf_token']) ? (string) $post['csrf_token'] : null)) {
            return $this->html(403, 'error', [
                'code' => 403,
                'heading' => 'Invalid Security Token',
                'message' => 'Your session security token expired or did not match. Reload the page and try again.',
            ], $currentUser, $session);
        }

        // JSON API endpoints
        if ($cleanPath === '/api/health') {
            return $this->json(200, ['status' => 'ok', 'app' => $this->appName, 'stats' => $this->admin->dashboardStats()]);
        }

        if ($cleanPath === '/api/conflict') {
            $facility = (string) ($query['facility'] ?? '');
            $start = (string) ($query['start'] ?? '');
            $end = (string) ($query['end'] ?? '');
            $startTs = strtotime($start);
            $endTs = strtotime($end);
            if ($facility === '' || $startTs === false || $endTs === false || $endTs <= $startTs) {
                return $this->json(400, ['conflict' => false, 'error' => 'Provide valid facility, start, and end timestamps.']);
            }
            $conflict = $this->events->hasFacilityConflict(
                $facility,
                date('Y-m-d H:i:s', $startTs),
                date('Y-m-d H:i:s', $endTs)
            );
            return $this->json(200, ['conflict' => $conflict]);
        }

        if ($cleanPath === '/calendar.ics') {
            return [
                'status' => 200,
                'headers' => array_merge(Security::headers(), [
                    'Content-Type' => 'text/calendar; charset=utf-8',
                    'Content-Disposition' => 'attachment; filename="ems-schedule.ics"',
                ]),
                'body' => $this->calendar->exportIcs(),
            ];
        }

        // Authentication routes
        if ($cleanPath === '/logout' && $method === 'POST') {
            $session = [];
            return $this->redirect('/');
        }

        if ($cleanPath === '/login') {
            if ($method === 'POST') {
                $res = $this->auth->login((string) ($post['identifier'] ?? ''), (string) ($post['password'] ?? ''));
                if ($res['ok']) {
                    $session['user_id'] = (int) $res['user']['id'];
                    $session['flash'] = ['type' => 'success', 'text' => 'Signed in as ' . (string) $res['user']['username'] . '.'];
                    return $this->redirect('/');
                }
                return $this->html(401, 'auth', ['mode' => 'login', 'error' => $res['error']], null, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'login'], $currentUser, $session);
        }

        if ($cleanPath === '/register') {
            if ($method === 'POST') {
                $res = $this->auth->register(
                    (string) ($post['username'] ?? ''),
                    (string) ($post['email'] ?? ''),
                    (string) ($post['password'] ?? ''),
                    $now
                );
                if ($res['ok']) {
                    $session['user_id'] = (int) $res['user_id'];
                    $session['flash'] = ['type' => 'success', 'text' => 'Account created and signed in.'];
                    return $this->redirect('/');
                }
                return $this->html(422, 'auth', ['mode' => 'register', 'error' => $res['error']], null, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'register'], $currentUser, $session);
        }

        if ($cleanPath === '/recover') {
            if ($method === 'POST') {
                if (isset($post['reset_token']) && (string) $post['reset_token'] !== '') {
                    $res = $this->auth->resetPassword((string) $post['reset_token'], (string) ($post['new_password'] ?? ''), $now);
                    if ($res['ok']) {
                        $session['flash'] = ['type' => 'success', 'text' => 'Password updated. You can now sign in.'];
                        return $this->redirect('/login');
                    }
                    return $this->html(422, 'auth', ['mode' => 'recover', 'error' => $res['error']], $currentUser, $session);
                }
                $res = $this->auth->createResetToken((string) ($post['email'] ?? ''), $now);
                if ($res['ok']) {
                    return $this->html(200, 'auth', ['mode' => 'recover', 'notice' => 'Recovery token issued: ' . (string) $res['token']], $currentUser, $session);
                }
                return $this->html(404, 'auth', ['mode' => 'recover', 'error' => $res['error']], $currentUser, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'recover'], $currentUser, $session);
        }

        // Main dashboard / event feed
        if ($cleanPath === '/') {
            $status = isset($query['status']) ? (string) $query['status'] : '';
            $q = isset($query['q']) ? (string) $query['q'] : '';
            $facility = isset($query['facility']) ? (string) $query['facility'] : '';
            return $this->html(200, 'home', [
                'events' => $this->events->listEvents($status !== '' ? $status : null, $q !== '' ? $q : null, $facility !== '' ? $facility : null),
                'stats' => $this->admin->dashboardStats(),
                'filterStatus' => $status,
                'filterQuery' => $q,
                'filterFacility' => $facility,
                'facilities' => Database::FACILITIES,
            ], $currentUser, $session);
        }

        if ($cleanPath === '/calendar') {
            $year = isset($query['year']) ? (int) $query['year'] : (int) date('Y', strtotime($now));
            $month = isset($query['month']) ? (int) $query['month'] : (int) date('n', strtotime($now));
            return $this->html(200, 'calendar', [
                'calendar' => $this->calendar->buildMonth($year, $month),
                'facilities' => Database::FACILITIES,
            ], $currentUser, $session);
        }

        if ($cleanPath === '/event') {
            $eventId = isset($query['id']) ? (int) $query['id'] : (int) ($post['event_id'] ?? 0);
            $event = $this->events->findById($eventId);
            if ($event === null) {
                return $this->html(404, 'error', ['code' => 404, 'heading' => 'Event Not Found', 'message' => 'The requested event does not exist.'], $currentUser, $session);
            }

            if ($method === 'POST') {
                if ($currentUser === null) {
                    return $this->redirect('/login');
                }
                $action = (string) ($post['action'] ?? '');
                $uid = (int) $currentUser['id'];
                if ($action === 'vote_event') {
                    $this->events->vote($eventId, $uid, (string) ($post['vote_type'] ?? ''));
                } elseif ($action === 'add_comment') {
                    $res = $this->comments->add($eventId, $uid, (string) ($post['body'] ?? ''), $now);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment posted.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'edit_comment') {
                    $res = $this->comments->edit((int) ($post['comment_id'] ?? 0), $uid, (string) ($post['body'] ?? ''), $now);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment updated.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'delete_comment') {
                    $res = $this->comments->delete((int) ($post['comment_id'] ?? 0), $uid, (string) $currentUser['role'] === 'admin');
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment deleted.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'vote_comment') {
                    $this->comments->vote((int) ($post['comment_id'] ?? 0), $uid, (string) ($post['vote_type'] ?? ''));
                }
                return $this->redirect('/event?id=' . $eventId);
            }

            return $this->html(200, 'event_detail', [
                'event' => $event,
                'comments' => $this->comments->listForEvent($eventId),
            ], $currentUser, $session);
        }

        // Authenticated user routes
        if ($cleanPath === '/request') {
            if ($currentUser === null) {
                return $this->redirect('/login');
            }
            if ((int) $currentUser['can_request_event'] !== 1) {
                return $this->html(403, 'error', ['code' => 403, 'heading' => 'Permission Required', 'message' => 'Your account does not have permission to submit event requests.'], $currentUser, $session);
            }
            if ($method === 'POST') {
                $res = $this->events->createRequest(
                    (int) $currentUser['id'],
                    (string) ($post['title'] ?? ''),
                    (string) ($post['description'] ?? ''),
                    (string) ($post['facility'] ?? ''),
                    (string) ($post['event_start'] ?? ''),
                    (string) ($post['event_end'] ?? ''),
                    $now
                );
                if ($res['ok']) {
                    $session['flash'] = ['type' => 'success', 'text' => 'Event request submitted for review.'];
                    return $this->redirect('/my-requests');
                }
                return $this->html(422, 'request_event', [
                    'facilities' => Database::FACILITIES,
                    'error' => $res['error'],
                    'old' => $post,
                ], $currentUser, $session);
            }
            return $this->html(200, 'request_event', ['facilities' => Database::FACILITIES, 'old' => []], $currentUser, $session);
        }

        if ($cleanPath === '/my-requests') {
            if ($currentUser === null) {
                return $this->redirect('/login');
            }
            if ($method === 'POST' && (string) ($post['action'] ?? '') === 'withdraw') {
                $res = $this->events->withdrawRequest((int) ($post['event_id'] ?? 0), (int) $currentUser['id']);
                $session['flash'] = $res['ok']
                    ? ['type' => 'success', 'text' => 'Pending request withdrawn.']
                    : ['type' => 'error', 'text' => (string) $res['error']];
                return $this->redirect('/my-requests');
            }
            return $this->html(200, 'my_requests', [
                'events' => $this->events->listByUser((int) $currentUser['id']),
            ], $currentUser, $session);
        }

        if ($cleanPath === '/profile') {
            if ($currentUser === null) {
                return $this->redirect('/login');
            }
            if ($method === 'POST') {
                $res = $this->auth->updateProfile(
                    (int) $currentUser['id'],
                    (string) ($post['email'] ?? ''),
                    isset($post['new_password']) ? (string) $post['new_password'] : null
                );
                if ($res['ok']) {
                    $session['flash'] = ['type' => 'success', 'text' => 'Profile updated.'];
                    return $this->redirect('/profile');
                }
                return $this->html(422, 'profile', ['error' => $res['error']], $currentUser, $session);
            }
            return $this->html(200, 'profile', [], $currentUser, $session);
        }

        // Admin console routes
        if ($cleanPath === '/admin') {
            if ($currentUser === null || (string) $currentUser['role'] !== 'admin') {
                return $this->html(403, 'error', ['code' => 403, 'heading' => 'Administrator Access Required', 'message' => 'This console is restricted to system administrators.'], $currentUser, $session);
            }

            if ($method === 'POST') {
                $action = (string) ($post['action'] ?? '');
                $actorId = (int) $currentUser['id'];
                if ($action === 'review_event') {
                    $res = $this->events->reviewEvent(
                        (int) ($post['event_id'] ?? 0),
                        (string) ($post['decision'] ?? ''),
                        (string) ($post['remarks'] ?? '')
                    );
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Event status updated.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'update_user') {
                    $res = $this->admin->updateUser(
                        (int) ($post['user_id'] ?? 0),
                        $actorId,
                        (string) ($post['role'] ?? 'user'),
                        isset($post['is_active']) && (string) $post['is_active'] === '1',
                        isset($post['can_request_event']) && (string) $post['can_request_event'] === '1',
                        isset($post['can_review_request']) && (string) $post['can_review_request'] === '1'
                    );
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'User permissions saved.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'delete_user') {
                    $res = $this->admin->deleteUser((int) ($post['user_id'] ?? 0), $actorId);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'User deleted.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'delete_comment') {
                    $res = $this->comments->delete((int) ($post['comment_id'] ?? 0), $actorId, true);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment removed.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'restore_backup') {
                    $res = $this->admin->restoreBackupJson((string) ($post['backup_json'] ?? ''));
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Database backup restored.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                }
                return $this->redirect('/admin');
            }

            if (isset($query['export']) && (string) $query['export'] === 'backup') {
                return [
                    'status' => 200,
                    'headers' => array_merge(Security::headers(), [
                        'Content-Type' => 'application/json; charset=utf-8',
                        'Content-Disposition' => 'attachment; filename="ems-backup.json"',
                    ]),
                    'body' => $this->admin->exportBackupJson(),
                ];
            }

            $tab = isset($query['tab']) ? (string) $query['tab'] : 'events';
            return $this->html(200, 'admin', [
                'tab' => $tab,
                'stats' => $this->admin->dashboardStats(),
                'events' => $this->events->listEvents(),
                'users' => $this->admin->listUsers(),
                'comments' => $this->admin->listAllComments(),
            ], $currentUser, $session);
        }

        return $this->html(404, 'error', ['code' => 404, 'heading' => 'Page Not Found', 'message' => 'The requested route does not exist.'], $currentUser, $session);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $currentUser
     * @param array<string, mixed> $session
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function html(int $status, string $template, array $data, ?array $currentUser, array &$session): array
    {
        $csrfToken = Security::csrfToken($session);
        $flash = $session['flash'] ?? null;
        unset($session['flash']);

        $appName = $this->appName;
        $user = $currentUser;
        extract($data, EXTR_SKIP);

        ob_start();
        require $this->templateDir . '/' . $template . '.php';
        $content = (string) ob_get_clean();

        ob_start();
        require $this->templateDir . '/layout.php';
        $html = (string) ob_get_clean();

        return [
            'status' => $status,
            'headers' => array_merge(Security::headers(), ['Content-Type' => 'text/html; charset=utf-8']),
            'body' => $html,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function json(int $status, array $payload): array
    {
        return [
            'status' => $status,
            'headers' => array_merge(Security::headers(), ['Content-Type' => 'application/json; charset=utf-8']),
            'body' => (string) json_encode($payload, JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function redirect(string $location): array
    {
        return [
            'status' => 302,
            'headers' => array_merge(Security::headers(), ['Location' => $location]),
            'body' => '',
        ];
    }
}
