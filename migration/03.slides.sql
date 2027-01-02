CREATE TABLE IF NOT EXISTS slides_grants (
    digest CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    event_id INT UNSIGNED NOT NULL,
    client VARCHAR(8) NOT NULL,
    challenge CHAR(43) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    expires_at INT UNSIGNED NOT NULL,
    KEY expiry (expires_at)
) ENGINE=MyISAM DEFAULT CHARSET=utf8;
