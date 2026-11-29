<?php
require_once __DIR__ . '/../config.php';
require_owner();

$owner = user();

$filter = $_GET['status'] ?? 'all';
$allowed_statuses = ['all', 'pending', 'confirmed', 'cancelled', 'completed'];

if (!in_array($filter, $allowed_statuses, true)) {
    $filter = 'all';
}

$sql = "
    SELECT
        b.id,
        b.booking_date,
        b.start_hour,
        b.price,
        b.status,
        b.created_at,
        f.name AS field_name,
        u.full_name AS client_name,
        u.phone AS client_phone
    FROM bookings b
    INNER JOIN fields f ON f.id = b.field_id
    INNER JOIN users u ON u.id = b.user_id
    WHERE f.owner_id = ?
";

$params = [$owner['id']];

if ($filter !== 'all') {
    $sql .= " AND b.status = ?";
    $params[] = $filter;
}

$sql .= " ORDER BY b.booking_date DESC, b.start_hour DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

function owner_booking_status($status) {
    switch ($status) {
        case 'pending':
            return 'Дар интизорӣ';
        case 'confirmed':
            return 'Тасдиқшуда';
        case 'cancelled':
            return 'Бекоршуда';
        case 'completed':
            return 'Анҷомшуда';
        default:
            return 'Номаълум';
    }
}
$title = 'Бронҳо — Кабинети соҳиб';
include __DIR__ . '/../includes/header.php';
?>

<section class="page-section" aria-labelledby="ob-title">
    <header class="page-head">
        <div>
            <h1 id="ob-title">Бронҳои майдончаҳои ман</h1>
            <p class="muted">Бронҳои майдончаҳои шумо дар ин ҷо нишон дода мешаванд.</p>
        </div>
        <a href="<?= BASE ?>/owner/index.php" class="btn outline">Ба кабинети соҳиб</a>
    </header>

    <nav class="filter-chips" aria-label="Филтри ҳолат">
        <?php foreach (['all' => 'Ҳама', 'pending' => 'Дар интизорӣ', 'confirmed' => 'Тасдиқшуда', 'cancelled' => 'Бекоршуда', 'completed' => 'Анҷомшуда'] as $chipKey => $chipLabel): ?>
            <a href="bookings.php?status=<?= e($chipKey) ?>" class="chip"<?= $filter === $chipKey ? ' aria-current="page"' : '' ?>><?= e($chipLabel) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$bookings): ?>
        <div class="card empty-state">
            <h2>Бронҳо ёфт нашуданд.</h2>
            <p class="muted">Дар ин бахш ҳоло брон мавҷуд нест.</p>
        </div>
    <?php else: ?>
        <div class="card scroll table-card" tabindex="0" aria-label="Рӯйхати бронҳо">
            <table class="tbl">
                <thead>
                    <tr>
                        <th scope="col">№</th>
                        <th scope="col">Майдонча</th>
                        <th scope="col">Мизоҷ</th>
                        <th scope="col">Сана ва соат</th>
                        <th scope="col" class="num">Нарх</th>
                        <th scope="col">Ҳолат</th>
                        <th scope="col">Санаи сабт</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $booking): ?>
                    <?php
                    $bookingStatusClass = 'b-completed';
                    if ($booking['status'] === 'confirmed') {
                        $bookingStatusClass = 'b-confirmed';
                    } elseif ($booking['status'] === 'pending') {
                        $bookingStatusClass = 'b-pending';
                    } elseif ($booking['status'] === 'cancelled') {
                        $bookingStatusClass = 'b-cancelled';
                    }
                    ?>
                    <tr>
                        <td><?= (int)$booking['id'] ?></td>
                        <td><?= e($booking['field_name']) ?></td>
                        <td><?= e($booking['client_name']) ?><br><span class="muted"><?= e($booking['client_phone']) ?></span></td>
                        <td><?= e($booking['booking_date']) ?> · <?= e(sprintf('%02d:00', (int)$booking['start_hour'])) ?></td>
                        <td class="num"><?= e(number_format((float)$booking['price'], 2)) ?> сомонӣ</td>
                        <td><span class="badge <?= e($bookingStatusClass) ?>"><?= e(owner_booking_status($booking['status'])) ?></span></td>
                        <td class="muted"><?= e($booking['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
