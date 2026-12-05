<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';
$method = http_method();
$pdo = db();

function auth_find_user(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare(
        'SELECT id, username, password_hash, is_admin
         FROM users
         WHERE username = ?'
    );

    $stmt->execute([$username]);

    $user = $stmt->fetch();

    return $user ?: null;
}

function auth_public_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'is_admin' => (int) $user['is_admin']
    ];
}

switch (true) {

    // REGISTER
    case $method === 'POST' && $rest === '/register': {

        $data = json_body();

        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $isAdmin = !empty($data['is_admin']) ? 1 : 0;

        $fields = [];

        if ($username === '') {
            $fields['username'] = 'required';
        }

        if ($password === '') {
            $fields['password'] = 'required';
        }

        if ($fields) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        if (auth_find_user($pdo, $username)) {
            send_error(409, 'USERNAME_TAKEN');
        }

        $id = db_insert_and_get_id($pdo, 'users', [
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_admin' => $isAdmin
        ]);

        send_json(201, [
            'id' => $id,
            'username' => $username,
            'is_admin' => $isAdmin
        ]);
    }

    // LOGIN
    case $method === 'POST' && $rest === '/login': {

        $data = json_body();

        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        $fields = [];

        if ($username === '') {
            $fields['username'] = 'required';
        }

        if ($password === '') {
            $fields['password'] = 'required';
        }

        if ($fields) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        $user = auth_find_user($pdo, $username);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            send_error(401, 'INVALID_CREDENTIALS');
        }

        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['username'] = $user['username'];

        send_json(200, [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'is_admin' => (int) $user['is_admin'],
            'token' => session_id()
        ]);
    }

    // LOGOUT
    case $method === 'POST' && $rest === '/logout': {

        $_SESSION = [];

        session_destroy();

        send_json(200, ['ok' => true]);
    }

    // ME
    case $method === 'GET' && $rest === '/me': {

        $userId = $_SESSION['user_id'] ?? null;

        if (!$userId) {
            send_error(401, 'AUTH_REQUIRED');
        }

        $stmt = $pdo->prepare(
            'SELECT id, username, is_admin
             FROM users
             WHERE id = ?'
        );

        $stmt->execute([$userId]);

        $user = $stmt->fetch();

        if (!$user) {
            send_error(401, 'AUTH_REQUIRED');
        }

        send_json(200, auth_public_user($user));
    }

    default:
        send_error(404, 'NOT_FOUND');
}
