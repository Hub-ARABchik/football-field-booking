<?php
$title = 'Идоракунии майдончаҳо';
require_once '../config.php';
require_admin();
$SURF = [
    'Алафи сунъӣ',
    'Алафи табиӣ',
    'Паркет',
    'Резина'
];

// =============================================
// 1. POST REQUESTS
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $rawId = $_POST['id'] ?? null;
    if (
        !(is_string($rawId) || is_int($rawId)) ||
        !preg_match('/\A(?:0|[1-9][0-9]*)\z/', (string)$rawId) ||
        filter_var((string)$rawId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0]
        ]) === false
    ) {
        http_response_code(400);
        exit('ID майдонча нодуруст аст.');
    }
    $id = (int)$rawId;
    $action = $_POST['action'] ?? '';

    if (
        array_key_exists('action', $_POST) &&
        (!is_string($action) || !in_array($action, ['approve', 'reject', 'activate', 'deactivate'], true))
    ) {
        http_response_code(400);
        exit('Амалиёт нодуруст аст.');
    }

    // -----------------------------------------
    // MODERATE / ACTIVATE / DEACTIVATE FIELD
    // -----------------------------------------

    if (in_array($action, ['approve', 'reject', 'activate', 'deactivate'], true)) {
        if ($id <= 0) {
            flash('err', 'Майдонча ёфт нашуд.');
            go('/admin/fields.php');
        }

        // Check whether field exists
        $checkField = $pdo->prepare(
            'SELECT id, is_active, approval_status FROM fields WHERE id = ?'
        );
        $checkField->execute([$id]);
        $field = $checkField->fetch();
        if (!$field) {
            flash('err', 'Майдонча ёфт нашуд.');
            go('/admin/fields.php');
        }

        if ($action === 'approve' || $action === 'reject') {
            if ($field['approval_status'] !== 'pending') {
                flash('err', 'Танҳо майдончаи интизори санҷишро тағйир додан мумкин аст.');
                go('/admin/fields.php');
            }
            if ($action === 'approve') {
                $stmt = $pdo->prepare("UPDATE fields SET approval_status = 'approved', is_active = 0 WHERE id = ? AND approval_status = 'pending'");
                $stmt->execute([$id]);
                flash('ok', 'Майдонча тасдиқ шуд. Барои нишон додани он онро фаъол кунед.');
            } else {
                $stmt = $pdo->prepare("UPDATE fields SET approval_status = 'rejected', is_active = 0 WHERE id = ? AND approval_status = 'pending'");
                $stmt->execute([$id]);
                flash('ok', 'Майдонча рад шуд.');
            }
            go('/admin/fields.php');
        }

        // DEACTIVATE
        if ($action === 'deactivate') {
            $check = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM bookings
                 WHERE field_id = ?
                   AND booking_date >= CURDATE()
                   AND status IN ('pending', 'confirmed')" );
            $check->execute([$id]);
            $futureBookings = (int)$check->fetchColumn();
            $stmt = $pdo->prepare(
                'UPDATE fields
                 SET is_active = 0
                 WHERE id = ?' );
            $stmt->execute([$id]);
            flash(
                'ok',
                'Майдонча ғайрифаъол шуд. Бандҳои оянда: ' .
                $futureBookings .
                '. Онҳо ба таври худкор бекор карда нашуданд.'); }

        // ACTIVATE
        else {
            if ($field['approval_status'] !== 'approved') {
                flash('err', 'Майдончаи тасдиқнашуда фаъол карда намешавад.');
                go('/admin/fields.php');
            }
            $stmt = $pdo->prepare(
                "UPDATE fields SET is_active = 1 WHERE id = ? AND approval_status = 'approved'" );
            $stmt->execute([$id]);
            flash(
                'ok',
                'Майдонча дубора фаъол карда шуд.' ); }
        go('/admin/fields.php'); }

    // -----------------------------------------
    // CREATE / UPDATE FIELD
    // -----------------------------------------

    $name = trim($_POST['name'] ?? '');
    $size = trim($_POST['size'] ?? '');
    $surface = $_POST['surface'] ?? '';
    if (!in_array($surface, $SURF, true)) {
        $surface = $SURF[0]; }
    $openTime = $_POST['open_time'] ?? '';
    $closeTime = $_POST['close_time'] ?? '';
    $eveningTime = $_POST['evening_from'] ?? '';
    $description = trim($_POST['description'] ?? '');

    if (
        $name === '' ||
        $size === '' ||
        !valid_field_schedule($openTime, $closeTime, $eveningTime) ) {
        flash(
            'err',
            'Маълумоти майдонча ё вақти кориро дуруст ворид кунед.' );
        go('/admin/fields.php'); }
    $open = $openTime . ':00';
    $close = $closeTime . ':00';
    $eveningFrom = $eveningTime . ':00';

    // -----------------------------------------
    // IMAGE UPLOAD
    // -----------------------------------------

    $photo = null;
    if (
        isset($_FILES['photo']) &&
        $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE ) {
        if ($_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            flash('err', 'Ҳангоми боркунии акс хато ба вуҷуд омад.');
            go('/admin/fields.php'); }
        $tmpFile = $_FILES['photo']['tmp_name'];
        $fileSize = (int)$_FILES['photo']['size'];
        if (
            !is_uploaded_file($tmpFile) ||
            $fileSize <= 0 ||
            $fileSize > 5 * 1024 * 1024 ) {
            flash('err', 'Акс бояд то 5MB бошад.');
            go('/admin/fields.php'); }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpFile);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp' ];
        if (!isset($allowedTypes[$mime])) {
            flash(
                'err',
                'Формати акс бояд JPG, PNG ё WEBP бошад.' );
            go('/admin/fields.php'); }
        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            flash('err', 'Папкаи uploads дастрас нест.');
            go('/admin/fields.php'); }
        $photo = bin2hex(random_bytes(16)) .
            '.' . $allowedTypes[$mime];
        if (!move_uploaded_file(
            $tmpFile,
            $uploadDir . $photo )) {
            flash('err', 'Акс бор карда нашуд.');
            go('/admin/fields.php'); } }

    // -----------------------------------------
    // UPDATE EXISTING FIELD
    // -----------------------------------------

    if ($id > 0) {
        $check = $pdo->prepare(
            'SELECT id FROM fields WHERE id = ?' );
        $check->execute([$id]);
        if (!$check->fetch()) {
            flash('err', 'Майдонча ёфт нашуд.');
            go('/admin/fields.php'); }
        $stmt = $pdo->prepare(
            'UPDATE fields
             SET name = ?,
                 size = ?,
                 surface = ?,
                 description = ?,
                 open_time = ?,
                 close_time = ?,
                 evening_from = ?
             WHERE id = ?' );
        $stmt->execute([
            $name,
            $size,
            $surface,
            $description,
            $open,
            $close,
            $eveningFrom,
            $id ]);
        if ($photo !== null) {
            $stmt = $pdo->prepare(
                'UPDATE fields SET photo = ? WHERE id = ?' );
            $stmt->execute([$photo, $id]); } }

    // -----------------------------------------
    // CREATE NEW FIELD
    // -----------------------------------------

    else {
        $stmt = $pdo->prepare(
            'INSERT INTO fields
             (
                 name,
                 size,
                 surface,
                 description,
                 open_time,
                 close_time,
                 evening_from,
                 is_active,
                 photo
             )
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)' );
        $stmt->execute([
            $name,
            $size,
            $surface,
            $description,
            $open,
            $close,
            $eveningFrom,
            $photo ]);
        $id = (int)$pdo->lastInsertId(); }

    // -----------------------------------------
    // SAVE FIELD PRICES
    // -----------------------------------------

    foreach (['weekday', 'weekend'] as $dayType) {
        foreach (['day', 'evening'] as $timeType) {
            $priceKey = "p_{$dayType}_{$timeType}";
            $price = max(
                0,
                (float)($_POST[$priceKey] ?? 0) );
            $stmt = $pdo->prepare(
                'INSERT INTO prices
                 (field_id, day_type, time_of_day, price)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                 price = VALUES(price)' );
            $stmt->execute([
                $id,
                $dayType,
                $timeType,
                $price ]); } }
    flash('ok', 'Майдонча захира шуд.');
    go('/admin/fields.php'); }

// =============================================
// 2. LOAD FIELDS
// =============================================

$fields = $pdo->query(
    "SELECT
        f.*,
        (
            SELECT COUNT(*)
            FROM bookings b
            WHERE b.field_id = f.id
              AND b.booking_date >= CURDATE()
              AND b.status IN ('pending', 'confirmed')
        ) AS future_bookings
     FROM fields f
     ORDER BY f.id" )->fetchAll();

// =============================================
// 3. EDIT FIELD
// =============================================

$edit = null;
$prices = [];
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    foreach ($fields as $field) {
        if ((int)$field['id'] === $editId) {
            $edit = $field;
            break; } }
    if ($edit) {
        $prices = load_prices($pdo, $edit['id']); } }
$v = function ($key, $default = '') use ($edit) {
    return e($edit[$key] ?? $default);
};
$pv = function ($day, $time) use ($prices) {
    return e($prices[$day][$time] ?? '');
};

// =============================================
// 4. HEADER
// =============================================

require '../includes/header.php'; ?>
<header class="page-head">
    <div>
        <h1>Майдончаҳо</h1>
        <p class="muted">Модерация, фаъолсозӣ ва таҳрири майдончаҳо.</p>
    </div>
    <a class="btn outline" href="#form"><?= $edit ? 'Ба шакли таҳрир' : 'Майдончаи нав' ?></a>
</header>
<div class="card scroll">
    <table class="tbl">
        <thead>
            <tr>
                <th>Ном</th>
                <th>Андоза</th>
                <th>Рӯйпӯш</th>
                <th>Соатҳои корӣ</th>
                <th>Бандҳои оянда</th>
                <th>Модерация</th>
                <th>Ҳолат</th>
                <th>Амалиёт</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($fields as $f): ?>
            <tr>
                <td>
                    <?= e($f['name']) ?>
                </td>
                <td>
                    <?= e($f['size']) ?>
                </td>
                <td>
                    <?= e($f['surface']) ?>
                </td>
                <td>
                    <?= substr($f['open_time'], 0, 5) ?>
                    –
                    <?= substr($f['close_time'], 0, 5) ?>
                </td>
                <td>
                    <?= (int)$f['future_bookings'] ?>
                </td>
                <td>
                    <?php
                    $approvalLabels = [
                        'pending' => 'Интизори санҷиш',
                        'approved' => 'Тасдиқшуда',
                        'rejected' => 'Радшуда'
                    ];
                    ?>
                    <span class="badge <?= $f['approval_status'] === 'approved' ? 'b-confirmed' : ($f['approval_status'] === 'pending' ? 'b-pending' : 'b-cancelled') ?>">
                        <?= e($approvalLabels[$f['approval_status']] ?? 'Номаълум') ?>
                    </span>
                </td>
                <td>
                    <span class="badge <?= $f['is_active'] ? 'b-confirmed' : 'b-cancelled' ?>">
                        <?= $f['is_active'] ? 'Фаъол' : 'Ғайрифаъол' ?>
                    </span>
                </td>
                <td class="tbl-actions">
                    <div class="row tbl-actions__row">
                        <a class="btn ghost sm" href="?edit=<?= (int)$f['id'] ?>#form" > Таҳрир </a>
                        <?php if ($f['approval_status'] === 'pending'): ?>
                            <form method="post" onsubmit="return confirm('Майдонча тасдиқ карда шавад?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn sm">Тасдиқ</button>
                            </form>
                            <form method="post" onsubmit="return confirm('Майдонча рад карда шавад?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn danger sm">Рад</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($f['is_active']): ?>
                            <form method="post" onsubmit="return confirm('Майдонча ғайрифаъол карда шавад? Бандҳои оянда: <?= (int)$f['future_bookings'] ?>. Онҳо бекор карда намешаванд.')" > <?= csrf_field() ?>
                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$f['id'] ?>" >
                                <input
                                    type="hidden"
                                    name="action"
                                    value="deactivate" >
                                <button
                                    type="submit"
                                    class="btn danger sm" > Ғайрифаъол кардан
                                </button>
                            </form>
                        <?php elseif ($f['approval_status'] === 'approved'): ?>
                            <form
                                method="post"
                                onsubmit="return confirm('Майдонча дубора фаъол карда шавад?')" >
                                <?= csrf_field() ?>
                                <input
                                    type="hidden"
                                    name="id"
                                    value="<?= (int)$f['id'] ?>" >
                                <input
                                    type="hidden"
                                    name="action"
                                    value="activate" >
                                <button
                                    type="submit"
                                    class="btn sm" > Фаъол кардан
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="muted">Аввал тасдиқ кунед</span>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>


<!-- =========================================
     CREATE / EDIT FIELD FORM
========================================== -->

<h2 class="sec" id="form">
    <?= $edit ? 'Таҳрири майдонча' : 'Майдончаи нав' ?>
</h2>
<form
    class="card form-card"
    method="post"
    enctype="multipart/form-data"
>
    <?= csrf_field() ?>
    <input
        type="hidden"
        name="id"
        value="<?= (int)($edit['id'] ?? 0) ?>"
    >
    <fieldset class="form-section">
        <legend>Маълумоти майдонча</legend>
    <div class="cols">
        <label class="f">
            Ном
            <input
                type="text"
                name="name"
                required
                value="<?= $v('name') ?>"
            >
        </label>
        <label class="f">
            Андоза (масалан 7x7)
            <input
                type="text"
                name="size"
                required
                value="<?= $v('size') ?>"
            >
        </label>
        <label class="f">
            Навъи рӯйпӯш
            <select name="surface">
                <?php foreach ($SURF as $s): ?>
                    <option
                        value="<?= e($s) ?>"
                        <?= ($edit['surface'] ?? '') === $s ? 'selected' : '' ?>
                    >
                        <?= e($s) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="f f--plain">
            Акс
            <input
                type="file"
                name="photo"
                accept="image/jpeg,image/png,image/webp"
            >
        </label>
    </div>

    <label class="f">
        Тавсиф
        <textarea
            name="description"
            rows="2"
        ><?= $v('description') ?></textarea>
    </label>


    </fieldset>

    <fieldset class="form-section">
        <legend>Вақти кор</legend>
    <div class="cols">
        <label class="f">
            Кушодан
            <input
                type="time"
                name="open_time"
                required
                value="<?= substr($edit['open_time'] ?? '08:00', 0, 5) ?>"
            >
        </label>

        <label class="f">
            Пӯшидан
            <input
                type="time"
                name="close_time"
                required
                value="<?= substr($edit['close_time'] ?? '23:00', 0, 5) ?>"
            >
        </label>
        <label class="f">
            Нархи шом аз соати
            <input
                type="time"
                name="evening_from"
                required
                value="<?= substr($edit['evening_from'] ?? '18:00', 0, 5) ?>"
            >
        </label>
    </div>


    </fieldset>

    <fieldset class="form-section">
        <legend>Нарх барои 1 соат (сомонӣ)</legend>


    <div class="cols cols--4">
        <label class="f">
            Рӯзи корӣ · рӯз
            <input
                type="number"
                min="0"
                step="1"
                name="p_weekday_day"
                required
                value="<?= $pv('weekday', 'day') ?>"
            >
        </label>

        <label class="f">
            Рӯзи корӣ · шом
            <input
                type="number"
                min="0"
                step="1"
                name="p_weekday_evening"
                required
                value="<?= $pv('weekday', 'evening') ?>"
            >
        </label>

        <label class="f">
            Истироҳат · рӯз
            <input
                type="number"
                min="0"
                step="1"
                name="p_weekend_day"
                required
                value="<?= $pv('weekend', 'day') ?>"
            >
        </label>

        <label class="f">
            Истироҳат · шом
            <input
                type="number"
                min="0"
                step="1"
                name="p_weekend_evening"
                required
                value="<?= $pv('weekend', 'evening') ?>"
            >
        </label>
    </div>


    </fieldset>

    <div class="form-actions">
        <button class="btn lg" type="submit">
            Захира кардан
        </button>
        <?php if ($edit): ?>
            <a
                class="btn ghost lg"
                href="fields.php"
            >
                Бекор
            </a>
        <?php endif; ?>
    </div>
</form>


<?php require '../includes/footer.php'; ?>
