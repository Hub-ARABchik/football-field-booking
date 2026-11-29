<?php
// Устанавливает язык интерфейса и возвращает на прежнюю страницу.
$set = isset($_GET['set']) ? $_GET['set'] : '';
if ($set === 'ru' || $set === 'tg') {
    setcookie('lang', $set, array('expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax'));
}
$back = isset($_GET['back']) ? (string)$_GET['back'] : '/';
// Только локальный путь: без схемы, без «//» и без переводов строк.
if ($back === '' || $back[0] !== '/' || strpos($back, '//') === 0 || preg_match('/[\r\n\\\\]/', $back)) $back = '/';
header('Location: ' . $back);
exit;
