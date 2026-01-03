-- Rumah BUMN Banjarmasin - skema & data awal untuk lingkungan lokal
-- Sesuaikan kredensial di config/database.php (sudah diset ke rb25_db, host localhost).
-- Default akun admin: username `admin`, password `admin123`.

CREATE DATABASE IF NOT EXISTS rb25_db
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE rb25_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS event_attendance;
DROP TABLE IF EXISTS event_participants;
DROP TABLE IF EXISTS event_highlights;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS partners;
DROP TABLE IF EXISTS testimonials;
DROP TABLE IF EXISTS statistics_chart_entries;
DROP TABLE IF EXISTS statistics_charts;
DROP TABLE IF EXISTS statistics_cards;
DROP TABLE IF EXISTS news;
DROP TABLE IF EXISTS user_login_logs;
DROP TABLE IF EXISTS staff_attendance_logs;
DROP TABLE IF EXISTS staff_attendance;
DROP TABLE IF EXISTS finance_transactions;
DROP TABLE IF EXISTS finance_categories;
DROP TABLE IF EXISTS intern_applicants;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO users (id, username, password_hash, role) VALUES
  -- password: admin123
  (1, 'admin', '$2y$10$cYcrEvMJT9xNvww32cNEz.MuSErWJVrPd1tlpwTSarAin6Y8kNhL.', 'admin');

CREATE TABLE staff_attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  attendance_date DATE NOT NULL,
  status ENUM('hadir','izin','sakit','alpa') NOT NULL DEFAULT 'hadir',
  notes VARCHAR(255) DEFAULT NULL,
  check_in_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  check_out_at TIMESTAMP NULL DEFAULT NULL,
  location VARCHAR(255) DEFAULT NULL,
  verification_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  verified_by INT DEFAULT NULL,
  verified_at TIMESTAMP NULL DEFAULT NULL,
  verification_notes VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_user_date (user_id, attendance_date),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (verified_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE staff_attendance_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  attendance_id INT DEFAULT NULL,
  status ENUM('hadir','izin','sakit','alpa') NOT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  location VARCHAR(255) DEFAULT NULL,
  recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (attendance_id) REFERENCES staff_attendance(id) ON DELETE SET NULL
);

CREATE TABLE user_login_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  ip_address VARCHAR(64) DEFAULT NULL,
  user_agent TEXT DEFAULT NULL,
  location_label VARCHAR(255) DEFAULT NULL,
  login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

INSERT INTO user_login_logs (user_id, ip_address, user_agent, location_label) VALUES
  (1, '127.0.0.1', 'CLI/Seeder', 'Localhost setup');

CREATE TABLE news (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  tag VARCHAR(50) DEFAULT NULL,
  image VARCHAR(255) DEFAULT NULL,
  excerpt TEXT,
  link VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

INSERT INTO news (id, title, tag, image, excerpt, link) VALUES
  (
    1,
    'Aimazing.id, Inovasi AI Karya Perwira Pertamina dan AI Accelerate untuk Optimalisasi Pemasaran Digital UMKM',
    'Teknologi',
    'https://asset.kompas.com/crops/3Gn-6qwaIztP6_xmHIlSsgy3AnY=/0x0:1599x1066/1200x800/data/photo/2025/07/13/68738f074e791.jpeg',
    'Kehadiran teknologi kecerdasan buatan (AI) memang menjadi salah satu alternatif solusi yang dapat membantu UMKM dalam menyajikan visual produk dengan lebih efektif',
    'https://nasional.kompas.com/read/2025/07/13/18062011/aimazingid-inovasi-ai-karya-perwira-pertamina-dan-ai-accelerate-untuk'
  ),
  (
    2,
    'Tingkatkan Visual Produk UMKM, AIMAZING.ID Inovasi Rumah BUMN Pertamina Dapat Apresiasi Menteri Ekraf',
    'Teknologi',
    'https://viewer.cdn.partica.com/viewer/9ccc27ea-fd99-4b9d-9ea9-4cb3a3c6703d/embedimage/ex_57.127.600.jpg',
    'Kehadiran AIMAZING.ID di ajang Trade Expo Indonesia (TEI) 2025 yang berlangsung di Indonesia Convention Exhibition (ICE) BSD, Tangerang.',
    'https://epaper.pertamina.com/energia/20-oktober-2025/empowerment/tingkatkan-visual-produk-umkm-aimazingid-inovasi-rumah-bumn-pertamina-dapat-apresiasi-menteri-ekraf'
  );

CREATE TABLE statistics_cards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(100) NOT NULL,
  value INT NOT NULL,
  icon VARCHAR(255) DEFAULT NULL,
  position INT DEFAULT 0
);

INSERT INTO statistics_cards (id, label, value, icon, position) VALUES
  (1, 'UMKM Go Digital', 3517, NULL, 1),
  (2, 'UMKM Go Modern', 382, NULL, 2),
  (3, 'UMKM Go Online', 1281, NULL, 3),
  (4, 'Event Terselenggara', 41, NULL, 4);

CREATE TABLE statistics_charts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  chart_key VARCHAR(50) NOT NULL UNIQUE,
  title VARCHAR(150) NOT NULL,
  color VARCHAR(20) DEFAULT NULL,
  height INT DEFAULT NULL
);

INSERT INTO statistics_charts (id, chart_key, title, color, height) VALUES
  (1, 'digital', 'Go Digital', '#4FC3F7', 320),
  (2, 'modern', 'Go Modern', '#A78BFA', 260),
  (3, 'online', 'Go Online', '#34D399', 260);

CREATE TABLE statistics_chart_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  chart_id INT NOT NULL,
  label VARCHAR(50) NOT NULL,
  value INT NOT NULL,
  position INT DEFAULT 0,
  FOREIGN KEY (chart_id) REFERENCES statistics_charts(id) ON DELETE CASCADE
);

