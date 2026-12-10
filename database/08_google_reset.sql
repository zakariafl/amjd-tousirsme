-- Étape 8 : importer UNE SEULE FOIS sur la base Docker existante.
-- La table users et ses comptes existants sont conservés.
USE amjd_tourisme;

ALTER TABLE users
  ADD COLUMN google_sub VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0,
  ADD UNIQUE KEY uq_users_google_sub (google_sub);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_password_reset_hash (token_hash),
  KEY idx_password_reset_user_date (user_id, created_at),
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_reset_rate_limits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_password_reset_ip_date (ip_hash, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
