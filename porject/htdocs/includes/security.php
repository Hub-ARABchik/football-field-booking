<?php
/**
 * Защита входа и сброс пароля.
 * Таблицы login_attempts и password_resets создаются автоматически (CREATE TABLE IF NOT EXISTS);
 * тот же SQL лежит в migrations/2026_security.sql для ручного импорта.
 */
const LOGIN_MAX_ATTEMPTS = 5;      // неудачных попыток
const LOGIN_WINDOW = 600;          // за 10 минут
const LOGIN_IP_MAX_ATTEMPTS = 25;  // с одного IP за то же окно
const RESET_TTL = 3600;            // ссылка сброса действует 1 час

function security_ready() {
    global $pdo;
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        $pk = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
        $tail = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
        $pdo->exec("CREATE TABLE IF NOT EXISTS login_attempts (
            id $pk, rate_key VARCHAR(80) NOT NULL, ip VARCHAR(45) NOT NULL, ts INT NOT NULL" . ($sqlite ? '' : ', KEY idx_key_ts (rate_key, ts), KEY idx_ip_ts (ip, ts)') . ")$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
            id $pk, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, expires_ts INT NOT NULL,
            used_ts INT NULL, created_ts INT NOT NULL" . ($sqlite ? '' : ', KEY idx_user (user_id)') . ")$tail");
        $ok = true;
    } catch (Throwable $e) {
        $ok = false;
    }
    return $ok;
}

function client_ip() {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

/** Сколько секунд осталось блокировки (0 — можно пробовать). */
function rate_blocked($key, $max = LOGIN_MAX_ATTEMPTS, $window = LOGIN_WINDOW, $checkIp = true) {
    global $pdo;
    if (!security_ready()) return 0;
    try {
        $since = time() - $window;
        $s = $pdo->prepare('SELECT COUNT(*) c, MIN(ts) t FROM login_attempts WHERE rate_key = ? AND ts > ?');
        $s->execute(array($key, $since));
        $r = $s->fetch();
        if ((int)$r['c'] >= $max) return max(1, (int)$r['t'] + $window - time());
        if ($checkIp) {
            $s = $pdo->prepare('SELECT COUNT(*) c, MIN(ts) t FROM login_attempts WHERE ip = ? AND ts > ?');
            $s->execute(array(client_ip(), $since));
            $r = $s->fetch();
            if ((int)$r['c'] >= LOGIN_IP_MAX_ATTEMPTS) return max(1, (int)$r['t'] + $window - time());
        }
    } catch (Throwable $e) {}
    return 0;
}

function rate_hit($key) {
    global $pdo;
    if (!security_ready()) return;
    try {
        $pdo->prepare('INSERT INTO login_attempts (rate_key, ip, ts) VALUES (?, ?, ?)')->execute(array($key, client_ip(), time()));
        if (mt_rand(1, 50) === 1) $pdo->prepare('DELETE FROM login_attempts WHERE ts < ?')->execute(array(time() - 86400));
    } catch (Throwable $e) {}
}

function rate_clear($key) {
    global $pdo;
    if (!security_ready()) return;
    try { $pdo->prepare('DELETE FROM login_attempts WHERE rate_key = ?')->execute(array($key)); } catch (Throwable $e) {}
}

function wait_text($seconds) {
    $m = (int)ceil($seconds / 60);
    return $m . ' мин.';
}

/** Создаёт одноразовую ссылку сброса. Возвращает токен вида "id.secret". */
function reset_create($userId) {
    global $pdo;
    if (!security_ready()) return null;
    $secret = bin2hex(random_bytes(24));
    $now = time();
    $pdo->prepare('UPDATE password_resets SET used_ts = ? WHERE user_id = ? AND used_ts IS NULL')->execute(array($now, (int)$userId));
    $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_ts, created_ts) VALUES (?, ?, ?, ?)')
        ->execute(array((int)$userId, hash('sha256', $secret), $now + RESET_TTL, $now));
    return $pdo->lastInsertId() . '.' . $secret;
}

/** Возвращает строку сброса, если токен верный, не просрочен и не использован. */
function reset_find($token) {
    global $pdo;
    if (!is_string($token) || !preg_match('/\A([0-9]{1,10})\.([a-f0-9]{48})\z/', $token, $m) || !security_ready()) return null;
    $s = $pdo->prepare('SELECT * FROM password_resets WHERE id = ? AND used_ts IS NULL AND expires_ts > ?');
    $s->execute(array((int)$m[1], time()));
    $row = $s->fetch();
    if (!$row || !hash_equals($row['token_hash'], hash('sha256', $m[2]))) return null;
    return $row;
}

function site_origin() {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}