INSERT INTO statistics_chart_entries (chart_id, label, value, position) VALUES
  (1, '2021', 210, 1),
  (1, '2022', 280, 2),
  (1, '2023', 410, 3),
  (1, '2024', 520, 4),
  (2, '2021', 180, 1),
  (2, '2022', 260, 2),
  (2, '2023', 340, 3),
  (2, '2024', 460, 4),
  (3, '2021', 90, 1),
  (3, '2022', 180, 2),
  (3, '2023', 260, 3),
  (3, '2024', 335, 4);

CREATE TABLE testimonials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quote TEXT NOT NULL,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(160) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO testimonials (id, quote, name, role) VALUES
  (
    1,
    'Rumah BUMN membantu kami upgrade kemasan dan memasarkan produk kuliner Banjar ke marketplace nasional. Omzet kami naik 3x lipat dalam 6 bulan.',
    'Siti Rahmah',
    'Pendiri Rasa Banjar Kitchen'
  ),
  (
    2,
    'Pendampingan digital marketing dan akses pembiayaan membuat bisnis fesyen etnik kami semakin dikenal. Tim mentor sangat responsif.',
    'Andi Pratama',
    'Owner Borneo Batik Craft'
  ),
  (
    3,
    'Coworking space-nya nyaman untuk komunitas technopreneur kami. Banyak kolaborasi baru lahir dari sini.',
    'Rizky Maulana',
    'Lead Komunitas Digital Kalimantan'
  );

CREATE TABLE partners (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  url VARCHAR(255) DEFAULT NULL,
  logo VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO partners (id, name, url, logo) VALUES
  (1, 'Telkom Indonesia', 'https://www.telkom.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQnYGDgOsdBs-vMW8Fzvot55YXngbF3heryCOnmsVN9xNQvxDKooe_p5o6omQ'),
  (2, 'Bank BRI', 'https://bri.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcS_zpDSPX4d397Q9scHHoRtnLviAXkPmE9-DuWeb40GgOYXuU7HdlOljLW-Z88'),
  (3, 'Pegadaian', 'https://www.pegadaian.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcSKqVULQAlXv-qGKbTqfUZO0RM4xqfkFSY_oitYiTJXlCKqFsZ7f4ckiyrsOQ'),
  (4, 'PNM', 'https://www.pnm.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRFX-3nVuIhysme8whQMPuxn_UcNs8pCbBZukjWNfViaWN6-5eFccXsQU2ykA'),
  (5, 'Pertamina', 'https://www.pertamina.com', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQdL4-ujc1QPr2EWLHujPA64o7vQCz5332syFyZgUjA_s5nSppc6gLXfz82IQ'),
  (6, 'Bank Kalsel', 'https://bankkalsel.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRNoEZ3OLQct20RwsCx2YKOR-CTacVOTf8842qZBzr3fPj_JmyooySiOhmDew'),
  (7, 'Tokopedia', 'https://www.tokopedia.com', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcTBic8fP_sIWArrSDKaG0OSeFnwJV2O3B9XSHVRwY4OtKL-jKlrvvQCE7NzcQ'),
  (8, 'Shopee', 'https://shopee.co.id', 'https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcRp7GTc4GmiVGbI4AtwrioMRFVVknUcjDNtlLao_hn5jOeIHrBLRCkuNs1FdRo');

-- Modul Keuangan (tanpa laporan)
CREATE TABLE finance_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO finance_categories (id, name, description) VALUES
  (1, 'Operasional', 'Biaya listrik, internet, sewa, alat tulis'),
  (2, 'Honor', 'Pembayaran honor narasumber/fasilitator'),
  (3, 'Perlengkapan', 'Pengadaan peralatan dan perlengkapan'),
  (4, 'Pemasukan', 'Dana masuk, sponsorship, donasi');

CREATE TABLE finance_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT DEFAULT NULL,
  type ENUM('pemasukan','pengeluaran') NOT NULL,
  title VARCHAR(180) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  txn_date DATE NOT NULL,
  bank_name VARCHAR(100) DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  created_by INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_txn_date (txn_date),
  INDEX idx_category (category_id),
  FOREIGN KEY (category_id) REFERENCES finance_categories(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO finance_transactions (category_id, type, title, amount, txn_date, bank_name, notes, created_by) VALUES
  (4, 'pemasukan', 'Sponsorship kegiatan pembinaan', 5000000.00, CURRENT_DATE, 'BRI', 'Dana masuk dari mitra lokal', 1),
  (1, 'pengeluaran', 'Pembelian ATK & kebutuhan operasional', 750000.00, CURRENT_DATE, 'BCA', 'Nota disimpan di admin', 1),
  (2, 'pengeluaran', 'Honor narasumber sesi pelatihan', 1200000.00, CURRENT_DATE, 'Mandiri', 'Pembayaran selesai', 1);

-- Pendaftaran Anak Magang
CREATE TABLE intern_applicants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(150) DEFAULT NULL,
  phone VARCHAR(50) DEFAULT NULL,
  university VARCHAR(150) DEFAULT NULL,
  major VARCHAR(150) DEFAULT NULL,
  start_date DATE DEFAULT NULL,
  end_date DATE DEFAULT NULL,
  cv_type ENUM('link','upload') NOT NULL DEFAULT 'link',
  cv_value VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO intern_applicants (full_name, email, phone, university, major, start_date, end_date, cv_type, cv_value) VALUES
  ('Contoh Peserta Magang', 'contoh@example.com', '0812-3456-7890', 'Universitas Banjarmasin', 'Informatika', CURRENT_DATE, DATE_ADD(CURRENT_DATE, INTERVAL 3 MONTH), 'link', 'https://contoh-link-cv.com');
