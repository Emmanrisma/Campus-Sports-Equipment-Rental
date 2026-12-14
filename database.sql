-- ============================================================
-- Campus Sports Equipment Rental System - database.sql
-- Import with:  mysql -u root < database.sql
-- or in phpMyAdmin: Import tab -> choose this file
-- ============================================================

CREATE DATABASE IF NOT EXISTS sports_rental
  CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE sports_rental;

-- Drop in dependency order so the script can be re-run
DROP TABLE IF EXISTS concerns;
DROP TABLE IF EXISTS rentals;
DROP TABLE IF EXISTS equipment;
DROP TABLE IF EXISTS users;

-- ---------- users ----------
CREATE TABLE users (
  user_id    INT(11)      NOT NULL AUTO_INCREMENT,
  username   VARCHAR(50)  NOT NULL,
  password   VARCHAR(255) NOT NULL,
  full_name  VARCHAR(100) DEFAULT NULL,
  role       ENUM('admin','staff','student') NOT NULL DEFAULT 'student',
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  email      VARCHAR(150) DEFAULT NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- equipment ----------
CREATE TABLE equipment (
  equipment_id INT(11)      NOT NULL AUTO_INCREMENT,
  name         VARCHAR(100) NOT NULL,
  category     VARCHAR(50)  NOT NULL,
  quantity     INT(11)      NOT NULL DEFAULT 0,
  image        VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (equipment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- rentals ----------
CREATE TABLE rentals (
  rental_id     INT(11)      NOT NULL AUTO_INCREMENT,
  user_id       INT(11)      NOT NULL,
  equipment_id  INT(11)      NOT NULL,
  rent_date     DATE         NOT NULL DEFAULT (CURDATE()),
  due_date      DATE         NOT NULL,
  return_date   DATE         DEFAULT NULL,
  status        ENUM('pending','approved','rejected','returned') NOT NULL DEFAULT 'pending',
  borrower_name VARCHAR(100) NOT NULL DEFAULT '',
  student_id    VARCHAR(30)  NOT NULL DEFAULT '',
  course        VARCHAR(50)  NOT NULL DEFAULT '',
  contact       VARCHAR(20)  NOT NULL DEFAULT '',
  purpose       VARCHAR(255) NOT NULL DEFAULT '',
  email         VARCHAR(100) NOT NULL DEFAULT '',
  days          TINYINT(4)   NOT NULL DEFAULT 1,
  PRIMARY KEY (rental_id),
  KEY user_id (user_id),
  KEY equipment_id (equipment_id),
  CONSTRAINT fk_rentals_user      FOREIGN KEY (user_id)      REFERENCES users (user_id)         ON DELETE CASCADE,
  CONSTRAINT fk_rentals_equipment FOREIGN KEY (equipment_id) REFERENCES equipment (equipment_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- concerns ----------
CREATE TABLE concerns (
  concern_id INT(11)      NOT NULL AUTO_INCREMENT,
  user_id    INT(11)      NOT NULL,
  type       VARCHAR(60)  NOT NULL,
  message    TEXT         NOT NULL,
  status     ENUM('open','reviewed') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  full_name  VARCHAR(100) NOT NULL DEFAULT '',
  student_id VARCHAR(30)  NOT NULL DEFAULT '',
  course     VARCHAR(50)  NOT NULL DEFAULT '',
  email      VARCHAR(100) NOT NULL DEFAULT '',
  PRIMARY KEY (concern_id),
  KEY user_id (user_id),
  CONSTRAINT fk_concerns_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------- sample data ----------
-- Demo accounts. Password for all three: Campus123
INSERT INTO users (username, password, full_name, role) VALUES
('admin',   '$2y$10$oSdQAnZXP8c97BQL18YtPusr3wyt32MbAh7IhWMLS4tb2d.rlkzbi', 'System Administrator', 'admin'),
('staff',   '$2y$10$oSdQAnZXP8c97BQL18YtPusr3wyt32MbAh7IhWMLS4tb2d.rlkzbi', 'Sports Office Staff',  'staff'),
('student', '$2y$10$oSdQAnZXP8c97BQL18YtPusr3wyt32MbAh7IhWMLS4tb2d.rlkzbi', 'Demo Student',         'student');

INSERT INTO equipment (name, category, quantity) VALUES
('Basketball',       'Ball Sports',   5),
('Football',         'Ball Sports',   5),
('Volleyball',       'Ball Sports',   5),
('Badminton Racket', 'Racket Sports', 5);
