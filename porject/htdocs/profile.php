<?php
$title = 'Профиль';
$titleLang = 'ru';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/profile_helpers.php';
require_login();

$u = user();
$uid = (int)$u['id'];
$errors = array('profile' => '', 'avatar' => '', 'password' => '');
$form = array(
    'full_name' => $u['full_name'],
    'phone' => $u['phone'],
    'email' => (string)$u['email'],
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if (!is_string($action)) $action = '';

    if ($action === 'profile') {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $form = array('full_name' => $name, 'phone' => $phone, 'email' => $email);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) {
            $errors['profile'] = 'Имя и фамилия: от 3 до 120 символов.';
        } elseif (strlen($phone) < 9 || strlen($phone) > 20) {
            $errors['profile'] = 'Номер телефона указан неверно.';
        } elseif ($email !== '' && (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $errors['profile'] = 'Адрес электронной почты указан неверно.';
        } else {
            $c = $pdo->prepare('SELECT 1 FROM users WHERE phone = ? AND id <> ?');
            $c->execute(array($phone, $uid));
            if ($c->fetch()) {
                $errors['profile'] = 'Этот номер уже используется другим аккаунтом.';
            } else {
                $st = $pdo->prepare('UPDATE users SET full_name = ?, phone = ?, email = ? WHERE id = ?');
                $st->execute(array($name, $phone, $email !== '' ? $email : null, $uid));
                flash('ok', 'Данные профиля сохранены.');
                go('/profile.php');
            }
        }
    } elseif ($action === 'avatar') {
        $err = avatar_save($uid, $_FILES['avatar'] ?? null);
        if ($err === null) {
            flash('ok', 'Аватар обновлён.');
            go('/profile.php');
        }
        $errors['avatar'] = $err;
    } elseif ($action === 'avatar_remove') {
        avatar_delete($uid);
        flash('ok', 'Аватар удалён.');
        go('/profile.php');
    } elseif ($action === 'password') {
        $cur = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $rep = (string)($_POST['confirm_password'] ?? '');
        if ($cur === '' || !password_verify($cur, $u['password_hash'])) {
            $errors['password'] = 'Текущий пароль указан неверно.';
        } elseif (strlen($new) < 8) {
            $errors['password'] = 'Новый пароль должен содержать не менее 8 символов.';
        } elseif (strlen($new) > 200) {
            $errors['password'] = 'Новый пароль слишком длинный.';
        } elseif ($new !== $rep) {
            $errors['password'] = 'Новый пароль и подтверждение не совпадают.';
        } elseif (hash_equals($cur, $new)) {
            $errors['password'] = 'Новый пароль должен отличаться от текущего.';
        } else {
            $st = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $st->execute(array(password_hash($new, PASSWORD_DEFAULT), $uid));
            session_regenerate_id(true);
            flash('ok', 'Пароль изменён.');
            go('/profile.php');
        }
    } else {
        http_response_code(400);
        exit('Амалиёт нодуруст аст.');
    }
}

$hasAvatar = (bool)avatar_file($uid);
$created = !empty($u['created_at']) ? date('d.m.Y', strtotime($u['created_at'])) : '';
$roleLabels = array('admin' => 'Администратор', 'owner' => 'Владелец площадки', 'client' => 'Клиент');
$roleLabel = $roleLabels[$u['role']] ?? $u['role'];
$pageHeading = $u['role'] === 'admin' ? 'Профиль администратора' : 'Мой профиль';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head" lang="ru">
    <div>
        <h1><?= e($pageHeading) ?></h1>
        <p class="muted">Личные данные, аватар и пароль.</p>
    </div>
</div>

