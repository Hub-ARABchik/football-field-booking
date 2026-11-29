<?php
$title = 'Бандҳои ман';
require_once 'config.php';
require_login();
$u = user();
if (!$u || $u['role'] !== 'client') {
    flash('err', 'Ин бахш танҳо барои мизоҷон дастрас аст.');
    go('/index.php');
}

$s = $pdo->prepare(
    "SELECT b.*, f.name AS fname,
            f.approval_status AS field_approval_status,
            f.is_active AS field_is_active,
            p.status AS pstatus, p.method
     FROM bookings b
     JOIN fields f ON f.id = b.field_id
     LEFT JOIN payments p ON p.booking_id = b.id
     WHERE b.user_id = ?
     ORDER BY b.booking_date DESC, b.start_hour DESC"
);
$s->execute([$u['id']]);
$rows = $s->fetchAll();
$PS = [
    'pending' => 'интизор',
    'confirmed' => 'пардохташуда',
    'rejected' => 'рад шуд',
    'refunded' => 'баргардонида шуд'
];

$now = time();
$displayRows = [];
$upcomingRows = [];
$historyRows = [];
$upcomingCount = 0;
$pendingCount = 0;
$nextBooking = null;
foreach ($rows as $r) {
    $ts = strtotime($r['booking_date'] . ' ' . $r['start_hour'] . ':00');
    $status = $r['status'];
    if ($status === 'confirmed' && $ts + 3600 < $now) {
        $status = 'completed';
    }
    $canCancel = in_array($r['status'], ['pending', 'confirmed']) &&
        $ts - CANCEL_HOURS * 3600 >= $now;
    $isUpcoming = $ts > $now &&
        in_array($r['status'], ['pending', 'confirmed'], true);

    if ($isUpcoming) {
        $upcomingCount++;
        if ($nextBooking === null || $ts < $nextBooking['timestamp']) {
            $nextBooking = ['row' => $r, 'timestamp' => $ts, 'status' => $status];
        }
    }
    if ($r['status'] === 'pending') {
        $pendingCount++;
    }

    $displayItem = [
        'row' => $r,
        'timestamp' => $ts,
        'status' => $status,
        'statusLabel' => $STATUS[$status] ?? 'Номаълум',
        'statusClass' => in_array($status, ['pending', 'confirmed', 'cancelled', 'completed'], true)
            ? 'b-' . $status
            : 'b-cancelled',
        'paymentLabel' => $PS[$r['pstatus'] ?? ''] ?? '—',
        'canCancel' => $canCancel
    ];
    $displayRows[] = $displayItem;
    if ($isUpcoming) {
        $upcomingRows[] = $displayItem;
    } else {
        $historyRows[] = $displayItem;
    }
}

