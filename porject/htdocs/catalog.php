<?php
require_once __DIR__ . '/config.php';

$invalidFilters = false;
$readQuery = function ($key) use (&$invalidFilters) {
    if (!array_key_exists($key, $_GET)) {
        return '';
    }
    if (!is_string($_GET[$key])) {
        $invalidFilters = true;
        return '';
    }
    return trim($_GET[$key]);
};

$search = $readQuery('q');
$size = $readQuery('size');
$surface = $readQuery('surface');
$minPriceInput = $readQuery('min_price');
$maxPriceInput = $readQuery('max_price');
$sort = $readQuery('sort');
$dateInput = $readQuery('date');
$part = $readQuery('part');

if (strlen($search) > 160) {
    $search = '';
    $invalidFilters = true;
}

$parsePrice = function ($value) use (&$invalidFilters) {
    if ($value === '') {
        return null;
    }
    if (!preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $value)) {
        $invalidFilters = true;
        return null;
    }
    return $value;
};

$minPrice = $parsePrice($minPriceInput);
$maxPrice = $parsePrice($maxPriceInput);
$sortOptions = [
    'default' => 'f.id ASC',
    'price_asc' => '(p.min_price IS NULL) ASC, p.min_price ASC, f.id ASC',
    'price_desc' => '(p.min_price IS NULL) ASC, p.min_price DESC, f.id ASC',
    'name' => 'f.name ASC, f.id ASC'
];
if ($sort === '') {
    $sort = 'default';
} elseif (!isset($sortOptions[$sort])) {
    $sort = 'default';
    $invalidFilters = true;
}

if ($minPrice !== null && $maxPrice !== null && (float)$minPrice > (float)$maxPrice) {
    $minPrice = null;
    $maxPrice = null;
    $minPriceInput = '';
    $maxPriceInput = '';
    $invalidFilters = true;
}

$partRanges = array('morning' => array(0, 12), 'day' => array(12, 18), 'evening' => array(18, 24));
$partLabels = array('morning' => 'Утро (до 12:00)', 'day' => 'День (12:00–18:00)', 'evening' => 'Вечер (с 18:00)');
$minDate = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+60 days'));
$dateOk = false;
if ($dateInput !== '') {
    $dt = DateTime::createFromFormat('Y-m-d', $dateInput);
    if ($dt && $dt->format('Y-m-d') === $dateInput && $dateInput >= $minDate && $dateInput <= $maxDate) {
        $dateOk = true;
    } else {
        $dateInput = '';
        $invalidFilters = true;
    }
}
if ($part !== '' && !isset($partRanges[$part])) {
    $part = '';
    $invalidFilters = true;
}

$facetStmt = $pdo->query(
    "SELECT DISTINCT f.size, f.surface
     FROM fields f
     WHERE f.approval_status = 'approved' AND f.is_active = 1
     ORDER BY f.size, f.surface"
);
$sizes = [];
$surfaces = [];
foreach ($facetStmt as $facet) {
    if ($facet['size'] !== null && !in_array($facet['size'], $sizes, true)) {
        $sizes[] = $facet['size'];
    }
    if ($facet['surface'] !== null && !in_array($facet['surface'], $surfaces, true)) {
        $surfaces[] = $facet['surface'];
    }
}
if ($size !== '' && !in_array($size, $sizes, true)) {
    $size = '';
    $invalidFilters = true;
}
if ($surface !== '' && !in_array($surface, $surfaces, true)) {
    $surface = '';
    $invalidFilters = true;
}

$where = ["f.approval_status = 'approved'", 'f.is_active = 1'];
$params = [];
if ($search !== '') {
    $literalSearch = strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']);
    $where[] = "(f.name LIKE ? ESCAPE '!' OR COALESCE(f.description, '') LIKE ? ESCAPE '!'
                OR f.size LIKE ? ESCAPE '!' OR f.surface LIKE ? ESCAPE '!')";
    for ($i = 0; $i < 4; $i++) {
        $params[] = '%' . $literalSearch . '%';
    }
}
if ($size !== '') {
    $where[] = 'f.size = ?';
    $params[] = $size;
}
if ($surface !== '') {
    $where[] = 'f.surface = ?';
    $params[] = $surface;
}
if ($minPrice !== null) {
    $where[] = 'p.min_price >= ?';
    $params[] = $minPrice;
}
if ($maxPrice !== null) {
    $where[] = 'p.min_price <= ?';
    $params[] = $maxPrice;
}

