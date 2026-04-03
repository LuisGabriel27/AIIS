CREATE DATABASE IF NOT EXISTS agape_guardian_portal
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE agape_guardian_portal;

DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS enrollment_fees;
DROP TABLE IF EXISTS students;
DROP TABLE IF EXISTS guardians;

CREATE TABLE guardians (
  id INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  phone VARCHAR(20),
  address TEXT,
  relationship VARCHAR(20),
  remember_token VARCHAR(64),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  guardian_id INT,
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  student_code VARCHAR(20) UNIQUE NOT NULL,
  date_of_birth DATE,
  gender VARCHAR(20),
  grade VARCHAR(10),
  section VARCHAR(10),
  academic_year VARCHAR(20),
  previous_school VARCHAR(100),
  avatar_url VARCHAR(255),
  enrolled_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (guardian_id) REFERENCES guardians(id)
);

CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  installment_label VARCHAR(50),
  amount DECIMAL(10,2),
  due_date DATE,
  payment_date DATE,
  status ENUM('paid','pending','upcoming') DEFAULT 'upcoming',
  payment_method VARCHAR(50),
  transaction_id VARCHAR(50),
  receipt_number VARCHAR(30),
  FOREIGN KEY (student_id) REFERENCES students(id)
);

CREATE TABLE attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  date DATE NOT NULL,
  status ENUM('present','absent') NOT NULL,
  FOREIGN KEY (student_id) REFERENCES students(id)
);

CREATE TABLE enrollment_fees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  total_annual_fee DECIMAL(10,2),
  payment_plan ENUM('full','2_installments','6_installments','12_installments'),
  down_payment DECIMAL(10,2),
  preferred_payment_method VARCHAR(50),
  FOREIGN KEY (student_id) REFERENCES students(id)
);

INSERT INTO guardians (id, first_name, last_name, email, password, phone, address, relationship, remember_token) VALUES
(1, 'Maria', 'Santos', 'maria.santos@example.com', '$2y$12$v.2Qlw8kjDS52LMygeXunOyFNspOTnI6QFOYlRg6ieni8tT8yBrJG', '09171234567', '123 Mabini Street, Quezon City', 'Mother', NULL),
(2, 'Robert', 'Reyes', 'robert.reyes@example.com', '$2y$12$PRgNWE7mj6hb3vSAt5mWOep/K/cAgn.4GMeUJH5j7pmraud1RH.LO', '09179876543', '45 Rizal Avenue, Pasig City', 'Father', NULL);

INSERT INTO students (id, guardian_id, first_name, last_name, student_code, date_of_birth, gender, grade, section, academic_year, previous_school, avatar_url) VALUES
(1, 1, 'Lucas', 'Santos', 'STU-2026-1024', '2014-07-18', 'Male', 'Grade 6', 'Emerald', '2026–2027', 'St. Peter Learning Center', NULL),
(2, 2, 'Isla', 'Reyes', 'STU-2026-2048', '2017-03-11', 'Female', 'Grade 3', 'Rose', '2026–2027', 'Little Scholars Academy', NULL);

INSERT INTO enrollment_fees (id, student_id, total_annual_fee, payment_plan, down_payment, preferred_payment_method) VALUES
(1, 1, 68500.00, '6_installments', 18500.00, 'Bank Transfer'),
(2, 2, 52000.00, 'full', 52000.00, 'GCash');

INSERT INTO payments (id, student_id, installment_label, amount, due_date, payment_date, status, payment_method, transaction_id, receipt_number) VALUES
(1, 1, 'Down Payment', 18500.00, '2026-01-10', '2026-01-10', 'paid', 'Bank Transfer', 'TXN-20260110-1001', 'RCP-2026-00001'),
(2, 1, 'Installment 1', 10000.00, '2026-02-05', '2026-02-05', 'paid', 'Bank Transfer', 'TXN-20260205-1002', 'RCP-2026-00002'),
(3, 1, 'Installment 2', 10000.00, '2026-03-05', NULL, 'pending', 'Bank Transfer', NULL, NULL),
(4, 1, 'Installment 3', 10000.00, '2026-04-05', NULL, 'upcoming', 'Bank Transfer', NULL, NULL),
(5, 1, 'Installment 4', 10000.00, '2026-05-05', NULL, 'upcoming', 'Bank Transfer', NULL, NULL),
(6, 1, 'Installment 5', 10000.00, '2026-06-05', NULL, 'upcoming', 'Bank Transfer', NULL, NULL),
(7, 2, 'Full Payment', 52000.00, '2026-01-08', '2026-01-08', 'paid', 'GCash', 'TXN-20260108-2001', 'RCP-2026-00003');

INSERT INTO attendance (student_id, date, status) VALUES
(1, '2026-03-30', 'present'),
(1, '2026-03-29', 'present'),
(1, '2026-03-28', 'absent'),
(1, '2026-03-27', 'present'),
(1, '2026-03-26', 'present'),
(1, '2026-03-25', 'present'),
(1, '2026-03-24', 'absent'),
(2, '2026-03-30', 'present'),
(2, '2026-03-29', 'present'),
(2, '2026-03-28', 'present'),
(2, '2026-03-27', 'present');
