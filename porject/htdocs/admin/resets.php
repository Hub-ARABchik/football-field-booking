<?php
$title = 'Сброс паролей';
$titleLang = 'ru';
require_once '../config.php';
require_once '../includes/security.php';
require_admin();
$err = ''; $link = ''; $who = null;
security_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'link') {
        $id = (int)($_POST['user_id'] ?? 0);
        $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
        if ($id > 0) { $s = $pdo->prepare('SELECT id, full_name, phone, role FROM users WHERE id = ?'); $s->execute(array($id)); }
        else { $s = $pdo->prepare('SELECT id, full_name, phone, role FROM users WHERE phone = ?'); $s->execute(array($phone)); }
        $who = $s->fetch();
        if (!$who) { $err = 'Пользователь не найден.'; }
        else {
            $t = reset_create($who['id']);
            if ($t) $link = site_origin() . BASE . '/reset.php?token=' . $t;
            else $err = 'Не удалось создать ссылку: таблица password_resets недоступна. Импортируйте migrations/2026_security.sql.';
        }
    } elseif ($action === 'unblock') {
        $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
        rate_clear('login:' . $phone);
        flash('ok', 'Блокировка входа для номера снята.');
        go('/admin/resets.php');
    }
}
// Запросы на сброс: последние активные ссылки и номера, которые сейчас заблокированы
$pending = array(); $locked = array();
try {
    $pending = $pdo->query('SELECT r.created_ts, u.id, u.full_name, u.phone, u.role FROM password_resets r JOIN users u ON u.id = r.user_id WHERE r.used_ts IS NULL AND r.expires_ts > ' . time() . ' ORDER BY r.created_ts DESC LIMIT 20')->fetchAll();
    $st = $pdo->prepare("SELECT rate_key, COUNT(*) c FROM login_attempts WHERE rate_key LIKE 'login:%' AND ts > ? GROUP BY rate_key HAVING COUNT(*) >= " . (int)LOGIN_MAX_ATTEMPTS);
    $st->execute(array(time() - LOGIN_WINDOW));
    $locked = $st->fetchAll();
} catch (Throwable $e) {}
$roles = array('client' => 'Клиент', 'owner' => 'Владелец', 'admin' => 'Администратор');
require '../includes/header.php';
?>
<div class="page-head" lang="ru">
    <div><h1>Сброс паролей</h1><p class="muted">Ссылка действует 1 час и работает один раз. Передайте её пользователю лично.</p></div>
    <a class="btn ghost" href="<?= BASE ?>/admin/index.php">← Панель</a>
</div>

<div class="profile-forms" lang="ru" style="margin-top:var(--space-5)">
<?php if ($err): ?><div class="flash err" role="alert"><?= e($err) ?></div><?php endif; ?>
<?php if ($link): ?>
<section class="card profile-section" aria-labelledby="rl-title">
    <h2 id="rl-title">Ссылка для <?= e($who['full_name']) ?></h2>
    <label class="f" for="rl-link">Скопируйте и отправьте пользователю
        <input id="rl-link" type="text" readonly value="<?= e($link) ?>" onclick="this.select()">
    </label>
    <p class="field-hint">Ссылка показывается один раз. Если потеряли — создайте новую, старая перестанет работать.</p>
</section>
<?php endif; ?>

<section class="card profile-section" aria-labelledby="rl-new">
    <h2 id="rl-new">Создать ссылку по номеру телефона</h2>
    <form method="post" action="<?= BASE ?>/admin/resets.php">
        <?= csrf_field() ?><input type="hidden" name="action" value="link">
        <label class="f" for="rl-phone">Номер телефона пользователя
            <input id="rl-phone" type="text" name="phone" inputmode="tel" required>
        </label>
        <div class="form-actions"><button class="btn" type="submit">Создать ссылку</button></div>
    </form>
</section>

<section class="card profile-section" aria-labelledby="rl-pend">
    <h2 id="rl-pend">Запросы на сброс (активные)</h2>
    <?php if (!$pending): ?><p class="muted">Активных запросов нет.</p><?php else: ?>
    <div class="scroll"><table class="tbl"><thead><tr><th>Пользователь</th><th>Телефон</th><th>Роль</th><th>Запрошено</th><th></th></tr></thead><tbody>
    <?php foreach ($pending as $r): ?><tr>
        <td><?= e($r['full_name']) ?></td><td><?= e($r['phone']) ?></td><td><?= e($roles[$r['role']] ?? $r['role']) ?></td><td><?= e(date('d.m H:i', (int)$r['created_ts'])) ?></td>
        <td><form method="post" action="<?= BASE ?>/admin/resets.php" class="tbl-actions"><?= csrf_field() ?><input type="hidden" name="action" value="link"><input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>"><button class="btn sm" type="submit">Новая ссылка</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
</section>

<section class="card profile-section" aria-labelledby="rl-lock">
    <h2 id="rl-lock">Заблокированные входы</h2>
    <?php if (!$locked): ?><p class="muted">Сейчас никто не заблокирован.</p><?php else: ?>
    <div class="scroll"><table class="tbl"><thead><tr><th>Телефон</th><th>Попыток</th><th></th></tr></thead><tbody>
    <?php foreach ($locked as $r): $ph = substr($r['rate_key'], 6); ?><tr>
        <td><?= e($ph) ?></td><td><?= (int)$r['c'] ?></td>
        <td><form method="post" action="<?= BASE ?>/admin/resets.php" class="tbl-actions"><?= csrf_field() ?><input type="hidden" name="action" value="unblock"><input type="hidden" name="phone" value="<?= e($ph) ?>"><button class="btn ghost sm" type="submit">Снять блокировку</button></form></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
</section>
</div>
<?php require '../includes/footer.php'; ?>
