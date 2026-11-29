<?php
require_once 'config.php';
require_once __DIR__ . '/includes/security.php';
$title = 'Новый пароль';
$titleLang = 'ru';
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$row = reset_find($token);
$err = '';
if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $new = (string)($_POST['new_password'] ?? '');
    $rep = (string)($_POST['confirm_password'] ?? '');
    if (strlen($new) < 8) {
        $err = 'Пароль должен содержать не менее 8 символов.';
    } elseif (strlen($new) > 200) {
        $err = 'Пароль слишком длинный.';
    } elseif ($new !== $rep) {
        $err = 'Пароль и подтверждение не совпадают.';
    } else {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute(array(password_hash($new, PASSWORD_DEFAULT), (int)$row['user_id']));
        $pdo->prepare('UPDATE password_resets SET used_ts = ? WHERE user_id = ? AND used_ts IS NULL')->execute(array(time(), (int)$row['user_id']));
        $ph = $pdo->prepare('SELECT phone FROM users WHERE id = ?'); $ph->execute(array((int)$row['user_id']));
        $p = $ph->fetchColumn();
        if ($p) rate_clear('login:' . $p);
        session_regenerate_id(true);
        unset($_SESSION['uid']);
        flash('ok', 'Пароль изменён. Теперь можно войти.');
        go('/login.php');
    }
}
require 'includes/header.php';
?>
<section class="auth-page auth-page--single" aria-label="Новый пароль">
    <div class="card auth-card" lang="ru">
        <div class="auth-card__heading">
            <h1>Новый пароль</h1>
        </div>
        <?php if (!$row): ?>
            <div class="flash err" role="alert">Ссылка недействительна или срок её действия истёк. Запросите новую.</div>
            <p class="auth-switch"><a href="<?= BASE ?>/forgot.php">Запросить ссылку снова</a></p>
        <?php else: ?>
            <?php if ($err): ?><div class="flash err auth-error" role="alert"><?= e($err) ?></div><?php endif; ?>
            <form class="auth-form" method="post" action="<?= BASE ?>/reset.php">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label class="f" for="rp-new">Новый пароль
                    <input id="rp-new" type="password" name="new_password" autocomplete="new-password" minlength="8" required autofocus>
                </label>
                <label class="f" for="rp-rep">Повторите пароль
                    <input id="rp-rep" type="password" name="confirm_password" autocomplete="new-password" required>
                </label>
                <button class="btn auth-submit" type="submit">Сохранить пароль</button>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php require 'includes/footer.php'; ?>
