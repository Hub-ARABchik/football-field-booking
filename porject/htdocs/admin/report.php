<?php $title='Ҳисобот'; require_once '../config.php'; require_admin();
$year=(int)($_GET['y']??date('Y'));
$q=$pdo->prepare("SELECT f.id,f.name,MONTH(b.booking_date) m,SUM(p.amount) s,COUNT(*) n FROM payments p JOIN bookings b ON b.id=p.booking_id JOIN fields f ON f.id=b.field_id WHERE p.status='confirmed' AND YEAR(b.booking_date)=? GROUP BY f.id,f.name,m");
$q->execute([$year]); $rows=[]; $mt=array_fill(1,12,0); $cnt=0;
foreach ($q as $r) { $rows[$r['id']]['name']=$r['name']; $rows[$r['id']]['m'][$r['m']]=(float)$r['s']; $mt[$r['m']]+=(float)$r['s']; $cnt+=$r['n']; }
$total=array_sum($mt); $max=max($mt)?:1;
// Количество броней по месяцам (без отменённых) и загруженность по часам
$year = max(2000, min(2100, $year));
$bm = array_fill(1, 12, 0);
$qb = $pdo->prepare("SELECT MONTH(booking_date) m, COUNT(*) n FROM bookings WHERE status <> 'cancelled' AND YEAR(booking_date) = ? GROUP BY MONTH(booking_date)");
$qb->execute([$year]);
foreach ($qb as $r) $bm[(int)$r['m']] = (int)$r['n'];
$heat = []; $hourTotals = array_fill(0, 24, 0); $heatMax = 0;
$qh = $pdo->prepare("SELECT f.id, f.name, b.start_hour h, COUNT(*) n FROM bookings b JOIN fields f ON f.id = b.field_id WHERE b.status <> 'cancelled' AND YEAR(b.booking_date) = ? GROUP BY f.id, f.name, b.start_hour ORDER BY f.name");
$qh->execute([$year]);
foreach ($qh as $r) {
    $h = (int)$r['h']; $n = (int)$r['n'];
    $heat[$r['id']]['name'] = $r['name']; $heat[$r['id']]['h'][$h] = $n;
    $hourTotals[$h] += $n; if ($n > $heatMax) $heatMax = $n;
}
$usedHours = array_keys(array_filter($hourTotals));
$hFrom = $usedHours ? min($usedHours) : 8; $hTo = $usedHours ? max($usedHours) : 22;
$hourMax = max($hourTotals) ?: 1;

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="arena-report-' . $year . '.csv"');
    echo "\xEF\xBB\xBF";
    $o = fopen('php://output', 'w');
    $csv = function ($row) use ($o) { fputcsv($o, $row, ';'); };
    $csv(array('Отчёт по доходам', $year));
    $csv(array());
    $csv(array_merge(array('Площадка'), array_map(function ($m) use ($MONTHS) { return $MONTHS[$m]; }, range(1, 12)), array('Итого')));
    foreach ($rows as $r) {
        $line = array($r['name']);
        for ($m = 1; $m <= 12; $m++) $line[] = isset($r['m'][$m]) ? number_format($r['m'][$m], 2, '.', '') : '0.00';
        $line[] = number_format(array_sum($r['m']), 2, '.', '');
        $csv($line);
    }
    $csv(array());
    $csv(array('Месяц', 'Доход', 'Брони', 'Изменение дохода, %'));
    for ($m = 1; $m <= 12; $m++) {
        $d = ($m > 1 && $mt[$m - 1] > 0 && ($mt[$m] > 0 || $bm[$m] > 0)) ? round(($mt[$m] - $mt[$m - 1]) / $mt[$m - 1] * 100, 1) : '';
        $csv(array($MONTHS[$m], number_format($mt[$m], 2, '.', ''), $bm[$m], $d));
    }
    $csv(array());
    $csv(array_merge(array('Загруженность (брони по часам)'), range($hFrom, $hTo)));
    foreach ($heat as $r) {
        $line = array($r['name']);
        for ($h = $hFrom; $h <= $hTo; $h++) $line[] = $r['h'][$h] ?? 0;
        $csv($line);
    }
    fclose($o);
    exit;
}
require '../includes/header.php'; ?>
<div class="row" style="flex-wrap:wrap;margin-bottom:18px"><h2 style="margin:0">Ҳисоботи даромад · <?= $year ?></h2>
<div class="weeknav"><a class="btn ghost sm" href="?y=<?= $year-1 ?>">← <?= $year-1 ?></a><a class="btn ghost sm" href="?y=<?= $year+1 ?>"><?= $year+1 ?> →</a>
<a class="btn secondary sm no-print" href="?y=<?= $year ?>&amp;export=csv" lang="ru">Скачать для Excel (CSV)</a>
<button type="button" class="btn ghost sm no-print" onclick="window.print()" lang="ru">Печать / PDF</button></div></div>
<div class="kpis"><div class="card">Даромади сол<b><?= e(money_exact($total)) ?></b></div><div class="card">Бозиҳои пардохтшуда<b data-count="<?= $cnt ?>">0</b></div><div class="card">Миёнаи як бозӣ<b><?= e(money_exact($cnt?$total/$cnt:0)) ?></b></div></div>
<div class="card"><h3>Даромад аз рӯи моҳҳо</h3><?php if ($total <= 0): ?><p class="muted chart-empty">Барои ин сол пардохти тасдиқшуда нест.</p><?php endif; ?><div class="bars">
<?php for($m=1;$m<=12;$m++): ?><div class="bar" title="<?= e(money_exact($mt[$m])) ?>"><span style="height:<?= max(2,$mt[$m]/$max*100) ?>%;animation-delay:<?= $m*.05 ?>s"></span><?= mb_substr($MONTHS[$m],0,3) ?></div><?php endfor; ?></div></div>
<h2 class="sec">Аз рӯи майдончаҳо</h2>
<div class="card scroll"><table class="tbl"><thead><tr><th>Майдонча</th><?php for($m=1;$m<=12;$m++): ?><th><?= mb_substr($MONTHS[$m],0,3) ?></th><?php endfor; ?><th>Ҷамъ</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><?= e($r['name']) ?></td><?php for($m=1;$m<=12;$m++): ?><td class="<?= empty($r['m'][$m])?'muted':'' ?>"><?= !empty($r['m'][$m])?e(money_exact($r['m'][$m])):'–' ?></td><?php endfor; ?><td><b><?= e(money_exact(array_sum($r['m']))) ?></b></td></tr><?php endforeach;
if(!$rows): ?><tr><td colspan="14" class="muted">Барои ин сол пардохти тасдиқшуда нест.</td></tr><?php endif; ?></tbody></table></div>
<h2 class="sec" lang="ru">Сравнение месяцев</h2>
<div class="card scroll" lang="ru"><table class="tbl"><thead><tr><th>Месяц</th><th>Доход</th><th>Брони</th><th>К прошлому месяцу</th></tr></thead><tbody>
<?php $bestM = array_search(max($mt), $mt); for ($m = 1; $m <= 12; $m++):
    $prev = $m > 1 ? $mt[$m - 1] : 0; $delta = null;
    if ($m > 1 && $prev > 0 && ($mt[$m] > 0 || $bm[$m] > 0)) $delta = ($mt[$m] - $prev) / $prev * 100; ?>