<div class="profile-layout">
    <aside class="card profile-card" lang="ru" aria-label="Сводка профиля">
        <?= avatar_html($u, 'avatar--lg') ?>
        <h2 class="profile-card__name"><?= e($u['full_name']) ?></h2>
        <span class="role-badge"><?= e($roleLabel) ?></span>
        <dl class="profile-facts">
            <div><dt>Логин (телефон)</dt><dd><?= e($u['phone']) ?></dd></div>
            <div><dt>Эл. почта</dt><dd><?= $u['email'] ? e($u['email']) : '<span class="muted">не указана</span>' ?></dd></div>
            <?php if ($created): ?><div><dt>Аккаунт создан</dt><dd><?= e($created) ?></dd></div><?php endif; ?>
        </dl>
        <form method="post" action="<?= BASE ?>/logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="btn ghost danger-text">Выйти из аккаунта</button>
        </form>
    </aside>

    <div class="profile-forms" lang="ru">
        <section class="card profile-section" aria-labelledby="pf-main">
            <h2 id="pf-main">Основные данные</h2>
            <?php if ($errors['profile']): ?><div class="flash err" role="alert"><?= e($errors['profile']) ?></div><?php endif; ?>
            <form method="post" action="<?= BASE ?>/profile.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <label class="f" for="pf-name">Имя и фамилия
                    <input id="pf-name" type="text" name="full_name" value="<?= e($form['full_name']) ?>" maxlength="120" autocomplete="name" required>
                </label>
                <label class="f" for="pf-phone">Логин (номер телефона)
                    <input id="pf-phone" type="tel" name="phone" value="<?= e($form['phone']) ?>" maxlength="20" inputmode="tel" autocomplete="tel" required aria-describedby="pf-phone-hint">
                </label>
                <p class="field-hint" id="pf-phone-hint">Этот номер используется для входа в систему.</p>
                <label class="f" for="pf-email">Электронная почта
                    <input id="pf-email" type="email" name="email" value="<?= e($form['email']) ?>" maxlength="120" autocomplete="email">
                </label>
                <div class="form-actions"><button type="submit" class="btn">Сохранить изменения</button></div>
            </form>
        </section>

        <section class="card profile-section" aria-labelledby="pf-avatar">
            <h2 id="pf-avatar">Аватар</h2>
            <?php if ($errors['avatar']): ?><div class="flash err" role="alert"><?= e($errors['avatar']) ?></div><?php endif; ?>
            <form method="post" action="<?= BASE ?>/profile.php" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="avatar">
                <input type="hidden" name="MAX_FILE_SIZE" value="<?= (int)AVATAR_MAX_BYTES ?>">
                <label class="f" for="pf-file">Новое изображение
                    <input id="pf-file" type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required aria-describedby="pf-file-hint">
                </label>
                <p class="field-hint" id="pf-file-hint">JPG, PNG или WEBP, до 3 МБ. Фото будет обрезано до квадрата.</p>
                <div class="form-actions"><button type="submit" class="btn secondary">Загрузить аватар</button></div>
            </form>
            <?php if ($hasAvatar): ?>
            <form method="post" action="<?= BASE ?>/profile.php" class="profile-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="avatar_remove">
                <button type="submit" class="btn ghost sm">Удалить аватар</button>
            </form>
            <?php endif; ?>
        </section>

        <section class="card profile-section" aria-labelledby="pf-pass">
            <h2 id="pf-pass">Смена пароля</h2>
            <?php if ($errors['password']): ?><div class="flash err" role="alert"><?= e($errors['password']) ?></div><?php endif; ?>
            <form method="post" action="<?= BASE ?>/profile.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <label class="f" for="pf-cur">Текущий пароль
                    <input id="pf-cur" type="password" name="current_password" autocomplete="current-password" required>
                </label>
                <label class="f" for="pf-new">Новый пароль
                    <input id="pf-new" type="password" name="new_password" autocomplete="new-password" minlength="8" required aria-describedby="pf-new-hint">
                </label>
                <p class="field-hint" id="pf-new-hint">Не менее 8 символов.</p>
                <label class="f" for="pf-rep">Подтверждение нового пароля
                    <input id="pf-rep" type="password" name="confirm_password" autocomplete="new-password" required>
                </label>
                <div class="form-actions"><button type="submit" class="btn">Изменить пароль</button></div>
            </form>
        </section>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
