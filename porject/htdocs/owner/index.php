<?php
require_once __DIR__ . '/../config.php';
require_owner();

$owner = user();

$fieldStmt = $pdo->prepare(
    'SELECT id, name, size, surface, photo, description,
            open_time, close_time, evening_from,
            approval_status, is_active
     FROM fields
     WHERE owner_id = ?
     ORDER BY id DESC'
);
$fieldStmt->execute([$owner['id']]);
$fields = $fieldStmt->fetchAll(PDO::FETCH_ASSOC);

$fieldCounts = [
    'total' => count($fields),
    'approved' => 0,
    'pending' => 0,
    'rejected' => 0
];
foreach ($fields as $field) {
    if ($field['approval_status'] === 'approved') {
        $fieldCounts['approved']++;
    } elseif ($field['approval_status'] === 'pending') {
        $fieldCounts['pending']++;
    } elseif ($field['approval_status'] === 'rejected') {
        $fieldCounts['rejected']++;
    }
}

$now = date('Y-m-d H:i:s');
$bookingCountStmt = $pdo->prepare(
    "SELECT
         COALESCE(SUM(CASE WHEN b.status = 'pending' THEN 1 ELSE 0 END), 0) AS pending_bookings,
         COALESCE(SUM(
             CASE
                 WHEN b.status IN ('pending', 'confirmed')
                  AND TIMESTAMP(b.booking_date, SEC_TO_TIME(b.start_hour * 3600)) > ?
                 THEN 1 ELSE 0
             END
         ), 0) AS upcoming_bookings
     FROM bookings b
     INNER JOIN fields f ON f.id = b.field_id
     WHERE f.owner_id = ?"
);
$bookingCountStmt->execute([$now, $owner['id']]);
$bookingCounts = $bookingCountStmt->fetch(PDO::FETCH_ASSOC);

$upcomingStmt = $pdo->prepare(
    "SELECT b.id, b.booking_date, b.start_hour, b.price, b.status,
            f.name AS field_name
     FROM bookings b
     INNER JOIN fields f ON f.id = b.field_id
     WHERE f.owner_id = ?
       AND b.status IN ('pending', 'confirmed')
       AND TIMESTAMP(b.booking_date, SEC_TO_TIME(b.start_hour * 3600)) > ?
     ORDER BY b.booking_date ASC, b.start_hour ASC
     LIMIT 5"
);
$upcomingStmt->execute([$owner['id'], $now]);
$upcomingBookings = $upcomingStmt->fetchAll(PDO::FETCH_ASSOC);

function owner_status_label($status) {
    switch ($status) {
        case 'approved':
            return 'Тасдиқшуда';
        case 'pending':
            return 'Дар интизори тасдиқ';
        case 'rejected':
            return 'Рад карда шуд';
        default:
            return 'Номаълум';
    }
}

function owner_dashboard_booking_status($status) {
    switch ($status) {
        case 'pending':
            return 'Дар интизорӣ';
        case 'confirmed':
            return 'Тасдиқшуда';
        default:
            return 'Номаълум';
    }
}

$title = 'Кабинети соҳиб';
require_once __DIR__ . '/../includes/header.php';
?>

