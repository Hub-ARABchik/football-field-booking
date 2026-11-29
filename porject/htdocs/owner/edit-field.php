<?php
require_once __DIR__ . '/../config.php';
require_owner();

$owner = user();
$field_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$field_id || $field_id < 1) {
    http_response_code(404);
    exit('Майдонча ёфт нашуд.');
}

$stmt = $pdo->prepare('SELECT * FROM fields WHERE id = ? AND owner_id = ? LIMIT 1');
$stmt->execute([$field_id, $owner['id']]);
$field = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$field) {
    http_response_code(404);
    exit('Майдонча ёфт нашуд.');
}

$price_stmt = $pdo->prepare('SELECT day_type, time_of_day, price FROM prices WHERE field_id = ?');
$price_stmt->execute([$field_id]);
$price_rows = $price_stmt->fetchAll(PDO::FETCH_ASSOC);
$prices = ['weekday_day' => '', 'weekday_evening' => '', 'weekend_day' => '', 'weekend_evening' => ''];
foreach ($price_rows as $row) {
    $key = $row['day_type'] . '_' . $row['time_of_day'];
    if (array_key_exists($key, $prices)) $prices[$key] = $row['price'];
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $size = trim($_POST['size'] ?? '');
    $surface = trim($_POST['surface'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $open_time = $_POST['open_time'] ?? '';
    $close_time = $_POST['close_time'] ?? '';
    $evening_from = $_POST['evening_from'] ?? '';
    $prices = [
        'weekday_day' => $_POST['weekday_day'] ?? '',
        'weekday_evening' => $_POST['weekday_evening'] ?? '',
        'weekend_day' => $_POST['weekend_day'] ?? '',
        'weekend_evening' => $_POST['weekend_evening'] ?? '',
    ];
    $allowed_surfaces = ['Алафи сунъӣ', 'Алафи табиӣ', 'Паркет', 'Резина'];

    if ($name === '' || strlen($name) > 100 || $size === '' || strlen($size) > 20 || !in_array($surface, $allowed_surfaces, true)) {
        $error = 'Маълумоти асосиро дуруст пур кунед.';
    }
    if (!$error) {
        foreach ($prices as $price) {
            if (!is_numeric($price) || (float)$price <= 0) {
                $error = 'Ҳамаи нархҳоро дуруст ворид кунед.';
                break;
            }
        }
    }
    if (!$error && !valid_field_schedule($open_time, $close_time, $evening_from)) {
        $error = 'Ҷадвали вақти корӣ нодуруст аст.';
    }

    $new_photo = null;
    $uploaded_path = null;
    if (!$error && isset($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) $error = 'Ҳангоми бор кардани акс хатогӣ ба вуҷуд омад.';
        if (!$error && $_FILES['photo']['size'] > 5 * 1024 * 1024) $error = 'Акс бояд то 5MB бошад.';
        if (!$error && !is_uploaded_file($_FILES['photo']['tmp_name'])) $error = 'Файли боршуда нодуруст аст.';
        if (!$error) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['photo']['tmp_name']);
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($allowed[$mime])) $error = 'Формати акс бояд JPG, PNG ё WEBP бошад.';
        }
        if (!$error) {
            $upload_dir = __DIR__ . '/../uploads/';
            if (!is_dir($upload_dir) || !is_writable($upload_dir)) $error = 'Папкаи uploads дастрас нест.';
        }
        if (!$error) {
            $new_photo = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
            $uploaded_path = $upload_dir . $new_photo;
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploaded_path)) {
                $error = 'Аксро нигоҳ доштан имконнопазир аст.';
                $new_photo = null;
                $uploaded_path = null;
            }
        }
    }

    if (!$error) {
        try {
            $pdo->beginTransaction();
            // Re-check ownership under lock before modifying the record.
            $lock = $pdo->prepare('SELECT id, photo FROM fields WHERE id = ? AND owner_id = ? FOR UPDATE');
            $lock->execute([$field_id, $owner['id']]);
            $locked_field = $lock->fetch(PDO::FETCH_ASSOC);
            if (!$locked_field) throw new RuntimeException('Field ownership check failed.');

            $photo_to_save = $new_photo ?: $locked_field['photo'];
            $update = $pdo->prepare('UPDATE fields SET name = ?, size = ?, surface = ?, photo = ?, description = ?, open_time = ?, close_time = ?, evening_from = ?, approval_status = ?, is_active = ? WHERE id = ? AND owner_id = ?');
            $update->execute([$name, $size, $surface, $photo_to_save, $description, $open_time, $close_time, $evening_from, 'pending', 0, $field_id, $owner['id']]);

            $price_map = [
                ['weekday', 'day', $prices['weekday_day']],
                ['weekday', 'evening', $prices['weekday_evening']],
                ['weekend', 'day', $prices['weekend_day']],
                ['weekend', 'evening', $prices['weekend_evening']],
            ];
            foreach ($price_map as [$day_type, $time_of_day, $price]) {
                $check = $pdo->prepare('SELECT id FROM prices WHERE field_id = ? AND day_type = ? AND time_of_day = ? LIMIT 1');
                $check->execute([$field_id, $day_type, $time_of_day]);
                $price_id = $check->fetchColumn();
                if ($price_id) {
                    $upd_price = $pdo->prepare('UPDATE prices SET price = ? WHERE id = ?');
                    $upd_price->execute([$price, $price_id]);
                } else {
                    $ins_price = $pdo->prepare('INSERT INTO prices (field_id, day_type, time_of_day, price) VALUES (?, ?, ?, ?)');
                    $ins_price->execute([$field_id, $day_type, $time_of_day, $price]);
                }
            }
            $pdo->commit();
            if ($new_photo && !empty($locked_field['photo'])) {
                $old_path = __DIR__ . '/../uploads/' . basename($locked_field['photo']);
                if (is_file($old_path)) @unlink($old_path);
            }
            flash('ok', 'Тайғирот ба модерация фиристода шуд.');
            go('/owner/fields.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($uploaded_path && is_file($uploaded_path)) @unlink($uploaded_path);
            error_log('Owner field edit error: ' . $e->getMessage());
            $error = 'Ҳангоми нигоҳ доштани тайғирот хатогӣ ба вуҷуд омад.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-section page-section--narrow" aria-labelledby="ff-title">
    <header class="page-head">
        <div>
            <h1 id="ff-title">Таҳрири майдонча</h1>
        </div>
        <a href="<?= BASE ?>/owner/fields.php" class="btn outline">Майдончаҳои ман</a>
    </header>

    <?php if ($error): ?>
        <div class="flash err" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <div class="flash info" role="note"><strong>Эзоҳ:</strong> Пас аз нигоҳ доштани тайғирот майдонча ба модерация фиристода шуда, то тасдиқи администратор ғайрифаъол мемонад.</div>

    <form method="POST" enctype="multipart/form-data" class="card form-card">
        <?= csrf_field() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
        <p class="form-legend"><span class="req" aria-hidden="true">*</span> — майдони ҳатмӣ</p>

        <fieldset class="form-section">
            <legend>Маълумоти майдонча</legend>
            <div class="cols">
                <label class="f">Номи майдонча
                    <input type="text" name="name" maxlength="100" required value="<?= e($field['name']) ?>">
                </label>
                <label class="f">Андозаи майдонча
                    <input type="text" name="size" maxlength="20" required value="<?= e($field['size']) ?>" placeholder="5x5, 6x6, 7x7">
                </label>
                <label class="f">Сатҳи майдонча
                    <select name="surface" required>
                    <option value="">Интихоб кунед</option>
                    <?php foreach (['Алафи сунъӣ','Алафи табиӣ','Паркет','Резина'] as $s): ?>
                        <option value="<?= e($s) ?>" <?= $field['surface'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="f">Тавсиф
                <textarea name="description" rows="4"><?= e($field['description'] ?? '') ?></textarea>
            </label>
            <?php if (!empty($field['photo'])): ?>
                <div class="form-photo"><img src="<?= e(BASE . '/uploads/' . rawurlencode($field['photo'])) ?>" alt="<?= e($field['name']) ?>"><span class="muted">Акси ҳозира</span></div>
            <?php endif; ?>
            <label class="f f--plain">Акси нав (JPG, PNG ё WEBP, то 5MB; агар акс интихоб нашавад, акси ҳозира мемонад)
                <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            </label>
        </fieldset>

        <fieldset class="form-section">
            <legend>Вақти кор</legend>
            <div class="cols">
                <label class="f">Оғози кор
                    <input type="time" name="open_time" value="<?= e(substr($field['open_time'],0,5)) ?>" required>
                </label>
                <label class="f">Анҷоми кор
                    <input type="time" name="close_time" value="<?= e(substr($field['close_time'],0,5)) ?>" required>
                </label>
                <label class="f">Оғози вақти шом
                    <input type="time" name="evening_from" value="<?= e(substr($field['evening_from'],0,5)) ?>" required>
                </label>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend>Нархҳо (сомонӣ, барои 1 соат)</legend>
            <div class="cols cols--4">
                <label class="f">Будни — рӯзона
                    <input type="number" name="weekday_day" min="1" step="0.01" required value="<?= e($prices['weekday_day']) ?>">
                </label>
                <label class="f">Будни — вечерӣ
                    <input type="number" name="weekday_evening" min="1" step="0.01" required value="<?= e($prices['weekday_evening']) ?>">
                </label>
                <label class="f">Выходные — рӯзона
                    <input type="number" name="weekend_day" min="1" step="0.01" required value="<?= e($prices['weekend_day']) ?>">
                </label>
                <label class="f">Выходные — вечерӣ
                    <input type="number" name="weekend_evening" min="1" step="0.01" required value="<?= e($prices['weekend_evening']) ?>">
                </label>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn lg">Нигоҳ доштани тайғирот</button>
            <a class="btn ghost lg" href="<?= BASE ?>/owner/fields.php">Бекор кардан</a>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
