
USE health_records_db;

-- Document verification table

CREATE TABLE IF NOT EXISTS blockchain_documents (
    id INT NOT NULL AUTO_INCREMENT,
    patient_id INT DEFAULT NULL,
    document_name VARCHAR(150) NOT NULL,
    document_hash CHAR(64) NOT NULL,
    chain_hash CHAR(64) NOT NULL,
    registered_by VARCHAR(100) NOT NULL,
    registered_at TIMESTAMP NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    expires_at DATETIME DEFAULT NULL,

    status ENUM('Valid', 'Expired', 'Revoked')
        NOT NULL DEFAULT 'Valid',

    revoked_at TIMESTAMP NULL DEFAULT NULL,
    revoked_by VARCHAR(100) DEFAULT NULL,
    revoke_reason VARCHAR(255) DEFAULT NULL,

    PRIMARY KEY (id),

    UNIQUE KEY uq_document_hash (document_hash),

    INDEX idx_document_patient (patient_id),

    INDEX idx_document_status (status),

    CONSTRAINT fk_blockchain_patient
        FOREIGN KEY (patient_id)
        REFERENCES patients(id)
        ON DELETE SET NULL

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;


-- Document activity audit table

CREATE TABLE IF NOT EXISTS audit_logs (
    id INT NOT NULL AUTO_INCREMENT,
    actor_id INT DEFAULT NULL,
    actor_name VARCHAR(100) NOT NULL,
    actor_role VARCHAR(50) NOT NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id INT DEFAULT NULL,
    details TEXT DEFAULT NULL,
    occurred_at DATETIME NOT NULL
        DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),

    INDEX idx_audit_actor (actor_id),

    INDEX idx_audit_entity (entity_type, entity_id),

    INDEX idx_audit_timestamp (occurred_at)

) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_general_ci;
