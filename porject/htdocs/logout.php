<?php

require_once 'config.php';

// Выход разрешён только через POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Метод запроса не разрешён.');
}

// Проверка CSRF-токена
csrf_check();

// Очистка данных пользователя
$_SESSION = [];

// Уничтожение старой сессии
session_destroy();

// Создание новой сессии для flash-сообщения
session_start();
session_regenerate_id(true);

flash('ok', 'Шумо аз низом баромадед.');

go('/index.php');