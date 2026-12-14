-- BiyaheTrack schema — MySQL 8 / MariaDB 10.4+ (XAMPP), InnoDB, utf8mb4
CREATE DATABASE IF NOT EXISTS biyahetrack CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE biyahetrack;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS search_history, audit_logs, sos_alerts, announcements, shared_rides, lost_items, reports, ratings,
  notifications, favorites, location_history, live_locations, trips, stops, route_points, routes, vehicles,
  operator_members, operators, settings, users;

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(20) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('commuter','driver','operator','admin') NOT NULL DEFAULT 'commuter',
  status ENUM('pending','active','suspended') NOT NULL DEFAULT 'active',
  avatar VARCHAR(255) NULL,
  language ENUM('en','fil') NOT NULL DEFAULT 'en',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB;

CREATE TABLE operators (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  type ENUM('TODA','cooperative','company') NOT NULL DEFAULT 'TODA',
  contact VARCHAR(120) NULL,
  address VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE operator_members (
  operator_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (operator_id, user_id),
  FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE vehicles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  driver_id INT UNSIGNED NULL,
  operator_id INT UNSIGNED NULL,
  plate_no VARCHAR(20) NOT NULL UNIQUE,
  type ENUM('jeep','tricycle','bus','van','etrike') NOT NULL DEFAULT 'jeep',
  capacity SMALLINT UNSIGNED NOT NULL DEFAULT 16,
  color VARCHAR(30) NULL,
  photo VARCHAR(255) NULL,
  status ENUM('pending','verified','suspended') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_vehicles_driver (driver_id),
  FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (operator_id) REFERENCES operators(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE routes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  code VARCHAR(20) NOT NULL UNIQUE,
  origin_name VARCHAR(120) NOT NULL,
  destination_name VARCHAR(120) NOT NULL,
  color CHAR(7) NOT NULL DEFAULT '#F2B705',
  base_fare DECIMAL(6,2) NOT NULL DEFAULT 13.00,
  per_km_fare DECIMAL(6,2) NOT NULL DEFAULT 1.80,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE route_points (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_id INT UNSIGNED NOT NULL,
  seq INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  UNIQUE KEY uq_route_seq (route_id, seq),
  FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE stops (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  route_id INT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  landmark VARCHAR(190) NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  stop_order INT UNSIGNED NOT NULL,
  INDEX idx_stops_route_order (route_id, stop_order),
  INDEX idx_stops_latlng (lat, lng),
  FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE trips (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  vehicle_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED NOT NULL,
  route_id INT UNSIGNED NOT NULL,
  status ENUM('active','completed','cancelled') NOT NULL DEFAULT 'active',
  seat_status ENUM('empty','few','full') NOT NULL DEFAULT 'empty',
  started_at DATETIME NOT NULL,
  ended_at DATETIME NULL,
  distance_km DECIMAL(8,3) NOT NULL DEFAULT 0,
  INDEX idx_trips_status (status),
  INDEX idx_trips_driver_status (driver_id, status),
  INDEX idx_trips_route_status (route_id, status),
  INDEX idx_trips_started (started_at),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  FOREIGN KEY (driver_id) REFERENCES users(id),
  FOREIGN KEY (route_id) REFERENCES routes(id)
) ENGINE=InnoDB;

-- latest position per trip only (speed in km/h, heading in degrees)
CREATE TABLE live_locations (
  trip_id INT UNSIGNED PRIMARY KEY,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  speed DECIMAL(6,2) NOT NULL DEFAULT 0,
  heading DECIMAL(5,1) NOT NULL DEFAULT 0,
  accuracy DECIMAL(7,1) NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_live_updated (updated_at),
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Growth table. Index (trip_id, recorded_at). Pruned by scripts/cleanup_history.php (cron).
-- For very large installs on MySQL you can partition by RANGE on recorded_at (requires dropping the FK).
CREATE TABLE location_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  speed DECIMAL(6,2) NOT NULL DEFAULT 0,
  heading DECIMAL(5,1) NOT NULL DEFAULT 0,
  recorded_at DATETIME NOT NULL,
  INDEX idx_hist_trip_time (trip_id, recorded_at),
  INDEX idx_hist_time (recorded_at),
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE favorites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  route_id INT UNSIGNED NULL,
  stop_id INT UNSIGNED NULL,
  alert_minutes SMALLINT UNSIGNED NULL,
  UNIQUE KEY uq_fav (user_id, route_id, stop_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
  FOREIGN KEY (stop_id) REFERENCES stops(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body VARCHAR(400) NOT NULL,
  type VARCHAR(80) NOT NULL DEFAULT 'info',
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_user (user_id, is_read, created_at),
  INDEX idx_notif_type (user_id, type),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ratings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  commuter_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  tags JSON NULL,
  comment VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rating (trip_id, commuter_id),
  INDEX idx_ratings_driver (driver_id),
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  FOREIGN KEY (commuter_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE reports (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NULL,
  reporter_id INT UNSIGNED NOT NULL,
  type ENUM('overcharging','reckless','harassment','lost_item','other') NOT NULL,
  description TEXT NOT NULL,
  photo VARCHAR(255) NULL,
  status ENUM('open','investigating','resolved') NOT NULL DEFAULT 'open',
  admin_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_reports_status (status, created_at),
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE SET NULL,
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE lost_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  reporter_id INT UNSIGNED NOT NULL,
  description VARCHAR(500) NOT NULL,
  status ENUM('open','found','closed') NOT NULL DEFAULT 'open',
  response VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE shared_rides (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token CHAR(32) NOT NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  trip_id INT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  INDEX idx_shared_exp (expires_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  body VARCHAR(600) NOT NULL,
  route_id INT UNSIGNED NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  created_by INT UNSIGNED NULL,
  INDEX idx_ann_window (starts_at, ends_at),
  FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE sos_alerts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id INT UNSIGNED NOT NULL,
  driver_id INT UNSIGNED NOT NULL,
  lat DECIMAL(10,7) NOT NULL,
  lng DECIMAL(10,7) NOT NULL,
  status ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sos_status (status),
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  FOREIGN KEY (driver_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NOT NULL,
  entity_id INT UNSIGNED NULL,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created (created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settings (
  `key` VARCHAR(60) PRIMARY KEY,
  `value` VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Commuter "history of searched routes"
CREATE TABLE search_history (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  from_label VARCHAR(150) NULL,
  to_label VARCHAR(150) NULL,
  from_lat DECIMAL(10,7) NOT NULL, from_lng DECIMAL(10,7) NOT NULL,
  to_lat DECIMAL(10,7) NOT NULL, to_lng DECIMAL(10,7) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_search_user (user_id, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

INSERT INTO settings (`key`,`value`) VALUES
 ('location_interval_sec','4'),
 ('offline_threshold_sec','60'),
 ('default_base_fare','13'),
 ('default_per_km_fare','1.8'),
 ('base_km','4'),
 ('discount_percent','20'),
 ('avg_speed_kmh','20'),
 ('min_speed_kmh','8'),
 ('history_retention_days','30');