<tr<?= ($total > 0 && $m === $bestM) ? ' class="row-best"' : '' ?>><td><?= e($MONTHS[$m]) ?><?= ($total > 0 && $m === $bestM) ? ' <span class="tag">лучший</span>' : '' ?></td>
<td><?= $mt[$m] > 0 ? e(money_exact($mt[$m])) : '–' ?></td><td><?= $bm[$m] ?: '–' ?></td>
<td><?php if ($delta === null): ?><span class="muted">–</span><?php else: ?><span class="delta <?= $delta >= 0 ? 'delta--up' : 'delta--down' ?>"><?= $delta >= 0 ? '▲' : '▼' ?> <?= e(number_format(abs($delta), 1, ',', '')) ?>%</span><?php endif; ?></td></tr>
<?php endfor; ?></tbody></table></div>

<h2 class="sec" lang="ru">Загруженность по часам</h2>
<div class="card" lang="ru">
<?php if (!$heat): ?><p class="muted chart-empty">За этот год броней нет.</p><?php else: ?>
<p class="muted">Количество броней по часам начала игры. Чем темнее ячейка, тем больше броней.</p>
<div class="bars bars--hours" role="img" aria-label="Брони по часам">
<?php for ($h = $hFrom; $h <= $hTo; $h++): ?><div class="bar" title="<?= $h ?>:00 — <?= $hourTotals[$h] ?>"><span style="height:<?= max(2, $hourTotals[$h] / $hourMax * 100) ?>%"></span><?= $h ?></div><?php endfor; ?></div>
<div class="scroll"><table class="tbl heat"><thead><tr><th>Площадка</th><?php for ($h = $hFrom; $h <= $hTo; $h++): ?><th><?= $h ?></th><?php endfor; ?></tr></thead><tbody>
<?php foreach ($heat as $r): ?><tr><td><?= e($r['name']) ?></td>
<?php for ($h = $hFrom; $h <= $hTo; $h++): $n = $r['h'][$h] ?? 0; $i = $heatMax ? $n / $heatMax : 0; ?><td class="heat__cell" style="--i:<?= round($i, 2) ?>"<?= $i > 0.55 ? ' data-dark="1"' : '' ?>><?= $n ?: '' ?></td><?php endfor; ?></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?></div>
<?php require '../includes/footer.php'; ?>
