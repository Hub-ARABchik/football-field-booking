<?php
require_once 'config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    go('/index.php');
}
csrf_check();

$u = user();
if (!$u || $u['role'] !== 'client') {
    flash('err', 'Танҳо мизоҷ банд карда метавонад.');
    go('/index.php');
}

$rawFieldId = $_POST['field_id'] ?? null;
if (
    !is_string($rawFieldId) ||
    !preg_match('/\A[1-9][0-9]*\z/', $rawFieldId) ||
    filter_var($rawFieldId, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]) === false
) {
    flash('err', 'Майдончаи интихобшуда нодуруст аст.');
    go('/index.php');
}
$fieldId = (int)$rawFieldId;
$back = '/field.php?id=' . $fieldId;

$date = $_POST['date'] ?? null;
if (
    !is_string($date) ||
    !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) ||
    !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))
) {
    flash('err', 'Санаи нодуруст.');
    go($back);
}

$rawHour = $_POST['hour'] ?? null;
if (
    !is_string($rawHour) ||
    !preg_match('/\A(?:[0-9]|0[0-9]|1[0-9]|2[0-3])\z/', $rawHour)
) {
    flash('err', 'Соати интихобшуда нодуруст аст.');
    go($back);
}
$hour = (int)$rawHour;

$method = $_POST['method'] ?? null;
if (!is_string($method) || !in_array($method, ['cash', 'transfer'], true)) {
    flash('err', 'Тарзи пардохт нодуруст аст.');
    go($back);
}

$slotTime = strtotime($date . ' ' . sprintf('%02d:00:00', $hour));
if ($slotTime === false || $slotTime <= time()) {
    flash('err', 'Вақти гузаштаро банд кардан мумкин нест.');
    go($back);
}
if (strtotime($date) > strtotime('+70 days')) {
    flash('err', 'Банд кардан танҳо то 70 рӯз пеш мумкин аст.');
    go($back);
}

try {
    $pdo->beginTransaction();

    // Serialize booking attempts on this field. The unique slot key below
    // remains the final guard if another writer does not take this lock.
    $fieldStmt = $pdo->prepare(
        "SELECT id, open_time, close_time, evening_from
         FROM fields
         WHERE id = ? AND approval_status = 'approved' AND is_active = 1
         FOR UPDATE"
    );
    $fieldStmt->execute([$fieldId]);
    $field = $fieldStmt->fetch(PDO::FETCH_ASSOC);

    if (!$field) {
        throw new RuntimeException('Майдонча фаъол нест ё ҳанӯз тасдиқ нашудааст.');
    }
    if (!valid_field_schedule(
        substr($field['open_time'], 0, 5),
        substr($field['close_time'], 0, 5),
        substr($field['evening_from'], 0, 5)
    )) {
        throw new RuntimeException('Ҷадвали вақти кори ин майдонча дуруст нест.');
    }

    $openHour = (int)substr($field['open_time'], 0, 2);
    $closeHour = (int)substr($field['close_time'], 0, 2);
    if ($hour < $openHour || $hour >= $closeHour) {
        throw new RuntimeException('Ин соат дар ҷадвали корӣ нест.');
    }

    $slotStmt = $pdo->prepare(
        "SELECT id
         FROM bookings
         WHERE field_id = ?
           AND booking_date = ?
           AND start_hour = ?
           AND active_slot = 1
         LIMIT 1
         FOR UPDATE"
    );
    $slotStmt->execute([$fieldId, $date, $hour]);
    if ($slotStmt->fetchColumn()) {
        throw new RuntimeException('Ин соат аллакай банд шудааст. Соати дигарро интихоб кунед.');
    }

    $dayType = ((int)date('N', $slotTime) >= 6) ? 'weekend' : 'weekday';
    $timeType = ($hour >= (int)substr($field['evening_from'], 0, 2)) ? 'evening' : 'day';
    $priceStmt = $pdo->prepare(
        'SELECT price
         FROM prices
         WHERE field_id = ? AND day_type = ? AND time_of_day = ?
         LIMIT 1'
    );
    $priceStmt->execute([$fieldId, $dayType, $timeType]);
    $price = $priceStmt->fetchColumn();
    if ($price === false || !is_numeric($price) || (float)$price <= 0) {
        throw new RuntimeException('Барои ин вақт нархи дуруст таъин нашудааст.');
    }

    $bookingStmt = $pdo->prepare(
        'INSERT INTO bookings (user_id, field_id, booking_date, start_hour, price)
         VALUES (?, ?, ?, ?, ?)'
    );
    $bookingStmt->execute([$u['id'], $fieldId, $date, $hour, $price]);
    $bookingId = (int)$pdo->lastInsertId();
    if ($bookingId <= 0) {
        throw new RuntimeException('Илова кардани банд имконнопазир шуд.');
    }

    $paymentStmt = $pdo->prepare(
        'INSERT INTO payments (booking_id, amount, method)
         VALUES (?, ?, ?)'
    );
    $paymentStmt->execute([$bookingId, $price, $method]);
    $pdo->commit();

    flash('ok', 'Банд сабт шуд. Маъмур пардохтро тасдиқ мекунад.');
    go('/my.php');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (Throwable $rollbackError) {
            error_log('FFBS booking rollback error: ' . $rollbackError->getMessage());
        }
    }

    if ($e instanceof PDOException &&
        isset($e->errorInfo[1]) &&
        (int)$e->errorInfo[1] === 1062 &&
        isset($e->errorInfo[2]) &&
        stripos($e->errorInfo[2], 'uq_slot') !== false
    ) {
        $message = 'Ин соат аллакай банд шудааст. Соати дигарро интихоб кунед.';
    } elseif ($e instanceof PDOException) {
        error_log('FFBS booking error: ' . $e->getMessage());
        $message = 'Ҳангоми сабти банд хато ба вуҷуд омад. Кӯшиш кунед боз.';
    } elseif ($e instanceof RuntimeException) {
        $message = $e->getMessage();
    } else {
        error_log('FFBS booking error: ' . $e->getMessage());
        $message = 'Ҳангоми сабти банд хато ба вуҷуд омад. Кӯшиш кунед боз.';
    }

    flash('err', $message);
    go($back);
}
