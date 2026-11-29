<?php
require_once 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('/my.php');
}
csrf_check();

$u = user();
if (!$u || $u['role'] !== 'client') {
    http_response_code(403);
    exit('Ин амал барои ин ҳисоб иҷозат дода нашудааст.');
}

$rawBookingId = $_POST['id'] ?? null;
if (
    !is_string($rawBookingId) ||
    !preg_match('/\A[1-9][0-9]*\z/', $rawBookingId) ||
    filter_var($rawBookingId, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]) === false
) {
    http_response_code(400);
    exit('ID банди нодуруст аст.');
}
$bookingId = (int)$rawBookingId;

try {
    $pdo->beginTransaction();

    // Ownership and current status are rechecked under a row lock.
    $bookingStmt = $pdo->prepare(
        'SELECT id, booking_date, start_hour, status
         FROM bookings
         WHERE id = ? AND user_id = ?
         FOR UPDATE'
    );
    $bookingStmt->execute([$bookingId, $u['id']]);
    $booking = $bookingStmt->fetch(PDO::FETCH_ASSOC);
    if (!$booking || !in_array($booking['status'], ['pending', 'confirmed'], true)) {
        throw new RuntimeException('Ин бандро бекор кардан мумкин нест.');
    }

    $startHour = (int)$booking['start_hour'];
    if ($startHour < 0 || $startHour > 23) {
        throw new RuntimeException('Вақти банди мазкур нодуруст аст.');
    }
    $startTimestamp = strtotime(
        $booking['booking_date'] . ' ' . sprintf('%02d:00:00', $startHour)
    );
    if ($startTimestamp === false || $startTimestamp - CANCEL_HOURS * 3600 < time()) {
        throw new RuntimeException(
            'Бандро танҳо то ' . CANCEL_HOURS . ' соат пеш аз бозӣ бекор кардан мумкин аст.'
        );
    }

    $paymentStmt = $pdo->prepare(
        'SELECT id, status FROM payments WHERE booking_id = ? FOR UPDATE'
    );
    $paymentStmt->execute([$bookingId]);
    $payment = $paymentStmt->fetch(PDO::FETCH_ASSOC);
    if (!$payment) {
        throw new RuntimeException('Сабти пардохти ин банд ёфт нашуд; бекоркунӣ иҷро нашуд.');
    }

    if (!in_array($payment['status'], ['pending', 'confirmed'], true)) {
        throw new RuntimeException('Ҳолати пардохт бо ҳолати банд мувофиқат намекунад.');
    }

    $updateBooking = $pdo->prepare(
        "UPDATE bookings
         SET status = 'cancelled', cancelled_at = NOW()
         WHERE id = ? AND user_id = ? AND status IN ('pending', 'confirmed')"
    );
    $updateBooking->execute([$bookingId, $u['id']]);
    if ($updateBooking->rowCount() !== 1) {
        throw new RuntimeException('Ҳолати банд тағйир ёфт; бекоркунӣ иҷро нашуд.');
    }

    $pdo->commit();
    flash('ok', 'Банд бекор шуд. Сабти пардохт нигоҳ дошта шуд; бекоркунӣ маънои баргардонидани маблағро надорад.');
    go('/my.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $rollbackError) {
            error_log('FFBS cancellation rollback error: ' . $rollbackError->getMessage());
        }
    }

    if ($e instanceof PDOException && is_mariadb_deadlock($e)) {
        error_log('FFBS cancellation deadlock: ' . $e->getMessage());
        flash('err', 'Амалиёт бо тағйири ҳамзамон бархӯрд кард. Лутфан дубора кӯшиш кунед.');
    } elseif ($e instanceof PDOException) {
        error_log('FFBS cancellation error: ' . $e->getMessage());
        flash('err', 'Ҳангоми бекор кардани банд хато ба вуҷуд омад. Кӯшиш кунед боз.');
    } else {
        flash('err', $e->getMessage());
    }
    go('/my.php');
}
