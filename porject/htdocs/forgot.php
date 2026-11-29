<?php
require_once 'config.php';
require_once __DIR__ . '/includes/security.php';
$title = 'Восстановление пароля';
$titleLang = 'ru';
$sent = false; $err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
    $rk = 'forgot:' . substr($phone, 0, 20);
    $wait = rate_blocked($rk, 3, 3600);
    if (strlen($phone) < 9) {
        $err = 'Введите номер телефона, указанный при регистрации.';
    } elseif ($wait > 0) {
        $err = 'Слишком много запросов. Повторите через ' . wait_text($wait);
    } else {
        rate_hit($rk);
        $s = $pdo->prepare('SELECT id, email, full_name, role FROM users WHERE phone = ?');
        $s->execute(array($phone));
        $x = $s->fetch();
        if ($x) {
            $token = reset_create($x['id']);
            if ($token && !empty($x['email']) && filter_var($x['email'], FILTER_VALIDATE_EMAIL)) {
                $link = site_origin() . BASE . '/reset.php?token=' . $token;
                $body = "Здравствуйте, " . $x['full_name'] . "!\r\n\r\nСсылка для смены пароля (действует 1 час):\r\n" . $link . "\r\n\r\nЕсли вы не запрашивали смену пароля, просто проигнорируйте письмо.";
                @mail($x['email'], '=?UTF-8?B?' . base64_encode('Восстановление пароля · Арена') . '?=', $body, "Content-Type: text/plain; charset=UTF-8\r\nFrom: noreply@" . preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'));
            }
        }
        // Ответ одинаков, существует аккаунт или нет.
        $sent = true;
    }
}
require 'includes/header.php';
?>
<section class="auth-page auth-page--single" aria-label="Восстановление пароля">
    <div class="card auth-card" lang="ru">
        <div class="auth-card__heading">
            <p class="auth-eyebrow">FOOTBALL FIELD BOOKING · ХУДЖАНД</p>
            <h1>Восстановление пароля</h1>
            <p>Введите номер телефона от аккаунта.</p>
        </div>
        <?php if ($sent): ?>
            <div class="flash ok" role="status">Если аккаунт с таким номером существует, ссылка для смены пароля создана. Если в аккаунте указана почта, письмо отправлено туда. Иначе обратитесь к администратору сайта — он выдаст ссылку.</div>
        <?php else: ?>
            <?php if ($err): ?><div class="flash err auth-error" role="alert"><?= e($err) ?></div><?php endif; ?>
            <form class="auth-form" method="post" action="<?= BASE ?>/forgot.php">
                <?= csrf_field() ?>
                <label class="f" for="fp-phone">Номер телефона
                    <input id="fp-phone" type="text" name="phone" inputmode="tel" autocomplete="tel" required autofocus>
                </label>
                <button class="btn auth-submit" type="submit">Получить ссылку</button>
            </form>
        <?php endif; ?>
        <p class="auth-switch"><a href="<?= BASE ?>/login.php">← Вернуться ко входу</a></p>
    </div>
</section>
<?php require 'includes/footer.php'; ?>
