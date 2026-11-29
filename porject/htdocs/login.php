<?php require_once 'config.php'; require_once __DIR__.'/includes/security.php'; $title='Ворид шудан'; $err='';
if ($_SERVER['REQUEST_METHOD']==='POST') { csrf_check();
  $phoneIn = preg_replace('/\D/','', (string)($_POST['phone'] ?? ''));
  $passIn = (string)($_POST['password'] ?? '');
  $rk = 'login:' . substr($phoneIn, 0, 20);
  $wait = rate_blocked($rk);
  if ($wait > 0) {
    http_response_code(429);
    $err = 'Слишком много неудачных попыток входа. Повторите через ' . wait_text($wait);
  } else {
    $s=$pdo->prepare('SELECT * FROM users WHERE phone=?'); $s->execute([$phoneIn]); $x=$s->fetch();
    if ($x && password_verify($passIn, $x['password_hash'])) {
      rate_clear($rk);
      session_regenerate_id(true);
      $_SESSION['uid'] = $x['id'];
      $destination = '/index.php';
      if ($x['role'] === 'admin') {
        $destination = '/admin/index.php';
      } elseif ($x['role'] === 'owner') {
        $destination = '/owner/index.php';
      }
      go($destination);
    }
    rate_hit($rk);
    $err='Рақами телефон ё парол нодуруст аст.';
  }
}
require 'includes/header.php'; ?>
<section class="auth-page" aria-label="Воридшавӣ">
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
            <h1 id="login-title">Вход в аккаунт</h1>
            <p>Введи данные, чтобы продолжить.</p>
        </div>

        <?php if ($err): ?>
            <div class="flash err auth-error" role="alert"><?= e($err) ?></div>
        <?php endif; ?>

        <form class="auth-form" method="post" action="<?= BASE ?>/login.php">
            <?= csrf_field() ?>
            <label class="f" for="login-phone" lang="ru">
                Номер телефона
                <input id="login-phone" type="text" name="phone" inputmode="tel" autocomplete="tel" required autofocus>
            </label>
            <label class="f" for="login-password" lang="ru">
                Пароль
                <input id="login-password" type="password" name="password" autocomplete="current-password" required>
            </label>
            <p class="auth-forgot" lang="ru"><a href="<?= BASE ?>/forgot.php">Забыли пароль?</a></p>
            <button class="btn auth-submit" type="submit" lang="ru">Войти</button>
        </form>

        <p class="auth-switch" lang="ru">Нет аккаунта? <a href="<?= BASE ?>/register.php">Зарегистрироваться</a></p>
    </div>
</section>
<?php require 'includes/footer.php'; ?>
