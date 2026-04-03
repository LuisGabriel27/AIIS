USE agape_guardian_portal;

CREATE TABLE IF NOT EXISTS admins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('superadmin','admin') DEFAULT 'admin',
  status ENUM('active','inactive') DEFAULT 'active',
  avatar_url VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS teachers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  phone VARCHAR(20),
  subject VARCHAR(100),
  grade_assigned VARCHAR(10),
  section VARCHAR(10),
  status ENUM('active','inactive') DEFAULT 'active',
  avatar_url VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS calendar_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  event_date DATE NOT NULL,
  end_date DATE,
  category ENUM('academic','feeding','holiday','exam') NOT NULL,
  description TEXT,
  participants VARCHAR(255),
  location VARCHAR(150),
  created_by INT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES admins(id)
);

CREATE TABLE IF NOT EXISTS school_settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(100) UNIQUE NOT NULL,
  setting_value TEXT,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

SET @students_adviser_column := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'adviser_teacher_id'
);
SET @students_status_column := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'enrollment_status'
);
SET @attendance_marked_by_column := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'marked_by'
);

SET @alter_students_adviser := IF(@students_adviser_column = 0, 'ALTER TABLE students ADD COLUMN adviser_teacher_id INT NULL AFTER avatar_url', 'SELECT 1');
PREPARE stmt FROM @alter_students_adviser;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @alter_students_status := IF(@students_status_column = 0, "ALTER TABLE students ADD COLUMN enrollment_status ENUM('active','probationary','waitlisted','inactive') DEFAULT 'active' AFTER adviser_teacher_id", 'SELECT 1');
PREPARE stmt FROM @alter_students_status;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @alter_attendance_marked_by := IF(@attendance_marked_by_column = 0, 'ALTER TABLE attendance ADD COLUMN marked_by VARCHAR(100) NULL AFTER status', 'SELECT 1');
PREPARE stmt FROM @alter_attendance_marked_by;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

INSERT INTO admins (id, first_name, last_name, email, password, role, status, avatar_url) VALUES
(1, 'Angela', 'Dela Cruz', 'admin@agape.edu', '$2y$10$3pwOxXnO3hwS7Q9jvU5.Seht2OZk/h2o4hY1QKgZJysbhU7XiKKgW', 'superadmin', 'active', NULL),
(2, 'Martin', 'Garcia', 'principal@agape.edu', '$2y$10$Z5K9Y38cxXuT2INVa6uFD.zxyCa5L3mEtG4uD.2GoDHIF2FSz3cwy', 'admin', 'active', NULL)
ON DUPLICATE KEY UPDATE
  first_name = VALUES(first_name),
  last_name = VALUES(last_name),
  password = VALUES(password),
  role = VALUES(role),
  status = VALUES(status);

INSERT INTO teachers (id, first_name, last_name, email, password, phone, subject, grade_assigned, section, status, avatar_url) VALUES
(1, 'Elena', 'Morales', 'elena.morales@agape.edu', '$2y$10$cgPOv6HrNdz35qbRvN8pgeSJd/mPEJNGgexbxq909MscqkpINk4su', '09170000001', 'Mathematics', 'Grade 3', 'Rose', 'active', NULL),
(2, 'Jonas', 'Rivera', 'jonas.rivera@agape.edu', '$2y$10$cgPOv6HrNdz35qbRvN8pgeSJd/mPEJNGgexbxq909MscqkpINk4su', '09170000002', 'Science', 'Grade 4', 'Jade', 'active', NULL),
(3, 'Camille', 'Lopez', 'camille.lopez@agape.edu', '$2y$10$cgPOv6HrNdz35qbRvN8pgeSJd/mPEJNGgexbxq909MscqkpINk4su', '09170000003', 'English', 'Grade 5', 'Pearl', 'active', NULL),
(4, 'Harold', 'Tan', 'harold.tan@agape.edu', '$2y$10$cgPOv6HrNdz35qbRvN8pgeSJd/mPEJNGgexbxq909MscqkpINk4su', '09170000004', 'Araling Panlipunan', 'Grade 6', 'Emerald', 'active', NULL),
(5, 'Paula', 'Lim', 'paula.lim@agape.edu', '$2y$10$cgPOv6HrNdz35qbRvN8pgeSJd/mPEJNGgexbxq909MscqkpINk4su', '09170000005', 'MAPEH', 'Grade 7', 'Ruby', 'inactive', NULL)
ON DUPLICATE KEY UPDATE
  first_name = VALUES(first_name),
  last_name = VALUES(last_name),
  password = VALUES(password),
  phone = VALUES(phone),
  subject = VALUES(subject),
  grade_assigned = VALUES(grade_assigned),
  section = VALUES(section),
  status = VALUES(status);

UPDATE students
SET adviser_teacher_id = CASE id
  WHEN 1 THEN 4
  WHEN 2 THEN 1
  ELSE adviser_teacher_id
END,
enrollment_status = CASE id
  WHEN 1 THEN 'active'
  WHEN 2 THEN 'active'
  ELSE COALESCE(enrollment_status, 'active')
END;

UPDATE attendance
SET marked_by = 'Angela Dela Cruz'
WHERE marked_by IS NULL;

INSERT INTO calendar_events (title, event_date, end_date, category, description, participants, location, created_by) VALUES
('Faculty Planning Day', '2026-04-02', NULL, 'academic', 'Quarterly faculty alignment and classroom planning.', 'Teachers and Staff', 'Conference Hall', 1),
('School Feeding Program', '2026-04-08', NULL, 'feeding', 'Nutrition support activity for Grades 1 to 3.', 'Grades 1-3', 'Covered Court', 1),
('Midterm Examinations', '2026-04-15', '2026-04-17', 'exam', 'Midterm assessments across all grade levels.', 'All Students', 'Main Campus', 2),
('Araw ng Kagitingan', '2026-04-09', NULL, 'holiday', 'Regular holiday with no classes.', 'School Community', 'Campus Closed', 2),
('Recognition Practice', '2026-04-24', NULL, 'academic', 'Practice for academic recognition ceremony.', 'Selected Students', 'Auditorium', 1);

INSERT INTO school_settings (setting_key, setting_value) VALUES
('school_name', 'AGAPE Academy'),
('school_address', '123 Mabini Street, Quezon City'),
('school_contact_email', 'info@agape.edu'),
('school_phone', '02-8123-4567'),
('current_academic_year', '2026-2027'),
('absence_email_alerts', '1'),
('payment_reminders', '1'),
('sync_alerts', '0')
ON DUPLICATE KEY UPDATE
  setting_value = VALUES(setting_value);