<section class="owner-dashboard" aria-label="Кабинети соҳиб">
    <aside class="card owner-dashboard__sidebar">
        <p class="owner-dashboard__eyebrow" lang="en">OWNER SPACE</p>
        <nav class="owner-dashboard__nav" aria-label="Навигация кабинета владельца" lang="ru">
            <a href="#owner-overview" aria-current="page">Обзор</a>
            <a href="<?= BASE ?>/owner/fields.php">Мои площадки</a>
            <a href="<?= BASE ?>/owner/bookings.php">Бронирования</a>
            <a href="<?= BASE ?>/owner/add-field.php">Добавить площадку</a>
            <a href="<?= BASE ?>/index.php">На главную сайта</a>
        </nav>
    </aside>

    <div class="owner-dashboard__content" lang="ru">
        <section id="owner-overview" aria-labelledby="owner-dashboard-title">
            <header class="owner-dashboard__header">
                <div>
                    <h1 id="owner-dashboard-title">Панель владельца</h1>
                    <p>Управляйте своими площадками и просматривайте бронирования.</p>
                    <p class="owner-dashboard__welcome">Добро пожаловать, <strong><?= e($owner['full_name']) ?></strong></p>
                </div>
                <a class="btn owner-dashboard__primary-action" href="<?= BASE ?>/owner/add-field.php">+ Добавить площадку</a>
            </header>

            <div class="owner-dashboard__stats" aria-label="Сводка владельца">
                <article class="card owner-stat">
                    <h2>Мои площадки</h2>
                    <p><?= (int)$fieldCounts['total'] ?></p>
                    <span>Все площадки этого аккаунта</span>
                </article>
                <article class="card owner-stat">
                    <h2>Одобренные площадки</h2>
                    <p><?= (int)$fieldCounts['approved'] ?></p>
                    <span>Статус модерации</span>
                </article>
                <article class="card owner-stat">
                    <h2>Ожидают проверки</h2>
                    <p><?= (int)$fieldCounts['pending'] ?></p>
                    <span>Статус модерации</span>
                </article>
                <article class="card owner-stat">
                    <h2>Отклонённые площадки</h2>
                    <p><?= (int)$fieldCounts['rejected'] ?></p>
                    <span>Статус модерации</span>
                </article>
                <article class="card owner-stat">
                    <h2>Ожидающие бронирования</h2>
                    <p><?= (int)$bookingCounts['pending_bookings'] ?></p>
                    <span>Существующий статус booking</span>
                </article>
                <article class="card owner-stat">
                    <h2>Предстоящие бронирования</h2>
                    <p><?= (int)$bookingCounts['upcoming_bookings'] ?></p>
                    <span>Будущие pending и confirmed</span>
                </article>
            </div>
        </section>

        <section class="card owner-dashboard__bookings" aria-labelledby="owner-upcoming-title">
            <div class="owner-dashboard__section-heading">
                <div>
                    <h2 id="owner-upcoming-title">Ближайшие бронирования</h2>
                    <p><?= (int)$bookingCounts['upcoming_bookings'] ?> будущих записей со статусом ожидания или подтверждения</p>
                </div>
                <a class="btn secondary" href="<?= BASE ?>/owner/bookings.php?status=all">Все бронирования</a>
            </div>

            <?php if ($upcomingBookings): ?>
                <div class="scroll owner-dashboard__booking-scroll" tabindex="0" role="region" aria-label="Ближайшие бронирования по площадкам владельца">
                    <table class="tbl owner-dashboard__booking-table">
                        <caption class="u-sr-only">Ближайшие бронирования по площадкам владельца</caption>
                        <thead>
                            <tr>
                                <th scope="col">Площадка</th>
                                <th scope="col">Дата и время</th>
                                <th scope="col">Стоимость</th>
                                <th scope="col">Статус</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($upcomingBookings as $booking): ?>
                                <?php
                                $bookingStatusClass = $booking['status'] === 'pending' ? 'b-pending' : 'b-confirmed';
                                $startTimestamp = strtotime($booking['booking_date'] . ' ' . sprintf('%02d:00:00', (int)$booking['start_hour']));
                                ?>
                                <tr>
                                    <td><?= e($booking['field_name']) ?></td>
                                    <td>
                                        <time datetime="<?= e(date('c', $startTimestamp)) ?>">
                                            <?= e(date('d.m.Y', $startTimestamp)) ?> · <?= sprintf('%02d:00–%02d:00', (int)$booking['start_hour'], (int)$booking['start_hour'] + 1) ?>
                                        </time>
                                    </td>
                                    <td><?= e(money_exact($booking['price'])) ?></td>
                                    <td><span class="badge <?= e($bookingStatusClass) ?>" lang="tg"><?= e(owner_dashboard_booking_status($booking['status'])) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="owner-dashboard__empty">
                    <h3>Пока нет предстоящих бронирований</h3>
                    <p>Когда появятся будущие бронирования ваших площадок, они будут показаны здесь.</p>
                    <a href="<?= BASE ?>/owner/bookings.php?status=all">Открыть все бронирования</a>
                </div>
            <?php endif; ?>
        </section>

        <section class="owner-dashboard__fields" aria-labelledby="owner-fields-title">
            <div class="owner-dashboard__section-heading">
                <div>
                    <h2 id="owner-fields-title">Мои площадки</h2>
                    <p>Статусы модерации и доступности ваших площадок.</p>
                </div>
                <a class="btn secondary" href="<?= BASE ?>/owner/fields.php">Управление площадками</a>
            </div>

            <?php if (!$fields): ?>
                <div class="card owner-dashboard__empty">
                    <h3>У вас пока нет площадок</h3>
                    <p>Добавьте площадку. Перед публикацией она проходит проверку администратора.</p>
                    <a class="btn" href="<?= BASE ?>/owner/add-field.php">Добавить площадку</a>
                </div>
            <?php else: ?>
                <div class="owner-dashboard__field-grid">
                    <?php foreach ($fields as $field): ?>
                        <?php
                        $moderationClass = 'b-inactive';
                        if ($field['approval_status'] === 'approved') {
                            $moderationClass = 'b-approved';
                        } elseif ($field['approval_status'] === 'pending') {
                            $moderationClass = 'b-pending';
                        } elseif ($field['approval_status'] === 'rejected') {
                            $moderationClass = 'b-rejected';
                        }
                        $fieldIsActive = $field['approval_status'] === 'approved' && (int)$field['is_active'] === 1;
                        ?>
                        <article class="card owner-field-card">
                            <?php if (!empty($field['photo'])): ?>
                                <img class="owner-field-card__image" src="<?= e(BASE . '/uploads/' . rawurlencode($field['photo'])) ?>" alt="<?= e($field['name']) ?>">
                            <?php endif; ?>
                            <div class="owner-field-card__body">
                                <h3><?= e($field['name']) ?></h3>
                                <dl class="owner-field-card__details">
                                    <div><dt>Размер</dt><dd><?= e($field['size']) ?></dd></div>
                                    <div><dt>Покрытие</dt><dd lang="tg"><?= e($field['surface']) ?></dd></div>
                                    <div><dt>Часы работы</dt><dd><?= e(substr($field['open_time'], 0, 5)) ?>–<?= e(substr($field['close_time'], 0, 5)) ?></dd></div>
                                    <div><dt>Вечерний тариф с</dt><dd><?= e(substr($field['evening_from'], 0, 5)) ?></dd></div>
                                </dl>
                                <?php if (!empty($field['description'])): ?>
                                    <div class="owner-field-card__description">
                                        <strong>Описание</strong>
                                        <p><?= nl2br(e($field['description'])) ?></p>
                                    </div>
                                <?php endif; ?>
                                <div class="owner-field-card__statuses">
                                    <span class="badge <?= e($moderationClass) ?>" lang="tg"><?= e(owner_status_label($field['approval_status'])) ?></span>
                                    <span class="badge <?= $fieldIsActive ? 'b-active' : 'b-inactive' ?>"><?= $fieldIsActive ? 'Активна' : 'Неактивна' ?></span>
                                </div>
                                <a class="btn secondary owner-field-card__edit" href="<?= BASE ?>/owner/edit-field.php?id=<?= (int)$field['id'] ?>">Редактировать площадку</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
