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
     * @return array{status: int, headers: array<string, string>, body: string, regenerate_session?: bool, destroy_session?: bool}
     */
    public function dispatch(string $method, string $path, array $query, array $post, array &$session, string $now): array
    {
        $method = strtoupper($method);
        $parsedPath = str_contains($path, "\0") ? false : parse_url($path, PHP_URL_PATH);
        if (!is_string($parsedPath)) {
            if (str_starts_with(ltrim($path, '/'), 'api/')) {
                return $this->json(400, ['error' => 'Malformed request path.']);
            }
            return $this->html(400, 'error', ['code' => 400, 'heading' => 'Bad Request', 'message' => 'Malformed request path.'], null, $session);
        }

        $cleanPath = '/' . trim($parsedPath, '/');
        if ($cleanPath === '/index.php') {
            $cleanPath = '/';
        }
        $isApi = $cleanPath === '/api' || str_starts_with($cleanPath, '/api/');

        $this->events->syncStatuses($now);

        $currentUser = null;
        if (isset($session['user_id'])) {
            $currentUser = $this->auth->findById((int) $session['user_id']);
            if ($currentUser === null) {
                $session = [];
            } elseif ((int) $currentUser['is_active'] !== 1 && $cleanPath !== '/logout') {
                $session = [];
                if ($isApi) {
                    return $this->json(403, ['error' => 'Account suspended.'], destroySession: true);
                }
                return $this->html(403, 'error', [
                    'code' => 403,
                    'heading' => 'Account Suspended',
                    'message' => 'Your account is currently suspended. Contact a system administrator to restore access.',
                ], null, $session, destroySession: true);
            }
        }

        // JSON API endpoints (check method before CSRF so POST/PUT/DELETE get 405 Method Not Allowed)
        if ($cleanPath === '/api/health') {
            if (!in_array($method, ['GET', 'HEAD'], true)) {
                return $this->methodNotAllowed('GET, HEAD', true);
            }
            return $this->json(200, ['status' => 'ok', 'app' => $this->appName]);
        }

        if ($cleanPath === '/api/conflict') {
            if (!in_array($method, ['GET', 'HEAD'], true)) {
                return $this->methodNotAllowed('GET, HEAD', true);
            }
            $facility = self::strParam($query, 'facility');
            $start = self::strParam($query, 'start');
            $end = self::strParam($query, 'end');
            $startDt = EventService::parseTimestamp($start);
            $endDt = EventService::parseTimestamp($end);
            if (!in_array($facility, Database::FACILITIES, true) || $startDt === null || $endDt === null || $endDt <= $startDt) {
                return $this->json(400, ['conflict' => false, 'error' => 'Provide valid facility, start, and end timestamps.']);
            }
            $conflict = $this->events->hasFacilityConflict(
                $facility,
                $startDt->format('Y-m-d H:i:s'),
                $endDt->format('Y-m-d H:i:s')
            );
            return $this->json(200, ['conflict' => $conflict]);
        }

        if ($isApi) {
            return $this->json(404, ['error' => 'Not Found']);
        }

        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $csrfVal = isset($post['csrf_token']) && is_string($post['csrf_token']) ? $post['csrf_token'] : null;
            if (!Security::verifyCsrf($session, $csrfVal)) {
                return $this->html(403, 'error', [
                    'code' => 403,
                    'heading' => 'Invalid Security Token',
                    'message' => 'Your session security token expired or did not match. Reload the page and try again.',
                ], $currentUser, $session);
            }
        }

        if ($cleanPath === '/calendar.ics') {
            return [
                'status' => 200,
                'headers' => array_merge(Security::headers(), [
                    'Content-Type' => 'text/calendar; charset=utf-8',
                    'Content-Disposition' => 'attachment; filename="ems-schedule.ics"',
                ]),
                'body' => $this->calendar->exportIcs($now),
            ];
        }

        // Authentication routes
        if ($cleanPath === '/logout') {
            if ($method !== 'POST') {
                return $this->methodNotAllowed('POST', false);
            }
            $session = [];
            return $this->redirect('/', destroySession: true);
        }

        if ($cleanPath === '/login') {
            if ($method === 'POST') {
                $res = $this->auth->login(self::strParam($post, 'identifier'), self::strParam($post, 'password'));
                if ($res['ok']) {
                    $session['user_id'] = (int) $res['user']['id'];
                    unset($session['csrf_token']);
                    Security::csrfToken($session);
                    $session['flash'] = ['type' => 'success', 'text' => 'Signed in as ' . (string) $res['user']['username'] . '.'];
                    return $this->redirect('/', regenerateSession: true);
                }
                return $this->html(401, 'auth', ['mode' => 'login', 'error' => $res['error']], null, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'login'], $currentUser, $session);
        }

        if ($cleanPath === '/register') {
            if ($method === 'POST') {
                $res = $this->auth->register(
                    self::strParam($post, 'username'),
                    self::strParam($post, 'email'),
                    self::strParam($post, 'password'),
                    $now
                );
                if ($res['ok']) {
                    $session['user_id'] = (int) $res['user_id'];
                    unset($session['csrf_token']);
                    Security::csrfToken($session);
                    $session['flash'] = ['type' => 'success', 'text' => 'Account created and signed in.'];
                    return $this->redirect('/', regenerateSession: true);
                }
                return $this->html(422, 'auth', ['mode' => 'register', 'error' => $res['error']], null, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'register'], $currentUser, $session);
        }

        if ($cleanPath === '/recover') {
            if ($method === 'POST') {
                $resetToken = self::strParam($post, 'reset_token');
                if ($resetToken !== '') {
                    $res = $this->auth->resetPassword($resetToken, self::strParam($post, 'new_password'), $now);
                    if ($res['ok']) {
                        $session['flash'] = ['type' => 'success', 'text' => 'Password updated. You can now sign in.'];
                        return $this->redirect('/login', regenerateSession: true);
                    }
                    return $this->html(422, 'auth', ['mode' => 'recover', 'error' => $res['error']], $currentUser, $session);
                }
                // Issue token out-of-band; never disclose token or account existence in HTTP response
                $this->auth->createResetToken(self::strParam($post, 'email'), $now);
                return $this->html(200, 'auth', [
                    'mode' => 'recover',
                    'notice' => 'If an active account matches that email, recovery instructions have been issued.',
                ], $currentUser, $session);
            }
            return $this->html(200, 'auth', ['mode' => 'recover'], $currentUser, $session);
        }

        // Main dashboard / event feed
        if ($cleanPath === '/') {
            $status = self::strParam($query, 'status');
            $q = self::strParam($query, 'q');
            $facility = self::strParam($query, 'facility');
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
            $nowDt = new \DateTimeImmutable($now);
            $year = self::intParam($query, 'year', (int) $nowDt->format('Y'));
            $month = self::intParam($query, 'month', (int) $nowDt->format('n'));
            return $this->html(200, 'calendar', [
                'calendar' => $this->calendar->buildMonth($year, $month),
                'facilities' => Database::FACILITIES,
            ], $currentUser, $session);
        }

        if ($cleanPath === '/event') {
            $eventId = $method === 'POST'
                ? self::intParam($post, 'event_id', self::intParam($query, 'id'))
                : self::intParam($query, 'id');
            $event = $this->events->findById($eventId);
            if ($event === null) {
                return $this->html(404, 'error', ['code' => 404, 'heading' => 'Event Not Found', 'message' => 'The requested event does not exist.'], $currentUser, $session);
            }

            if ($method === 'POST') {
                if ($currentUser === null) {
                    return $this->redirect('/login');
                }
                $action = self::strParam($post, 'action');
                $uid = (int) $currentUser['id'];
                if ($action === 'vote_event') {
                    $this->events->vote($eventId, $uid, self::strParam($post, 'vote_type'));
                } elseif ($action === 'add_comment') {
                    $res = $this->comments->add($eventId, $uid, self::strParam($post, 'body'), $now);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment posted.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'edit_comment') {
                    $res = $this->comments->edit(self::intParam($post, 'comment_id'), $uid, self::strParam($post, 'body'), $now);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment updated.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'delete_comment') {
                    $res = $this->comments->delete(self::intParam($post, 'comment_id'), $uid, (string) $currentUser['role'] === 'admin');
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment deleted.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'vote_comment') {
                    $this->comments->vote(self::intParam($post, 'comment_id'), $uid, self::strParam($post, 'vote_type'));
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
                $old = [
                    'title' => self::strParam($post, 'title'),
                    'description' => self::strParam($post, 'description'),
                    'facility' => self::strParam($post, 'facility'),
                    'event_start' => self::strParam($post, 'event_start'),
                    'event_end' => self::strParam($post, 'event_end'),
                ];
                $res = $this->events->createRequest(
                    (int) $currentUser['id'],
                    $old['title'],
                    $old['description'],
                    $old['facility'],
                    $old['event_start'],
                    $old['event_end'],
                    $now
                );
                if ($res['ok']) {
                    $session['flash'] = ['type' => 'success', 'text' => 'Event request submitted for review.'];
                    return $this->redirect('/my-requests');
                }
                return $this->html(422, 'request_event', [
                    'facilities' => Database::FACILITIES,
                    'error' => $res['error'],
                    'old' => $old,
                ], $currentUser, $session);
            }
            return $this->html(200, 'request_event', ['facilities' => Database::FACILITIES, 'old' => []], $currentUser, $session);
        }

        if ($cleanPath === '/my-requests') {
            if ($currentUser === null) {
                return $this->redirect('/login');
            }
            if ($method === 'POST' && self::strParam($post, 'action') === 'withdraw') {
                $res = $this->events->withdrawRequest(self::intParam($post, 'event_id'), (int) $currentUser['id']);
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
                $newPassword = self::strParam($post, 'new_password');
                $res = $this->auth->updateProfile(
                    (int) $currentUser['id'],
                    self::strParam($post, 'email'),
                    self::strParam($post, 'current_password'),
                    $newPassword !== '' ? $newPassword : null
                );
                if ($res['ok']) {
                    $session['flash'] = ['type' => 'success', 'text' => 'Profile updated.'];
                    return $this->redirect('/profile', regenerateSession: $newPassword !== '');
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
                $action = self::strParam($post, 'action');
                $actorId = (int) $currentUser['id'];
                $isSuperAdmin = (int) $currentUser['can_delete_user'] === 1 && (int) $currentUser['can_review_request'] === 1;

                if ($action === 'export_backup') {
                    if (!$isSuperAdmin) {
                        $session['flash'] = ['type' => 'error', 'text' => 'Full administrator privileges are required to export backups.'];
                        return $this->redirect('/admin');
                    }
                    return [
                        'status' => 200,
                        'headers' => array_merge(Security::headers(), [
                            'Content-Type' => 'application/json; charset=utf-8',
                            'Content-Disposition' => 'attachment; filename="ems-backup.json"',
                        ]),
                        'body' => $this->admin->exportBackupJson($now),
                    ];
                }
                if ($action === 'review_event') {
                    if ((int) $currentUser['can_review_request'] !== 1) {
                        $session['flash'] = ['type' => 'error', 'text' => 'You lack permission to review event requests.'];
                    } else {
                        $res = $this->events->reviewEvent(
                            self::intParam($post, 'event_id'),
                            self::strParam($post, 'decision'),
                            self::strParam($post, 'remarks')
                        );
                        $session['flash'] = $res['ok']
                            ? ['type' => 'success', 'text' => 'Event status updated.']
                            : ['type' => 'error', 'text' => (string) $res['error']];
                    }
                } elseif ($action === 'toggle_user_active') {
                    if (!$isSuperAdmin) {
                        $session['flash'] = ['type' => 'error', 'text' => 'Full administrator privileges are required to manage user accounts.'];
                    } else {
                        $res = $this->admin->toggleUserActive(self::intParam($post, 'user_id'), $actorId);
                        $session['flash'] = $res['ok']
                            ? ['type' => 'success', 'text' => 'User account status updated.']
                            : ['type' => 'error', 'text' => (string) $res['error']];
                    }
                } elseif ($action === 'update_user') {
                    if (!$isSuperAdmin) {
                        $session['flash'] = ['type' => 'error', 'text' => 'Full administrator privileges are required to manage user accounts.'];
                    } else {
                        $res = $this->admin->updateUser(
                            self::intParam($post, 'user_id'),
                            $actorId,
                            self::strParam($post, 'role', 'user'),
                            self::strParam($post, 'is_active') === '1',
                            self::strParam($post, 'can_request_event') === '1',
                            self::strParam($post, 'can_review_request') === '1'
                        );
                        $session['flash'] = $res['ok']
                            ? ['type' => 'success', 'text' => 'User permissions saved.']
                            : ['type' => 'error', 'text' => (string) $res['error']];
                    }
                } elseif ($action === 'delete_user') {
                    if ((int) $currentUser['can_delete_user'] !== 1) {
                        $session['flash'] = ['type' => 'error', 'text' => 'You lack permission to delete users.'];
                    } else {
                        $res = $this->admin->deleteUser(self::intParam($post, 'user_id'), $actorId);
                        $session['flash'] = $res['ok']
                            ? ['type' => 'success', 'text' => 'User deleted.']
                            : ['type' => 'error', 'text' => (string) $res['error']];
                    }
                } elseif ($action === 'delete_comment') {
                    $res = $this->comments->delete(self::intParam($post, 'comment_id'), $actorId, true);
                    $session['flash'] = $res['ok']
                        ? ['type' => 'success', 'text' => 'Comment removed.']
                        : ['type' => 'error', 'text' => (string) $res['error']];
                } elseif ($action === 'restore_backup') {
                    if (!$isSuperAdmin) {
                        $session['flash'] = ['type' => 'error', 'text' => 'Full administrator privileges are required to restore backups.'];
                    } else {
                        $res = $this->admin->restoreBackupJson(self::strParam($post, 'backup_json'));
                        $session['flash'] = $res['ok']
                            ? ['type' => 'success', 'text' => 'Database backup restored.']
                            : ['type' => 'error', 'text' => (string) $res['error']];
                    }
                }
                return $this->redirect('/admin');
            }

            $tab = self::strParam($query, 'tab', 'events');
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
     * @param array<string, mixed> $source
     */
    private static function strParam(array $source, string $key, string $default = ''): string
    {
        return isset($source[$key]) && is_string($source[$key]) ? $source[$key] : $default;
    }

    /**
     * @param array<string, mixed> $source
     */
    private static function intParam(array $source, string $key, int $default = 0): int
    {
        if (!isset($source[$key]) || is_array($source[$key])) {
            return $default;
        }
        $val = filter_var($source[$key], FILTER_VALIDATE_INT);
        return $val === false ? $default : (int) $val;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $currentUser
     * @param array<string, mixed> $session
     * @return array{status: int, headers: array<string, string>, body: string, destroy_session?: bool}
     */
    private function html(int $status, string $template, array $data, ?array $currentUser, array &$session, bool $destroySession = false): array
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

        $res = [
            'status' => $status,
            'headers' => array_merge(Security::headers(), ['Content-Type' => 'text/html; charset=utf-8']),
            'body' => $html,
        ];
        if ($destroySession) {
            $res['destroy_session'] = true;
        }
        return $res;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{status: int, headers: array<string, string>, body: string, destroy_session?: bool}
     */
    private function json(int $status, array $payload, bool $destroySession = false): array
    {
        $res = [
            'status' => $status,
            'headers' => array_merge(Security::headers(), ['Content-Type' => 'application/json; charset=utf-8']),
            'body' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ];
        if ($destroySession) {
            $res['destroy_session'] = true;
        }
        return $res;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string, regenerate_session?: bool, destroy_session?: bool}
     */
    private function redirect(string $location, bool $regenerateSession = false, bool $destroySession = false): array
    {
        $res = [
            'status' => 302,
            'headers' => array_merge(Security::headers(), ['Location' => $location]),
            'body' => '',
        ];
        if ($regenerateSession) {
            $res['regenerate_session'] = true;
        }
        if ($destroySession) {
            $res['destroy_session'] = true;
        }
        return $res;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function methodNotAllowed(string $allow, bool $isApi): array
    {
        $headers = array_merge(Security::headers(), ['Allow' => $allow]);
        if ($isApi) {
            $headers['Content-Type'] = 'application/json; charset=utf-8';
            return ['status' => 405, 'headers' => $headers, 'body' => '{"error":"Method Not Allowed"}'];
        }
        $headers['Content-Type'] = 'text/plain; charset=utf-8';
        return ['status' => 405, 'headers' => $headers, 'body' => 'Method Not Allowed'];
    }
}
