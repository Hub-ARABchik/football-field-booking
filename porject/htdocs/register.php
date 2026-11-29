<?php
require_once 'config.php';
$title = 'Сабти ном';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $n = trim($_POST['full_name'] ?? '');
    $ph = preg_replace('/\D/', '', $_POST['phone'] ?? '');
    $pw = $_POST['password'] ?? '';
    $email = trim($_POST['email'] ?? '');
    $role = $_POST['role'] ?? null;
    if (!is_string($role) || !in_array($role, ['client', 'owner'], true)) {
        $err = 'Навъи дурусти ҳисобро интихоб кунед.';
    } elseif (mb_strlen($n) < 3) {
        $err = 'Номро пурра нависед.';
    } elseif (strlen($ph) < 9) {
        $err = 'Рақами телефон нодуруст аст.';
    } elseif (strlen($pw) < 6) {
        $err = 'Парол ҳадди ақал 6 аломат бошад.';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Email нодуруст аст.';
    } else {
        $c = $pdo->prepare('SELECT 1 FROM users WHERE phone = ?');
        $c->execute([$ph]);
        if ($c->fetch()) {
            $err = 'Ин рақам аллакай сабт шудааст.';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO users
                (full_name, phone, email, password_hash, role)
                VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $n,
                $ph,
                $email !== '' ? $email : null,
                password_hash($pw, PASSWORD_DEFAULT),
                $role
            ]);
            session_regenerate_id(true);
            $_SESSION['uid'] = $pdo->lastInsertId();
            flash('ok', 'Хуш омадед!');
            go('/index.php');
        }
    }
}
require 'includes/header.php';
?>
<section class="auth-page" aria-label="Сабти ном">
    <aside class="auth-hero" aria-labelledby="auth-hero-title">
        <a class="auth-brand" href="<?= BASE ?>/index.php" aria-label="Арена — саҳифаи асосӣ">
            <span class="ball" aria-hidden="true"></span>
            <span>Арена</span>
        </a>
        <div class="auth-hero__copy" lang="ru">
            <p class="auth-eyebrow">FOOTBALL FIELD BOOKING SYSTEM</p>
            <h2 id="auth-hero-title">Твоя следующая игра начинается здесь.</h2>
            <p>Найди футбольное поле и отправь заявку на удобное время онлайн.</p>
        </div>
        <svg class="auth-pitch" viewBox="0 0 520 300" aria-hidden="true" focusable="false">
            <rect x="2" y="2" width="516" height="296" rx="12"></rect>
            <path d="M260 2v296"></path>
            <circle cx="260" cy="150" r="68"></circle>
            <rect x="2" y="92" width="72" height="116"></rect>
            <rect x="446" y="92" width="72" height="116"></rect>
            <rect x="2" y="126" width="25" height="48"></rect>
            <rect x="493" y="126" width="25" height="48"></rect>
        </svg>
        <p class="auth-hero__footer" lang="ru">Играй без границ.</p>
    </aside>

    <div class="card auth-card">
        <div class="auth-card__heading" lang="ru">
            <p class="auth-eyebrow">FOOTBALL FIELD BOOKING · ХУДЖАНД</p>
            <h1 id="register-title">Регистрация нового пользователя</h1>
            <p>Создай аккаунт, чтобы продолжить.</p>
        </div>

        <?php if ($err): ?>
            <div class="flash err auth-error" role="alert"><?= e($err) ?></div>
        <?php endif; ?>

        <form class="auth-form" method="post" action="<?= BASE ?>/register.php">
            <?= csrf_field() ?>
            <label class="f" for="register-name" lang="ru">
                Имя и фамилия
                <input
                    id="register-name"
                    type="text"
                    name="full_name"
                    autocomplete="name"
                    required
                    value="<?= e($_POST['full_name'] ?? '') ?>"
                >
            </label>

            <label class="f" for="register-phone" lang="ru">
                Номер телефона
                <input
                    id="register-phone"
                    type="text"
                    name="phone"
                    inputmode="tel"
                    autocomplete="tel"
                    required
                    value="<?= e($_POST['phone'] ?? '') ?>"
                >
            </label>

            <label class="f" for="register-email" lang="ru">
                Email <span class="auth-optional">(необязательно)</span>
                <input
                    id="register-email"
                    type="email"
                    name="email"
                    autocomplete="email"
                    value="<?= e($_POST['email'] ?? '') ?>"
                >
            </label>

            <label class="f" for="register-password" lang="ru">
                Пароль
                <input
                    id="register-password"
                    type="password"
                    name="password"
                    autocomplete="new-password"
                    required
                    minlength="6"
                    aria-describedby="register-password-help"
                >
            </label>
            <p id="register-password-help" class="form-help auth-password-help" lang="ru">Не менее 6 символов.</p>

            <fieldset class="auth-role">
                <legend lang="ru">Тип аккаунта <span class="auth-required">(обязательно)</span></legend>
                <div class="auth-role__options">
                    <label class="auth-role__option" lang="ru">
                        <input type="radio" name="role" value="client" required <?= isset($_POST['role']) && $_POST['role'] === 'client' ? 'checked' : '' ?>>
                        <span>Клиент</span>
                    </label>
                    <label class="auth-role__option" lang="ru">
                        <input type="radio" name="role" value="owner" required <?= isset($_POST['role']) && $_POST['role'] === 'owner' ? 'checked' : '' ?>>
                        <span>Владелец площадки</span>
                    </label>
                </div>
            </fieldset>

            <p class="auth-owner-note" lang="ru">Добавленные владельцем площадки проходят проверку администратора перед публикацией.</p>
            <button class="btn auth-submit" type="submit" lang="ru">Создать аккаунт</button>
        </form>

        <p class="auth-switch" lang="ru">Уже есть аккаунт? <a href="<?= BASE ?>/login.php">Войти</a></p>
    </div>
</section>

<?php require 'includes/footer.php'; ?>
