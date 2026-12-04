USE health_records_db;

CREATE TABLE IF NOT EXISTS medical_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    patient_id INT NOT NULL,
    doctor_user_id INT NULL,
    title VARCHAR(150) NOT NULL,
    media_type VARCHAR(80) NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    digest CHAR(64) NOT NULL,
    source_type ENUM('lab','certificate') NULL,
    source_id INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    anchored_at DATETIME NULL,
    transaction_hash VARCHAR(66) NULL,
    UNIQUE KEY uq_document_source (source_type, source_id),
    FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
    FOREIGN KEY (doctor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medical_document_viewers (
    document_id INT NOT NULL,
    user_id INT NOT NULL,
    PRIMARY KEY (document_id, user_id),
    FOREIGN KEY (document_id) REFERENCES medical_documents(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The current base dump omits ID generation on the clinical activity log.
-- Preserve existing log rows and skip installations which already generate IDs.
SET @activity_fix = (SELECT IF(EXTRA LIKE '%auto_increment%', 'SELECT 1',
    CONCAT('ALTER TABLE activity_logs ', IF(EXISTS (
        SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'activity_logs' AND COLUMN_NAME = 'id' AND SEQ_IN_INDEX = 1),
        '', 'ADD INDEX idx_activity_id (id), '), 'MODIFY id INT NOT NULL AUTO_INCREMENT'))
    FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'activity_logs' AND COLUMN_NAME = 'id');
PREPARE activity_upgrade FROM @activity_fix;
EXECUTE activity_upgrade;
DEALLOCATE PREPARE activity_upgrade;
