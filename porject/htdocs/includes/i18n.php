<?php
/**
 * Переключатель языка тоҷикӣ / русский.
 * Тексты в шаблонах остаются как есть; готовая страница пропускается через словарь
 * (includes/lang/pairs.php: пары [русский, тоҷикӣ]) и переводится на выбранный язык.
 * Переводятся только целые текстовые узлы и атрибуты placeholder/aria-label/title/alt,
 * поэтому пользовательские данные (названия, описания) не затрагиваются.
 * Если фразы нет в словаре, она остаётся без изменений.
 */
function ui_lang() {
    static $l = null;
    if ($l === null) {
        $c = isset($_COOKIE['lang']) ? $_COOKIE['lang'] : 'tg';
        $l = ($c === 'ru') ? 'ru' : 'tg';
    }
    return $l;
}

function i18n_maps() {
    static $m = null;
    if ($m !== null) return $m;
    $pairs = require __DIR__ . '/lang/pairs.php';
    $m = array('tg' => array(), 'ru' => array(), 'tg_re' => array(), 'ru_re' => array());
    foreach ($pairs as $p) {
        $ru = $p[0]; $tg = $p[1];
        if ($ru === $tg) continue;
        foreach (array_slice($p, 2) as $orig) {   // исходные «смешанные» фразы из шаблонов
            $m['tg'][i18n_norm($orig)] = $tg;
            $m['ru'][i18n_norm($orig)] = $ru;
        }
        if (strpos($ru, '%d') !== false || strpos($tg, '%d') !== false) {
            $m['tg_re'][] = array(i18n_pattern($ru), $tg);
            $m['ru_re'][] = array(i18n_pattern($tg), $ru);
            continue;
        }
        $m['tg'][i18n_norm($ru)] = $tg;
        $m['ru'][i18n_norm($tg)] = $ru;
    }
    return $m;
}

function i18n_norm($s) {
    return trim(preg_replace('/\s+/u', ' ', (string)$s));
}

function i18n_pattern($s) {
    return '/\A' . str_replace('%d', '(\d+)', preg_quote($s, '/')) . '\z/u';
}

function i18n_translate_text($text, $lang, $maps) {
    $n = i18n_norm($text);
    if ($n === '' || !preg_match('/[А-Яа-яЁёҒғӢӣҚқӮӯҲҳҶҷ]/u', $n)) return null;
    $map = $maps[$lang];
    if (isset($map[$n])) return $map[$n];
    foreach ($maps[$lang . '_re'] as $r) {
        if (preg_match($r[0], $n, $mm)) {
            $out = $r[1];
            foreach (array_slice($mm, 1) as $v) $out = preg_replace('/%d/', $v, $out, 1);
            return $out;
        }
    }
    if (strpos($n, ' · ') !== false) {
        $parts = explode(' · ', $n); $changed = false;
        foreach ($parts as $i => $part) {
            $t = i18n_translate_text($part, $lang, $maps);
            if ($t !== null) { $parts[$i] = $t; $changed = true; }
        }
        if ($changed) return implode(' · ', $parts);
    }
    if (preg_match('/\A(.+?)([:.!?…]+)\z/us', $n, $mm)) {   // «Фраза:» без знака в словаре
        $t = i18n_translate_text($mm[1], $lang, $maps);
        if ($t !== null) return $t . $mm[2];
    }
    return null;
}

function i18n_filter($html) {
    $lang = ui_lang();
    $maps = i18n_maps();
    $collect = getenv('I18N_COLLECT');
    $keep = function ($orig, $t) {
        // сохраняем пробелы по краям узла
        preg_match('/\A(\s*)(.*?)(\s*)\z/us', $orig, $m);
        return $m[1] . $t . $m[3];
    };
    $html = preg_replace_callback('/>([^<>]+)</u', function ($m) use ($lang, $maps, $keep, $collect) {
        $t = i18n_translate_text($m[1], $lang, $maps);
        if ($t === null) {
            if ($collect && preg_match('/[А-Яа-яЁёҒғӢӣҚқӮӯҲҳҶҷ]/u', $m[1])) @file_put_contents($collect, i18n_norm($m[1]) . "\n", FILE_APPEND);
            return $m[0];
        }
        return '>' . $keep($m[1], $t) . '<';
    }, $html);
    $html = preg_replace_callback('/\s(placeholder|aria-label|title|alt)="([^"]*)"/u', function ($m) use ($lang, $maps, $collect) {
        $t = i18n_translate_text(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'), $lang, $maps);
        if ($t === null) {
            if ($collect && preg_match('/[А-Яа-яЁёҒғӢӣҚқӮӯҲҳҶҷ]/u', $m[2])) @file_put_contents($collect, i18n_norm(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8')) . "\n", FILE_APPEND);
            return $m[0];
        }
        return ' ' . $m[1] . '="' . htmlspecialchars($t, ENT_QUOTES, 'UTF-8') . '"';
    }, $html);
    // Атрибуты lang на отдельных фрагментах больше не нужны: язык задан у <html>.
    $html = str_replace(' lang="ru"', '', $html);
    return preg_replace('/<html lang="[a-z]+"/', '<html lang="' . $lang . '"', $html, 1);
}

function i18n_start() {
    ob_start('i18n_filter');
}
