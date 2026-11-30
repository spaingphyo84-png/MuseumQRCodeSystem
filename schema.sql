-- -------------------------------------------------
-- Digital Museum QR‑Scan database schema
-- -------------------------------------------------

CREATE DATABASE IF NOT EXISTS digital_museum;
USE digital_museum;

-- -------------------------------------------------
-- Users table (admin login)
-- -------------------------------------------------
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','viewer') NOT NULL DEFAULT 'admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- -------------------------------------------------
-- Rooms table (physical gallery rooms/locations)
-- -------------------------------------------------
CREATE TABLE rooms (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,            -- English name
    name_mm VARCHAR(255),                  -- Myanmar name (falls back to name)
    description TEXT,                      -- English description
    description_mm TEXT,                   -- Myanmar description
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- -------------------------------------------------
-- Exhibits table (stores museum items)
-- -------------------------------------------------
CREATE TABLE exhibits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,            -- English title
    name_mm VARCHAR(255),                  -- Myanmar title (falls back to name)
    description TEXT,                      -- English description
    description_mm TEXT,                   -- Myanmar description (falls back to description)
    image_path VARCHAR(255),               -- legacy single cover image under /uploads/
    room_id INT NULL,                      -- assigned room (NULL = unassigned)
    historical_period VARCHAR(100),        -- English period (ခေတ်ကာလ)
    historical_period_mm VARCHAR(100),     -- Myanmar period (falls back to historical_period)
    material VARCHAR(255),                 -- English material (ပြုလုပ်ထားသည့် ပစ္စည်း)
    material_mm VARCHAR(255),              -- Myanmar material (falls back to material)
    category VARCHAR(255),                 -- English type/category (အမျိုးအစား)
    category_mm VARCHAR(255),              -- Myanmar type (falls back to category)
    discovery_period VARCHAR(255),         -- English find/discovery period (တွေ့ရှိကာလ)
    discovery_period_mm VARCHAR(255),      -- Myanmar find period (falls back to discovery_period)
    length VARCHAR(255),                   -- free text (အလျား)
    length_mm VARCHAR(255),                -- free text (အလျား — မြန်မာ)
    width VARCHAR(255),                    -- free text (အနံ)
    width_mm VARCHAR(255),                 -- free text (အနံ — မြန်မာ)
    height VARCHAR(255),                   -- free text (အမြင့်)
    height_mm VARCHAR(255),                -- free text (အမြင့် — မြန်မာ)
    diameter VARCHAR(255),                 -- free text (အချင်း)
    diameter_mm VARCHAR(255),              -- free text (အချင်း — မြန်မာ)
    weight VARCHAR(255),                   -- free text (အလေးချိန်)
    weight_mm VARCHAR(255),                -- free text (အလေးချိန် — မြန်မာ)
    origin VARCHAR(100),
    note VARCHAR(255),                     -- free text note (မှတ်ချက်)
    note_mm VARCHAR(255),                  -- free text note (မှတ်ချက် — မြန်မာ)
    extra_attributes JSON,                 -- flexible key‑value pairs per item
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL,
    INDEX idx_exhibits_room (room_id)
);

-- -------------------------------------------------
-- Exhibit images (one row per photo, ordered)
-- -------------------------------------------------
CREATE TABLE exhibit_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exhibit_id INT NOT NULL,
    path VARCHAR(255) NOT NULL,            -- file name under /uploads/
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE CASCADE,
    INDEX idx_exhibit_images_exhibit (exhibit_id, sort_order)
);

-- -------------------------------------------------
-- Audit log (records who changed what)
-- -------------------------------------------------
CREATE TABLE audit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    exhibit_id INT NULL,                   -- NULL after the exhibit is deleted
    exhibit_name VARCHAR(255) NULL,        -- snapshot so delete entries stay readable
    exhibit_name_mm VARCHAR(255) NULL,     -- Myanmar snapshot
    room_id INT NULL,                      -- NULL for exhibit-only logs or after room deleted
    room_name VARCHAR(255) NULL,           -- snapshot so room logs stay readable
    room_name_mm VARCHAR(255) NULL,        -- Myanmar snapshot
    action ENUM('create','update','delete') NOT NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE SET NULL,
    FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL
);

CREATE TABLE exhibit_views (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    exhibit_id INT NULL,
    exhibit_name VARCHAR(255) NULL,
    exhibit_name_en VARCHAR(255) NULL,
    exhibit_name_mm VARCHAR(255) NULL,
    session_key CHAR(32) NOT NULL,
    viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_views_time (viewed_at),
    INDEX idx_views_exhibit_time (exhibit_id, viewed_at),
    INDEX idx_views_dedupe (session_key, exhibit_id, viewed_at),
    FOREIGN KEY (exhibit_id) REFERENCES exhibits(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
