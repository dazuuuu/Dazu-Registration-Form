-- Secretary and Superadmin staff ID cards: the same idea as Tutor IDs (migrations 068/080/081/082), reusing the
-- same existing profile photo (idc_student_photo_file) and the same card design/renderer (helpers/id_card_pdf.php).
-- ADD ONLY: nothing about tutors or students changes, and every existing secretaries row keeps working as today
-- (id_status defaults to 'not_created', so nothing is "generated" until someone actually opens the ID page).
ALTER TABLE secretaries ADD COLUMN display_name VARCHAR(150) NULL;
ALTER TABLE secretaries ADD COLUMN display_role VARCHAR(120) NULL;
ALTER TABLE secretaries ADD COLUMN card_email VARCHAR(190) NULL;
ALTER TABLE secretaries ADD COLUMN signature_path VARCHAR(255) NULL;
ALTER TABLE secretaries ADD COLUMN signature_status ENUM('none','ok','needs_update','requested') NOT NULL DEFAULT 'none';
ALTER TABLE secretaries ADD COLUMN id_status ENUM('not_created','preview_ready','sent_to_print','printed') NOT NULL DEFAULT 'not_created';
ALTER TABLE secretaries ADD COLUMN edited_by_person TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE secretaries ADD COLUMN request_note VARCHAR(255) NULL;
ALTER TABLE secretaries ADD COLUMN id_qr_hash VARCHAR(64) NULL;
ALTER TABLE secretaries ADD COLUMN valid_until SMALLINT NULL;
ALTER TABLE secretaries ADD UNIQUE KEY uq_secretaries_id_hash (id_qr_hash);

-- Superadmin has no table of its own today (role_id = 1 on `users`), so this is the first place a superadmin's
-- own staff-ID details (and, for this first one, Ngigi Mwangi's) are stored.
CREATE TABLE IF NOT EXISTS superadmin_staff_ids (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    staff_no VARCHAR(30) NULL,
    display_name VARCHAR(150) NULL,
    display_role VARCHAR(120) NULL DEFAULT 'Director',
    card_email VARCHAR(190) NULL,
    signature_path VARCHAR(255) NULL,
    signature_status ENUM('none','ok','needs_update','requested') NOT NULL DEFAULT 'none',
    id_status ENUM('not_created','preview_ready','sent_to_print','printed') NOT NULL DEFAULT 'not_created',
    edited_by_person TINYINT(1) NOT NULL DEFAULT 0,
    request_note VARCHAR(255) NULL,
    id_qr_hash VARCHAR(64) NULL,
    valid_until SMALLINT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL,
    UNIQUE KEY uq_said_user (user_id),
    UNIQUE KEY uq_said_hash (id_qr_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed the one real director record the office asked for by name: Ngigi Mwangi, "Director & Founder", DTI/DIR/001.
-- Only runs if that row does not already exist (matched by staff_no), and only for the first/oldest superadmin
-- account found — admin can edit every detail afterwards from Admin -> Tutor IDs.
INSERT INTO superadmin_staff_ids (user_id, staff_no, display_name, display_role, valid_until)
SELECT u.id, 'DTI/DIR/001', 'Ngigi Mwangi', 'Director & Founder', YEAR(CURDATE()) + 1
FROM users u WHERE u.role_id = 1
  AND NOT EXISTS (SELECT 1 FROM superadmin_staff_ids WHERE staff_no = 'DTI/DIR/001')
ORDER BY u.id ASC LIMIT 1;
