<?php require_once 'config.php';
$s = $pdo->prepare("SELECT * FROM fields WHERE id=? AND approval_status='approved' AND is_active=1"); $s->execute([(int)($_GET['id'] ?? 0)]); $f = $s->fetch();
if (!$f) { flash('err','Майдонча ёфт нашуд.'); go('/index.php'); }
$title = $f['name']; $u = user();
$w = max(0, min(8, (int)($_GET['w'] ?? 0)));
$start = strtotime('monday this week') + $w * 7 * 86400;
$days = []; for ($i = 0; $i < 7; $i++) $days[] = date('Y-m-d', strtotime("+$i days", $start));
$q = $pdo->prepare("SELECT booking_date,start_hour,user_id FROM bookings WHERE field_id=? AND booking_date BETWEEN ? AND ? AND status<>'cancelled'");
$q->execute([$f['id'], $days[0], $days[6]]); $busy = [];
foreach ($q as $r) $busy[$r['booking_date'].'|'.$r['start_hour']] = (int)$r['user_id'];
$prices = load_prices($pdo, $f['id']);
$h0 = (int)substr($f['open_time'],0,2); $h1 = (int)substr($f['close_time'],0,2); $ev = (int)substr($f['evening_from'],0,2);
$freeCount = array(); $activeDay = 0; $activeFound = false;
foreach ($days as $i => $d) {
    $freeCount[$i] = 0;
    $dayType0 = ((int)date('N', strtotime($d)) >= 6) ? 'weekend' : 'weekday';
    for ($h = $h0; $h < $h1; $h++) {
        $tt = ($h >= $ev) ? 'evening' : 'day';
        $ok = isset($prices[$dayType0][$tt]) && is_numeric($prices[$dayType0][$tt]) && (float)$prices[$dayType0][$tt] > 0;
        if (!isset($busy[$d . '|' . $h]) && strtotime("$d $h:00") > time() && $ok) { $freeCount[$i]++; }
    }
    if (!$activeFound && $d >= date('Y-m-d')) { $activeDay = $i; $activeFound = true; }
}
$shortDays = array('Дш', 'Сш', 'Чш', 'Пш', 'Ҷм', 'Шб', 'Яш');
require 'includes/header.php'; ?>
<div class="field-detail">
  <nav class="field-breadcrumb" aria-label="Навигация">
    <a href="<?= BASE ?>/catalog.php" lang="ru">Площадки</a>
    <span aria-hidden="true">/</span>
    <span><?= e($f['name']) ?></span>
  </nav>

  <header class="field-detail__heading">
    <div>
      <h1><?= e($f['name']) ?></h1>
      <p class="field-detail__subtitle">
        <span><?= e($f['surface']) ?></span><span aria-hidden="true">·</span>
        <span><?= e($f['size']) ?></span><span aria-hidden="true">·</span>
        <span><?= substr($f['open_time'],0,5) ?>–<?= substr($f['close_time'],0,5) ?></span>
      </p>
    </div>
    <span class="field-detail__publication" lang="ru"><span aria-hidden="true">●</span> Публикация активна</span>
  </header>

  <div class="field-detail__overview">
    <div class="field-detail__main">
      <div class="field-detail__photo">
        <?php if (!empty($f['photo'])): ?>
          <img src="<?= e(BASE . '/uploads/' . rawurlencode($f['photo'])) ?>" alt="<?= e($f['name']) ?>" width="760" height="350">
        <?php else: ?>
          <svg class="field-detail__pitch" viewBox="0 0 720 340" aria-hidden="true" focusable="false">
            <rect x="2" y="2" width="716" height="336" rx="12"></rect>
            <path d="M360 2v336"></path>
            <circle cx="360" cy="170" r="70"></circle>
            <rect x="2" y="80" width="100" height="180"></rect>
            <rect x="618" y="80" width="100" height="180"></rect>
            <rect x="2" y="126" width="34" height="88"></rect>
            <rect x="684" y="126" width="34" height="88"></rect>
          </svg>
        <?php endif; ?>
      </div>

      <section class="card field-detail__about" aria-labelledby="field-about-title">
        <h2 id="field-about-title" lang="ru">Об этой площадке</h2>
        <?php if (!empty($f['description'])): ?>
          <p class="field-detail__description"><?= e($f['description']) ?></p>
        <?php else: ?>
          <p class="field-detail__description field-detail__missing" lang="ru">Описание пока не добавлено.</p>
        <?php endif; ?>
        <dl class="field-detail__facts">
          <div><dt lang="ru">Размер</dt><dd><?= e($f['size']) ?></dd></div>
          <div><dt lang="ru">Покрытие</dt><dd><?= e($f['surface']) ?></dd></div>
          <div><dt lang="ru">Часы работы</dt><dd><?= substr($f['open_time'],0,5) ?>–<?= substr($f['close_time'],0,5) ?></dd></div>
        </dl>
      </section>
    </div>

    <aside class="card field-detail__tariffs" aria-labelledby="field-tariffs-title">
      <h2 id="field-tariffs-title" lang="ru">Тарифы за час</h2>
      <p class="field-detail__tariff-note" lang="ru">Точная стоимость зависит от даты и времени.</p>
      <dl class="field-detail__rate-list">
        <div><dt lang="ru">Будни · день</dt><dd><?= isset($prices['weekday']['day']) && is_numeric($prices['weekday']['day']) && (float)$prices['weekday']['day'] > 0 ? e(money_exact($prices['weekday']['day'])) : '—' ?></dd></div>
        <div><dt lang="ru">Будни · вечер (с <?= $ev ?>:00)</dt><dd><?= isset($prices['weekday']['evening']) && is_numeric($prices['weekday']['evening']) && (float)$prices['weekday']['evening'] > 0 ? e(money_exact($prices['weekday']['evening'])) : '—' ?></dd></div>
        <div><dt lang="ru">Выходные · день</dt><dd><?= isset($prices['weekend']['day']) && is_numeric($prices['weekend']['day']) && (float)$prices['weekend']['day'] > 0 ? e(money_exact($prices['weekend']['day'])) : '—' ?></dd></div>
        <div><dt lang="ru">Выходные · вечер (с <?= $ev ?>:00)</dt><dd><?= isset($prices['weekend']['evening']) && is_numeric($prices['weekend']['evening']) && (float)$prices['weekend']['evening'] > 0 ? e(money_exact($prices['weekend']['evening'])) : '—' ?></dd></div>
      </dl>
    </aside>
  </div>

  <section class="card field-booking" aria-labelledby="field-booking-title">
    <div class="field-booking__header">
      <div>
        <h2 id="field-booking-title" lang="ru">Выберите дату и время</h2>
        <p lang="ru">Выберите свободный час. Доступность будет повторно проверена сервером при отправке заявки.</p>
      </div>
      <nav class="weeknav" aria-label="Иваз кардани ҳафта">
        <span class="weeknav__range"><?= date('d.m', strtotime($days[0])) ?> – <?= date('d.m', strtotime($days[6])) ?></span>
        <?php if ($w > 0): ?><a class="btn outline sm" href="?id=<?= (int)$f['id'] ?>&amp;w=<?= $w-1 ?>">← Ҳафтаи пеш</a><?php endif; ?>
        <?php if ($w > 0): ?><a class="btn ghost sm" href="?id=<?= (int)$f['id'] ?>">Имрӯз</a><?php else: ?><button type="button" class="btn ghost sm" id="todayBtn" hidden>Имрӯз</button><?php endif; ?>
        <?php if ($w < 8): ?><a class="btn outline sm" href="?id=<?= (int)$f['id'] ?>&amp;w=<?= $w+1 ?>">Ҳафтаи оянда →</a><?php endif; ?>
      </nav>
    </div>

    <div class="field-detail__legend" role="group" aria-label="Статусы слотов" lang="ru">
      <span><i class="field-slot-dot field-slot-dot--free" aria-hidden="true"></i><span lang="ru">Свободно</span></span>
      <span><i class="field-slot-dot field-slot-dot--evening" aria-hidden="true"></i><span lang="ru">Вечерний тариф</span></span>
      <span><i class="field-slot-dot field-slot-dot--busy" aria-hidden="true"></i><span lang="ru">Занято</span></span>
      <span><i class="field-slot-dot field-slot-dot--past" aria-hidden="true"></i><span lang="ru">Время прошло</span></span>
      <?php if ($u): ?><span><i class="field-slot-dot field-slot-dot--mine" aria-hidden="true"></i><span lang="ru">Ваше бронирование</span></span><?php endif; ?>
    </div>

    <div class="day-tabs" role="tablist" aria-label="Рӯзи ҳафта" data-active="<?= (int)$activeDay ?>" hidden>
      <?php foreach ($days as $i => $d): ?>
        <button type="button" class="day-tab<?= $i>=5?' day-tab--weekend':'' ?>" role="tab" id="day-tab-<?= (int)$i ?>" aria-controls="field-day-panel-<?= (int)$i ?>" aria-selected="false" data-day="<?= (int)$i ?>">
          <span class="day-tab__name"><?= e($DAYS[$i]) ?></span>
          <span class="day-tab__date"><?= date('d.m', strtotime($d)) ?></span>
          <span class="day-tab__free<?= $freeCount[$i] === 0 ? ' is-zero' : '' ?>" lang="ru"><?= $freeCount[$i] > 0 ? (int)$freeCount[$i] . ' своб.' : ($d < date('Y-m-d') ? 'Прошло' : 'Занято') ?></span>
        </button>
      <?php endforeach; ?>
    </div>
    <p class="field-day-empty" id="dayEmpty" hidden lang="ru">На этот день нет свободных часов. Выберите другой день.</p>

    <div class="field-week-grid">
      <?php foreach ($days as $i => $d): ?>
        <article class="field-day" id="field-day-panel-<?= (int)$i ?>" role="tabpanel" aria-labelledby="field-day-title-<?= (int)$i ?>" data-free="<?= (int)$freeCount[$i] ?>">
          <h3 id="field-day-title-<?= (int)$i ?>" class="field-day__heading<?= $i>=5?' field-day__heading--weekend':'' ?>">
            <span><?= e($DAYS[$i]) ?></span>
            <time datetime="<?= e($d) ?>"><?= date('d.m', strtotime($d)) ?></time>
          </h3>
          <?php
            $hs = $h0;
            while ($hs < $h1 && strtotime("$d $hs:00") <= time()) { $hs++; }
          ?>
          <?php if ($hs >= $h1): ?>
            <p class="field-day__past" lang="ru">Все часы этого дня уже прошли.</p>
          <?php elseif ($hs > $h0): ?>
            <p class="field-day__past" lang="ru">Прошедшие часы скрыты (<?= sprintf('%02d:00–%02d:00', $h0, $hs) ?>).</p>
          <?php endif; ?>
          <div class="field-day__slots">
            <?php for ($h = $hs; $h < $h1; $h++): ?>
              <?php
                $key = $d . '|' . $h;
                $p = price_calc($prices, $d, $h, $f['evening_from']);
                $dayType = ((int)date('N', strtotime($d)) >= 6) ? 'weekend' : 'weekday';
                $timeType = ($h >= $ev) ? 'evening' : 'day';
                $hasPrice = isset($prices[$dayType][$timeType]) && is_numeric($prices[$dayType][$timeType]) && (float)$prices[$dayType][$timeType] > 0;
                $past = strtotime("$d $h:00") <= time();
                $timeLabel = sprintf('%02d:00–%02d:00', $h, $h + 1);
              ?>
              <?php if (isset($busy[$key])): ?>
                <?php $mine = $u && $busy[$key] === (int)$u['id']; ?>
                <button type="button" class="cell <?= $mine?'mine':'busy' ?> field-slot" aria-describedby="field-day-title-<?= (int)$i ?>" disabled>
                  <span class="field-slot__time"><?= e($timeLabel) ?></span>
                  <span class="field-slot__state"><?= $mine?'Шумо':'Банд' ?></span>
                </button>
              <?php elseif ($past): ?>
                <button type="button" class="cell past field-slot" aria-describedby="field-day-title-<?= (int)$i ?>" disabled>
                  <span class="field-slot__time"><?= e($timeLabel) ?></span>
                  <span class="field-slot__state" lang="ru">Время прошло</span>
                </button>
              <?php elseif (!$hasPrice): ?>
                <button type="button" class="cell busy field-slot" aria-describedby="field-day-title-<?= (int)$i ?>" disabled>
                  <span class="field-slot__time"><?= e($timeLabel) ?></span>
                  <span class="field-slot__state">Нарх нест</span>
                </button>
              <?php else: ?>
                <button type="button" class="cell free field-slot<?= $h >= $ev ? ' eve' : '' ?>"
                  aria-describedby="field-day-title-<?= (int)$i ?>"
                  data-date="<?= e($d) ?>"
                  data-hour="<?= (int)$h ?>"
                  data-price="<?= e(money_exact($p)) ?>"
                  data-label="<?= e($DAYS[$i] . ', ' . date('d.m', strtotime($d)) . ' · ' . $timeLabel) ?>">
                  <span class="field-slot__time"><?= e($timeLabel) ?></span>
                  <span class="field-slot__price"><?= e(money_exact($p)) ?></span>
                </button>
              <?php endif; ?>
            <?php endfor; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>

