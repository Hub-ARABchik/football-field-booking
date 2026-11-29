
<?php
/**
 * =============================================
 * FOOTBALL ARENA
 * CONFIGURATION FILE
 * InfinityFree Hosting
 * =============================================
 */

// =============================================
// 1. SITE SETTINGS
// =============================================

define('BASE', '');
define('CANCEL_HOURS', 3);
define('CURRENCY', 'сом.');


// =============================================
// Database values live in an ignored, deployment-specific file. Never put hosting
// credentials in this source file or fall back to an embedded value.
$privateConfigPath = __DIR__ . '/config.local.php';
if (!is_file($privateConfigPath) || !is_readable($privateConfigPath)) {
    error_log('FFBS private database configuration is missing or unreadable.');
    http_response_code(500);
    exit('Хатогӣ: Танзимоти барнома дастрас нест.');
}

if (!defined('FFBS_CONFIG_LOADER')) {
    define('FFBS_CONFIG_LOADER', true);
}

try {
    $dbConfig = require $privateConfigPath;
} catch (Throwable $configError) {
    error_log('FFBS private database configuration could not be loaded.');
    http_response_code(500);
    exit('Хатогӣ: Танзимоти барнома дастрас нест.');
}

if (!is_array($dbConfig)) {
    error_log('FFBS private database configuration has an invalid format.');
    http_response_code(500);
    exit('Хатогӣ: Танзимоти барнома дастрас нест.');
}

foreach (array('DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS') as $requiredKey) {
    if (!isset($dbConfig[$requiredKey]) || !is_string($dbConfig[$requiredKey]) || $dbConfig[$requiredKey] === '') {
        error_log('FFBS private database configuration is incomplete.');
        http_response_code(500);
        exit('Хатогӣ: Танзимоти барнома дастрас нест.');
    }
}

$dbPort = isset($dbConfig['DB_PORT'])
    ? filter_var($dbConfig['DB_PORT'], FILTER_VALIDATE_INT)
    : 3306;
if ($dbPort === false || $dbPort < 1 || $dbPort > 65535) {
    error_log('FFBS private database configuration has an invalid port.');
    http_response_code(500);
    exit('Хатогӣ: Танзимоти барнома дастрас нест.');
}

define('DB_HOST', $dbConfig['DB_HOST']);
define('DB_NAME', $dbConfig['DB_NAME']);
define('DB_USER', $dbConfig['DB_USER']);
define('DB_PASS', $dbConfig['DB_PASS']);
define('DB_PORT', $dbPort);
unset($dbConfig, $requiredKey, $dbPort, $privateConfigPath);
// =============================================
// 3. TIMEZONE
// =============================================

date_default_timezone_set('Asia/Dushanbe');


// =============================================
// 4. SESSION SETTINGS
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    // PHP 7.2 has no SameSite argument in session_set_cookie_params().
    // Appending it to Path preserves compatibility with the project's baseline.
    $sessionCookieSecure = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
    session_set_cookie_params(0, '/; samesite=Lax', '', $sessionCookieSecure, true);
    session_start();
    unset($sessionCookieSecure);
}


// =============================================
// 5. DATABASE CONNECTION
// =============================================

try {
    $dsn = 'mysql:host=' . DB_HOST .
           ';port=' . DB_PORT .
           ';dbname=' . DB_NAME .
           ';charset=utf8mb4';

    $pdo = new PDO(
        $dsn,
        DB_USER,
        DB_PASS,
        array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false
        )
    );
} catch (PDOException $connectionError) {
    // Do not put the exception/DSN in logs: host diagnostics can contain sensitive data.
    error_log('FFBS database connection failed.');
    http_response_code(500);
    exit('Хатогӣ: Пайвастшавӣ ба пойгоҳи додаҳо имконнопазир аст. Танзимоти MySQL-ро санҷед.');
}

// 6. HTML ESCAPE
// =============================================

function e($s) {
    return htmlspecialchars(
        (string)$s,
        ENT_QUOTES,
        'UTF-8'
    );
}


// =============================================
// 7. REDIRECT
// =============================================

function go($path) {
    header('Location: ' . BASE . $path);
    exit;
}


// =============================================
// 8. FLASH MESSAGES
// =============================================

function flash($type, $msg) {

    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }

    $_SESSION['flash'][] = [$type, $msg];
}


// =============================================
// 9. CURRENT USER
// =============================================

function user() {

    static $u = false;

    if ($u === false) {

        global $pdo;

        $u = null;

        if (!empty($_SESSION['uid'])) {

            $s = $pdo->prepare(
                'SELECT * FROM users WHERE id = ?'
            );

            $s->execute([$_SESSION['uid']]);

            $u = $s->fetch() ?: null;
        }
    }

    return $u;
}


// =============================================
// 10. LOGIN REQUIRED
// =============================================

function require_login() {

    if (!user()) {

        flash('err', 'Аввал ба низом ворид шавед.');

        go('/login.php');
    }
}


