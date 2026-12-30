-- =====================================================================
-- HireSwipe Phase 1 — Complete Database Schema (MySQL 8 / MariaDB 10.5+)
-- Covers all records required in Client Requirements Document Sections 8, 9 & 11
-- Includes reference lists + sample seed data for immediate testing.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS hireswipe
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hireswipe;

-- 1. USERS (single account can hold both employee and employer profiles)
CREATE TABLE IF NOT EXISTS users (
  id                     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  first_name             VARCHAR(60)  NOT NULL DEFAULT '',
  last_name              VARCHAR(60)  NOT NULL DEFAULT '',
  name                   VARCHAR(120) NOT NULL,
  email                  VARCHAR(255) NOT NULL,
  country_code           VARCHAR(5)   NOT NULL DEFAULT '+91',
  mobile                 VARCHAR(15)  NOT NULL,
  password_hash          VARCHAR(255) NOT NULL,
  sign_in_method         ENUM('password','google','otp') NOT NULL DEFAULT 'password',
  role                   ENUM('employee','employer') NULL,
  onboarding_status      ENUM('pending_role','pending_profile','completed') NOT NULL DEFAULT 'pending_role',
  master_notifications   TINYINT(1)   NOT NULL DEFAULT 1,
  notification_switches  JSON         NULL,
  email_verified_at      DATETIME     NULL,
  mobile_verified_at     DATETIME     NULL,
  status                 ENUM('active','blocked','deleted') NOT NULL DEFAULT 'active',
  failed_login_count     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until           DATETIME     NULL,
  last_login_at          DATETIME     NULL,
  deleted_at             DATETIME     NULL,
  created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_mobile (country_code, mobile),
  KEY idx_users_role (role)
) ENGINE=InnoDB;