<div class="slot-bar" id="slotBar" hidden role="region" aria-label="Вақти интихобшуда">
  <div class="slot-bar__info" aria-live="polite">
    <span class="slot-bar__when" id="sbWhen"></span>
    <strong class="slot-bar__price" id="sbPrice"></strong>
  </div>
  <button type="button" class="btn secondary" id="sbBook" lang="ru">Забронировать</button>
  <button type="button" class="slot-bar__close" id="sbClose" aria-label="Бекор кардани интихоб"><span aria-hidden="true">×</span></button>
</div>
<button type="button" class="evening-jump" id="eveJump" hidden lang="ru"><span aria-hidden="true">☾</span> Вечерние часы <span aria-hidden="true">↓</span></button>

<div id="bookModal" class="modal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="bookModalTitle" aria-describedby="bookModalDescription bookModalSelectionLabel mWhen bookModalPriceLabel mPrice">
  <div class="card field-booking-modal">
    <h2 id="bookModalTitle">Тасдиқи банд</h2>
    <p class="muted"><?= e($f['name']) ?></p>
    <p class="field-booking-modal__when"><span id="bookModalSelectionLabel" lang="ru">Выбранное время:</span> <span id="mWhen"></span></p>
    <p id="bookModalDescription" class="muted field-booking-modal__price-note" lang="ru">Показанная сумма не гарантируется: здесь указан тариф, загруженный вместе со страницей. Сервер рассчитает фактическую стоимость по действующему тарифу при отправке заявки.</p>
    <dl class="field-booking-modal__price" lang="ru"><div><dt id="bookModalPriceLabel">Цена по тарифу на момент загрузки страницы</dt><dd class="sum" id="mPrice"></dd></div></dl>
    <?php if ($u && $u['role']==='client'): ?>
      <form method="post" action="book.php">
        <?= csrf_field() ?>
        <input type="hidden" name="field_id" value="<?= (int)$f['id'] ?>">
        <input type="hidden" name="date">
        <input type="hidden" name="hour">
        <p class="muted field-booking-modal__method" lang="ru">Способ оплаты</p>
        <div class="radios">
          <label><input type="radio" name="method" value="cash" checked>Нақд дар ҷой</label>
          <label><input type="radio" name="method" value="transfer">Интиқол</label>
        </div>
        <div class="row">
          <button type="button" class="btn ghost" data-close>Бекор</button>
          <button type="submit" class="btn">Банд кардан</button>
        </div>
      </form>
    <?php else: ?>
      <p class="muted field-booking-modal__notice"><?= $u ? 'Маъмур банд карда наметавонад.' : 'Барои банд кардан аввал ворид шавед.' ?></p>
      <div class="row">
        <button type="button" class="btn ghost" data-close>Пӯшидан</button>
        <?php if (!$u): ?><a class="btn" href="<?= BASE ?>/login.php">Ворид шудан</a><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php require 'includes/footer.php'; ?>
