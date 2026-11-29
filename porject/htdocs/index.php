<?php
$title = 'Майдончаҳои футбол';
require 'includes/header.php';

$fields = $pdo->query(
    "SELECT f.*,
            (SELECT MIN(price) FROM prices WHERE field_id = f.id) AS minp
     FROM fields f
     WHERE approval_status = 'approved' AND is_active = 1
     ORDER BY id"
)->fetchAll();
?>
<?php
$heroPhoto = '';
$sizeOptions = array();
$surfaceOptions = array();
foreach ($fields as $hf) {
    if ($heroPhoto === '' && !empty($hf['photo'])) { $heroPhoto = $hf['photo']; }
    if ($hf['size'] !== '' && !in_array($hf['size'], $sizeOptions, true)) { $sizeOptions[] = $hf['size']; }
    if ($hf['surface'] !== '' && !in_array($hf['surface'], $surfaceOptions, true)) { $surfaceOptions[] = $hf['surface']; }
}
?>
<div class="home-page">
    <section class="home-hero" aria-labelledby="home-title">
        <?php if ($heroPhoto !== ''): ?>
            <img class="home-hero__photo" src="<?= e(BASE . '/uploads/' . rawurlencode($heroPhoto)) ?>" alt="" width="1600" height="700" decoding="async" fetchpriority="high">
        <?php endif; ?>
        <div class="home-hero__inner">
            <div class="home-hero__content">
                <p class="home-hero__eyebrow"><span lang="en">FOOTBALL FIELD BOOKING</span> · <span lang="ru">ХУДЖАНД</span></p>
                <h1 id="home-title" lang="ru">
                    <span>Бронируй поле.</span>
                    <span class="home-hero__accent">Играй без границ.</span>
                </h1>
                <p class="home-hero__copy" lang="ru">
                    Находи свободные площадки, выбирай удобное время<br class="home-hero__desktop-break">
                    и отправляй заявку онлайн.
                </p>
                <form class="home-finder" method="get" action="<?= BASE ?>/catalog.php" aria-label="Найти площадку">
                    <div class="home-finder__field">
                        <label for="home-size" lang="ru">Размер поля</label>
                        <select id="home-size" name="size" lang="ru">
                            <option value="" lang="ru">Любой размер</option>
                            <?php foreach ($sizeOptions as $o): ?><option value="<?= e($o) ?>"><?= e($o) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="home-finder__field">
                        <label for="home-surface" lang="ru">Покрытие</label>
                        <select id="home-surface" name="surface" lang="ru">
                            <option value="" lang="ru">Любое покрытие</option>
                            <?php foreach ($surfaceOptions as $o): ?><option value="<?= e($o) ?>"><?= e($o) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <button class="btn secondary lg home-finder__submit" type="submit" lang="ru">Найти площадку</button>
                </form>
            </div>
        </div>
        <svg class="home-hero__pitch" viewBox="0 0 574 268" aria-hidden="true" focusable="false">
            <rect x="1" y="1" width="572" height="266" rx="8"></rect>
            <path d="M287 1v266"></path>
            <circle cx="287" cy="134" r="58"></circle>
            <rect x="1" y="68" width="79" height="132"></rect>
            <rect x="494" y="68" width="79" height="132"></rect>
        </svg>
    </section>

    <section class="home-steps" aria-labelledby="steps-title">
        <h2 id="steps-title" class="visually-hidden" lang="ru">Как забронировать</h2>
        <ol>
            <li><span class="home-steps__n" aria-hidden="true">1</span><div><strong lang="ru">Выбери площадку</strong><span lang="ru">Сравни фото, размер, покрытие и цену.</span></div></li>
            <li><span class="home-steps__n" aria-hidden="true">2</span><div><strong lang="ru">Выбери время</strong><span lang="ru">Открой расписание и нажми на свободный час.</span></div></li>
            <li><span class="home-steps__n" aria-hidden="true">3</span><div><strong lang="ru">Забронируй</strong><span lang="ru">Отправь заявку онлайн и следи за статусом.</span></div></li>
        </ol>
    </section>

    <section class="home-fields" id="fields" aria-labelledby="fields-title">
        <header class="home-fields__header">
            <div>
                <h2 id="fields-title" lang="ru">Площадки</h2>
                <p lang="ru">Доступные площадки с актуальными тарифами.</p>
            </div>
            <a class="btn outline" href="<?= BASE ?>/catalog.php" lang="ru">Смотреть площадки</a>
        </header>

        <?php if ($fields): ?>
            <div class="home-fields__grid">
                <?php foreach ($fields as $f): ?>
                    <a class="card home-field-card" href="<?= BASE ?>/field.php?id=<?= (int)$f['id'] ?>">
                        <div class="home-field-card__media">
                            <?php if (!empty($f['photo'])): ?>
                                <img
                                    src="<?= e(BASE . '/uploads/' . rawurlencode($f['photo'])) ?>"
                                    alt="<?= e($f['name']) ?>"
                                    width="410"
                                    height="112"
                                    loading="lazy"
                                    decoding="async"
                                >
                            <?php else: ?>
                                <svg class="home-field-card__pitch" viewBox="0 0 374 80" aria-hidden="true" focusable="false">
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

                        <div class="home-field-card__body">
                            <h3><?= e($f['name']) ?></h3>
                            <div class="tags">
                                <span class="tag"><?= e($f['size']) ?></span>
                                <span class="tag"><?= e($f['surface']) ?></span>
                            </div>
                            <?php if (!empty($f['description'])): ?>
                                <p class="home-field-card__description"><?= e($f['description']) ?></p>
                            <?php endif; ?>
                            <div class="home-field-card__footer">
                                <?php if (is_numeric($f['minp']) && (float)$f['minp'] > 0): ?>
                                    <span class="home-field-card__price" lang="ru">
                                        <small>от</small>
                                        <?= e(money_exact($f['minp'])) ?>
                                        <small> / час</small>
                                    </span>
                                <?php else: ?>
                                    <span class="home-field-card__price home-field-card__price--muted" lang="ru">Цена уточняется</span>
                                <?php endif; ?>
                                <span class="home-field-card__link" lang="ru">Выбрать время <span aria-hidden="true">→</span></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="home-fields__empty muted">Ҳоло майдонча илова нашудааст.</p>
        <?php endif; ?>
    </section>
</div>
<?php require 'includes/footer.php'; ?>
