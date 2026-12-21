-- Apply after the role rename in latest.sql (admin, org).
CREATE TABLE IF NOT EXISTS `works_video` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `work_id` int unsigned NOT NULL,
  `user_id` int unsigned NOT NULL,
  `storage_key` char(32) CHARACTER SET ascii NOT NULL,
  `filename` varchar(255) NOT NULL,
  `title` varchar(100) NOT NULL DEFAULT '',
  `filesize` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `storage_key` (`storage_key`),
  KEY `work_id` (`work_id`, `id`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

INSERT IGNORE INTO `permissions` (`role`, `module`, `action`, `description`) VALUES
('admin', 'monitoring', 'admin', 'Monitoring: view all videos and Telegram posts'),
('admin', 'monitoring', 'delete', 'Monitoring: delete videos'),
('org', 'monitoring', 'admin', 'Monitoring: view all videos and Telegram posts');
