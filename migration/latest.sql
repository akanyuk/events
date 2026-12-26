ALTER TABLE `competitions`
    ADD COLUMN `show_authors` TINYINT(1) NOT NULL DEFAULT 0 AFTER `voting_to`;
