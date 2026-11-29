-- QT Training website database (MySQL / MariaDB on cPanel)
-- Mirrors the original Supabase tables. IDs are UUID strings so data
-- exported from Supabase can be imported unchanged.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS courses (
  id          CHAR(36)     NOT NULL PRIMARY KEY,
  category    VARCHAR(150) NOT NULL,
  title       VARCHAR(255) NOT NULL,
  code        VARCHAR(50)  NULL,
  nqf_level   INT          NULL,
  credits     INT          NULL,
  description TEXT         NULL,
  sort_order  INT          NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_courses_cat (category, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS workshops (
  id          CHAR(36)     NOT NULL PRIMARY KEY,
  category    VARCHAR(150) NOT NULL,
  title       VARCHAR(255) NOT NULL,
  subtitle    VARCHAR(255) NULL,
  description TEXT         NULL,
  sort_order  INT          NOT NULL DEFAULT 0,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_workshops_cat (category, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news_posts (
  id              CHAR(36)     NOT NULL PRIMARY KEY,
  title           VARCHAR(255) NOT NULL,
  slug            VARCHAR(255) NOT NULL,
  excerpt         TEXT         NULL,
  body            MEDIUMTEXT   NULL,
  cover_image_url VARCHAR(500) NULL,
  published_at    DATE         NULL,
  is_published    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_news_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events (
  id              CHAR(36)     NOT NULL PRIMARY KEY,
  title           VARCHAR(255) NOT NULL,
  description     TEXT         NULL,
  event_date      DATE         NULL,
  location        VARCHAR(255) NULL,
  cover_image_url VARCHAR(500) NULL,
  status          VARCHAR(20)  NOT NULL DEFAULT 'auto',
  is_published    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_images (
  id         CHAR(36)     NOT NULL PRIMARY KEY,
  event_id   CHAR(36)     NOT NULL,
  image_url  VARCHAR(500) NOT NULL,
  caption    VARCHAR(255) NULL,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_event_images_event (event_id),
  CONSTRAINT fk_event_images_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS testimonials (
  id           CHAR(36)     NOT NULL PRIMARY KEY,
  quote        TEXT         NOT NULL,
  author_name  VARCHAR(150) NOT NULL,
  author_role  VARCHAR(150) NULL,
  company      VARCHAR(150) NULL,
  sort_order   INT          NOT NULL DEFAULT 0,
  is_published TINYINT(1)   NOT NULL DEFAULT 1,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gallery_images (
  id         CHAR(36)     NOT NULL PRIMARY KEY,
  image_url  VARCHAR(500) NOT NULL,
  caption    VARCHAR(255) NULL,
  category   VARCHAR(100) NULL,
  sort_order INT          NOT NULL DEFAULT 0,
  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enquiries (
  id           CHAR(36)     NOT NULL PRIMARY KEY,
  name         VARCHAR(150) NOT NULL,
  email        VARCHAR(255) NOT NULL,
  phone        VARCHAR(50)  NULL,
  message      TEXT         NOT NULL,
  is_read      TINYINT(1)   NOT NULL DEFAULT 0,
  submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscribers (
  id            CHAR(36)     NOT NULL PRIMARY KEY,
  email         VARCHAR(255) NOT NULL,
  subscribed_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_subscribers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_settings (
  `key`      VARCHAR(100) NOT NULL PRIMARY KEY,
  `value`    TEXT         NULL,
  updated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Replaces Supabase Auth: the single admin login.
CREATE TABLE IF NOT EXISTS admin_users (
  id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(255) NOT NULL,
  display_name  VARCHAR(150) NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Simple brute-force protection for the admin login.
CREATE TABLE IF NOT EXISTS login_attempts (
  id           INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip           VARCHAR(64) NOT NULL,
  attempted_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Job vacancies posted by QT Training (added Nov 2026).
CREATE TABLE IF NOT EXISTS vacancies (
  id              CHAR(36)     NOT NULL PRIMARY KEY,
  title           VARCHAR(255) NOT NULL,
  location        VARCHAR(255) NULL,
  employment_type VARCHAR(50)  NULL,
  description     TEXT         NULL,
  requirements    TEXT         NULL,
  how_to_apply    TEXT         NULL,
  apply_email     VARCHAR(255) NULL,
  closing_date    DATE         NULL,
  is_published    TINYINT(1)   NOT NULL DEFAULT 0,
  emailed_at      DATETIME     NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
