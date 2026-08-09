-- ============================================================
-- Digital Fabric Design Studio - Database Schema
-- Run this file once to set up the database:
--   mysql -u root -p < database.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS fabric_studio
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE fabric_studio;

-- ============================================================
-- USERS TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name     VARCHAR(120)  NOT NULL,
    email         VARCHAR(180)  NOT NULL UNIQUE,
    password_hash VARCHAR(255)  NOT NULL,
    avatar_url    VARCHAR(500)  DEFAULT NULL,
    role          ENUM('user','designer','admin') NOT NULL DEFAULT 'user',
    is_verified   TINYINT(1)    NOT NULL DEFAULT 0,
    verify_token  VARCHAR(64)   DEFAULT NULL,
    reset_token   VARCHAR(64)   DEFAULT NULL,
    reset_expires DATETIME      DEFAULT NULL,
    created_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email),
    INDEX idx_role  (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SESSIONS TABLE  (server-side sessions alternative to JWT)
-- ============================================================
CREATE TABLE IF NOT EXISTS sessions (
    id         VARCHAR(64)  NOT NULL PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    ip_address VARCHAR(45)  DEFAULT NULL,
    user_agent TEXT         DEFAULT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME     NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user_id   (user_id),
    INDEX idx_expires   (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- CATEGORIES TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS categories (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(80)  NOT NULL UNIQUE,
    slug       VARCHAR(80)  NOT NULL UNIQUE,
    icon       VARCHAR(10)  DEFAULT '🎨',
    color      VARCHAR(20)  DEFAULT '#6c5ce7',
    sort_order INT          NOT NULL DEFAULT 0,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- PATTERNS TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS patterns (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(200)   NOT NULL,
    description   TEXT           DEFAULT NULL,
    category_id   INT UNSIGNED   DEFAULT NULL,
    designer_id   INT UNSIGNED   NOT NULL,
    image_url     VARCHAR(500)   NOT NULL,
    thumbnail_url VARCHAR(500)   DEFAULT NULL,
    price         DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    currency      VARCHAR(3)     NOT NULL DEFAULT 'INR',
    tags          JSON           DEFAULT NULL,
    colors        JSON           DEFAULT NULL,
    fabric_type   VARCHAR(100)   DEFAULT NULL,
    repeat_type   ENUM('half-drop','full-drop','mirror','toss') DEFAULT 'full-drop',
    dpi           INT            DEFAULT 300,
    width_px      INT            DEFAULT NULL,
    height_px     INT            DEFAULT NULL,
    file_url      VARCHAR(500)   DEFAULT NULL,
    downloads     INT UNSIGNED   NOT NULL DEFAULT 0,
    likes         INT UNSIGNED   NOT NULL DEFAULT 0,
    views         INT UNSIGNED   NOT NULL DEFAULT 0,
    is_featured   TINYINT(1)     NOT NULL DEFAULT 0,
    is_active     TINYINT(1)     NOT NULL DEFAULT 1,
    created_at    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (category_id)  REFERENCES categories(id) ON DELETE SET NULL,
    FOREIGN KEY (designer_id)  REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_category  (category_id),
    INDEX idx_designer  (designer_id),
    INDEX idx_featured  (is_featured),
    INDEX idx_active    (is_active),
    FULLTEXT idx_search (title, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- PATTERN LIKES TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS pattern_likes (
    pattern_id INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (pattern_id, user_id),
    FOREIGN KEY (pattern_id) REFERENCES patterns(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- COLLECTIONS / BOARDS TABLE (user saved sets)
-- ============================================================
CREATE TABLE IF NOT EXISTS collections (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(120) NOT NULL,
    description TEXT         DEFAULT NULL,
    is_public   TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS collection_patterns (
    collection_id INT UNSIGNED NOT NULL,
    pattern_id    INT UNSIGNED NOT NULL,
    added_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (collection_id, pattern_id),
    FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
    FOREIGN KEY (pattern_id)    REFERENCES patterns(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- ORDERS TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS orders (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED   NOT NULL,
    total_amount   DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    currency       VARCHAR(3)     NOT NULL DEFAULT 'INR',
    status         ENUM('pending','paid','cancelled','refunded') NOT NULL DEFAULT 'pending',
    payment_ref    VARCHAR(200)   DEFAULT NULL,
    notes          TEXT           DEFAULT NULL,
    created_at     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user   (user_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    order_id   INT UNSIGNED  NOT NULL,
    pattern_id INT UNSIGNED  NOT NULL,
    price      DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
    FOREIGN KEY (pattern_id) REFERENCES patterns(id) ON DELETE RESTRICT,
    INDEX idx_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- KARKHANAS (Textile factories) TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS karkhanas (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    description TEXT         DEFAULT NULL,
    city        VARCHAR(100) NOT NULL,
    state       VARCHAR(100) NOT NULL,
    contact     VARCHAR(20)  DEFAULT NULL,
    email       VARCHAR(180) DEFAULT NULL,
    website     VARCHAR(300) DEFAULT NULL,
    category    VARCHAR(60)  DEFAULT NULL,
    products    JSON         DEFAULT NULL,
    moq         VARCHAR(100) DEFAULT NULL,
    established YEAR         DEFAULT NULL,
    rating      DECIMAL(3,1) DEFAULT 4.0,
    is_verified TINYINT(1)   NOT NULL DEFAULT 0,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_state    (state),
    INDEX idx_category (category),
    INDEX idx_active   (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- INQUIRIES TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS inquiries (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kharkhana_id INT UNSIGNED DEFAULT NULL,
    user_id      INT UNSIGNED DEFAULT NULL,
    sender_name  VARCHAR(120) NOT NULL,
    sender_email VARCHAR(180) NOT NULL,
    message      TEXT         NOT NULL,
    status       ENUM('new','read','replied') NOT NULL DEFAULT 'new',
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (kharkhana_id) REFERENCES karkhanas(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id)      REFERENCES users(id)     ON DELETE SET NULL,
    INDEX idx_kharkhana (kharkhana_id),
    INDEX idx_status    (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DESIGN CANVAS PROJECTS TABLE
-- ============================================================
CREATE TABLE IF NOT EXISTS canvas_projects (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    name        VARCHAR(200) NOT NULL,
    canvas_data LONGTEXT     DEFAULT NULL,   -- JSON state of the canvas
    thumbnail   VARCHAR(500) DEFAULT NULL,
    is_public   TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA — Categories
-- ============================================================
INSERT IGNORE INTO categories (name, slug, icon, color, sort_order) VALUES
('Floral',      'floral',      '🌸', '#e91e63', 1),
('Paisley',     'paisley',     '🌀', '#9c27b0', 2),
('Geometric',   'geometric',   '◈',  '#3f51b5', 3),
('Ethnic',      'ethnic',      '🏺', '#ff5722', 4),
('Abstract',    'abstract',    '🎨', '#00bcd4', 5),
('Stripes',     'stripes',     '〰', '#607d8b', 6),
('Embroidery',  'embroidery',  '🪡', '#8bc34a', 7),
('Batik',       'batik',       '🖌',  '#ff9800', 8);

-- ============================================================
-- SEED DATA — Admin User (password: Admin@123)
-- ============================================================
INSERT IGNORE INTO users (full_name, email, password_hash, role, is_verified) VALUES
('Admin User', 'admin@fabricstudio.com',
 '$2y$12$eImiTXuWVxfM37uY4JANjQ==', -- placeholder, run setup to hash properly
 'admin', 1);

-- ============================================================
-- SEED DATA — Sample Karkhanas
-- ============================================================
INSERT IGNORE INTO karkhanas (name, description, city, state, contact, email, category, products, moq, established, rating, is_verified) VALUES
('Banarasi Silk House', 'Premium Banarasi silk weaving unit with 50+ years of heritage craftsmanship.', 'Varanasi', 'UP', '+91-9876543210', 'info@banarasisilk.com', 'silk', '["Banarasi Silk","Brocade","Zari Work","Organza"]', '50 meters', 1972, 4.8, 1),
('Jaipur Block Print Studio', 'Authentic Rajasthani block print fabrics using natural dyes and traditional techniques.', 'Jaipur', 'Rajasthan', '+91-9876543211', 'jaipur@blockprint.com', 'print', '["Block Print","Sanganeri","Bagru Print","Natural Dye"]', '100 meters', 1988, 4.6, 1),
('Ahmedabad Cotton Mills', 'Large-scale cotton fabric manufacturer specializing in premium weaves for garments.', 'Ahmedabad', 'Gujarat', '+91-9876543212', 'sales@ahmedabadcotton.com', 'cotton', '["Cotton Cambric","Poplin","Voile","Mulmul"]', '200 meters', 1965, 4.5, 1),
('Ludhiana Knit Works', 'Modern knitwear fabric producer with advanced machinery and export quality standards.', 'Ludhiana', 'Punjab', '+91-9876543213', 'info@ludhianaknit.com', 'synthetic', '["Knitted Fabric","Interlock","Rib","Single Jersey"]', '150 meters', 2001, 4.3, 0),
('Kolkata Embroidery House', 'Traditional Chikankari and Kantha embroidery on premium fabrics.', 'Kolkata', 'WB', '+91-9876543214', 'hello@kolkataembroidery.com', 'embroidery', '["Chikankari","Kantha","Zardozi","Nakshi"]', '30 meters', 1995, 4.7, 1),
('Surat Synthetic Hub', 'India largest synthetic fabric trading hub with 10,000+ designs.', 'Surat', 'Gujarat', '+91-9876543215', 'trade@suratsynthetic.com', 'synthetic', '["Georgette","Chiffon","Crepe","Satin","Net"]', '100 meters', 1985, 4.4, 1);