require 'includes/header.php';
?>
<section class="client-dashboard" aria-label="Ҳисоби мизоҷ">
    <aside class="card client-dashboard__sidebar">
        <p class="client-dashboard__eyebrow" lang="ru">ЛИЧНЫЙ КАБИНЕТ</p>
        <nav class="client-dashboard__nav" aria-label="Навигация кабинета клиента" lang="ru">
            <a href="#overview" aria-current="page" lang="ru">Обзор</a>
            <a href="#booking-history" lang="ru">Мои бронирования</a>
            <a href="<?= BASE ?>/catalog.php" lang="ru">Найти площадку</a>
        </nav>
    </aside>

    <div class="client-dashboard__content">
        <section id="overview" aria-labelledby="client-dashboard-title">
            <header class="client-dashboard__header">
                <div>
                    <h1 id="client-dashboard-title" lang="ru">Мои бронирования</h1>
                    <p lang="ru">Предстоящие игры и история заявок</p>
                </div>
                <a class="btn auth-submit client-dashboard__browse" href="<?= BASE ?>/catalog.php" lang="ru">Найти площадку</a>
            </header>

            <div class="client-dashboard__stats" aria-label="Сводка бронирований" lang="ru">
                <article class="card client-stat">
                    <h2 lang="ru">Всего бронирований</h2>
                    <p><?= count($rows) ?></p>
                    <span class="client-stat__note" lang="ru">По вашему аккаунту</span>
                </article>
                <article class="card client-stat">
                    <h2 lang="ru">Предстоящие игры</h2>
                    <p><?= $upcomingCount ?></p>
                    <span class="client-stat__note" lang="ru">Активные будущие бронирования</span>
                </article>
                <article class="card client-stat">
                    <h2 lang="ru">Ожидают оплаты</h2>
                    <p><?= $pendingCount ?></p>
                    <span class="client-stat__note" lang="ru">Статус бронирования — ожидание</span>
                </article>
            </div>

            <section class="card client-next-booking" aria-labelledby="client-next-title">
                <div class="client-next-booking__heading">
                    <div>
                        <p class="client-dashboard__eyebrow" lang="ru">БЛИЖАЙШАЯ ИГРА</p>
                        <h2 id="client-next-title" lang="ru">Следующее бронирование</h2>
                    </div>
                    <?php if ($nextBooking !== null): ?>
                        <span class="badge <?= e(in_array($nextBooking['status'], ['pending', 'confirmed'], true) ? 'b-' . $nextBooking['status'] : 'b-cancelled') ?>">
                            <?= e($STATUS[$nextBooking['status']] ?? 'Номаълум') ?>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($nextBooking !== null): ?>
                    <?php
                    $next = $nextBooking['row'];
                    $nextTime = (int)$next['start_hour'];
                    $nextPublic = $next['field_approval_status'] === 'approved' && (int)$next['field_is_active'] === 1;
                    ?>
                    <div class="client-next-booking__details">
                        <div>
                            <h3>
                                <?php if ($nextPublic): ?>
                                    <a href="<?= BASE ?>/field.php?id=<?= (int)$next['field_id'] ?>"><?= e($next['fname']) ?></a>
                                <?php else: ?>
                                    <?= e($next['fname']) ?>
                                <?php endif; ?>
                            </h3>
                            <p class="client-next-booking__when">
                                <time datetime="<?= e(date('c', $nextBooking['timestamp'])) ?>">
                                    <?= e(date('d.m.Y', $nextBooking['timestamp'])) ?> · <?= sprintf('%02d:00–%02d:00', $nextTime, $nextTime + 1) ?>
                                </time>
                            </p>
                        </div>
                        <dl class="client-next-booking__facts">
                            <div><dt lang="ru">Стоимость</dt><dd><?= e(money_exact($next['price'])) ?></dd></div>
                            <div><dt lang="ru">Платёж</dt><dd><?= e($PS[$next['pstatus'] ?? ''] ?? '—') ?></dd></div>
                        </dl>
                    </div>
                <?php else: ?>
                    <div class="client-dashboard__empty client-dashboard__empty--next">
                        <p lang="ru">Предстоящих бронирований пока нет.</p>
                        <a href="<?= BASE ?>/catalog.php" lang="ru">Выбрать площадку</a>
                    </div>
                <?php endif; ?>
            </section>
        </section>

        <section id="booking-history" class="client-booking-history" aria-labelledby="client-history-title">
            <div class="client-booking-history__heading">
                <div>
                    <h2 id="client-history-title" lang="ru">Бронирования</h2>
                    <p lang="ru">Предстоящие записи и история ваших заявок.</p>
                </div>
            </div>

            <?php if (!$displayRows): ?>
                <div class="card client-dashboard__empty">
                    <h3 lang="ru">Бронирований пока нет</h3>
                    <p lang="ru">Выберите площадку и отправьте заявку на удобное время.</p>
                    <a class="btn" href="<?= BASE ?>/catalog.php" lang="ru">Посмотреть площадки</a>
                </div>
            <?php endif; ?>

            <?php if ($displayRows): ?>
            <?php foreach ([
                [
                    'label' => 'Предстоящие бронирования',
                    'empty' => 'Предстоящих бронирований пока нет.',
                    'items' => $upcomingRows
                ],
                [
                    'label' => 'История и отменённые бронирования',
                    'empty' => 'Прошедших или отменённых бронирований пока нет.',
                    'items' => $historyRows
                ]
            ] as $bookingGroup): ?>
                <section class="client-booking-group" aria-label="<?= e($bookingGroup['label']) ?>" lang="ru">
                    <h3 lang="ru"><?= e($bookingGroup['label']) ?></h3>
                    <?php if ($bookingGroup['items']): ?>
                        <div class="card scroll client-bookings-scroll" tabindex="0" role="region" aria-label="<?= e($bookingGroup['label']) ?> — таблица с горизонтальной прокруткой" lang="ru">
                            <table class="tbl client-bookings-table">
                                <caption class="u-sr-only" lang="ru"><?= e($bookingGroup['label']) ?>: площадка, дата и время, стоимость, платёж, статус и действия</caption>
                                <thead>
                                    <tr>
                                        <th scope="col" lang="ru">Площадка</th>
                                        <th scope="col" lang="ru">Дата и время</th>
                                        <th scope="col" lang="ru">Стоимость</th>
                                        <th scope="col" lang="ru">Платёж</th>
                                        <th scope="col" lang="ru">Статус</th>
                                        <th scope="col" lang="ru">Действия</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookingGroup['items'] as $item): ?>
                                        <?php
                                        $r = $item['row'];
                                        $hour = (int)$r['start_hour'];
                                        $fieldIsPublic = $r['field_approval_status'] === 'approved' && (int)$r['field_is_active'] === 1;
                                        ?>
                                        <tr>
                                            <td>
                                                <?php if ($fieldIsPublic): ?>
                                                    <a href="<?= BASE ?>/field.php?id=<?= (int)$r['field_id'] ?>"><?= e($r['fname']) ?></a>
                                                <?php else: ?>
                                                    <?= e($r['fname']) ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <time datetime="<?= e(date('c', $item['timestamp'])) ?>">
                                                    <?= e(date('d.m.Y', $item['timestamp'])) ?> · <?= sprintf('%02d:00–%02d:00', $hour, $hour + 1) ?>
                                                </time>
                                            </td>
                                            <td><?= e(money_exact($r['price'])) ?></td>
                                            <td class="muted"><?= e($item['paymentLabel']) ?></td>
                                            <td><span class="badge <?= e($item['statusClass']) ?>"><?= e($item['statusLabel']) ?></span></td>
                                            <td>
                                                <?php if ($item['canCancel']): ?>
                                                    <form method="post" action="<?= BASE ?>/cancel.php" onsubmit="return confirm('Банд бекор карда шавад?')">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                                        <button class="btn danger sm" type="submit" aria-label="Бекор кардани банд <?= e($r['fname']) ?>, <?= e(date('d.m.Y', $item['timestamp'])) ?>">Бекор кардан</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="client-action-unavailable" lang="ru">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="client-booking-group__empty" lang="ru"><?= e($bookingGroup['empty']) ?></p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
            <?php endif; ?>

            <p class="client-booking-history__note">Бандро то <?= (int)CANCEL_HOURS ?> соат пеш аз оғози бозӣ бекор кардан мумкин аст.</p>
        </section>
    </div>
</section>
<?php require 'includes/footer.php'; ?>