-- 2. OTP VERIFICATIONS (hashed OTP, expiry, attempt limiting)
CREATE TABLE IF NOT EXISTS otp_verifications (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       BIGINT UNSIGNED NULL,
  country_code  VARCHAR(5)  NOT NULL DEFAULT '+91',
  mobile        VARCHAR(15) NOT NULL,
  purpose       ENUM('signup','login','forgot_password') NOT NULL,
  otp_hash      VARCHAR(255) NOT NULL,
  attempts      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at    DATETIME NOT NULL,
  verified_at   DATETIME NULL,
  ip_address    VARCHAR(45) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_otp_lookup (mobile, purpose, expires_at),
  CONSTRAINT fk_otp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. PASSWORD RESETS
CREATE TABLE IF NOT EXISTS password_resets (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  expires_at  DATETIME NOT NULL,
  used_at     DATETIME NULL,
  ip_address  VARCHAR(45) NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_reset_token (token_hash),
  CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. USER SESSIONS
CREATE TABLE IF NOT EXISTS user_sessions (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL,
  token_hash   CHAR(64) NOT NULL,
  login_method ENUM('password','otp','google') NOT NULL DEFAULT 'password',
  user_agent   VARCHAR(255) NULL,
  ip_address   VARCHAR(45) NULL,
  expires_at   DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_session_token (token_hash),
  CONSTRAINT fk_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. REFERENCE LIST: INDUSTRIES (Section 9.1 — 18 industries)
CREATE TABLE IF NOT EXISTS industries (
  slug        VARCHAR(40)  PRIMARY KEY,
  name        VARCHAR(120) NOT NULL,
  description VARCHAR(255) NOT NULL DEFAULT '',
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 6. REFERENCE LIST: WHAT JOB SEEKERS LOOK FOR IN A COMPANY (Section 9.3 — 19 options)
CREATE TABLE IF NOT EXISTS look_for_options (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  label       VARCHAR(100) NOT NULL UNIQUE,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 7. EMPLOYER PROFILE
CREATE TABLE IF NOT EXISTS employer (
  id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id          BIGINT UNSIGNED NOT NULL,
  company          VARCHAR(150) NOT NULL,
  contact_email    VARCHAR(255) NULL,
  contact_phone    VARCHAR(30)  NULL,
  location         VARCHAR(255) NOT NULL,
  latitude         DECIMAL(10,7) NULL,
  longitude        DECIMAL(10,7) NULL,
  industry         VARCHAR(40)  NOT NULL,
  position         VARCHAR(150) NOT NULL,
  employment_type  ENUM('full_time','part_time','internship') NOT NULL,
  salary           DECIMAL(12,2) NULL,
  salary_currency  CHAR(3) NOT NULL DEFAULT 'INR',
  job_detail       TEXT NOT NULL,
  logo_path        VARCHAR(255) NULL,
  deleted_at       DATETIME NULL,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_employer_user (user_id),
  CONSTRAINT fk_employer_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_employer_ind  FOREIGN KEY (industry) REFERENCES industries(slug)
) ENGINE=InnoDB;

-- 8. JOB SEEKER (EMPLOYEE) PROFILE
CREATE TABLE IF NOT EXISTS employee (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             BIGINT UNSIGNED NOT NULL,
  name                VARCHAR(120) NOT NULL,
  dob                 DATE NULL,
  age                 TINYINT UNSIGNED NULL,
  location            VARCHAR(255) NOT NULL,
  latitude            DECIMAL(10,7) NULL,
  longitude           DECIMAL(10,7) NULL,
  nationality         VARCHAR(80)  NOT NULL,
  qualification       VARCHAR(150) NOT NULL,
  experience_years    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expected_salary     DECIMAL(12,2) NULL,
  salary_currency     CHAR(3) NOT NULL DEFAULT 'INR',
  employment_type     ENUM('full_time','half_time','casual') NOT NULL,
  work_type           ENUM('onsite','hybrid','remote') NOT NULL DEFAULT 'hybrid',
  industries          JSON NULL,
  look_for            JSON NULL,
  about               TEXT NULL,
  picture_path        VARCHAR(255) NULL,
  cv_path             VARCHAR(255) NULL,
  cv_original_name    VARCHAR(255) NULL,
  deleted_at          DATETIME NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_employee_user (user_id),
  CONSTRAINT fk_employee_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 9. EMPLOYEE TICKETS (up to 5 licences/certificates with optional PDF each)
CREATE TABLE IF NOT EXISTS employee_tickets (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_uid  BIGINT UNSIGNED NOT NULL,
  ticket_name   VARCHAR(150) NOT NULL,
  file_path     VARCHAR(255) NULL,
  file_name     VARCHAR(255) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_ticket_emp (employee_uid),
  CONSTRAINT fk_ticket_user FOREIGN KEY (employee_uid) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 10. JOBS (soft-deleted via deleted_at so applications & interviews keep history)
CREATE TABLE IF NOT EXISTS jobs (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employer_uid      BIGINT UNSIGNED NOT NULL,
  title             VARCHAR(150) NOT NULL,
  description       TEXT NOT NULL,
  position          VARCHAR(150) NULL,
  employment_type   ENUM('full_time','part_time','internship') NOT NULL,
  job_type          ENUM('full_time','part_time','casual','contract','temporary','internship','volunteer','other') NOT NULL,
  workplace_type    ENUM('onsite','hybrid','remote') NOT NULL,
  experience_years  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  salary            DECIMAL(12,2) NOT NULL,
  salary_currency   CHAR(3) NOT NULL DEFAULT 'INR',
  location          VARCHAR(255) NOT NULL,
  latitude          DECIMAL(10,7) NULL,
  longitude         DECIMAL(10,7) NULL,
  deleted_at        DATETIME NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_jobs_employer (employer_uid, deleted_at),
  CONSTRAINT fk_jobs_employer FOREIGN KEY (employer_uid) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 11. REJECTED ITEMS (job seeker rejecting jobs; employer rejecting candidates)
CREATE TABLE IF NOT EXISTS rejected_items (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_uid    BIGINT UNSIGNED NOT NULL,
  actor_role   ENUM('employee','employer') NOT NULL,
  target_job_id BIGINT UNSIGNED NULL,
  target_employee_uid BIGINT UNSIGNED NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rej_actor (actor_uid, actor_role),
  CONSTRAINT fk_rej_actor FOREIGN KEY (actor_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_rej_job   FOREIGN KEY (target_job_id) REFERENCES jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_rej_emp   FOREIGN KEY (target_employee_uid) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 12. INTERESTS / APPLICATIONS / INTERVIEW VIDEO LINK
CREATE TABLE IF NOT EXISTS applications (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_uid        BIGINT UNSIGNED NOT NULL,
  employer_uid        BIGINT UNSIGNED NOT NULL,
  job_id              BIGINT UNSIGNED NOT NULL,
  applied_flag        TINYINT(1) NOT NULL DEFAULT 0,
  employee_interested TINYINT(1) NOT NULL DEFAULT 0,
  employer_interested TINYINT(1) NOT NULL DEFAULT 0,
  meeting_url         VARCHAR(255) NULL,
  deleted_at          DATETIME NULL,
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_app_pair (employee_uid, job_id),
  CONSTRAINT fk_app_emp FOREIGN KEY (employee_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_app_empr FOREIGN KEY (employer_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_app_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 13. INVITATIONS
CREATE TABLE IF NOT EXISTS invitations (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employer_uid  BIGINT UNSIGNED NOT NULL,
  employee_uid  BIGINT UNSIGNED NOT NULL,
  job_id        BIGINT UNSIGNED NOT NULL,
  status        ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
  deleted_at    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_invite_unique (employer_uid, employee_uid, job_id),
  CONSTRAINT fk_inv_empr FOREIGN KEY (employer_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_emp  FOREIGN KEY (employee_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_inv_job  FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 14. INTERVIEWS
CREATE TABLE IF NOT EXISTS interviews (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_uid  BIGINT UNSIGNED NOT NULL,
  employer_uid  BIGINT UNSIGNED NOT NULL,
  job_id        BIGINT UNSIGNED NOT NULL,
  meeting_url   VARCHAR(255) NOT NULL,
  deleted_at    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_interview_pair (employee_uid, job_id),
  CONSTRAINT fk_int_emp  FOREIGN KEY (employee_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_int_empr FOREIGN KEY (employer_uid) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_int_job  FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 15. NOTIFICATIONS
CREATE TABLE IF NOT EXISTS notifications (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  role        ENUM('employee','employer') NOT NULL,
  type        VARCHAR(50)  NOT NULL,
  title       VARCHAR(150) NOT NULL,
  message     TEXT         NOT NULL,
  is_read     TINYINT(1)   NOT NULL DEFAULT 0,
  deleted_at  DATETIME     NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_notif_user (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 16. SUBSCRIPTIONS (14-day free trial + Monthly / Quarterly / Yearly)
CREATE TABLE IF NOT EXISTS subscriptions (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     BIGINT UNSIGNED NOT NULL,
  plan        ENUM('trial','monthly','quarterly','yearly') NOT NULL DEFAULT 'trial',
  start_date  DATETIME NOT NULL,
  end_date    DATETIME NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sub_user (user_id),
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- SEED REFERENCE DATA
-- =====================================================================
INSERT INTO industries (slug, name, description) VALUES
  ('consulting',    'Consulting & Strategy',                  'Advisory, management, and corporate strategy'),
  ('design',        'Design & Architecture',                  'UX/UI, industrial design, and architecture'),
  ('education',     'Education & Training',                   'Schools, universities, and vocational training'),
  ('engineering',   'Engineering',                            'Civil, mechanical, electrical, and industrial engineering'),
  ('farming',       'Farming, Animal & Conservation',         'Agriculture, veterinary, and environmental conservation'),
  ('government',    'Government & Defence',                   'Public administration and defence services'),
  ('healthcare',    'Healthcare & Medical',                   'Hospitals, clinics, allied health, and pharma'),
  ('hospitality',   'Hospitality & Tourism',                  'Hotels, restaurants, travel, and events'),
  ('hr',            'Human Resources & Recruitment',          'Talent acquisition, people ops, and payroll'),
  ('ict',           'Information & Communication Technology', 'Software engineering, cloud, IT, and cybersecurity'),
  ('insurance',     'Insurance & Superannuation',             'Underwriting, claims, and superannuation funds'),
  ('legal',         'Legal',                                  'Law firms, compliance, and corporate counsel'),
  ('manufacturing', 'Manufacturing, Transport & Logistics',   'Supply chain, warehousing, and production'),
  ('marketing',     'Marketing & Communications',             'Digital marketing, PR, and brand communications'),
  ('mining',        'Mining, Resources & Energy',             'Energy utilities, oil & gas, and renewables'),
  ('real_estate',   'Real Estate & Property',                 'Property sales, leasing, and facilities management'),
  ('retail',        'Retail & Consumer Products',             'Consumer goods, e-commerce, and store operations'),
  ('sales',         'Sales',                                  'Account management, B2B sales, and business development')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO look_for_options (label) VALUES
  ('Dog friendly'), ('Work from home'), ('Remote work'), ('Parental leave'),
  ('Upskilling'), ('Learning & development'), ('Flexible hours'), ('Growth opportunities'),
  ('Travel'), ('Staff discounts'), ('Social events'), ('Paid parking'),
  ('Great culture'), ('Woman CEO'), ('Start-up company'), ('Established company'),
  ('Small company'), ('Large company'), ('Gym membership')
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- =====================================================================
-- SAMPLE TEST USERS (Password for all sample users: Demo@1234)
-- Generated using PHP password_hash('Demo@1234', PASSWORD_DEFAULT)
-- =====================================================================
INSERT INTO users (id, first_name, last_name, name, email, country_code, mobile, password_hash, role, onboarding_status) VALUES
  (1, 'Priya', 'Shah',  'Priya Shah',  'employee@hireswipe.com', '+91', '9876543210', '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B77UdFm', 'employee', 'completed'),
  (2, 'Rahul', 'Verma', 'Rahul Verma', 'employer@hireswipe.com', '+91', '9876543211', '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B77UdFm', 'employer', 'completed'),
  (3, 'Arjun', 'Mehta', 'Arjun Mehta', 'arjun@hireswipe.com',    '+91', '9876543212', '$2y$10$TKh8H1.PfQx37YgCzwiKb.KjNyWgaHb9cbcoQgdIVFlYg7B77UdFm', 'employee', 'completed')
ON DUPLICATE KEY UPDATE email = VALUES(email);

INSERT INTO employer (user_id, company, contact_email, contact_phone, location, latitude, longitude, industry, position, employment_type, salary, salary_currency, job_detail) VALUES
  (2, 'BrightPath Technologies', 'careers@brightpathtech.example', '+91 9876543211', 'Pune, India', 18.5204000, 73.8567000, 'ict', 'Engineering Manager', 'full_time', 1800000.00, 'INR', 'We build responsive recruitment software and hire PHP developers, UX designers, and QA engineers.')
ON DUPLICATE KEY UPDATE company = VALUES(company);

INSERT INTO employee (user_id, name, dob, age, location, latitude, longitude, nationality, qualification, experience_years, expected_salary, salary_currency, employment_type, work_type, industries, look_for, about, cv_original_name) VALUES
  (1, 'Priya Shah',  '1998-04-12', 28, 'Ahmedabad, India', 23.0225000, 72.5714000, 'Indian', 'B.Des Interaction Design', 4, 1400000.00, 'INR', 'full_time', 'hybrid', JSON_ARRAY('design','ict','marketing'), JSON_ARRAY('Flexible hours','Remote work','Great culture'), 'Interaction designer crafting clean mobile-first workflows.', 'Priya_Shah_CV.pdf'),
  (3, 'Arjun Mehta', '1997-07-19', 29, 'Pune, India',      18.5204000, 73.8567000, 'Indian', 'B.Tech Computer Science',  5, 1800000.00, 'INR', 'full_time', 'hybrid', JSON_ARRAY('ict','engineering'),      JSON_ARRAY('Upskilling','Growth opportunities'),           'Full-stack PHP 8 and MySQL engineer.', 'Arjun_Mehta_CV.pdf')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO employee_tickets (employee_uid, ticket_name) VALUES
  (1, 'Google UX Design Certificate'),
  (3, 'AWS Cloud Practitioner');

INSERT INTO jobs (id, employer_uid, title, description, position, employment_type, job_type, workplace_type, experience_years, salary, salary_currency, location, latitude, longitude) VALUES
  (1, 2, 'Senior PHP Developer', 'Build and scale our PHP 8 and MySQL hiring platform APIs and schemas.', 'Senior PHP Developer', 'full_time', 'full_time', 'hybrid', 4, 1800000.00, 'INR', 'Pune, India', 18.5204000, 73.8567000),
  (2, 2, 'Product UX Designer',  'Lead mobile-first swipe flows, wireframes, and usability tests.',        'Product UX Designer',  'full_time', 'full_time', 'remote', 3, 1450000.00, 'INR', 'Ahmedabad, India', 23.0225000, 72.5714000)
ON DUPLICATE KEY UPDATE title = VALUES(title);

INSERT INTO invitations (employer_uid, employee_uid, job_id, status) VALUES
  (2, 1, 2, 'pending')
ON DUPLICATE KEY UPDATE status = VALUES(status);

INSERT INTO applications (employee_uid, employer_uid, job_id, applied_flag, employee_interested, employer_interested) VALUES
  (3, 2, 1, 1, 1, 0)
ON DUPLICATE KEY UPDATE applied_flag = VALUES(applied_flag);

INSERT INTO interviews (employee_uid, employer_uid, job_id, meeting_url) VALUES
  (1, 2, 2, 'https://meet.jit.si/hireswipe-brightpath-ux-2')
ON DUPLICATE KEY UPDATE meeting_url = VALUES(meeting_url);

INSERT INTO subscriptions (user_id, plan, start_date, end_date) VALUES
  (1, 'trial', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY)),
  (2, 'trial', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY)),
  (3, 'trial', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY))
ON DUPLICATE KEY UPDATE plan = VALUES(plan);