$sql = "SELECT f.*, p.min_price
        FROM fields f
        LEFT JOIN (
            SELECT field_id, MIN(price) AS min_price
            FROM prices
            WHERE price > 0
            GROUP BY field_id
        ) p ON p.field_id = f.id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY " . $sortOptions[$sort];
$fieldStmt = $pdo->prepare($sql);
$fieldStmt->execute($params);
$fields = $fieldStmt->fetchAll();

// Фильтр по свободному времени: на выбранную дату (и часть дня) у площадки должен быть свободный час.
$freeHours = array();
if ($dateOk || $part !== '') {
    $checkDate = $dateOk ? $dateInput : null;
    $busyByField = array();
    if ($checkDate && $fields) {
        $ids = array_map(function ($f) { return (int)$f['id']; }, $fields);
        $bs = $pdo->prepare("SELECT field_id, start_hour FROM bookings WHERE booking_date = ? AND status <> 'cancelled' AND field_id IN (" . implode(',', $ids) . ')');
        $bs->execute(array($checkDate));
        foreach ($bs as $b) $busyByField[(int)$b['field_id']][(int)$b['start_hour']] = true;
    }
    $range = $part !== '' ? $partRanges[$part] : array(0, 24);
    $kept = array();
    foreach ($fields as $f) {
        $fid = (int)$f['id'];
        $h0 = (int)substr($f['open_time'], 0, 2); $h1 = (int)substr($f['close_time'], 0, 2); $ev = (int)substr($f['evening_from'], 0, 2);
        $prices = load_prices($pdo, $fid);
        // Без даты проверяем ближайшие 14 дней, чтобы «вечер» означал реально доступное время.
        $dates = $checkDate ? array($checkDate) : array();
        if (!$checkDate) { for ($i = 0; $i < 14; $i++) $dates[] = date('Y-m-d', strtotime("+$i days")); }
        $count = 0;
        foreach ($dates as $d) {
            if (!$checkDate) {
                $bsOne = $pdo->prepare("SELECT start_hour FROM bookings WHERE field_id = ? AND booking_date = ? AND status <> 'cancelled'");
                $bsOne->execute(array($fid, $d));
                $busy = array();
                foreach ($bsOne as $r) $busy[(int)$r['start_hour']] = true;
            } else {
                $busy = isset($busyByField[$fid]) ? $busyByField[$fid] : array();
            }
            $dayType = ((int)date('N', strtotime($d)) >= 6) ? 'weekend' : 'weekday';
            for ($h = max($h0, $range[0]); $h < min($h1, $range[1]); $h++) {
                $tt = ($h >= $ev) ? 'evening' : 'day';
                $price = isset($prices[$dayType][$tt]) ? $prices[$dayType][$tt] : 0;
                if ($price > 0 && !isset($busy[$h]) && strtotime("$d $h:00") > time()) $count++;
            }
            if (!$checkDate && $count > 0) break;
        }
        if ($count > 0) { $kept[] = $f; if ($checkDate) $freeHours[$fid] = $count; }
    }
    $fields = $kept;
}
$weekParam = '';
if ($dateOk) {
    $weeks = (int)floor((strtotime($dateInput) - strtotime('monday this week')) / (7 * 86400));
    if ($weeks > 0 && $weeks <= 8) $weekParam = '&w=' . $weeks;
}

if ($invalidFilters) {
    http_response_code(400);
}

