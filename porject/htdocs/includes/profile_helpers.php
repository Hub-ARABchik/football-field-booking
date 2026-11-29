<?php
/**
 * Помощники профиля: аватар пользователя.
 * Файл хранится как uploads/avatars/u{ID}.{jpg|png|webp}; изменений схемы БД не требуется.
 */
if (!defined('AVATAR_MAX_BYTES')) {
    define('AVATAR_MAX_BYTES', 3 * 1024 * 1024);
    define('AVATAR_SIZE', 512);
}

function avatar_dir() {
    return __DIR__ . '/../uploads/avatars/';
}

/** Путь к файлу аватара пользователя или null. */
function avatar_file($uid) {
    $uid = (int)$uid;
    if ($uid <= 0) return null;
    foreach (array('jpg', 'png', 'webp') as $ext) {
        $p = avatar_dir() . 'u' . $uid . '.' . $ext;
        if (is_file($p)) return $p;
    }
    return null;
}

/** URL аватара (с меткой времени против кэша) или null. */
function avatar_url($uid) {
    $p = avatar_file($uid);
    if (!$p) return null;
    return BASE . '/uploads/avatars/' . rawurlencode(basename($p)) . '?v=' . (int)@filemtime($p);
}

function avatar_initials($name) {
    $parts = preg_split('/\s+/u', trim((string)$name), -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    foreach (array_slice($parts, 0, 2) as $w) $out .= mb_strtoupper(mb_substr($w, 0, 1));
    return $out !== '' ? $out : '?';
}

/** HTML аватара: фото или инициалы. */
function avatar_html($user, $class = '') {
    $url = avatar_url($user['id']);
    $cls = 'avatar' . ($class ? ' ' . $class : '');
    if ($url) return '<span class="' . e($cls) . '"><img src="' . e($url) . '" alt="" width="96" height="96"></span>';
    return '<span class="' . e($cls) . ' avatar--initials" aria-hidden="true">' . e(avatar_initials($user['full_name'])) . '</span>';
}

function avatar_delete($uid) {
    foreach (array('jpg', 'png', 'webp') as $ext) {
        $p = avatar_dir() . 'u' . (int)$uid . '.' . $ext;
        if (is_file($p)) @unlink($p);
    }
}

/**
 * Проверяет и сохраняет загруженный аватар.
 * Возвращает null при успехе или текст ошибки.
 */
function avatar_save($uid, $file) {
    if (!is_array($file) || !isset($file['error'])) return 'Файл не получен.';
    if ($file['error'] === UPLOAD_ERR_NO_FILE) return 'Выберите изображение.';
    if ($file['error'] !== UPLOAD_ERR_OK) return 'Не удалось загрузить файл.';
    if (!is_uploaded_file($file['tmp_name'])) return 'Файл не получен.';
    if ($file['size'] > AVATAR_MAX_BYTES) return 'Файл слишком большой (максимум 3 МБ).';

    $info = @getimagesize($file['tmp_name']);
    $types = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp');
    if (!$info || !isset($types[$info[2]])) return 'Допустимы только JPG, PNG или WEBP.';
    if ($info[0] < 32 || $info[1] < 32) return 'Изображение слишком маленькое.';
    if ($info[0] * $info[1] > 25000000) return 'Изображение слишком большое по размеру в пикселях.';

    $dir = avatar_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return 'Папка uploads/avatars недоступна.';
    if (!is_writable($dir)) return 'Папка uploads/avatars недоступна для записи.';

    $ext = $types[$info[2]];
    $tmpOut = $dir . '.tmp' . bin2hex(random_bytes(6));

    $done = false;
    $canGd = extension_loaded('gd') && avatar_memory_ok($info);
    if ($canGd) {
        $src = null;
        if ($info[2] === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) $src = @imagecreatefromjpeg($file['tmp_name']);
        elseif ($info[2] === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) $src = @imagecreatefrompng($file['tmp_name']);
        elseif ($info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) $src = @imagecreatefromwebp($file['tmp_name']);
        if ($src) {
            // Поворот по EXIF для фото с телефона
            if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
                $exif = @exif_read_data($file['tmp_name']);
                $o = is_array($exif) && isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
                $angle = array(3 => 180, 6 => -90, 8 => 90);
                if (isset($angle[$o])) { $r = @imagerotate($src, $angle[$o], 0); if ($r) { imagedestroy($src); $src = $r; } }
            }
            $w = imagesx($src); $h = imagesy($src);
            $side = min($w, $h);
            $out = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
            $white = imagecolorallocate($out, 255, 255, 255);
            imagefill($out, 0, 0, $white);
            imagecopyresampled($out, $src, 0, 0, (int)(($w - $side) / 2), (int)(($h - $side) / 2), AVATAR_SIZE, AVATAR_SIZE, $side, $side);
            imagedestroy($src);
            // Перекодирование убирает EXIF и любые вложенные данные.
            $ext = 'jpg';
            $done = @imagejpeg($out, $tmpOut, 85);
            imagedestroy($out);
        }
    }
    if (!$done) {
        // Без GD: файл уже проверен getimagesize, сохраняем как есть.
        $done = @move_uploaded_file($file['tmp_name'], $tmpOut);
    }
    if (!$done || !is_file($tmpOut)) { @unlink($tmpOut); return 'Не удалось сохранить изображение.'; }

    avatar_delete($uid);
    if (!@rename($tmpOut, $dir . 'u' . (int)$uid . '.' . $ext)) { @unlink($tmpOut); return 'Не удалось сохранить изображение.'; }
    return null;
}

/** Хватит ли памяти PHP на обработку (нехватка памяти — фатальная ошибка). */
function avatar_memory_ok($info) {
    $limit = trim((string)ini_get('memory_limit'));
    if ($limit === '' || $limit === '-1') return true;
    $n = (float)$limit;
    switch (strtolower(substr($limit, -1))) { case 'g': $n *= 1024; case 'm': $n *= 1024; case 'k': $n *= 1024; }
    $need = $info[0] * $info[1] * 5 + AVATAR_SIZE * AVATAR_SIZE * 4 + 4 * 1024 * 1024;
    return $need + memory_get_usage() < $n;
}
