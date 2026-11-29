<?php
require_once __DIR__ . '/../config.php';
require_owner();
$owner = user();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim($_POST['name'] ?? '');
    $size = trim($_POST['size'] ?? '');
    $surface = trim($_POST['surface'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $open_time = $_POST['open_time'] ?? '08:00';
    $close_time = $_POST['close_time'] ?? '23:00';
    $evening_from = $_POST['evening_from'] ?? '18:00';
    $prices = [
        'weekday_day' => $_POST['weekday_day'] ?? '',
        'weekday_evening' => $_POST['weekday_evening'] ?? '',
        'weekend_day' => $_POST['weekend_day'] ?? '',
        'weekend_evening' => $_POST['weekend_evening'] ?? '' ];
    $allowed_surfaces = [
        'Алафи сунъӣ',
        'Алафи табиӣ',
        'Паркет',
        'Резина' ];
    if (
        $name === '' ||
        $size === '' ||
        !in_array($surface, $allowed_surfaces, true)
    ) {
        $error = 'Маълумоти асосиро дуруст пур кунед.';
    }
    if (!$error) {
        foreach ($prices as $price) {
            if (
                !is_numeric($price) ||
                (float)$price <= 0
            ) {
                $error = 'Ҳамаи нархҳоро дуруст ворид кунед.';
                break;
            }
        }
    }
    if (!$error && !valid_field_schedule($open_time, $close_time, $evening_from)) {
        $error = 'Ҷадвали вақти корӣ нодуруст аст.';
    }
    $photo = null;
    $uploaded_path = null;
    // IMAGE UPLOAD
    if (!$error && isset($_FILES['photo'])) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
                $error = 'Ҳангоми бор кардани акс хатогӣ ба вуҷуд омад.'; }
            if (
                !$error &&
                $_FILES['photo']['size'] > 5 * 1024 * 1024
            ) {
                $error = 'Акс бояд то 5MB бошад.'; }
            if (!$error) {
                $tmp = $_FILES['photo']['tmp_name'];
                if (!is_uploaded_file($tmp)) {
                    $error = 'Файли боршуда нодуруст аст.';
                }
            }
            if (!$error) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($_FILES['photo']['tmp_name']);
                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp' ];
                if (!isset($allowed[$mime])) {
                    $error = 'Формати акс бояд JPG, PNG ё WEBP бошад.';
                }
            }
            if (!$error) {
                $upload_dir = __DIR__ . '/../uploads/';
                if (
                    !is_dir($upload_dir) ||
                    !is_writable($upload_dir)
                ) {
                    $error = 'Папкаи uploads дастрас нест.';
                }
            }
            if (!$error) {
                $photo = bin2hex(random_bytes(16))
                    . '.'
                    . $allowed[$mime];
                $uploaded_path = $upload_dir . $photo;
                if (!move_uploaded_file(
                    $_FILES['photo']['tmp_name'],
                    $uploaded_path
                )) {
                    $error = 'Аксро нигоҳ доштан имконнопазир аст.';
                    $photo = null;
                    $uploaded_path = null;
                }
            }
        }
    }

    // SAVE FIELD AND PRICES
    if (!$error) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO fields (
                    owner_id,
                    approval_status,
                    name,
                    size,
                    surface,
                    photo,
                    description,
                    open_time,
                    close_time,
                    evening_from,
                    is_active
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)' );
            $stmt->execute([
                $owner['id'],
                'pending',
                $name,
                $size,
                $surface,
                $photo,
                $description,
                $open_time,
                $close_time,
                $evening_from,
                0 ]);
            $field_id = $pdo->lastInsertId();
            $price_stmt = $pdo->prepare(
                'INSERT INTO prices (
                    field_id,
                    day_type,
                    time_of_day,
                    price
                ) VALUES (?, ?, ?, ?)' );
            $price_stmt->execute([
                $field_id,
                'weekday',
                'day',
                $prices['weekday_day'] ]);
            $price_stmt->execute([
                $field_id,
                'weekday',
                'evening',
                $prices['weekday_evening'] ]);
            $price_stmt->execute([
                $field_id,
                'weekend',
                'day',
                $prices['weekend_day'] ]);
            $price_stmt->execute([
                $field_id,
                'weekend',
                'evening',
                $prices['weekend_evening'] ]);
            $pdo->commit();
            flash(
                'ok',
                'Майдонча ба модерация фиристода шуд.' );
            go('/owner/fields.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($uploaded_path && file_exists($uploaded_path)) {
                unlink($uploaded_path);
            }
            error_log('Owner field creation error: ' . $e->getMessage());
            $error = 'Ҳангоми нигоҳ доштани майдонча хатогӣ ба вуҷуд омад.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-section page-section--narrow" aria-labelledby="ff-title">
    <header class="page-head">
        <div>
            <h1 id="ff-title">Илова кардани майдонча</h1>
        </div>
        <a href="<?= BASE ?>/owner/fields.php" class="btn outline">Майдончаҳои ман</a>
    </header>

    <?php if ($error): ?>
        <div class="flash err" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="card form-card">
        <?= csrf_field() ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="5242880">
        <p class="form-legend"><span class="req" aria-hidden="true">*</span> — майдони ҳатмӣ</p>

        <fieldset class="form-section">
            <legend>Маълумоти майдонча</legend>
            <div class="cols">
                <label class="f">Номи майдонча
                    <input type="text" name="name" maxlength="100" required>
                </label>
                <label class="f">Андозаи майдонча
                    <input type="text" name="size" maxlength="20" required placeholder="5x5, 6x6, 7x7">
                </label>
                <label class="f">Сатҳи майдонча
                    <select name="surface" required>
                    <option value="">Интихоб кунед</option>
                    <option value="Алафи сунъӣ">Алафи сунъӣ</option>
                    <option value="Алафи табиӣ">Алафи табиӣ</option>
                    <option value="Паркет">Паркет</option>
                    <option value="Резина">Резина</option>
                    </select>
                </label>
            </div>
            <label class="f">Тавсиф
                <textarea name="description" rows="4"><?= '' ?></textarea>
            </label>
            <label class="f f--plain">Акс (JPG, PNG ё WEBP, то 5MB)
                <input type="file" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
            </label>
        </fieldset>

        <fieldset class="form-section">
            <legend>Вақти кор</legend>
            <div class="cols">
                <label class="f">Оғози кор
                    <input type="time" name="open_time" value="08:00" required>
                </label>
                <label class="f">Анҷоми кор
                    <input type="time" name="close_time" value="23:00" required>
                </label>
                <label class="f">Оғози вақти шом
                    <input type="time" name="evening_from" value="18:00" required>
                </label>
            </div>
        </fieldset>

        <fieldset class="form-section">
            <legend>Нархҳо (сомонӣ, барои 1 соат)</legend>
            <div class="cols cols--4">
                <label class="f">Будни — рӯзона
                    <input type="number" name="weekday_day" min="1" step="0.01" required>
                </label>
                <label class="f">Будни — вечерӣ
                    <input type="number" name="weekday_evening" min="1" step="0.01" required>
                </label>
                <label class="f">Выходные — рӯзона
                    <input type="number" name="weekend_day" min="1" step="0.01" required>
                </label>
                <label class="f">Выходные — вечерӣ
                    <input type="number" name="weekend_evening" min="1" step="0.01" required>
                </label>
            </div>
        </fieldset>

        <div class="form-actions">
            <button type="submit" class="btn lg">Майдонча ба модерация фиристодан</button>
            <a class="btn ghost lg" href="<?= BASE ?>/owner/fields.php">Бекор кардан</a>
        </div>
    </form>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
