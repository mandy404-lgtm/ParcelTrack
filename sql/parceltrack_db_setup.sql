-- =====================================================================
-- ParcelTrack - full database setup (rebuilt from the group's PHP code)
-- Creates parceltrack_db with the 8 group tables + Module 3's
-- delivery_proofs table, and the anonymisation procedure that
-- scripts/anonymise.php calls.
--
-- phpMyAdmin -> Import -> choose this file -> Go
-- (No need to create the database first; this file does it.)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS parceltrack_db
    CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

USE parceltrack_db;

-- ---------------------------------------------------------------------
-- 1. users  (Module 1)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    user_id               INT          NOT NULL AUTO_INCREMENT,
    full_name             VARCHAR(100) NOT NULL,
    phone                 VARCHAR(11)  NOT NULL,
    email                 VARCHAR(254) NOT NULL,
    password_hash         VARCHAR(255) NOT NULL,
    role                  ENUM('Seller','Rider','Admin') NOT NULL,
    account_status        ENUM('Active','Disabled') NOT NULL DEFAULT 'Active',
    failed_login_attempts INT          NOT NULL DEFAULT 0,
    locked_until          DATETIME     NULL DEFAULT NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role_status (role, account_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 2. password_resets  (Module 1) - token stored only as SHA-256 hash
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_resets (
    reset_id    INT      NOT NULL AUTO_INCREMENT,
    user_id     INT      NOT NULL,
    token_hash  CHAR(64) NOT NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL DEFAULT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reset_id),
    UNIQUE KEY uq_reset_token (token_hash),
    KEY idx_reset_user (user_id),
    CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 3. password_reset_requests  (Module 1) - rate limit for "forgot password"
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS password_reset_requests (
    request_id   INT      NOT NULL AUTO_INCREMENT,
    email_hash   CHAR(64) NOT NULL,
    ip_hash      CHAR(64) NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    KEY idx_prr_email (email_hash, requested_at),
    KEY idx_prr_ip (ip_hash, requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 4. parcels  (Module 2)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS parcels (
    parcel_id                   INT           NOT NULL AUTO_INCREMENT,
    tracking_number             CHAR(14)      NOT NULL,
    seller_id                   INT           NOT NULL,
    recipient_name              VARCHAR(100)  NOT NULL,
    recipient_phone             VARCHAR(11)   NOT NULL,
    delivery_address            VARCHAR(255)  NOT NULL,
    weight_kg                   DECIMAL(5,2)  NOT NULL,
    current_status              ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed')
                                              NOT NULL DEFAULT 'Registered',
    created_at                  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    personal_data_anonymised_at DATETIME      NULL DEFAULT NULL,
    PRIMARY KEY (parcel_id),
    UNIQUE KEY uq_parcels_tracking (tracking_number),
    KEY idx_parcels_seller (seller_id, created_at),
    KEY idx_parcels_status (current_status),
    CONSTRAINT fk_parcels_seller FOREIGN KEY (seller_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 5. parcel_status_history  (Modules 2 + 3) - who changed what, when
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS parcel_status_history (
    history_id         INT      NOT NULL AUTO_INCREMENT,
    parcel_id          INT      NOT NULL,
    status             ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed') NOT NULL,
    changed_by_user_id INT      NOT NULL,
    changed_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_history_parcel (parcel_id, changed_at),
    KEY idx_history_changed (changed_at),
    CONSTRAINT fk_history_parcel FOREIGN KEY (parcel_id) REFERENCES parcels(parcel_id),
    CONSTRAINT fk_history_user   FOREIGN KEY (changed_by_user_id) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 6. parcel_assignments  (Module 3) - ended_at IS NULL = current rider
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS parcel_assignments (
    assignment_id INT      NOT NULL AUTO_INCREMENT,
    parcel_id     INT      NOT NULL,
    rider_id      INT      NOT NULL,
    assigned_by   INT      NOT NULL,
    assigned_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ended_at      DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (assignment_id),
    KEY idx_assign_rider_active (rider_id, ended_at),
    KEY idx_assign_parcel_active (parcel_id, ended_at),
    CONSTRAINT fk_assign_parcel FOREIGN KEY (parcel_id)   REFERENCES parcels(parcel_id),
    CONSTRAINT fk_assign_rider  FOREIGN KEY (rider_id)    REFERENCES users(user_id),
    CONSTRAINT fk_assign_admin  FOREIGN KEY (assigned_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 7. audit_logs  (all modules) - no passwords, no addresses
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
    log_id      INT          NOT NULL AUTO_INCREMENT,
    user_id     INT          NULL DEFAULT NULL,
    event_type  VARCHAR(40)  NOT NULL,
    target_type VARCHAR(20)  NULL DEFAULT NULL,
    target_id   INT          NULL DEFAULT NULL,
    ip_hash     CHAR(64)     NOT NULL,
    description VARCHAR(255) NOT NULL DEFAULT '',
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_audit_event (event_type, created_at),
    KEY idx_audit_user (user_id),
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 8. tracking_rate_limit  (Module 2) - public tracking lookups per IP
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tracking_rate_limit (
    ip_hash           CHAR(64) NOT NULL,
    lookup_count      INT      NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    blocked_until     DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (ip_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 9. delivery_proofs  (Module 3) - one proof photo per parcel.
--    Only the random file name is stored; the photo is outside htdocs.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS delivery_proofs (
    proof_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    parcel_id    INT          NOT NULL,
    rider_id     INT          NOT NULL,
    stored_name  VARCHAR(40)  NOT NULL,
    mime_type    VARCHAR(20)  NOT NULL,
    file_size    INT UNSIGNED NOT NULL,
    sha256       CHAR(64)     NOT NULL,
    uploaded_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (proof_id),
    UNIQUE KEY uq_proof_parcel (parcel_id),
    UNIQUE KEY uq_proof_name (stored_name),
    KEY idx_proof_rider (rider_id),
    CONSTRAINT fk_proof_parcel FOREIGN KEY (parcel_id) REFERENCES parcels(parcel_id),
    CONSTRAINT fk_proof_rider  FOREIGN KEY (rider_id)  REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- Procedure used by scripts/anonymise.php (Module 2, Policy P3):
-- anonymise recipient data 12 months after the parcel was completed.
-- ---------------------------------------------------------------------
DROP PROCEDURE IF EXISTS anonymise_old_parcel_data;

DELIMITER $$
CREATE PROCEDURE anonymise_old_parcel_data()
BEGIN
    UPDATE parcels p
    SET p.recipient_name   = '[ANONYMISED]',
        p.recipient_phone  = '0000000000',
        p.delivery_address = '[ANONYMISED]',
        p.personal_data_anonymised_at = NOW()
    WHERE p.current_status IN ('Delivered', 'Failed')
      AND p.personal_data_anonymised_at IS NULL
      AND (SELECT MAX(h.changed_at)
             FROM parcel_status_history h
            WHERE h.parcel_id = p.parcel_id) < DATE_SUB(NOW(), INTERVAL 12 MONTH);
END$$
DELIMITER ;
