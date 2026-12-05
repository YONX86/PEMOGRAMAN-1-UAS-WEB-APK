-- GJS TMS - Review-only migration
-- Run only after backup and approval for the target database.
-- This file intentionally contains no DROP TABLE or TRUNCATE.

CREATE TABLE IF NOT EXISTS gjs_live_training_catalog (
 id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
 code VARCHAR(64) NOT NULL,
 name VARCHAR(190) NOT NULL,
 category VARCHAR(120) NOT NULL,
 description TEXT NULL,
 goal TEXT NULL,
 duration_minutes INT UNSIGNED NULL,
 photo_key VARCHAR(190) NULL,
 owner_name VARCHAR(190) NULL,
 status ENUM('active','draft','archived') NOT NULL DEFAULT 'draft',
 sort_order INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_catalog_code(code),
 INDEX ix_catalog_status(status),
 INDEX ix_catalog_category(category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_training_modules (
 id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
 program_id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 step_no INT UNSIGNED NOT NULL,
 title VARCHAR(190) NOT NULL,
 learning_goal TEXT NULL,
 duration_minutes INT UNSIGNED NULL,
 content TEXT NULL,
 steps_json LONGTEXT NULL,
 outcomes_json LONGTEXT NULL,
 photo_key VARCHAR(190) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_module_program_step(program_id,step_no),
 CONSTRAINT fk_catalog_module_program FOREIGN KEY(program_id) REFERENCES gjs_live_training_catalog(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_timer_runs (
 session_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
 target_seconds INT UNSIGNED NULL,
 started_at DATETIME NULL,
 finished_at DATETIME NULL,
 duration_seconds INT UNSIGNED NULL,
 status ENUM('running','finished','reset','cancelled') NOT NULL DEFAULT 'running',
 started_by INT UNSIGNED NULL,
 finished_by INT UNSIGNED NULL,
 reset_reason VARCHAR(4000) NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_timer_session FOREIGN KEY(session_id) REFERENCES gjs_live_training_sessions(id) ON DELETE CASCADE,
 CONSTRAINT fk_timer_started_by FOREIGN KEY(started_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL,
 CONSTRAINT fk_timer_finished_by FOREIGN KEY(finished_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL,
 INDEX ix_timer_status(status),
 INDEX ix_timer_started(started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_timer_audit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 session_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 action ENUM('start','finish','reset','sync') NOT NULL,
 actor_id INT UNSIGNED NULL,
 acted_at DATETIME NOT NULL,
 reason VARCHAR(4000) NULL,
 payload LONGTEXT NULL,
 INDEX ix_timer_audit_session(session_id),
 CONSTRAINT fk_timer_audit_session FOREIGN KEY(session_id) REFERENCES gjs_live_training_sessions(id) ON DELETE CASCADE,
 CONSTRAINT fk_timer_audit_actor FOREIGN KEY(actor_id) REFERENCES gjs_live_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_posttest_questions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 program_id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
 material VARCHAR(255) NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 question TEXT NOT NULL,
 options_json LONGTEXT NOT NULL,
 correct_option VARCHAR(20) NOT NULL,
 weight DECIMAL(8,2) UNSIGNED NOT NULL DEFAULT 1,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX ix_posttest_material(material),
 INDEX ix_posttest_program(program_id),
 CONSTRAINT fk_posttest_creator FOREIGN KEY(created_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_posttest_attempts (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 session_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 personnel_id VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 version INT UNSIGNED NOT NULL,
 started_at DATETIME NOT NULL,
 submitted_at DATETIME NULL,
 due_at DATETIME NULL,
 score DECIMAL(8,2) NULL,
 max_score DECIMAL(8,2) NULL,
 status ENUM('started','submitted','verified','invalid') NOT NULL DEFAULT 'started',
 answers_json LONGTEXT NULL,
 verified_by INT UNSIGNED NULL,
 verified_at DATETIME NULL,
 verification_note VARCHAR(4000) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_posttest_attempt(session_id,personnel_id),
 CONSTRAINT fk_posttest_session FOREIGN KEY(session_id) REFERENCES gjs_live_training_sessions(id) ON DELETE CASCADE,
 CONSTRAINT fk_posttest_person FOREIGN KEY(personnel_id) REFERENCES gjs_live_personnel(id),
 CONSTRAINT fk_posttest_verifier FOREIGN KEY(verified_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_certificate_templates (
 id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL PRIMARY KEY,
 name VARCHAR(190) NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
 layout_json LONGTEXT NULL,
 field_config_json LONGTEXT NULL,
 signatory_name VARCHAR(190) NULL,
 signatory_title VARCHAR(190) NULL,
 created_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_certificate_template_version(name,version),
 INDEX ix_certificate_template_status(status),
 CONSTRAINT fk_certificate_template_creator FOREIGN KEY(created_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gjs_live_certificates (
 id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
 number VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 session_id VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 personnel_id VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
 template_id VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
 template_version INT UNSIGNED NULL,
 participant_name_snapshot VARCHAR(190) NOT NULL,
 unit_snapshot VARCHAR(190) NULL,
 material_snapshot VARCHAR(255) NOT NULL,
 trainer_snapshot VARCHAR(190) NULL,
 signatory_snapshot VARCHAR(190) NULL,
 training_date DATE NOT NULL,
 duration_seconds INT UNSIGNED NULL,
 issued_at DATETIME NOT NULL,
 issued_by INT UNSIGNED NULL,
 status ENUM('issued','revoked') NOT NULL DEFAULT 'issued',
 revoked_at DATETIME NULL,
 revoked_by INT UNSIGNED NULL,
 revoke_reason VARCHAR(4000) NULL,
 token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 pdf_key VARCHAR(190) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_certificate_number(number),
 UNIQUE KEY uq_certificate_token(token_hash),
 UNIQUE KEY uq_certificate_session_person(session_id,personnel_id),
 INDEX ix_certificate_status(status),
 INDEX ix_certificate_issued(issued_at),
 CONSTRAINT fk_certificate_session FOREIGN KEY(session_id) REFERENCES gjs_live_training_sessions(id),
 CONSTRAINT fk_certificate_person FOREIGN KEY(personnel_id) REFERENCES gjs_live_personnel(id),
 CONSTRAINT fk_certificate_template FOREIGN KEY(template_id) REFERENCES gjs_live_certificate_templates(id),
 CONSTRAINT fk_certificate_issuer FOREIGN KEY(issued_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL,
 CONSTRAINT fk_certificate_revoker FOREIGN KEY(revoked_by) REFERENCES gjs_live_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