// =============================================
// 11. ADMIN REQUIRED
// =============================================

function require_admin() {

    $u = user();

    if (!$u || $u['role'] !== 'admin') {

        flash(
            'err',
            'Ин саҳифа танҳо барои маъмур аст.'
        );

        go('/login.php');
    }
}

// =============================================
// OWNER REQUIRED
// =============================================

function require_owner() {

    $u = user();

    if (!$u) {
        flash('err', 'Аввал ба низом ворид шавед.');
        go('/login.php');
    }

    if ($u['role'] !== 'owner') {
        flash('err', 'Ин саҳифа танҳо барои соҳиби майдонча аст.');
        go('/index.php');
    }
}


// =============================================
// 12. CSRF TOKEN
// =============================================

function csrf() {

    if (empty($_SESSION['csrf'])) {

        $_SESSION['csrf'] = bin2hex(
            random_bytes(32)
        );
    }

    return $_SESSION['csrf'];
}


// =============================================
// 13. CSRF INPUT FIELD
// =============================================

function csrf_field() {

    return '<input type="hidden" name="csrf" value="' .
        e(csrf()) .
        '">';
}


// =============================================
// 14. CSRF VALIDATION
// =============================================

function csrf_check() {

    $sessionToken = $_SESSION['csrf'] ?? null;
    $postedToken = $_POST['csrf'] ?? null;

    if (
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !is_string($postedToken) ||
        $postedToken === '' ||
        !hash_equals(
            $sessionToken,
            $postedToken
        )
    ) {

        http_response_code(400);

        die('Токени амният нодуруст аст.');
    }
}

// MariaDB/InnoDB deadlocks use SQLSTATE 40001 and driver error 1213.
function is_mariadb_deadlock($exception) {
    if (!($exception instanceof PDOException)) {
        return false;
    }
    $sqlState = (string)$exception->getCode();
    $driverCode = isset($exception->errorInfo[1]) ? (int)$exception->errorInfo[1] : 0;
    return $sqlState === '40001' || $driverCode === 1213;
}


// =============================================
// 15. MONEY FORMAT
// =============================================

function money($n) {

    return number_format(
        (float)$n,
        0,
        '.',
        ' '
    ) . ' ' . CURRENCY;
}

// Financial values stored as DECIMAL(10,2) should not be rounded for display.
function money_exact($n) {
    return number_format((float)$n, 2, '.', ' ') . ' ' . CURRENCY;
}


// =============================================
// 16. LOAD FIELD PRICES
// =============================================

function load_prices($pdo, $fid) {

    $s = $pdo->prepare(
        'SELECT day_type, time_of_day, price
         FROM prices
         WHERE field_id = ?'
    );

    $s->execute([$fid]);

    $p = [];

    foreach ($s as $r) {

        $p[$r['day_type']][$r['time_of_day']] =
            (float)$r['price'];
    }

    return $p;
}

// Shared server-side schedule validation for owners and administrators.
function valid_field_schedule($openTime, $closeTime, $eveningFrom) {

    $times = [$openTime, $closeTime, $eveningFrom];
    foreach ($times as $time) {
        if (
            !is_string($time) ||
            !preg_match('/\A(?:[01][0-9]|2[0-3]):00\z/', $time)
        ) {
            return false;
        }
    }

    return strcmp($openTime, $closeTime) < 0 &&
        strcmp($eveningFrom, $openTime) >= 0 &&
        strcmp($eveningFrom, $closeTime) < 0;
}


// =============================================
// 17. CALCULATE BOOKING PRICE
// =============================================

function price_calc(
    $prices,
    $date,
    $hour,
    $eveningFrom
) {

    $dt = (
        (int)date('N', strtotime($date)) >= 6
    ) ? 'weekend' : 'weekday';

    $tod = (
        $hour >= (int)substr($eveningFrom, 0, 2)
    ) ? 'evening' : 'day';

    return $prices[$dt][$tod] ?? 0;
}


// =============================================
// 18. TAJIK DAYS
// =============================================

$DAYS = [
    'Душанбе',
    'Сешанбе',
    'Чоршанбе',
    'Панҷшанбе',
    'Ҷумъа',
    'Шанбе',
    'Якшанбе'
];


// =============================================
// 19. TAJIK MONTHS
// =============================================

$MONTHS = [
    '',
    'Январ',
    'Феврал',
    'Март',
    'Апрел',
    'Май',
    'Июн',
    'Июл',
    'Август',
    'Сентябр',
    'Октябр',
    'Ноябр',
    'Декабр'
];


// =============================================
// 20. BOOKING STATUS
// =============================================

$STATUS = [
    'pending'   => 'Интизори пардохт',
    'confirmed' => 'Тасдиқшуда',
    'cancelled' => 'Бекоршуда',
    'completed' => 'Анҷомёфта'
];



// =============================================
// END CONFIGURATION
// =============================================
