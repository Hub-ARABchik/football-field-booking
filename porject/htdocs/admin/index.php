<?php
$title = 'Панели маъмур';
require_once '../config.php';
require_admin();
$u = user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rawPaymentId = $_POST['id'] ?? null;
    $act = $_POST['action'] ?? null;
    if (
        !is_string($rawPaymentId) ||
        !preg_match('/\A[1-9][0-9]*\z/', $rawPaymentId) ||
        filter_var($rawPaymentId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false ||
        !is_string($act) ||
        !in_array($act, ['confirm', 'reject'], true)
    ) {
        http_response_code(400);
        exit('Амалиёт нодуруст аст.');
    }
    $pid = (int)$rawPaymentId;
    $successMessage = null;
    try {
        $pdo->beginTransaction();

        // Discover the relation without locking; acquire locks consistently as booking, then payment.
        $lookup = $pdo->prepare('SELECT booking_id FROM payments WHERE id = ?');
        $lookup->execute([$pid]);
        $bookingId = $lookup->fetchColumn();
        if ($bookingId === false) {
            throw new RuntimeException('Payment not found.');
        }

        $bookingStmt = $pdo->prepare('SELECT id, status FROM bookings WHERE id = ? FOR UPDATE');
        $bookingStmt->execute([$bookingId]);
        $booking = $bookingStmt->fetch(PDO::FETCH_ASSOC);

        $paymentStmt = $pdo->prepare('SELECT * FROM payments WHERE id = ? FOR UPDATE');
        $paymentStmt->execute([$pid]);
        $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);
        if (
            !$booking || !$payment ||
            (int)$payment['booking_id'] !== (int)$bookingId ||
            $payment['status'] !== 'pending' || $booking['status'] !== 'pending'
        ) {
            throw new RuntimeException('Payment already processed or not found.');
        }

        if ($act === 'confirm') {
            $stmt = $pdo->prepare(
                "UPDATE payments
                 SET status = 'confirmed', confirmed_by = ?, confirmed_at = NOW()
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->execute([$u['id'], $pid]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Payment confirmation failed.');
            }
            $stmt = $pdo->prepare(
                "UPDATE bookings SET status = 'confirmed' WHERE id = ? AND status = 'pending'"
            );
            $stmt->execute([$bookingId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Booking status update failed.');
            }
            $successMessage = 'Пардохт тасдиқ шуд.';
        } else {
            $stmt = $pdo->prepare(
                "UPDATE payments
                 SET status = 'rejected', confirmed_by = ?, confirmed_at = NOW()
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->execute([$u['id'], $pid]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Payment rejection failed.');
            }
            $stmt = $pdo->prepare(
                "UPDATE bookings
                 SET status = 'cancelled', cancelled_at = NOW()
                 WHERE id = ? AND status = 'pending'"
            );
            $stmt->execute([$bookingId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Booking cancellation failed.');
            }
            $successMessage = 'Пардохт рад шуд, соат озод гардид.';
        }
        $pdo->commit();
        flash('ok', $successMessage);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $rollbackError) {
                error_log('FFBS payment rollback error: ' . $rollbackError->getMessage());
            }
        }
        error_log('FFBS payment processing error: ' . $e->getMessage());
        if ($e instanceof PDOException && is_mariadb_deadlock($e)) {
            flash('err', 'Ҳамзамон амалиёт иҷро шуд. Лутфан саҳифаро нав карда, дубора кӯшиш кунед.');
        } elseif ($e instanceof RuntimeException) {
            flash('err', 'Пардохт аллакай коркард шудааст ё ёфт нашуд.');
        } else {
            flash('err', 'Ҳангоми коркарди пардохт хато ба вуҷуд омад. Кӯшиш кунед боз.');
        }
    }
    go('/admin/index.php');
}

// Existing dashboard figures are retained; these additions are read-only counts and lists.
$pend = $pdo->query("SELECT p.id,p.amount,p.method,b.booking_date,b.start_hour,f.name fname,u.full_name,u.phone FROM payments p JOIN bookings b ON b.id=p.booking_id JOIN fields f ON f.id=b.field_id JOIN users u ON u.id=b.user_id WHERE p.status='pending' AND b.status='pending' ORDER BY b.booking_date,b.start_hour")->fetchAll();
$today = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE booking_date=CURDATE() AND status<>'cancelled'")->fetchColumn();
$month = $pdo->query("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN bookings b ON b.id=p.booking_id WHERE p.status='confirmed' AND YEAR(b.booking_date)=YEAR(CURDATE()) AND MONTH(b.booking_date)=MONTH(CURDATE())")->fetchColumn();
$all = $pdo->query("SELECT b.*,f.name fname,u.full_name,u.phone FROM bookings b JOIN fields f ON f.id=b.field_id JOIN users u ON u.id=b.user_id ORDER BY b.created_at DESC LIMIT 15")->fetchAll();

$userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$fieldCounts = $pdo->query(
    "SELECT COUNT(*) AS total,
            SUM(approval_status = 'pending') AS pending,
            SUM(approval_status = 'approved') AS approved,
            SUM(approval_status = 'rejected') AS rejected
     FROM fields"
)->fetch(PDO::FETCH_ASSOC);
$fieldCounts = $fieldCounts ?: ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
$bookingCount = (int)$pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn();
$recentUsers = $pdo->query(
    'SELECT full_name, role, created_at FROM users ORDER BY created_at DESC, id DESC LIMIT 5'
)->fetchAll(PDO::FETCH_ASSOC);
$reviewQueue = $pdo->query(
    "SELECT f.id, f.name, f.owner_id, u.full_name AS owner_name
     FROM fields f
     LEFT JOIN users u ON u.id = f.owner_id
     WHERE f.approval_status = 'pending'
     ORDER BY f.id DESC
     LIMIT 5"
)->fetchAll(PDO::FETCH_ASSOC);

$roleLabels = ['admin' => 'Маъмур', 'owner' => 'Соҳиб', 'client' => 'Мизоҷ'];
$approvalLabels = ['pending' => 'Интизори санҷиш', 'approved' => 'Тасдиқшуда', 'rejected' => 'Радшуда'];
require '../includes/header.php';
?>
<section class="admin-dashboard" aria-labelledby="admin-dashboard-title">
    <div class="admin-dashboard__heading">
        <div>
            <p class="admin-dashboard__eyebrow">Арена · Маъмурият</p>
            <h1 id="admin-dashboard-title">Шарҳи платформа</h1>
            <p class="muted">Идоракунии корбарон, майдончаҳо, бандҳо ва модерация.</p>
        </div>
        <nav class="admin-dashboard__actions" aria-label="Қисмҳои маъмурӣ">
            <a class="btn" href="<?= BASE ?>/admin/fields.php">Модерацияи майдончаҳо</a>
            <a class="btn ghost" href="<?= BASE ?>/admin/report.php">Ҳисоботи пардохтҳо</a>
            <a class="btn ghost" href="<?= BASE ?>/admin/resets.php" lang="ru">Сброс паролей</a>
        </nav>
    </div>

    <div class="admin-dashboard__stats" aria-label="Нишондиҳандаҳои платформа">
        <article class="card admin-dashboard__stat"><span>Корбарон</span><strong><?= $userCount ?></strong></article>
        <article class="card admin-dashboard__stat"><span>Майдончаҳо</span><strong><?= (int)$fieldCounts['total'] ?></strong></article>
        <article class="card admin-dashboard__stat"><span>Интизори модерация</span><strong><?= (int)$fieldCounts['pending'] ?></strong><small>Тасдиқ: <?= (int)$fieldCounts['approved'] ?> · Рад: <?= (int)$fieldCounts['rejected'] ?></small></article>
        <article class="card admin-dashboard__stat"><span>Бандҳо</span><strong><?= $bookingCount ?></strong></article>
        <article class="card admin-dashboard__stat"><span>Бандҳои имрӯз</span><strong><?= $today ?></strong></article>
        <article class="card admin-dashboard__stat"><span>Пардохтҳо барои бандҳои интизори тасдиқ</span><strong><?= count($pend) ?></strong></article>
        <article class="card admin-dashboard__stat"><span>Пардохтҳои тасдиқшуда дар моҳи ҷорӣ*</span><strong><?= e(money_exact($month)) ?></strong></article>
    </div>
    <p class="admin-dashboard__note">* Ҷамъи маблағҳои пардохтҳои тасдиқшуда барои моҳи санаи банд, тибқи ҳисобкунии мавҷуда.</p>

    <div class="admin-dashboard__columns">
        <section class="admin-dashboard__panel" aria-labelledby="review-queue-title">
            <div class="admin-dashboard__section-heading">
                <div><p class="admin-dashboard__eyebrow">Модерация</p><h2 id="review-queue-title">Навбат барои санҷиш</h2></div>
                <a class="admin-dashboard__text-link" href="<?= BASE ?>/admin/fields.php">Ҳамаи майдончаҳо <span aria-hidden="true">→</span></a>
            </div>
            <div class="card scroll admin-dashboard__table-wrap" tabindex="0" aria-label="Навбати майдончаҳои интизори санҷиш">
                <table class="tbl">
                    <thead><tr><th scope="col">Майдонча</th><th scope="col">Соҳиб</th><th scope="col">Ҳолат</th><th scope="col">Идоракунӣ</th></tr></thead>
                    <tbody>
                    <?php foreach ($reviewQueue as $field): ?>
                        <tr>
                            <td><?= e($field['name']) ?></td>
                            <td><?= $field['owner_id'] === null ? 'Соҳиб нишон дода нашудааст' : e($field['owner_name'] ?? 'Корбар ёфт нашуд') ?></td>
                            <td><span class="badge b-pending"><?= e($approvalLabels['pending']) ?></span></td>
                            <td><a class="btn ghost sm" href="<?= BASE ?>/admin/fields.php">Кушодан</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$reviewQueue): ?><tr><td colspan="4" class="muted">Майдончаи интизори санҷиш нест.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-dashboard__panel" aria-labelledby="recent-users-title">
            <div class="admin-dashboard__section-heading">
                <div><p class="admin-dashboard__eyebrow">Корбарон</p><h2 id="recent-users-title">Корбарони охирин</h2></div>
            </div>
            <div class="card admin-dashboard__users">
                <?php foreach ($recentUsers as $recentUser): ?>
                    <div class="admin-dashboard__user">
                        <div><strong><?= e($recentUser['full_name']) ?></strong><span><?= e($roleLabels[$recentUser['role']] ?? 'Корбар') ?></span></div>
                        <time datetime="<?= e(date('c', strtotime($recentUser['created_at']))) ?>"><?= e(date('d.m.Y', strtotime($recentUser['created_at']))) ?></time>
                    </div>
                <?php endforeach; ?>
                <?php if (!$recentUsers): ?><p class="muted">Корбар ҳоло сабт нашудааст.</p><?php endif; ?>
                <p class="admin-dashboard__limitation">Идоракунии корбарон саҳифаи алоҳида надорад.</p>
            </div>
        </section>
    </div>

    <section class="admin-dashboard__panel" aria-labelledby="pending-payments-title">
        <div class="admin-dashboard__section-heading">
            <div><p class="admin-dashboard__eyebrow">Амалиёти мавҷуда</p><h2 id="pending-payments-title">Пардохтҳо барои бандҳои интизори тасдиқ</h2></div>
            <span class="badge b-pending"><?= count($pend) ?> интизор</span>
        </div>
        <div class="card scroll admin-dashboard__table-wrap" tabindex="0" aria-label="Пардохтҳо барои бандҳои интизори тасдиқ">
            <table class="tbl">
                <thead><tr><th scope="col">Мизоҷ</th><th scope="col">Майдонча</th><th scope="col">Сана ва вақт</th><th scope="col">Маблағ</th><th scope="col">Тарз</th><th scope="col">Амалиёт</th></tr></thead>
                <tbody>
                <?php foreach ($pend as $r): ?>
                    <tr>
                        <td><?= e($r['full_name']) ?><br><span class="muted"><?= e($r['phone']) ?></span></td>
                        <td><?= e($r['fname']) ?></td>
                        <td><?= e(date('d.m.Y', strtotime($r['booking_date']))) ?> · <?= sprintf('%02d:00', (int)$r['start_hour']) ?></td>
                        <td><?= e(money_exact($r['amount'])) ?></td>
                        <td class="muted"><?= $r['method'] === 'cash' ? 'Нақд' : 'Интиқол' ?></td>
                        <td><form method="post" class="row admin-dashboard__payment-actions" style="gap:8px"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="action" value="confirm" class="btn sm">Тасдиқ</button><button name="action" value="reject" class="btn danger sm">Рад</button></form></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$pend): ?><tr><td colspan="6" class="muted">Пардохти интизор нест.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="admin-dashboard__panel" aria-labelledby="recent-bookings-title">
        <div class="admin-dashboard__section-heading"><div><p class="admin-dashboard__eyebrow">Фаъолият</p><h2 id="recent-bookings-title">Бандҳои охирин</h2></div></div>
        <div class="card scroll admin-dashboard__table-wrap" tabindex="0" aria-label="Понздаҳ банди охирини платформа">
            <table class="tbl">
                <thead><tr><th scope="col">Мизоҷ</th><th scope="col">Майдонча</th><th scope="col">Сана ва вақт</th><th scope="col">Нарх</th><th scope="col">Ҳолат</th></tr></thead>
                <tbody>
                <?php foreach ($all as $r): ?>
                    <?php $bookingStatus = (string)$r['status']; ?>
                    <tr><td><?= e($r['full_name']) ?></td><td><?= e($r['fname']) ?></td><td><?= e(date('d.m.Y', strtotime($r['booking_date']))) ?> · <?= sprintf('%02d:00', (int)$r['start_hour']) ?></td><td><?= e(money_exact($r['price'])) ?></td><td><span class="badge b-<?= e($bookingStatus) ?>"><?= e($STATUS[$bookingStatus] ?? 'Номаълум') ?></span></td></tr>
                <?php endforeach; ?>
                <?php if (!$all): ?><tr><td colspan="5" class="muted">Бандҳо ҳоло сабт нашудаанд.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</section>
<?php require '../includes/footer.php'; ?>
