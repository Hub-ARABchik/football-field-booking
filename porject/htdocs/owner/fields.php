<?php
require_once __DIR__ . '/../config.php';
require_owner();

$owner = user();

$stmt = $pdo->prepare(
    'SELECT id, name, size, surface, photo, description,
            open_time, close_time, evening_from,
            approval_status, is_active
     FROM fields
     WHERE owner_id = ?
     ORDER BY id DESC'
);

$stmt->execute([$owner['id']]);
$fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-section" aria-labelledby="of-title">
    <header class="page-head">
        <div>
            <h1 id="of-title">Майдончаҳои ман</h1>
            <p class="muted">Идоракунии майдончаҳои футболи шумо</p>
        </div>
        <a href="<?= BASE ?>/owner/index.php" class="btn outline">Ба кабинети соҳиб</a>
    </header>

    <?php if (!$fields): ?>
        <div class="card empty-state">
            <h2>Майдончаҳо вуҷуд надоранд</h2>
            <p class="muted">Ҳоло шумо майдонча надоред.</p>
            <a class="btn" href="<?= BASE ?>/owner/add-field.php">Илова кардани майдонча</a>
        </div>
    <?php else: ?>
        <div class="mgmt-grid">
            <?php foreach ($fields as $f): ?>
                <article class="card mgmt-card">
                    <div class="mgmt-card__media">
                        <?php if (!empty($f['photo'])): ?>
                            <img src="<?= e(BASE . '/uploads/' . rawurlencode($f['photo'])) ?>" alt="<?= e($f['name']) ?>" loading="lazy" decoding="async">
                        <?php else: ?>
                            <span class="mgmt-card__nophoto" aria-hidden="true">⚽</span>
                        <?php endif; ?>
                    </div>
                    <div class="mgmt-card__body">
                        <h2><?= e($f['name']) ?></h2>
                        <div class="tags">
                            <span class="tag"><?= e($f['size']) ?></span>
                            <span class="tag"><?= e($f['surface']) ?></span>
                        </div>
                        <dl class="mini-facts">
                            <div><dt>Вақти кор</dt><dd><?= e(substr($f['open_time'], 0, 5)) ?> – <?= e(substr($f['close_time'], 0, 5)) ?></dd></div>
                            <div><dt>Вақти шом</dt><dd><?= e(substr($f['evening_from'], 0, 5)) ?></dd></div>
                        </dl>
                        <p class="mgmt-card__status">
                            <?php if ($f['approval_status'] === 'approved'): ?>
                                <span class="badge b-approved">Тасдиқ шудааст</span>
                            <?php elseif ($f['approval_status'] === 'pending'): ?>
                                <span class="badge b-pending">Дар интизори тасдиқ</span>
                            <?php else: ?>
                                <span class="badge b-rejected">Рад шудааст</span>
                            <?php endif; ?>
                            <?php if ((int)$f['is_active'] === 1 && $f['approval_status'] === 'approved'): ?>
                                <span class="badge b-active">Фаъол</span>
                            <?php else: ?>
                                <span class="badge b-inactive">Ғайрифаъол</span>
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($f['description'])): ?>
                            <p class="mgmt-card__desc"><?= e($f['description']) ?></p>
                        <?php endif; ?>
                        <a href="<?= BASE ?>/owner/edit-field.php?id=<?= (int)$f['id'] ?>" class="btn outline mgmt-card__edit">Таҳрир кардан</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
