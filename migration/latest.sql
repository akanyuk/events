INSERT INTO `permissions` (`role`, `module`, `action`, `description`)
VALUES ('dm-10.advanced-org', 'users', 'admin', 'Advanced organizator: users list');

INSERT INTO `permissions` (`role`, `module`, `action`, `description`)
VALUES ('dm-10.advanced-org', 'view_logs', 'admin', 'Advanced organizator: view logs');

UPDATE `permissions`
SET `role` = CASE
    WHEN `role` LIKE 'dm-100.%' THEN SUBSTRING(`role`, CHAR_LENGTH('dm-100.') + 1)
    WHEN `role` LIKE 'dm-10.advanced-%' THEN SUBSTRING(`role`, CHAR_LENGTH('dm-10.advanced-') +
1)
END
WHERE `role` LIKE 'dm-100.%' OR `role` LIKE 'dm-10.advanced-%';

UPDATE `users_role`
SET `role` = CASE
    WHEN `role` LIKE 'dm-100.%' THEN SUBSTRING(`role`, CHAR_LENGTH('dm-100.') + 1)
    WHEN `role` LIKE 'dm-10.advanced-%' THEN SUBSTRING(`role`, CHAR_LENGTH('dm-10.advanced-') +
1)
END
WHERE `role` LIKE 'dm-100.%' OR `role` LIKE 'dm-10.advanced-%';