$title = 'Каталог площадок';
$titleLang = 'ru';
require __DIR__ . '/includes/header.php';
?>
<div class="catalog-page">
    <header class="catalog-intro">
        <h1 lang="ru">Каталог футбольных площадок</h1>
        <p lang="ru">Сравни условия и выбери подходящую площадку для игры.</p>
    </header>

    <?php if ($invalidFilters): ?>
        <p class="catalog-message" role="alert" lang="ru">Некоторые параметры фильтра некорректны. Показаны доступные результаты без этих параметров.</p>
    <?php endif; ?>

    <form class="catalog-layout" method="get" action="<?= BASE ?>/catalog.php">
        <div class="catalog-toolbar">
            <div class="catalog-search">
                <label for="catalog-search" lang="ru">Поиск по площадкам</label>
                <input id="catalog-search" type="search" name="q" maxlength="160" value="<?= e($search) ?>" placeholder="Название, описание, размер или покрытие" lang="ru">
            </div>
            <div class="catalog-sort">
                <label for="catalog-sort" lang="ru">Сортировка</label>
                <select id="catalog-sort" name="sort" lang="ru">
                    <option value="default" <?= $sort === 'default' ? 'selected' : '' ?> lang="ru">По умолчанию</option>
                    <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?> lang="ru">Сначала дешевле</option>
                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?> lang="ru">Сначала дороже</option>
                    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?> lang="ru">По названию</option>
                </select>
            </div>
            <p class="catalog-result-count" id="catalog-results-title" aria-live="polite" lang="ru">
                Найдено площадок: <strong><?= count($fields) ?></strong>
            </p>
            <div class="catalog-quick" lang="ru" role="group" aria-label="Быстрый выбор времени">
                <a class="chip<?= ($dateInput === $minDate && $part === 'evening') ? ' is-active' : '' ?>" href="<?= BASE ?>/catalog.php?date=<?= e($minDate) ?>&amp;part=evening">Сегодня вечером</a>
                <a class="chip<?= ($dateInput === date('Y-m-d', strtotime('+1 day')) && $part === '') ? ' is-active' : '' ?>" href="<?= BASE ?>/catalog.php?date=<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">Завтра</a>
                <?php $sat = date('Y-m-d', strtotime('saturday this week')); if ($sat < $minDate) $sat = date('Y-m-d', strtotime('next saturday')); ?>
                <a class="chip<?= ($dateInput === $sat && $part === '') ? ' is-active' : '' ?>" href="<?= BASE ?>/catalog.php?date=<?= e($sat) ?>">В субботу</a>
            </div>
        </div>

        <aside class="catalog-filter-panel" aria-labelledby="catalog-filters-title">
            <h2 id="catalog-filters-title" lang="ru">Фильтры</h2>

            <div class="catalog-filter-group">
                <label for="catalog-date" lang="ru">Дата игры</label>
                <input id="catalog-date" type="date" name="date" min="<?= e($minDate) ?>" max="<?= e($maxDate) ?>" value="<?= e($dateInput) ?>">
            </div>

            <div class="catalog-filter-group">
                <label for="catalog-part" lang="ru">Время суток</label>
                <select id="catalog-part" name="part" lang="ru">
                    <option value="" lang="ru">Любое время</option>
                    <?php foreach ($partLabels as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $part === $k ? 'selected' : '' ?> lang="ru"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="field-hint" lang="ru">Покажем только площадки со свободным часом.</p>
            </div>

            <div class="catalog-filter-group">
                <label for="catalog-size" lang="ru">Размер поля</label>
                <select id="catalog-size" name="size" lang="ru">
                    <option value="" lang="ru">Любой размер</option>
                    <?php foreach ($sizes as $option): ?>
                        <option value="<?= e($option) ?>" <?= $size === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="catalog-filter-group">
                <label for="catalog-surface" lang="ru">Покрытие</label>
                <select id="catalog-surface" name="surface" lang="ru">
                    <option value="" lang="ru">Любое покрытие</option>
                    <?php foreach ($surfaces as $option): ?>
                        <option value="<?= e($option) ?>" <?= $surface === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <fieldset class="catalog-filter-group catalog-price-filter">
                <legend lang="ru">Минимальная цена за час (<?= e(CURRENCY) ?>)</legend>
                <div class="catalog-price-inputs">
                    <div>
                        <label for="catalog-min-price" lang="ru">От</label>
                        <input id="catalog-min-price" type="number" name="min_price" min="0" max="99999999.99" step="0.01" inputmode="decimal" value="<?= e($minPriceInput) ?>">
                    </div>
                    <div>
                        <label for="catalog-max-price" lang="ru">До</label>
                        <input id="catalog-max-price" type="number" name="max_price" min="0" max="99999999.99" step="0.01" inputmode="decimal" value="<?= e($maxPriceInput) ?>">
                    </div>
                </div>
            </fieldset>

            <div class="catalog-filter-actions">
                <button class="btn" type="submit" lang="ru">Показать площадки</button>
                <a class="btn outline" href="<?= BASE ?>/catalog.php" lang="ru">Сбросить фильтры</a>
            </div>
        </aside>

        <section class="catalog-results" aria-labelledby="catalog-results-title">
            <?php if ($fields): ?>
                <div class="catalog-card-grid catalog-card-grid--n<?= min(count($fields), 5) ?>">
                    <?php foreach ($fields as $field): ?>
                        <a class="card catalog-card" href="<?= BASE ?>/field.php?id=<?= (int)$field['id'] ?><?= e($weekParam) ?>">
                            <div class="catalog-card__media">
                                <?php if (!empty($field['photo'])): ?>
                                    <img src="<?= e(BASE . '/uploads/' . rawurlencode($field['photo'])) ?>" alt="<?= e($field['name']) ?>" width="410" height="112" loading="lazy" decoding="async">
                                <?php else: ?>
                                    <svg class="catalog-card__pitch" viewBox="0 0 374 80" aria-hidden="true" focusable="false">
                                        <rect x="1" y="1" width="372" height="78" rx="8"></rect>
                                        <path d="M187 1v78"></path>
                                        <circle cx="187" cy="40" r="17"></circle>
                                        <rect x="1" y="22" width="53" height="36"></rect>
                                        <rect x="320" y="22" width="53" height="36"></rect>
                                        <rect x="1" y="31" width="24" height="18"></rect>
                                        <rect x="349" y="31" width="24" height="18"></rect>
                                    </svg>
                                <?php endif; ?>
</div>
                            <div class="catalog-card__body">
                                <h2><?= e($field['name']) ?></h2>
                                <div class="tags">
                                    <span class="tag"><?= e($field['size']) ?></span>
                                    <span class="tag"><?= e($field['surface']) ?></span>
                                </div>
                                <?php if (!empty($field['description'])): ?>
                                    <p class="catalog-card__description"><?= e($field['description']) ?></p>
                                <?php endif; ?>
                                <div class="catalog-card__footer">
                                    <?php if (is_numeric($field['min_price']) && (float)$field['min_price'] > 0): ?>
                                        <span class="catalog-card__price" lang="ru"><small>от</small> <?= e(money_exact($field['min_price'])) ?> <small>/ час</small></span>
                                    <?php else: ?>
                                        <span class="catalog-card__price catalog-card__price--muted" lang="ru">Цена уточняется</span>
                                    <?php endif; ?>
                                    <?php if (isset($freeHours[(int)$field['id']])): ?><span class="catalog-card__free" lang="ru">Свободно: <?= (int)$freeHours[(int)$field['id']] ?> ч</span><?php endif; ?>
                                    <span class="catalog-card__link" lang="ru">Выбрать время <span aria-hidden="true">→</span></span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                    <aside class="catalog-tip card" aria-labelledby="catalog-tip-title">
                        <h2 id="catalog-tip-title" lang="ru">Совет по выбору</h2>
                        <p lang="ru">Сравни размер поля, покрытие и минимальную цену за час.</p>
                    </aside>
                </div>
            <?php else: ?>
                <div class="catalog-empty card" lang="ru">
                    <h2>Подходящие площадки не найдены</h2>
                    <p>Измени параметры фильтра или сбрось их, чтобы посмотреть все опубликованные площадки.</p>
                    <a class="btn outline" href="<?= BASE ?>/catalog.php">Сбросить фильтры</a>
                </div>
            <?php endif; ?>
        </section>
    </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
