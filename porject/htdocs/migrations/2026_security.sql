-- Необязательно: сайт создаёт эти таблицы сам. Скрипт нужен, если у пользователя БД нет права CREATE.
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `rate_key` varchar(80) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `ts` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_key_ts` (`rate_key`,`ts`),
  KEY `idx_ip_ts` (`ip`,`ts`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_ts` int(11) NOT NULL,
  `used_ts` int(11) DEFAULT NULL,
  `created_ts` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
