-- from v2.11.0
-- Telegram notifications outbox
ALTER TABLE `competitions` ADD COLUMN `reception_announce` TEXT NULL AFTER `announcement`;

UPDATE `settings` SET
`attributes` = 'meta_description.desc = SEO: meta_description\r\nmeta_description.type=str\r\n\r\nmeta_keywords.desc = SEO: meta_keywords\r\nmeta_keywords.type=str\r\n\r\nemail_from.desc = e-mail in notifies\r\nemail_from.type=str\r\n\r\nemail_from_name.desc = Sender name in notifies\r\nemail_from_name.type=str\r\n\r\nfooter.desc = Footer content (HTML)\r\nfooter.type = textarea\r\n\r\ndisable_activities.desc = Disable recording of activities\r\ndisable_activities.type = bool\r\n\r\n53c_competition_id.desc = 53c competition ID\r\n53c_competition_id.type = int'
WHERE `id` = '1';
CREATE TABLE IF NOT EXISTS `telegram_posts` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `event_id` int unsigned NOT NULL DEFAULT '0',
  `competition_id` int unsigned DEFAULT NULL,
  `kind` varchar(20) NOT NULL DEFAULT '',
  `dedup_key` varchar(191) DEFAULT NULL,
  `status` varchar(16) NOT NULL DEFAULT 'pending',
  `chat_id` varchar(64) DEFAULT NULL,
  `method` varchar(32) DEFAULT NULL,
  `params` text,
  `scheduled_at` int unsigned NOT NULL DEFAULT '0',
  `expires_at` int unsigned NOT NULL DEFAULT '0',
  `attempts` int unsigned NOT NULL DEFAULT '0',
  `next_attempt_at` int unsigned NOT NULL DEFAULT '0',
  `claimed_until` int unsigned NOT NULL DEFAULT '0',
  `message_id` bigint unsigned DEFAULT NULL,
  `error` text,
  `created_at` int unsigned NOT NULL DEFAULT '0',
  `sent_at` int unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dedup_key` (`dedup_key`),
  KEY `status_next` (`status`,`next_attempt_at`),
  KEY `event_kind` (`event_id`,`kind`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

CREATE TABLE IF NOT EXISTS `telegram_state` (
  `name` varchar(64) NOT NULL,
  `value` text,
  PRIMARY KEY (`name`)
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3;

INSERT IGNORE INTO `telegram_state` (`name`, `value`) VALUES ('baseline_at', UNIX_TIMESTAMP());

INSERT INTO `settings` (`is_admin`, `name`, `varname`, `attributes`, `values`, `edited`, `edited_by`, `edited_username`, `edited_ip`)
SELECT 1, 'Telegram channels', 'telegram_channels', 'group.desc = Event alias group\r\ngroup.type = str\r\n\r\nchat_id.desc = Telegram chat id (-100... or @channel)\r\nchat_id.type = str', 'YTowOnto=', UNIX_TIMESTAMP(), 1, 'admin', NULL
WHERE NOT EXISTS (SELECT 1 FROM `settings` WHERE `varname`='telegram_channels');
