-- GreenScore evidence upload and admin verification
CREATE TABLE IF NOT EXISTS assessment_evidence (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  result_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  category_key VARCHAR(80) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(100) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(1000) DEFAULT NULL,
  reviewed_by INT UNSIGNED DEFAULT NULL,
  reviewed_at DATETIME DEFAULT NULL,
  uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_evidence_user (user_id, uploaded_at),
  KEY idx_evidence_status (status, uploaded_at),
  KEY idx_evidence_result_category (result_id, category_key),
  CONSTRAINT fk_evidence_result FOREIGN KEY (result_id) REFERENCES green_calculator_results(id) ON DELETE CASCADE,
  CONSTRAINT fk_evidence_user FOREIGN KEY (user_id) REFERENCES new_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_evidence_category FOREIGN KEY (category_key) REFERENCES assessment_category_config(category_key),
  CONSTRAINT fk_evidence_reviewer FOREIGN KEY (reviewed_by) REFERENCES new_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
