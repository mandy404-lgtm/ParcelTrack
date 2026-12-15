-- =====================================================================
-- ParcelTrack - Module 3 (Delivery Update and Admin Dashboard)
-- Run once in phpMyAdmin:  parceltrack_db  ->  SQL tab  ->  paste  ->  Go
-- Safe to run more than once.
-- =====================================================================

USE parceltrack_db;

-- 1. New table: one proof-of-delivery photo per parcel.
--    Only the random file name is stored. The photo itself is kept in a
--    folder OUTSIDE htdocs (see proof_upload_dir in database.local.php).
CREATE TABLE IF NOT EXISTS delivery_proofs (
    proof_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    parcel_id    INT           NOT NULL,
    rider_id     INT           NOT NULL,
    stored_name  VARCHAR(40)   NOT NULL,           -- e.g. 3f9a...c1.jpg (random)
    mime_type    VARCHAR(20)   NOT NULL,           -- image/jpeg or image/png
    file_size    INT UNSIGNED  NOT NULL,
    sha256       CHAR(64)      NOT NULL,           -- integrity check of the stored file
    uploaded_at  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (proof_id),
    UNIQUE KEY uq_proof_parcel (parcel_id),        -- "one photo per parcel"
    UNIQUE KEY uq_proof_name   (stored_name),
    KEY idx_proof_rider (rider_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Indexes that make the rider list and the dashboard fast.
--    (If MySQL says "Duplicate key name", the index already exists - ignore it.)
CREATE INDEX idx_parcels_status      ON parcels (current_status);
CREATE INDEX idx_assign_rider_active ON parcel_assignments (rider_id, ended_at);
CREATE INDEX idx_assign_parcel_active ON parcel_assignments (parcel_id, ended_at);

-- 3. OPTIONAL foreign keys. Run these only if your parcels.parcel_id and
--    users.user_id are plain INT. If they are INT UNSIGNED, first change
--    parcel_id / rider_id above to INT UNSIGNED (they must match exactly).
-- ALTER TABLE delivery_proofs
--     ADD CONSTRAINT fk_proof_parcel FOREIGN KEY (parcel_id) REFERENCES parcels(parcel_id),
--     ADD CONSTRAINT fk_proof_rider  FOREIGN KEY (rider_id)  REFERENCES users(user_id);

-- 4. Checks - run these and look at the results:
--    a) current_status must allow all five statuses
SHOW COLUMNS FROM parcels LIKE 'current_status';
--    b) parcel_assignments must have parcel_id, rider_id, assigned_at, ended_at
DESCRIBE parcel_assignments;
--    c) parcel_status_history must have parcel_id, status, changed_by_user_id, changed_at
DESCRIBE parcel_status_history;
