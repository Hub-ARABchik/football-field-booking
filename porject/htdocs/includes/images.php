<?php
/**
 * Помощники для фотографий площадок (GD).
 * - store_uploaded_photo(): сохраняет загруженное фото уменьшенным и сжатым.
 * - photo_src(): возвращает URL уменьшенной копии (создаётся при первом запросе и
 *   кэшируется в uploads/cache/). Оригинал не меняется; если GD недоступен или
 *   кэш не удалось записать, возвращается URL исходного файла.
 */

const PHOTO_MAX_SIDE = 1600;          // максимальная сторона сохраняемого фото
const PHOTO_MAX_PIXELS = 40000000;    // защита от слишком больших изображений
const PHOTO_SIZES = array('sm' => 640, 'md' => 1100, 'lg' => 1600);

function photo_gd_ready() {
    return extension_loaded('gd') && function_exists('getimagesize');
}

/** Хватит ли памяти PHP: иначе нехватка памяти — фатальная ошибка, и страница обрывается. */
function photo_memory_ok($info) {
    $limit = trim((string)ini_get('memory_limit'));
    if ($limit === '' || $limit === '-1') return true;
    $n = (float)$limit;
    switch (strtolower(substr($limit, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    $bits = isset($info['bits']) && $info['bits'] ? $info['bits'] : 8;
    $ch = isset($info['channels']) && $info['channels'] ? $info['channels'] : 3;
    // исходник в памяти + уменьшенная копия + запас
    $need = $info[0] * $info[1] * $bits * $ch / 8 * 1.8 + 3 * 1024 * 1024;
    $need += PHOTO_MAX_SIDE * PHOTO_MAX_SIDE * 4;
    return $need + memory_get_usage() < $n;
}

function photo_load($path) {
    $info = @getimagesize($path);
    if (!$info || empty($info[0]) || empty($info[1])) return null;
    if ($info[0] * $info[1] > PHOTO_MAX_PIXELS) return null;
    if (!photo_memory_ok($info)) return null;
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $img = function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false; break;
        case IMAGETYPE_PNG:  $img = function_exists('imagecreatefrompng')  ? @imagecreatefrompng($path)  : false; break;
        case IMAGETYPE_WEBP: $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false; break;
        default: $img = false;
    }
    if (!$img) return null;
    // Поворот по EXIF для фото с телефона
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($path);
        $o = is_array($exif) && isset($exif['Orientation']) ? (int)$exif['Orientation'] : 1;
        $angle = array(3 => 180, 6 => -90, 8 => 90);
        if (isset($angle[$o]) && function_exists('imagerotate')) {
            $rot = @imagerotate($img, $angle[$o], 0);
            if ($rot) { imagedestroy($img); $img = $rot; }
        }
    }
    return $img;
}

function photo_resize($img, $maxSide) {
    $w = imagesx($img); $h = imagesy($img);
    $big = max($w, $h);
    if ($big <= $maxSide) return $img;
    $k = $maxSide / $big;
    $nw = max(1, (int)round($w * $k)); $nh = max(1, (int)round($h * $k));
    $out = imagecreatetruecolor($nw, $nh);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($img);
    return $out;
}

function photo_write($img, $dest, $ext) {
    switch ($ext) {
        case 'jpg': case 'jpeg':
            imageinterlace($img, true);
            return @imagejpeg($img, $dest, 82);
        case 'png':
            return @imagepng($img, $dest, 7);
        case 'webp':
            return function_exists('imagewebp') ? @imagewebp($img, $dest, 80) : false;
    }
    return false;
}

/** Замена move_uploaded_file(): сжимает фото, при любой проблеме сохраняет оригинал. */
function store_uploaded_photo($tmp, $dest) {
    if (photo_gd_ready()) {
        $ext = strtolower(pathinfo($dest, PATHINFO_EXTENSION));
        $img = photo_load($tmp);
        if ($img) {
            $img = photo_resize($img, PHOTO_MAX_SIDE);
            $ok = photo_write($img, $dest, $ext);
            imagedestroy($img);
            if ($ok && is_file($dest)) {
                // Если после сжатия файл не меньше исходного, оставляем исходный.
                if (filesize($dest) < (int)@filesize($tmp)) return true;
                @unlink($dest);
            } elseif (is_file($dest)) {
                @unlink($dest);
            }
        }
    }
    return move_uploaded_file($tmp, $dest);
}

function photo_cache_dir() {
    return __DIR__ . '/../uploads/cache/';
}

/** URL фото нужного размера: sm (карточки), md (страница площадки), lg (фон главной). */
function photo_src($file, $size = 'md') {
    $file = basename((string)$file);
    $original = BASE . '/uploads/' . rawurlencode($file);
    if ($file === '' || !photo_gd_ready() || !isset(PHOTO_SIZES[$size])) return $original;
    $width = PHOTO_SIZES[$size];
    $src = __DIR__ . '/../uploads/' . $file;
    if (!is_file($src)) return $original;
    $useWebp = function_exists('imagewebp');
    $name = pathinfo($file, PATHINFO_FILENAME) . '-' . $width . ($useWebp ? '.webp' : '.jpg');
    $dir = photo_cache_dir();
    $target = $dir . $name;
    if (is_file($target) && filemtime($target) >= filemtime($src)) {
        return BASE . '/uploads/cache/' . rawurlencode($name);
    }
    // Исходник уже небольшой: отдаём его без пересборки.
    $info = @getimagesize($src);
    if ($info && max($info[0], $info[1]) <= $width && filesize($src) < 150 * 1024) return $original;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return $original;
    if (!is_writable($dir)) return $original;
    $img = photo_load($src);
    if (!$img) return $original;
    $img = photo_resize($img, $width);
    $ok = $useWebp ? @imagewebp($img, $target, 78) : @imagejpeg($img, $target, 80);
    imagedestroy($img);
    if (!$ok || !is_file($target) || filesize($target) >= filesize($src)) {
        if (is_file($target)) @unlink($target);
        return $original;
    }
    return BASE . '/uploads/cache/' . rawurlencode($name);
}

/** Удаляет кэшированные копии фото (при замене фотографии). */
function photo_delete_cache($file) {
    $base = pathinfo(basename((string)$file), PATHINFO_FILENAME);
    if ($base === '') return;
    foreach (PHOTO_SIZES as $w) {
        foreach (array('.webp', '.jpg') as $ext) {
            $p = photo_cache_dir() . $base . '-' . $w . $ext;
            if (is_file($p)) @unlink($p);
        }
    }
}
