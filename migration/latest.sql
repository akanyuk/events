-- WebM support for work demo videos (works_video.extension).
-- Apply before deploying the code that reads this column.
SET @video_extension_exists := (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'works_video' AND COLUMN_NAME = 'extension'
);
SET @video_extension_sql := IF(
    @video_extension_exists = 0,
    "ALTER TABLE `works_video` ADD COLUMN `extension` char(4) NOT NULL DEFAULT 'mp4' AFTER `created_at`",
    'SELECT 1'
);
PREPARE video_extension_stmt FROM @video_extension_sql;
EXECUTE video_extension_stmt;
DEALLOCATE PREPARE video_extension_stmt;
