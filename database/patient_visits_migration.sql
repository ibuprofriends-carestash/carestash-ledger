
CREATE TABLE IF NOT EXISTS `patient_visits` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `patient_id` int(11) NOT NULL,
    `doctor_user_id` int(11) NOT NULL,
    `doctor_name` varchar(100) NOT NULL,
    `visit_date` date NOT NULL,
    `chief_complaint` text NOT NULL,
    `diagnosis` varchar(255) NOT NULL,
    `clinical_notes` text DEFAULT NULL,
    `medications_prescribed` text DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),

    PRIMARY KEY (`id`),

    KEY `idx_pv_patient_date` (`patient_id`, `visit_date`),

    KEY `idx_pv_doctor` (`doctor_user_id`),

    CONSTRAINT `fk_pv_doctor`
        FOREIGN KEY (`doctor_user_id`)
        REFERENCES `users` (`id`)
        ON DELETE CASCADE,

    CONSTRAINT `fk_pv_patient`
        FOREIGN KEY (`patient_id`)
        REFERENCES `patients` (`id`)
        ON DELETE CASCADE

) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_general_ci;
