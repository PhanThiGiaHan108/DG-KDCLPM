<?php
/**
 * HỆ THỐNG QUẢN LÝ THƯ VIỆN ELITE 6.0 - ULTIMATE EDITION
 * Tích hợp: Tiền cọc, Báo mất sách, In hóa đơn, Quét QR, AI Gợi ý, Xuất Excel, Live Search.
 */

session_start();
date_default_timezone_set('Asia/Ho_Chi_Minh');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ==================== DATABASE ====================
define('DB_HOST', 'localhost'); define('DB_NAME', 'library_db'); define('DB_USER', 'root'); define('DB_PASS', '');

if (!defined('FINE_RATE')) define('FINE_RATE', 5000);
if (!defined('DEFAULT_THEME')) define('DEFAULT_THEME', '#4f46e5');
if (!defined('LIBRARY_NAME')) define('LIBRARY_NAME', 'ELITE LIBRARY');

function getDB() {
    static $conn = null;
    if ($conn === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
            $conn = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_PERSISTENT => false,
            ]);
        } catch(PDOException $e) { die("Kết nối thất bại: " . $e->getMessage()); }
    }
    return $conn;
}

// ==================== INIT & LOGS ====================
function initSystem() {
    $db = getDB();
    
    // --- TẠO CÁC BẢNG CỐT LÕI (NẾU CHƯA CÓ) ---
    $db->exec("CREATE TABLE IF NOT EXISTS users (id INT AUTO_INCREMENT PRIMARY KEY, username VARCHAR(50), password VARCHAR(255), full_name VARCHAR(100), email VARCHAR(100), role VARCHAR(20))");
    $db->exec("CREATE TABLE IF NOT EXISTS categories (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100))");
    $db->exec("CREATE TABLE IF NOT EXISTS books (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255), author VARCHAR(100), category_id INT, isbn VARCHAR(20), quantity INT)");
    $db->exec("CREATE TABLE IF NOT EXISTS members (id INT AUTO_INCREMENT PRIMARY KEY, member_code VARCHAR(20), full_name VARCHAR(100), phone VARCHAR(20), expiry_date DATE, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS borrowings (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, book_id INT, borrow_date DATE, due_date DATE, return_date DATE, status VARCHAR(20), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");

    $db->exec("CREATE TABLE IF NOT EXISTS settings (setting_key VARCHAR(50) PRIMARY KEY, setting_value TEXT)");
    $db->exec("INSERT IGNORE INTO settings VALUES ('library_name', 'ELITE LIBRARY'), ('fine_rate', '5000'), ('theme_color', '#4f46e5'), ('shift_morning_start', '08:00'), ('shift_afternoon_start', '13:30'), ('shift_evening_start', '18:00'), ('max_books', '5'), ('default_loan_days', '14')");
    $db->exec("INSERT IGNORE INTO settings VALUES ('smtp_host', 'smtp.gmail.com'), ('smtp_email', ''), ('smtp_pass', ''), ('vnpay_tmncode', ''), ('vnpay_hashsecret', '')");
    $db->exec("INSERT IGNORE INTO settings VALUES ('bank_name', ''), ('bank_account', ''), ('bank_account_name', '')");
    $db->exec("INSERT IGNORE INTO settings VALUES ('vip_upgrade_fee', '150000')");
    $db->exec("INSERT IGNORE INTO settings VALUES ('library_rules', '1. Xuất trình thẻ thư viện khi mượn sách.\\n2. Giữ gìn tài liệu cẩn thận, không gạch xóa, làm rách.\\n3. Trả sách đúng hạn. Quá hạn sẽ bị phạt tiền theo ngày.\\n4. Làm mất hoặc hỏng sách sẽ phải bồi thường theo quy định.\\n5. Giữ trật tự, không làm ồn trong khu vực đọc sách.')");
    $db->exec("CREATE TABLE IF NOT EXISTS logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, action VARCHAR(100), details TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    
    // Tự động thêm các cột cần thiết vào bảng borrowings nếu chưa có
    try { $db->exec("ALTER TABLE borrowings ADD COLUMN deposit INT DEFAULT 0"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrowings ADD COLUMN quantity INT DEFAULT 1"); } catch(PDOException $e) {}

    // --- CẬP NHẬT HỆ THỐNG NHÂN SỰ ---
    $db->exec("CREATE TABLE IF NOT EXISTS attendance (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, date DATE, check_in TIME, check_out TIME, status VARCHAR(50))");
    $db->exec("CREATE TABLE IF NOT EXISTS schedules (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, shift_date DATE, shift_name VARCHAR(100), status VARCHAR(50))");
    $db->exec("CREATE TABLE IF NOT EXISTS tasks (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, title VARCHAR(255), description TEXT, due_date DATE, status VARCHAR(50) DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, completed_at DATETIME)");
    try { $db->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(20) AFTER email"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN address TEXT AFTER phone"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN warning_msg TEXT AFTER role"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN position VARCHAR(100) AFTER full_name"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN salary INT DEFAULT 0 AFTER position"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE books ADD COLUMN price INT DEFAULT 0"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE members ADD COLUMN rank VARCHAR(20) DEFAULT 'Standard'"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE members ADD COLUMN status VARCHAR(20) DEFAULT 'Active'"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE books ADD COLUMN shelf_location VARCHAR(100) AFTER quantity"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE books ADD COLUMN ddc_code VARCHAR(50) AFTER shelf_location"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE books ADD COLUMN cover_image VARCHAR(255) DEFAULT NULL"); } catch(Exception $e) {}
    $db->exec("CREATE TABLE IF NOT EXISTS branches (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), address TEXT, lat DECIMAL(10,8), lng DECIMAL(11,8))");
    $db->exec("INSERT IGNORE INTO branches (id, name, address, lat, lng) VALUES (1, 'Cơ sở Hoàn Kiếm', 'Quận Hoàn Kiếm, Hà Nội', 21.0285, 105.8542), (2, 'Cơ sở Cầu Giấy', 'Quận Cầu Giấy, Hà Nội', 21.0333, 105.7927), (3, 'Cơ sở Thủ Đức', 'TP Thủ Đức, TP.HCM', 10.8494, 106.7938)");
    
    // --- KHO HÀNG & NHÀ CUNG CẤP ---
    $db->exec("CREATE TABLE IF NOT EXISTS suppliers (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), contact VARCHAR(100), address TEXT)");
    $db->exec("INSERT IGNORE INTO suppliers (id, name) VALUES (1, 'NXB Giáo Dục'), (2, 'NXB Trẻ'), (3, 'Nhà sách Fahasa')");
    $db->exec("CREATE TABLE IF NOT EXISTS book_imports (id INT AUTO_INCREMENT PRIMARY KEY, supplier_id INT, import_date DATE, total_amount INT, notes TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS import_details (id INT AUTO_INCREMENT PRIMARY KEY, import_id INT, book_id INT, quantity INT, unit_price INT)");
    
    // --- THƯ VIỆN SỐ & CỘNG ĐỒNG ---
    $db->exec("CREATE TABLE IF NOT EXISTS book_quotes (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, book_id INT, content TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    try { $db->exec("ALTER TABLE books ADD COLUMN digital_file VARCHAR(255) DEFAULT NULL"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE books ADD COLUMN is_digital TINYINT DEFAULT 0"); } catch(Exception $e) {}
    
    // --- HỆ THỐNG NHẬN SÁCH HIỆN ĐẠI (LOCKER & DELIVERY) ---
    $db->exec("CREATE TABLE IF NOT EXISTS borrow_requests (
        id INT AUTO_INCREMENT PRIMARY KEY, 
        member_id INT, 
        book_id INT, 
        pickup_method VARCHAR(20), -- Counter, Locker, Delivery
        delivery_address TEXT,
        locker_code VARCHAR(20),
        status VARCHAR(20) DEFAULT 'Pending', -- Pending, Approved, Ready, Shipping, Completed, Rejected
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // --- TÍNH NĂNG ĐỘC GIẢ NÂNG CAO ---
    $db->exec("CREATE TABLE IF NOT EXISTS reservations (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, book_id INT, status VARCHAR(20) DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS wishlist (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, book_id INT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS notifications (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, member_id INT, title VARCHAR(255), message TEXT, is_read TINYINT DEFAULT 0, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    try { $db->exec("ALTER TABLE members ADD COLUMN password VARCHAR(255) AFTER phone"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE members ADD COLUMN email VARCHAR(100) AFTER phone"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrowings ADD COLUMN renewal_count INT DEFAULT 0"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrowings ADD COLUMN fine_amount INT DEFAULT 0"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE attendance ADD COLUMN standin_id INT DEFAULT NULL"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN emergency_phone VARCHAR(20) AFTER phone"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE users ADD COLUMN preferences TEXT DEFAULT NULL"); } catch(Exception $e) {}
    try { $db->exec("ALTER TABLE members ADD COLUMN preferences TEXT DEFAULT NULL"); } catch(Exception $e) {}
    $db->exec("CREATE TABLE IF NOT EXISTS book_requests (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, title VARCHAR(255), author VARCHAR(255), status ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending', created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    try { $db->exec("ALTER TABLE borrow_requests ADD COLUMN ngay_hen_lay DATE AFTER locker_code"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrow_requests ADD COLUMN quantity INT DEFAULT 1 AFTER ngay_hen_lay"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrow_requests ADD COLUMN shipping_fee INT DEFAULT 0 AFTER quantity"); } catch(PDOException $e) {}
    try { $db->exec("ALTER TABLE borrow_requests ADD COLUMN deposit_amount INT DEFAULT 0 AFTER shipping_fee"); } catch(PDOException $e) {}
    // --- TÍNH NĂNG ĐÁNH GIÁ & SỰ KIỆN & TÀI CHÍNH ---
    $db->exec("CREATE TABLE IF NOT EXISTS book_reviews (id INT AUTO_INCREMENT PRIMARY KEY, member_id INT, book_id INT, rating INT, comment TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS events (id INT AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255), description TEXT, event_date DATETIME, location VARCHAR(100), max_participants INT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS event_participants (id INT AUTO_INCREMENT PRIMARY KEY, event_id INT, member_id INT, joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("CREATE TABLE IF NOT EXISTS transactions (id INT AUTO_INCREMENT PRIMARY KEY, type VARCHAR(50), amount INT, details TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)"); // Tracking all money flow
                                                                                            try { $db->exec("ALTER TABLE transactions ADD COLUMN member_id INT AFTER id"); } catch(PDOException $e) {}
    
    try { $db->exec("ALTER TABLE members ADD COLUMN user_id INT DEFAULT NULL"); } catch(PDOException $e) {}
    $db->exec("CREATE TABLE IF NOT EXISTS cham_cong (id INT AUTO_INCREMENT PRIMARY KEY, nhan_vien_id INT, thoi_gian_vao DATETIME, thoi_gian_ra DATETIME)");
    
    // --- CƠ CHẾ CHẠY TÁC VỤ TỰ ĐỘNG (1 LẦN/NGÀY) ĐỂ TỐI ƯU HIỆU SUẤT ---
    $todayDate = date('Y-m-d');
    $lastRun = $db->query("SELECT setting_value FROM settings WHERE setting_key = 'last_daily_cron'")->fetchColumn();
    
    if ($lastRun !== $todayDate) {
        // --- TỰ ĐỘNG HỦY YÊU CẦU MƯỢN ONLINE QUÁ HẠN (2 ngày) ---
        $expiredCutoff = date('Y-m-d', strtotime('-2 days'));
        $expired = $db->prepare("SELECT id, book_id FROM borrow_requests WHERE status NOT IN ('Completed', 'Rejected', 'Tu_Huy') AND ngay_hen_lay < ?");
        $expired->execute([$expiredCutoff]);
        $expired = $expired->fetchAll();
        foreach($expired as $ex) {
            $db->prepare("UPDATE borrow_requests SET status = 'Tu_Huy' WHERE id = ?")->execute([$ex['id']]);
            $db->prepare("INSERT INTO logs (user_id, action, details) VALUES (0, 'Hệ thống tự hủy yêu cầu', CONCAT('ID: ', ?))")->execute([$ex['id']]);
        }

        // --- TỰ ĐỘNG TÍNH PHẠT & BLACKLIST ---
        $overdues = $db->query("SELECT b.id, b.member_id, b.due_date, bk.price AS book_price FROM borrowings b LEFT JOIN books bk ON b.book_id = bk.id WHERE b.status = 'borrowed' AND b.due_date < '$todayDate'")->fetchAll();
        foreach($overdues as $ov) {
            $diff = floor((strtotime($todayDate) - strtotime($ov['due_date'])) / (60 * 60 * 24));
            if ($diff > 0) {
                $fine = calculate_fine_amount($diff, $ov['book_price'] ?? 0);
                $db->prepare("UPDATE borrowings SET fine_amount = ? WHERE id = ?")->execute([$fine, $ov['id']]);
                
                // Nếu quá hạn 30 ngày -> Blacklist
                if ($diff > 30) {
                    $db->prepare("UPDATE members SET status = 'Blacklist' WHERE id = ?")->execute([$ov['member_id']]);
                    $db->prepare("INSERT INTO logs (user_id, action, details) VALUES (0, 'BLACKLIST ĐỘC GIẢ', CONCAT('Member ID: ', ?, ' - Trễ: ', ?, ' ngày'))")->execute([$ov['member_id'], $diff]);
                }
            }
        }

        // --- TỰ ĐỘNG GỬI THÔNG BÁO NHẮC NHỞ (HẠN TRẢ & VIP) ---
        $remindDate = date('Y-m-d', strtotime('+2 days'));
        $reminds = $db->query("SELECT b.*, bk.title, m.email, m.preferences FROM borrowings b JOIN books bk ON b.book_id=bk.id JOIN members m ON b.member_id=m.id WHERE b.status='borrowed' AND b.due_date = '$remindDate'")->fetchAll();
        foreach($reminds as $r) {
            $title = "Nhắc nhở hạn trả";
            $msg = "Sách [{$r['title']}] của bạn sắp đến hạn trả vào ngày ".date('d/m/Y', strtotime($r['due_date'])).".";
            $check = $db->prepare("SELECT id FROM notifications WHERE member_id=? AND title=? AND DATE(created_at)=CURRENT_DATE");
            $check->execute([$r['member_id'], $title]);
            if(!$check->fetch()) {
                $db->prepare("INSERT INTO notifications (member_id, title, message) VALUES (?, ?, ?)")->execute([$r['member_id'], $title, $msg]);
                
                $prefs = safe_json_decode_array($r['preferences']);
                if (($prefs['email_notif'] ?? '1') === '1' && !empty($r['email'])) {
                    $mailBody = "<div style='font-family:sans-serif; padding:20px; background:#f8fafc;'><div style='max-width:500px; margin:auto; background:white; padding:30px; border-radius:10px; border-top:5px solid #f59e0b;'><h2 style='color:#b45309;'>Nhắc nhở hạn trả sách</h2><p>Hệ thống ghi nhận bạn đang mượn cuốn sách <strong>{$r['title']}</strong>.</p><p>Ngày hết hạn trả sách là: <strong>".date('d/m/Y', strtotime($r['due_date']))."</strong>.</p><p>Vui lòng sắp xếp thời gian trả hoặc gia hạn online trên hệ thống để tránh phát sinh phí phạt nhé!</p><br><p style='font-size:12px; color:#64748b;'>Trân trọng,<br>Ban Quản Trị Hệ Thống</p></div></div>";
                    sendRealEmailSMTP($r['email'], 'Nhắc nhở hạn trả sách', $mailBody);
                }
            }
        }

        $vipDate = date('Y-m-d', strtotime('+3 days'));
        $vips = $db->query("SELECT * FROM members WHERE expiry_date = '$vipDate'")->fetchAll();
        foreach($vips as $v) {
            $title = "Thông báo gia hạn VIP";
            $msg = "Gói thành viên VIP của bạn sắp hết hạn vào ngày ".date('d/m/Y', strtotime($v['expiry_date'])).", vui lòng nạp thêm để duy trì ưu đãi.";
            $check = $db->prepare("SELECT id FROM notifications WHERE member_id=? AND title=? AND DATE(created_at)=CURRENT_DATE");
            $check->execute([$v['id'], $title]);
            if(!$check->fetch()) {
                $db->prepare("INSERT INTO notifications (member_id, title, message) VALUES (?, ?, ?)")->execute([$v['id'], $title, $msg]);
                
                $prefs = safe_json_decode_array($v['preferences']);
                if (($prefs['email_notif'] ?? '1') === '1' && !empty($v['email'])) {
                    $mailBody = "<div style='font-family:sans-serif; padding:20px; background:#f8fafc;'><div style='max-width:500px; margin:auto; background:white; padding:30px; border-radius:10px; border-top:5px solid #3b82f6;'><h2 style='color:#1d4ed8;'>Thông báo gia hạn thẻ VIP</h2><p>Xin chào <strong>{$v['full_name']}</strong>,</p><p>Gói thành viên VIP của bạn sắp hết hạn vào ngày <strong>".date('d/m/Y', strtotime($v['expiry_date']))."</strong>.</p><p>Vui lòng nạp thêm tiền vào Ví Thư Viện và gia hạn để không bị gián đoạn các đặc quyền mượn sách nhé!</p><br><p style='font-size:12px; color:#64748b;'>Trân trọng,<br>Ban Quản Trị Hệ Thống</p></div></div>";
                    sendRealEmailSMTP($v['email'], 'Gia hạn Thẻ VIP - Thư viện', $mailBody);
                }
            }
        }
        
        // Đánh dấu đã chạy xong tác vụ trong ngày
        $db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('last_daily_cron', '$todayDate') ON DUPLICATE KEY UPDATE setting_value = '$todayDate'");
    }

    // --- TẠO TÀI KHOẢN KHÁCH HÀNG MẪU ---
    $checkMem = $db->query("SELECT id FROM members WHERE phone = '0987654321'")->fetch();
    if (!$checkMem) {
        $pass = password_hash('123456', PASSWORD_DEFAULT);
        $db->exec("INSERT INTO members (member_code, full_name, phone, password, rank, status, expiry_date) VALUES ('TV00001', 'Khách Hàng Mẫu', '0987654321', '$pass', 'Standard', 'Active', '2030-12-31')");
    }
}
initSystem();

function addLog($action, $details = '') {
    $db = getDB(); $stmt = $db->prepare("INSERT INTO logs (user_id, action, details) VALUES (?, ?, ?)");
    $stmt->execute([$_SESSION['user_id'] ?? 0, $action, $details]);
}

// ==================== TÍCH HỢP GỬI MAIL NGUYÊN BẢN (KHÔNG CẦN THƯ VIỆN) ====================
function sendRealEmailSMTP($to, $subject, $body) {
    $db = getDB();
    $settings = $db->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('smtp_host', 'smtp_email', 'smtp_pass', 'library_name')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $host = $settings['smtp_host'] ?? '';
    $user = $settings['smtp_email'] ?? '';
    $pass = $settings['smtp_pass'] ?? '';
    $libName = $settings['library_name'] ?? 'Elite Library';
    
    if(empty($host) || empty($user) || empty($pass) || empty($to)) return false;
    
    // Khởi tạo Socket qua cổng 465 (Bảo mật SSL)
    $port = 465;
    $socket = @fsockopen('ssl://' . $host, $port, $errno, $errstr, 10);
    if(!$socket) return false;
    
    stream_set_timeout($socket, 10);
    fread($socket, 256); // Bỏ qua Response kết nối
    fwrite($socket, "EHLO $host\r\n"); fread($socket, 256);
    fwrite($socket, "AUTH LOGIN\r\n"); fread($socket, 256);
    fwrite($socket, base64_encode($user) . "\r\n"); fread($socket, 256);
    fwrite($socket, base64_encode($pass) . "\r\n"); fread($socket, 256);
    fwrite($socket, "MAIL FROM: <$user>\r\n"); fread($socket, 256);
    fwrite($socket, "RCPT TO: <$to>\r\n"); fread($socket, 256);
    fwrite($socket, "DATA\r\n"); fread($socket, 256);
    
    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "From: =?UTF-8?B?".base64_encode($libName)."?= <$user>\r\n";
    $headers .= "To: <$to>\r\n";
    $headers .= "Subject: =?UTF-8?B?".base64_encode($subject)."?=\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n\r\n";
    
    fwrite($socket, $headers . $body . "\r\n.\r\n"); fread($socket, 256);
    fwrite($socket, "QUIT\r\n"); fclose($socket);
    return true;
}

// --- KIỂM TRA PHÂN QUYỀN GUEST ---
function isGuest() {
    // Nếu chưa đăng nhập hoặc có role là Guest thì trả về true
    return (!isset($_SESSION['user_id']) && !isset($_SESSION['member_id'])) || ($_SESSION['role'] === 'Guest');
}

// --- THUẬT TOÁN AI GỢI Ý SÁCH ---
function getBookRecommendations($db, $limit = 3) {
    $sql = "
        SELECT bk.title, COUNT(*) as frequency
        FROM borrowings b1
        JOIN borrowings b2 ON b1.member_id = b2.member_id AND b1.book_id != b2.book_id
        JOIN books bk ON b2.book_id = bk.id
        WHERE b1.status = 'borrowed' OR b1.status = 'returned'
        GROUP BY bk.id
        ORDER BY frequency DESC
        LIMIT $limit
    ";
    return $db->query($sql)->fetchAll();
}

$settings = getDB()->query("SELECT * FROM settings")->fetchAll(PDO::FETCH_KEY_PAIR);
if (!defined('LIB_NAME')) define('LIB_NAME', $settings['library_name'] ?? (defined('LIBRARY_NAME') ? LIBRARY_NAME : 'ELITE LIBRARY'));
if (!defined('FINE_RATE')) define('FINE_RATE', (int)($settings['fine_rate'] ?? 5000));
if (!defined('THEME_COLOR')) define('THEME_COLOR', $settings['theme_color'] ?? (defined('DEFAULT_THEME') ? DEFAULT_THEME : '#4f46e5'));
if (!defined('MAX_BOOKS')) define('MAX_BOOKS', (int)($settings['max_books'] ?? 5));
if (!defined('LOAN_DAYS')) define('LOAN_DAYS', (int)($settings['default_loan_days'] ?? 14));
if (!defined('SHIFT_MORNING')) define('SHIFT_MORNING', $settings['shift_morning_start'] ?? '08:00');
if (!defined('SHIFT_AFTERNOON')) define('SHIFT_AFTERNOON', $settings['shift_afternoon_start'] ?? '13:30');
if (!defined('SHIFT_EVENING')) define('SHIFT_EVENING', $settings['shift_evening_start'] ?? '18:00');
if (!defined('LIB_RULES')) define('LIB_RULES', $settings['library_rules'] ?? "1. Xuất trình thẻ thư viện khi mượn sách.\n2. Giữ gìn tài liệu cẩn thận, không gạch xóa, làm rách.\n3. Trả sách đúng hạn. Quá hạn sẽ bị phạt tiền theo ngày.\n4. Làm mất hoặc hỏng sách sẽ phải bồi thường theo quy định.\n5. Giữ trật tự, không làm ồn trong khu vực đọc sách.");

$db = getDB();

// --- LOGIC HẠNG THẺ THỰC TẾ ---
function getMemberLimits($rank) {
    if ($rank === 'VIP') return ['max' => 15, 'days' => 30, 'label' => 'Thượng lưu'];
    return ['max' => 5, 'days' => 14, 'label' => 'Tiêu chuẩn'];
}

function sanitize($data) { return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8'); }
function sanitize_text_field($data) { return htmlspecialchars(strip_tags(trim((string)$data)), ENT_QUOTES, 'UTF-8'); }
function safe_json_decode_array($value) {
    if (!is_string($value) || trim($value) === '') {
        return [];
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
}
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}
function verify_csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    $submitted = $_POST['csrf_token'] ?? '';
    if ($submitted !== '') {
        return hash_equals($_SESSION['csrf_token'], $submitted);
    }

    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer !== '') {
        $refererHost = parse_url($referer, PHP_URL_HOST);
        $serverHost = $_SERVER['HTTP_HOST'] ?? '';
        if ($refererHost && $serverHost && strcasecmp($refererHost, $serverHost) === 0) {
            return true;
        }
    }

    return false;
}
function calculate_fine_amount($daysLate, $bookPrice = 0) {
    $fine = max(0, (int)$daysLate) * FINE_RATE;
    $bookPrice = max(0, (int)$bookPrice);
    return $bookPrice > 0 ? min($fine, $bookPrice) : $fine;
}
function is_valid_shelf_location($value) {
    $value = trim((string)$value);
    if ($value === '') return true; // Optional field
    if (mb_strlen($value) > 100) return false;
    return (bool)preg_match('/^[0-9A-Za-zÀ-ỹ\s._\/-]+$/u', $value);
}
function redirect($url) { header("Location: $url"); exit; }
function setFlash($type, $message) { $_SESSION['flash'] = ['type' => $type, 'message' => $message]; }
function getFlash() { $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $flash; }

// Validate an external image URL: checks URL format, performs HEAD request,
// verifies Content-Type is an allowed image MIME and size is within limit.
function is_valid_image_url($url, &$reason = null) {
    $reason = '';
    if (empty($url)) return false;
    if (!filter_var($url, FILTER_VALIDATE_URL)) { $reason = 'URL không hợp lệ'; return false; }
    $parts = parse_url($url);
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'])) { $reason = 'Yêu cầu URL dạng http/https'; return false; }

    // Use cURL HEAD request
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_exec($ch);
    if (curl_errno($ch)) { $reason = 'Không thể truy vấn URL ảnh'; curl_close($ch); return false; }
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $contentLength = curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
    curl_close($ch);

    if (!$contentType) { $reason = 'Không đọc được Content-Type'; return false; }
    $contentType = strtolower($contentType);
    // Disallow SVG via external URL to avoid inline script risks
    $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp','image/avif'];
    if (!in_array($contentType, $allowed)) { $reason = 'Loại tệp ảnh không được chấp nhận (không cho phép SVG)'; return false; }

    // Limit size to 5MB if available
    if ($contentLength > 0 && $contentLength > 5 * 1024 * 1024) { $reason = 'Kích thước ảnh vượt quá 5MB'; return false; }
    return true;
}

// ==================== ACTIONS (GET) - XUẤT EXCEL ====================
if (isset($_GET['action']) && isset($_SESSION['user_id'])) {
    $action = $_GET['action'];
    if (in_array($action, ['export_books', 'export_members', 'export_borrowings', 'export_staff'])) {
        header('Content-Type: text/csv; charset=utf-8');
        $filename = 'Library_Export_' . str_replace('export_', '', $action) . '_' . date('Ymd_His') . '.csv';
        header("Content-Disposition: attachment; filename=$filename");
        echo "\xEF\xBB\xBF"; // BOM for UTF-8
        $output = fopen('php://output', 'w');
        
        $db = getDB();
        if ($action === 'export_books') {
            fputcsv($output, ['ID', 'Tên sách', 'Tác giả', 'ISBN', 'SL', 'Giá']);
            $rows = $db->query("SELECT id, title, author, isbn, quantity, price FROM books")->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($action === 'export_members') {
            fputcsv($output, ['ID', 'Họ tên', 'SĐT', 'Hạng', 'Hạn thẻ']);
            $rows = $db->query("SELECT id, full_name, phone, rank, expiry_date FROM members")->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($action === 'export_borrowings') {
            fputcsv($output, ['ID', 'Độc giả', 'Sách', 'Ngày mượn', 'Hạn trả', 'TT']);
            $rows = $db->query("SELECT b.id, m.full_name, bk.title, b.borrow_date, b.due_date, b.status FROM borrowings b JOIN members m ON b.member_id=m.id JOIN books bk ON b.book_id=bk.id")->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($action === 'export_staff') {
            fputcsv($output, ['ID', 'Họ tên', 'Vị trí', 'Lương', 'Email']);
            $rows = $db->query("SELECT id, full_name, position, salary, email FROM users WHERE role='librarian'")->fetchAll(PDO::FETCH_ASSOC);
        }
        
        foreach ($rows as $row) { fputcsv($output, $row); }
        fclose($output); exit;
    }
}

// ==================== ACTIONS (POST) ====================
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = getDB(); $action = $_POST['action'] ?? '';

    if (!isset($_POST['ajax_action']) || $_POST['ajax_action'] !== 'chatbot') {
        if (!verify_csrf_token()) {
            setFlash('error', 'Phiên làm việc đã hết hạn hoặc yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.');
            $targetPage = $_GET['page'] ?? 'dashboard';
            redirect("?page={$targetPage}");
        }
    }
    
    // --- CHATBOT AI API ---
    if (isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'chatbot') {
        header('Content-Type: application/json; charset=utf-8');
        $msg = mb_strtolower(trim($_POST['message'] ?? ''), 'UTF-8');
        $response = "Xin lỗi, tôi chưa hiểu ý bạn. Hãy thử chọn các gợi ý bên dưới hoặc hỏi: 'tìm sách [tên]', 'gợi ý sách', 'khuyến mãi', 'nội quy' nhé!";
        
        if (strpos($msg, 'gợi ý') !== false || strpos($msg, 'sách hay') !== false) {
            $recs = getBookRecommendations($db, 3);
            if (count($recs) > 0) {
                $response = "Dưới đây là một số tựa sách mượn nhiều nhất dạo gần đây:\n";
                foreach($recs as $r) { $response .= "- " . $r['title'] . "\n"; }
            } else {
                $response = "Hiện tại thư viện chưa có đủ dữ liệu mượn để gợi ý. Bạn có muốn tìm thể loại cụ thể không?";
            }
        } elseif (strpos($msg, 'tư vấn') !== false || strpos($msg, 'sử dụng') !== false || strpos($msg, 'hướng dẫn') !== false && strpos($msg, 'mượn') === false) {
            $response = "Chào bạn! Để sử dụng hệ thống thư viện hiệu quả:\n1. Tìm sách qua thanh tìm kiếm.\n2. Chọn sách và bấm 'Mượn'.\n3. Chọn phương thức nhận sách (tại quầy, tủ locker thông minh hoặc giao tận nhà).\nNếu cần thêm hỗ trợ, đừng ngại hỏi mình!";
        } elseif (strpos($msg, 'khuyến mãi') !== false || strpos($msg, 'ưu đãi') !== false || strpos($msg, 'vip') !== false) {
            $vipFee = (int)($settings['vip_upgrade_fee'] ?? 150000);
            $response = "🎉 ƯU ĐÃI THÀNH VIÊN VIP 🎉\nChỉ với " . number_format($vipFee) . "đ, bạn sẽ được nâng cấp thẻ Thượng lưu (VIP):\n- Mượn tối đa 15 cuốn sách cùng lúc.\n- Tăng thời gian mượn lên 30 ngày.\n- Ưu tiên xử lý đơn mượn online nhanh nhất!\nHãy nạp tiền vào Ví Thư Viện ngay nhé!";
        } elseif (strpos($msg, 'mua hàng') !== false || strpos($msg, 'mượn online') !== false || strpos($msg, 'giao hàng') !== false || strpos($msg, 'phương thức') !== false || strpos($msg, 'mua online') !== false) {
            $response = "Quy trình Giao dịch/Mượn sách Online cực kỳ dễ dàng:\nBước 1: Đăng nhập và tìm sách bạn thích, bấm 'Mượn sách'.\nBước 2: Chọn phương thức nhận sách (Giao hàng tận nơi hoặc Locker).\nBước 3: Hệ thống sẽ tự tính tiền Cọc + phí Ship. Bạn chỉ cần quét mã QR VietQR để thanh toán vào Ví Thư Viện.\nSách sẽ được đóng gói giao ngay!";
        } elseif (strpos($msg, 'quy định') !== false || strpos($msg, 'nội quy') !== false || strpos($msg, 'luật') !== false) {
            $response = "Nội quy thư viện hiện hành:\n" . LIB_RULES;
        } elseif (strpos($msg, 'phạt') !== false || strpos($msg, 'trễ hạn') !== false) {
            $response = "Quy định phạt: Trễ hạn trả sách sẽ bị phạt " . number_format(FINE_RATE) . "đ/ngày cho mỗi cuốn sách nhé.";
        } elseif (strpos($msg, 'tìm sách') !== false || strpos($msg, 'có sách') !== false) {
            $keyword = trim(str_replace(['tìm sách', 'có sách', 'không', 'cho', 'tôi', 'mình', '?'], '', $msg));
            if (empty($keyword) || mb_strlen($keyword) < 2) {
                $response = "Bạn muốn tìm cuốn sách nào? Hãy gõ: 'tìm sách [tên sách]' nhé.";
            } else {
                $stmt = $db->prepare("SELECT title, quantity, shelf_location FROM books WHERE title LIKE ? LIMIT 3");
                $stmt->execute(["%$keyword%"]);
                $books = $stmt->fetchAll();
                if (count($books) > 0) {
                    $response = "Mình tìm thấy các sách sau:\n";
                    foreach($books as $b) {
                        $response .= "- {$b['title']} (Còn {$b['quantity']} cuốn, tại kệ: {$b['shelf_location']})\n";
                    }
                } else {
                    $response = "Tiếc quá, thư viện hiện không có sách nào tên giống '$keyword'.";
                }
            }
        } elseif (strpos($msg, 'chào') !== false || strpos($msg, 'hello') !== false || strpos($msg, 'hi') !== false) {
            $response = "Xin chào! Mình là Nhân viên Chăm sóc khách hàng ảo của " . LIB_NAME . " 🤖\nBạn cần mình hỗ trợ tư vấn sử dụng, xem khuyến mãi thẻ VIP hay hướng dẫn mượn sách online?";
        }
        
        echo json_encode(['reply' => nl2br(htmlspecialchars($response))]);
        exit;
    }
    
    if ($action === 'login') {
        $loginType = $_POST['login_type'] ?? 'member'; // Mặc định là độc giả
        $username = sanitize($_POST['username']);
        $password = $_POST['password'];

        if ($loginType === 'staff') {
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ?"); $stmt->execute([$username]);
            $u = $stmt->fetch(); 
            if ($u && password_verify($password, $u['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $u['id']; $_SESSION['username'] = $u['username']; $_SESSION['role'] = $u['role']; $_SESSION['full_name'] = $u['full_name'];
                addLog('Đăng nhập hệ thống'); 
                
                if ($u['role'] === 'librarian') {
                    $checkOpen = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND check_out IS NULL ORDER BY id DESC LIMIT 1");
                    $checkOpen->execute([$u['id']]);
                    if (!$checkOpen->fetch()) {
                        $check = $db->prepare("SELECT id FROM attendance WHERE user_id = ? AND date = CURRENT_DATE");
                        $check->execute([$u['id']]);
                        if (!$check->fetch()) {
                            $status = 'Present';
                            $sched = $db->prepare("SELECT shift_name FROM schedules WHERE user_id = ? AND shift_date = CURRENT_DATE AND status = 'Assigned'");
                            $sched->execute([$u['id']]);
                            $sRow = $sched->fetch();
                            if($sRow) {
                                $shiftTimeStr = '';
                                preg_match('/(\d{1,2}:\d{2})/', $sRow['shift_name'], $matches);
                                if ($matches) { $shiftTimeStr = $matches[1]; }
                                else {
                                    if(strpos($sRow['shift_name'], 'Sáng') !== false) $shiftTimeStr = SHIFT_MORNING;
                                    elseif(strpos($sRow['shift_name'], 'Chiều') !== false) $shiftTimeStr = SHIFT_AFTERNOON;
                                    elseif(strpos($sRow['shift_name'], 'Tối') !== false) $shiftTimeStr = SHIFT_EVENING;
                                    else $shiftTimeStr = '08:00';
                                }
                                $startTime = strtotime(date('Y-m-d ').$shiftTimeStr);
                                if(time() > $startTime + 600) $status = 'Late';
                            }
                            $db->prepare("INSERT INTO attendance (user_id, date, check_in, status) VALUES (?, ?, ?, ?)")
                               ->execute([$u['id'], date('Y-m-d'), date('H:i:s'), $status]);
                            addLog('Tự động chấm công', 'Trạng thái: '.$status);
                        }
                    }
                }
                redirect('?page=dashboard');
            } else {
                setFlash('error', 'Sai tài khoản hoặc mật khẩu Nhân viên!');
            }
        } else {
            // Đăng nhập tài khoản Độc giả (Khách hàng)
            $stmt = $db->prepare("SELECT * FROM members WHERE member_code = ? OR phone = ?");
            $stmt->execute([$username, $username]);
            $m = $stmt->fetch();
            // Cho phép đăng nhập bằng SĐT nếu chưa có mật khẩu, hoặc pass nếu có
            if ($m && ($password === $m['phone'] || ($m['password'] && password_verify($password, $m['password'])))) {
                session_regenerate_id(true);
                $_SESSION['member_id'] = $m['id']; $_SESSION['role'] = 'member'; $_SESSION['full_name'] = $m['full_name'];
                setFlash('success', 'Chào mừng độc giả '.$m['full_name'].' quay lại!');
                redirect('?page=opac');
            } else {
                setFlash('error', 'Sai tài khoản hoặc mật khẩu!');
            }
        }
    } elseif ($action === 'register') {
        $phone = sanitize($_POST['username']);
        $check = $db->prepare("SELECT id FROM members WHERE phone = ?");
        $check->execute([$phone]);
        if ($check->fetch()) {
            setFlash('error', 'Số điện thoại này đã được đăng ký!');
            redirect('?page=register');
        } else {
            $mCode = 'TV' . strtoupper(substr(uniqid(), -5));
            $email = sanitize($_POST['email'] ?? '');
            
            $db->prepare("INSERT INTO members (member_code, full_name, phone, email, password, expiry_date, rank, status) VALUES (?, ?, ?, ?, ?, DATE_ADD(CURRENT_DATE, INTERVAL 1 YEAR), 'Standard', 'Active')")
               ->execute([$mCode, sanitize($_POST['full_name']), $phone, $email, password_hash($_POST['password'], PASSWORD_DEFAULT)]);
            
            $newMemId = $db->lastInsertId();
            
            // --- GỬI MAIL KÍCH HOẠT KÈM MÃ QR THẺ THƯ VIỆN THỰC TẾ ---
            if (!empty($email)) {
                $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=MEM-" . $newMemId;
                $mailBody = "<div style='font-family:sans-serif; text-align:center; padding:20px; background:#f8fafc;'>
                    <div style='max-width:500px; margin:auto; background:white; padding:30px; border-radius:10px; border-top:5px solid #ec4899;'>
                        <h2 style='color:#be185d;'>Chào mừng đến với ".LIB_NAME."!</h2>
                        <p>Xin chào <strong>".sanitize($_POST['full_name'])."</strong>,</p>
                        <p>Tài khoản thẻ thư viện số của bạn đã được kích hoạt thành công.</p>
                        <div style='background:#f1f5f9; padding:15px; border-radius:8px; margin:20px 0;'><p style='margin:5px 0;'>Mã thẻ: <strong>$mCode</strong></p><p style='margin:5px 0;'>SĐT Đăng nhập: <strong>$phone</strong></p></div>
                        <p>Dưới đây là <strong>Mã QR Thẻ Thư Viện</strong> thực tế của bạn. Quý khách vui lòng lưu ảnh này để mượn sách tại quầy:</p>
                        <img src='$qrUrl' style='width:150px; height:150px; border:2px solid #e2e8f0; border-radius:10px; margin:20px 0;' />
                        <p style='font-size:12px; color:#64748b;'>Trân trọng,<br>Ban Quản Trị Hệ Thống</p>
                    </div></div>";
                sendRealEmailSMTP($email, 'Thẻ Thư Viện Số - ' . LIB_NAME, $mailBody);
            }
            
            // Sau khi đăng ký xong: luôn yêu cầu đăng nhập lại (không tự động đăng nhập)
            if (isset($_SESSION['user_id'])) {
                // Nếu staff đang đăng nhập và tạo member thì chuyển về trang quản lý members
                setFlash('success', 'Đăng ký thành công! Đã gửi thẻ thư viện đến Email của bạn.');
                redirect('?page=members');
            } else {
                // Với đăng ký công khai: yêu cầu người dùng đăng nhập lại
                setFlash('success', 'Đăng ký thành công! Vui lòng đăng nhập để tiếp tục.');
                redirect('?page=login');
            }
        }
    
    } elseif ($action === 'forgot_password') {
        $username = sanitize($_POST['username']);
        $fullName = sanitize($_POST['full_name']);
        
        $stmt = $db->prepare("SELECT id FROM users WHERE (username = ? OR phone = ?) AND full_name = ?");
        $stmt->execute([$username, $username, $fullName]);
        $u = $stmt->fetch();
        
        if ($u) {
            $_SESSION['reset_account'] = ['id' => $u['id'], 'type' => 'users'];
            redirect('?page=reset_password');
        } else {
            $stmt = $db->prepare("SELECT id FROM members WHERE (member_code = ? OR phone = ?) AND full_name = ?");
            $stmt->execute([$username, $username, $fullName]);
            $m = $stmt->fetch();
            if ($m) {
                $_SESSION['reset_account'] = ['id' => $m['id'], 'type' => 'members'];
                redirect('?page=reset_password');
            } else {
                setFlash('error', 'Không tìm thấy tài khoản khớp với thông tin bạn cung cấp!');
                redirect('?page=forgot_password');
            }
        }
    } elseif ($action === 'reset_password_confirm') {
        if (!isset($_SESSION['reset_account'])) redirect('?page=forgot_password');
        $newPass = $_POST['new_password'];
        if ($newPass !== $_POST['confirm_password']) {
            setFlash('error', 'Mật khẩu xác nhận không khớp!');
            redirect('?page=reset_password');
        } else {
            $table = $_SESSION['reset_account']['type'] === 'users' ? 'users' : 'members';
            $id = (int)$_SESSION['reset_account']['id'];
            $db->prepare("UPDATE $table SET password = ? WHERE id = ?")->execute([password_hash($newPass, PASSWORD_DEFAULT), $id]);
            unset($_SESSION['reset_account']);
            setFlash('success', 'Đặt lại mật khẩu thành công! Vui lòng đăng nhập lại.');
            redirect('?page=login');
        }
    } elseif (isset($_SESSION['user_id']) || isset($_SESSION['member_id'])) {
        // Bảo vệ các thao tác của nhân viên, không cho phép member gửi request
        $staffActions = ['add_book', 'edit_book', 'delete_book', 'add_member', 'edit_member', 'delete_member', 'borrow_book', 'return_book', 'report_lost', 'report_damaged', 'staff_checkin', 'staff_checkout', 'clear_warning', 'register_shift', 'register_weekly_shift', 'delete_schedule', 'complete_task'];
        if (isset($_SESSION['role']) && $_SESSION['role'] === 'member' && in_array($action, $staffActions)) {
            setFlash('error', 'Bạn không có quyền thực hiện thao tác này!');
            redirect('?page=dashboard');
        }

        // --- SÁCH ---
        if ($action === 'add_book') {
            $isbn = sanitize($_POST['isbn']);
            $check = $db->prepare("SELECT title FROM books WHERE isbn = ?");
            $check->execute([$isbn]);
            $existing = $check->fetch();
            
            if ($existing) {
                setFlash('error', "Lỗi: Mã sách (ISBN) '$isbn' đã tồn tại! Sách trùng tên: <strong>" . $existing['title'] . "</strong>");
            } else {
                // Validate quantity: must be integer > 0
                $qty = (int)$_POST['quantity'];
                if ($qty <= 0) {
                    setFlash('error', 'Giá trị phải lớn hơn hoặc bằng 1!');
                    redirect('?page=books');
                }

                $shelfLocation = sanitize_text_field($_POST['shelf_location'] ?? '');
                if (!is_valid_shelf_location($shelfLocation)) {
                    setFlash('error', 'Vị trí Kệ/Ngăn không hợp lệ!');
                    redirect('?page=books');
                }

                $cover = sanitize($_POST['cover_image'] ?? '');
                if (!empty($cover)) {
                    $reason = '';
                    if (!is_valid_image_url($cover, $reason)) {
                        setFlash('error', 'Ảnh bìa không hợp lệ: ' . $reason);
                        redirect('?page=books');
                    }
                }

                $db->prepare("INSERT INTO books (isbn, title, author, category_id, quantity, shelf_location, ddc_code, price, cover_image) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                   ->execute([$isbn, sanitize_text_field($_POST['title']), sanitize_text_field($_POST['author']), (int)$_POST['category_id'], $qty, $shelfLocation, sanitize_text_field($_POST['ddc_code']), (int)$_POST['price'], $cover]);
                addLog('Thêm sách', $_POST['title']); setFlash('success', 'Đã thêm sách thành công!');
            }
        } elseif ($action === 'edit_book') {
            // Validate quantity before updating
            $qty = (int)$_POST['quantity'];
            if ($qty <= 0) {
                setFlash('error', 'Số lượng sách phải là số nguyên dương lớn hơn 0!');
                redirect('?page=books');
            }

            $shelfLocation = sanitize_text_field($_POST['shelf_location'] ?? '');
            if (!is_valid_shelf_location($shelfLocation)) {
                setFlash('error', 'Vị trí Kệ/Ngăn không hợp lệ!');
                redirect('?page=books');
            }

            $cover = sanitize($_POST['cover_image'] ?? '');
            if (!empty($cover)) {
                $reason = '';
                if (!is_valid_image_url($cover, $reason)) {
                    setFlash('error', 'Ảnh bìa không hợp lệ: ' . $reason);
                    redirect('?page=books');
                }
            }

            $db->prepare("UPDATE books SET title=?, author=?, category_id=?, isbn=?, quantity=?, shelf_location=?, ddc_code=?, price=?, cover_image=? WHERE id=?")
                    ->execute([sanitize_text_field($_POST['title']), sanitize_text_field($_POST['author']), (int)$_POST['category_id'], sanitize_text_field($_POST['isbn']), $qty, $shelfLocation, sanitize_text_field($_POST['ddc_code']), (int)$_POST['price'], $cover, (int)$_POST['id']]);
            addLog('Sửa sách', 'ID: ' . $_POST['id']); setFlash('success', 'Đã cập nhật thông tin sách!');
        } elseif ($action === 'delete_book') {
            $check = $db->prepare("SELECT COUNT(*) FROM borrowings WHERE book_id = ? AND status = 'borrowed'"); $check->execute([(int)$_POST['id']]);
            if ($check->fetchColumn() > 0) { setFlash('error', 'Không thể xóa! Sách này đang có người mượn.'); } 
            else {
                $db->prepare("DELETE FROM books WHERE id = ?")->execute([(int)$_POST['id']]);
                addLog('Xóa sách', 'ID: ' . $_POST['id']); setFlash('success', 'Đã xóa sách thành công!');
            }
        
        }
        
        // --- NHẬP KHO (INVENTORY) ---
        elseif ($action === 'import_books' && $_SESSION['role'] === 'admin') {
            $supplier_id = (int)$_POST['supplier_id'];
            $import_date = $_POST['import_date'];
            $total = 0;
            $items = $_POST['items']; // array: book_id => [qty, price]
            
            $db->prepare("INSERT INTO book_imports (supplier_id, import_date, total_amount) VALUES (?, ?, ?)")->execute([$supplier_id, $import_date, 0]);
            $import_id = $db->lastInsertId();
            
            foreach ($items as $book_id => $data) {
                if ($data['qty'] > 0) {
                    $qty = (int)$data['qty']; $uPrice = (int)$data['price'];
                    $db->prepare("INSERT INTO import_details (import_id, book_id, quantity, unit_price) VALUES (?, ?, ?, ?)")->execute([$import_id, $book_id, $qty, $uPrice]);
                    $db->prepare("UPDATE books SET quantity = quantity + ? WHERE id = ?")->execute([$qty, $book_id]);
                    $total += $qty * $uPrice;
                }
            }
            $db->prepare("UPDATE book_imports SET total_amount = ? WHERE id = ?")->execute([$total, $import_id]);
            addLog('Nhập kho sách', 'ID Nhập: '.$import_id); setFlash('success', 'Đã nhập kho thành công! Tổng giá trị: '.number_format($total).'đ');
        
        // --- ĐỘC GIẢ ---
        } elseif ($action === 'add_member') {
            $phone = sanitize($_POST['phone']);
            $check = $db->prepare("SELECT full_name FROM members WHERE phone = ?");
            $check->execute([$phone]);
            $existing = $check->fetch();
            
            if ($existing && !empty($phone)) {
                setFlash('error', "Lỗi: Số điện thoại '$phone' đã được đăng ký cho độc giả: <strong>" . $existing['full_name'] . "</strong>");
            } else {
                $mCode = 'TV' . strtoupper(substr(uniqid(), -5));
                $db->prepare("INSERT INTO members (member_code, full_name, phone, expiry_date, rank, status) VALUES (?, ?, ?, ?, ?, ?)")
                   ->execute([$mCode, sanitize($_POST['full_name']), $phone, $_POST['expiry_date'], $_POST['rank'], $_POST['status']]);
                addLog('Thêm độc giả', $_POST['full_name']); setFlash('success', 'Đã tạo thẻ độc giả: ' . $mCode);
            }
        } elseif ($action === 'edit_member') {
            $phone = sanitize($_POST['phone']);
            $id = (int)$_POST['id'];
            $check = $db->prepare("SELECT full_name FROM members WHERE phone = ? AND id != ?");
            $check->execute([$phone, $id]);
            $existing = $check->fetch();
            
            if ($existing && !empty($phone)) {
                setFlash('error', "Lỗi: Số điện thoại '$phone' đã được dùng bởi độc giả khác: <strong>" . $existing['full_name'] . "</strong>");
            } else {
                $db->prepare("UPDATE members SET full_name=?, phone=?, expiry_date=?, rank=?, status=? WHERE id=?")
                   ->execute([sanitize($_POST['full_name']), $phone, $_POST['expiry_date'], $_POST['rank'], $_POST['status'], $id]);
                addLog('Sửa độc giả', 'ID: ' . $id); setFlash('success', 'Đã cập nhật thông tin độc giả!');
            }
        } elseif ($action === 'delete_member') {
            $check = $db->prepare("SELECT COUNT(*) FROM borrowings WHERE member_id = ? AND status = 'borrowed'"); $check->execute([(int)$_POST['id']]);
            if ($check->fetchColumn() > 0) { setFlash('error', 'Không thể xóa! Độc giả này đang mượn sách chưa trả.'); } 
            else {
                $db->prepare("DELETE FROM members WHERE id = ?")->execute([(int)$_POST['id']]);
                addLog('Xóa độc giả', 'ID: ' . $_POST['id']); setFlash('success', 'Đã xóa thẻ độc giả thành công!');
            }

        // --- MƯỢN / TRẢ / BÁO MẤT SÁCH ---
        } elseif ($action === 'borrow_book') {
            $member_id = (int)$_POST['member_id'];
            $book_id = (int)$_POST['book_id'];
            $m = $db->prepare("SELECT * FROM members WHERE id = ?"); $m->execute([$member_id]); $member = $m->fetch();

            // 1. Kiểm tra tồn tại và trạng thái thẻ (so sánh không phân biệt hoa thường)
            if (!$member) {
                setFlash('error', 'Độc giả không tồn tại.');
            } elseif (strtolower($member['status'] ?? '') !== 'active') {
                setFlash('error', 'KHÔNG THỂ CHO MƯỢN! Tài khoản này đang bị KHÓA do vi phạm quy định.');
            } else {
                // 2. Kiểm tra nợ quá hạn
                $checkOverdue = $db->prepare("SELECT COUNT(*) FROM borrowings WHERE member_id = ? AND status = 'borrowed' AND due_date < CURRENT_DATE");
                $checkOverdue->execute([$member_id]);
                if ($checkOverdue->fetchColumn() > 0) {
                    setFlash('error', 'KHÔNG THỂ CHO MƯỢN! Độc giả này đang có sách quá hạn chưa trả.');
                } else {
                    // 3. Kiểm tra hạn mức dựa trên hạng thẻ
                    $rank = $member['rank'] ?: 'Standard';
                    $limits = getMemberLimits($rank);
                    $check = $db->prepare("SELECT COUNT(*) FROM borrowings WHERE member_id = ? AND status = 'borrowed'");
                    $check->execute([$member_id]);
                    
                    if ($check->fetchColumn() >= $limits['max']) {
                        setFlash('error', "Độc giả hạng {$limits['label']} đã mượn tối đa {$limits['max']} cuốn!");
                    } else {
                        $due_date = date('Y-m-d', strtotime("+{$limits['days']} days"));
                        $qty = max(1, (int)($_POST['quantity'] ?? 1));
                        $borrowDate = $_POST['borrow_date'] ?? date('Y-m-d');
                        
                        // ÁP DỤNG ƯU ĐÃI NHÂN VIÊN: Miễn phí cọc
                        $deposit = (int)$_POST['deposit'];
                        if ($rank === 'Staff') {
                            $deposit = 0;
                        }

                        $db->beginTransaction();
                        try {
                            $lock = $db->prepare("SELECT id, quantity FROM books WHERE id = ? FOR UPDATE");
                            $lock->execute([$book_id]);
                            $bookRow = $lock->fetch();
                            if (!$bookRow) {
                                throw new RuntimeException('Sách không tồn tại.');
                            }

                            $availStmt = $db->prepare("SELECT (quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = books.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = books.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) FROM books WHERE id = ? FOR UPDATE");
                            $availStmt->execute([$book_id]);
                            $avail = (int)$availStmt->fetchColumn();
                            if ($avail < $qty) {
                                throw new RuntimeException('Lỗi: Sách này hiện chỉ còn ' . max(0, $avail) . ' cuốn trong kho, không đủ số lượng bạn muốn mượn!');
                            }

                            $db->prepare("INSERT INTO borrowings (member_id, book_id, borrow_date, due_date, deposit, quantity, status) VALUES (?, ?, ?, ?, ?, ?, 'borrowed')")
                               ->execute([$member_id, $book_id, $borrowDate, $due_date, $deposit, $qty]);
                            $db->commit();
                            addLog('Lập phiếu mượn', 'Độc giả: '.$member['full_name'] . ($rank === 'Staff' ? ' (Ưu đãi NV)' : '')); 
                            setFlash('success', 'Đã lập phiếu mượn thành công!' . ($rank === 'Staff' ? ' (Đã áp dụng ưu đãi miễn cọc)' : ''));
                        } catch (Throwable $e) {
                            if ($db->inTransaction()) $db->rollBack();
                            setFlash('error', $e->getMessage());
                        }
                    }
                }
            }
            
        } elseif ($action === 'return_book') {
            $stmt = $db->prepare("SELECT borrow_date, due_date, deposit, member_id, book_id FROM borrowings WHERE id = ?"); $stmt->execute([(int)$_POST['id']]);
            $borrowData = $stmt->fetch();
            $due = new DateTime($borrowData['due_date']); 
            $ret = new DateTime($_POST['return_date']);
            $qtyStmt = $db->prepare("SELECT quantity FROM books WHERE id = ? FOR UPDATE");
            $qtyStmt->execute([(int)$bData['book_id']]);
            $currentQty = (int)$qtyStmt->fetchColumn();
            $newQty = max(0, $currentQty - (int)$bData['quantity']);
            $db->prepare("UPDATE books SET quantity = ? WHERE id = ?")->execute([$newQty, $bData['book_id']]);
            $fee = 0;
            if ($ret > $due) {
                $lateDays = $due->diff($ret)->days;
                $bookPriceStmt = $db->prepare("SELECT price FROM books WHERE id = ?");
                $bookPriceStmt->execute([(int)$borrowData['book_id']]);
                $fee = calculate_fine_amount($lateDays, $bookPriceStmt->fetchColumn());
            }
            
            $deposit = $borrowData['deposit'] ?? 0;
            $refund = $deposit - $fee;
            $bookPrice = (int)$bookPriceStmt->fetchColumn();
            if ($bookPrice > 0 && $fine > $bookPrice) {
                $fine = $bookPrice;
            }

            if ($fee > 0) {
                $mStmt = $db->prepare("SELECT balance FROM members WHERE id = ?");
                $mStmt->execute([$borrowData['member_id']]);
                $balance = (int)$mStmt->fetchColumn();

                if ($balance >= $fee) {
                    $db->prepare("UPDATE members SET balance = balance - ? WHERE id = ?")->execute([$fee, $borrowData['member_id']]);
                    $db->prepare("INSERT INTO transactions (member_id, type, amount, details) VALUES (?, 'Đóng phạt', ?, 'Trừ Ví tự động: Phạt trả sách trễ hạn')")->execute([$borrowData['member_id'], $fee]);
                    $refund = $deposit; // Trả lại nguyên cọc
                    $walletDeducted = true;
                }
            }
            
            $db->prepare("UPDATE borrowings SET return_date = ?, fine_amount = ?, status = 'returned' WHERE id = ?")
               ->execute([$_POST['return_date'], $fee, (int)$_POST['id']]);
            
            // --- GỬI EMAIL HÓA ĐƠN TRẢ SÁCH ---
            $mStmt = $db->prepare("SELECT m.email, m.full_name, m.preferences, bk.title FROM members m JOIN borrowings b ON m.id = b.member_id JOIN books bk ON b.book_id = bk.id WHERE b.id = ?");
            $mStmt->execute([(int)$_POST['id']]);
            $mInfo = $mStmt->fetch();
            
            if ($mInfo && !empty($mInfo['email'])) {
                $prefs = safe_json_decode_array($mInfo['preferences']);
                if (($prefs['email_notif'] ?? '1') === '1') {
                    $refundStr = $refund >= 0 ? "Hoàn lại Cọc: " . number_format($refund) . "đ" : "Khách nộp thêm: " . number_format(abs($refund)) . "đ";
                    $fineStr = $fee > 0 ? number_format($fee) . "đ" : "0đ";
                    if ($fee > 0 && $walletDeducted) {
                        $fineStr .= " (Đã trừ tự động vào Ví)";
                    }
                    $mailBody = "<div style='font-family:sans-serif; padding:20px; background:#f8fafc;'>
                        <div style='max-width:500px; margin:auto; background:white; padding:30px; border-radius:10px; border-top:5px solid #10b981; box-shadow:0 4px 6px rgba(0,0,0,0.05);'>
                            <h2 style='color:#166534; text-align:center; margin-top:0;'>Hoàn tất Trả Sách</h2>
                            <p>Xin chào <strong>{$mInfo['full_name']}</strong>,</p>
                            <p>Cảm ơn bạn đã sử dụng dịch vụ của <strong>" . LIB_NAME . "</strong>. Chúng tôi đã nhận lại sách và hoàn tất thủ tục trả sách cho bạn.</p>
                            <div style='background:#f1f5f9; padding:20px; border-radius:8px; margin:20px 0; border:1px solid #e2e8f0;'>
                                <h3 style='margin-top:0; font-size:16px; border-bottom:1px solid #cbd5e1; padding-bottom:10px; color:#334155;'>BIÊN LAI ĐIỆN TỬ #RT-".str_pad($_POST['id'], 5, '0', STR_PAD_LEFT)."</h3>
                                <p style='margin:10px 0; font-size:14px;'><strong>Sách:</strong> {$mInfo['title']}</p>
                                <p style='margin:10px 0; font-size:14px;'><strong>Ngày trả:</strong> " . date('d/m/Y', strtotime($_POST['return_date'])) . "</p>
                                <p style='margin:10px 0; font-size:14px;'><strong>Tiền cọc ban đầu:</strong> " . number_format($deposit) . "đ</p>
                                <p style='margin:10px 0; font-size:14px;'><strong>Phí phạt:</strong> {$fineStr}</p>
                                <div style='border-top:1px dashed #cbd5e1; margin-top:15px; padding-top:15px;'>
                                    <p style='margin:0; font-size:16px; color:#1d4ed8; font-weight:bold;'>Tổng kết: {$refundStr}</p>
                                </div>
                            </div>
                            <p style='font-size:13px; color:#64748b; text-align:center; margin-bottom:0;'>Hẹn gặp lại bạn ở những cuốn sách tiếp theo!</p>
                        </div>
                    </div>";
                    sendRealEmailSMTP($mInfo['email'], 'Hóa đơn Trả Sách #' . $_POST['id'] . ' - ' . LIB_NAME, $mailBody);
                }
            }

            $msg = "Đã trả sách thành công! ";
            if ($fee > 0) {
                $msg .= "Trễ hạn {$lateDays} ngày. Phạt trễ hạn: " . number_format($fee) . "đ. ";
                if ($walletDeducted) {
                    $msg .= "<br><strong style='color:#0ea5e9;'>Đã trừ thẳng " . number_format($fee) . "đ vào Ví Thư Viện.</strong><br>";
                }
            }
            if($refund >= 0) $msg .= 'Tiền cọc hoàn lại: <strong>'.number_format($refund).'đ</strong>.';
            else $msg .= 'Tiền cọc không đủ bù tiền phạt trễ hạn, khách cần nộp thêm: <strong>'.number_format(abs($refund)).'đ</strong>.';
            
            addLog('Trả sách', 'ID: '.$_POST['id'].' | Phí: '.$fee); setFlash('success', $msg);

        } elseif ($action === 'report_lost') {
            // Độc giả làm mất sách: Trạng thái = lost, Thu cọc, Giảm tồn kho sách.
            $db->prepare("UPDATE borrowings SET status = 'lost', return_date = CURRENT_DATE WHERE id = ?")->execute([(int)$_POST['id']]);
            $stmt = $db->prepare("SELECT book_id, quantity, deposit FROM borrowings WHERE id = ?"); $stmt->execute([(int)$_POST['id']]);
            $bData = $stmt->fetch();
            $currentQtyStmt = $db->prepare("SELECT quantity FROM books WHERE id = ?");
            $currentQtyStmt->execute([(int)$bData['book_id']]);
            $currentQty = (int)$currentQtyStmt->fetchColumn();
            $newQty = max(0, $currentQty - (int)$bData['quantity']);
            $db->prepare("UPDATE books SET quantity = ? WHERE id = ?")->execute([$newQty, $bData['book_id']]);
            addLog('Báo mất sách', 'Phiếu ID: '.$_POST['id']); 
            setFlash('error', 'Đã ghi nhận MẤT SÁCH! Tịch thu toàn bộ tiền cọc ('.number_format($bData['deposit']).'đ) và trừ tồn kho.');

        } elseif ($action === 'report_damaged') {
            // Độc giả làm hỏng sách: Trạng thái = returned (nhưng phạt nặng), Giảm giá trị sách hoặc yêu cầu đền bù.
            $fine = (int)($_POST['fine'] ?? $_POST['damage_fine'] ?? 0);
            $stmt = $db->prepare("SELECT deposit, member_id, book_id FROM borrowings WHERE id = ?"); $stmt->execute([(int)$_POST['id']]);
            $bData = $stmt->fetch();
            $bookPriceStmt = $db->prepare("SELECT price FROM books WHERE id = ?");
            $bookPriceStmt->execute([(int)$bData['book_id']]);
            $bookPrice = (int)$bookPriceStmt->fetchColumn();
            if ($bookPrice > 0 && $fine > $bookPrice) {
                $fine = $bookPrice;
            }
            $deposit = $bData['deposit'] ?? 0;
            $refund = $deposit - $fine;
            $walletDeducted = false;

            if ($fine > 0) {
                $mStmt = $db->prepare("SELECT balance FROM members WHERE id = ?");
                $mStmt->execute([$bData['member_id']]);
                $balance = (int)$mStmt->fetchColumn();

                if ($balance >= $fine) {
                    $db->prepare("UPDATE members SET balance = balance - ? WHERE id = ?")->execute([$fine, $bData['member_id']]);
                    $db->prepare("INSERT INTO transactions (member_id, type, amount, details) VALUES (?, 'Đóng phạt', ?, 'Trừ Ví tự động: Phạt sách bị hỏng')")->execute([$bData['member_id'], $fine]);
                    $refund = $deposit; // Trả lại nguyên cọc
                    $walletDeducted = true;
                }
            }
            
            $db->prepare("UPDATE borrowings SET status = 'returned', fine_amount = fine_amount + ?, return_date = CURRENT_DATE, notes = 'Sách bị hỏng' WHERE id = ?")
               ->execute([$fine, (int)$_POST['id']]);
            addLog('Báo hỏng sách', 'ID: '.$_POST['id'].' | Phạt: '.$fine);
            
            $msg = "Đã ghi nhận SÁCH BỊ HỎNG! Phạt: ".number_format($fine)."đ. ";
            if ($walletDeducted) {
                $msg .= "<br><strong style='color:#0ea5e9;'>Đã trừ thẳng " . number_format($fine) . "đ vào Ví Thư Viện.</strong><br>";
            }
            if($refund >= 0) $msg .= "Hoàn cọc còn lại: ".number_format($refund)."đ.";
            else $msg .= "Cần thu thêm: ".number_format(abs($refund))."đ.";
            setFlash('warning', $msg);

    // --- XỬ LÝ YÊU CẦU MƯỢN ONLINE (CHUNG 1 KHO) ---
    } elseif ($action === 'process_borrow_request' && $_SESSION['role'] !== 'member') {
        $id = (int)$_POST['id'];
        $status = $_POST['status'];
        $locker_code = $_POST['locker_code'] ?? null;
        
        if ($status === 'Ready' && $locker_code) {
            $db->prepare("UPDATE borrow_requests SET status = ?, locker_code = ? WHERE id = ?")->execute([$status, sanitize($locker_code), $id]);
        } else {
            $db->prepare("UPDATE borrow_requests SET status = ? WHERE id = ?")->execute([$status, $id]);
        }
        
        // CHUNG KHO: Nếu hoàn tất (khách đã nhận sách), chuyển thành phiếu mượn thực tế
        if ($status === 'Completed') {
            $req = $db->prepare("SELECT r.*, m.rank FROM borrow_requests r JOIN members m ON r.member_id = m.id WHERE r.id = ?"); $req->execute([$id]); $r = $req->fetch();
            if ($r) {
                $qty = $r['quantity'] ?? 1;
                $deposit = $r['deposit_amount'] ?? 0; // Lấy tiền cọc đã chốt từ lúc đặt mượn online
                
                $limits = getMemberLimits($r['rank'] ?? 'Standard');
                $due_date = date('Y-m-d', strtotime("+{$limits['days']} days"));
                
                $shipping_fee = $r['shipping_fee'] ?? 0;
                $notes = $shipping_fee > 0 ? "Ghi nợ phí Ship: " . number_format($shipping_fee) . "đ" : null;
                
                $db->prepare("INSERT INTO borrowings (member_id, book_id, borrow_date, due_date, deposit, quantity, fine_amount, notes, status) VALUES (?, ?, CURRENT_DATE, ?, ?, ?, ?, ?, 'borrowed')")
                   ->execute([$r['member_id'], $r['book_id'], $due_date, $deposit, $qty, $shipping_fee, $notes]);
            }
        }
        
        addLog('Xử lý mượn online', "Request ID: $id -> Status: $status");
        setFlash('success', 'Đã xử lý yêu cầu mượn sách Online!');

    // --- XỬ LÝ ĐẶT TRƯỚC SÁCH KHI HẾT HÀNG ---
    } elseif ($action === 'process_reservation' && $_SESSION['role'] !== 'member') {
        $id = (int)$_POST['id'];
        $status = $_POST['status'];
        $db->prepare("UPDATE reservations SET status = ? WHERE id = ?")->execute([$status, $id]);
        
        $r = $db->prepare("SELECT r.member_id, b.title FROM reservations r JOIN books b ON r.book_id = b.id WHERE r.id = ?");
        $r->execute([$id]);
        $res = $r->fetch();
        
        if ($res) {
            if ($status === 'Notified') {
                $db->prepare("INSERT INTO notifications (member_id, title, message) VALUES (?, ?, ?)")
                   ->execute([$res['member_id'], 'Sách bạn đặt đã có!', "Cuốn sách '{$res['title']}' bạn đặt trước hiện đã có sẵn tại thư viện. Vui lòng mượn online hoặc đến nhận ngay nhé!"]);
            } elseif ($status === 'Cancelled') {
                $db->prepare("INSERT INTO notifications (member_id, title, message) VALUES (?, ?, ?)")
                   ->execute([$res['member_id'], 'Hủy đặt trước sách', "Yêu cầu đặt trước cuốn sách '{$res['title']}' của bạn đã bị hủy bởi quản trị viên (có thể do sách không còn được nhập về). Mong bạn thông cảm!"]);
            }
        }
        addLog('Xử lý đặt sách trước', "Reservation ID: $id -> Status: $status");
        setFlash('success', 'Đã cập nhật trạng thái đặt trước!');

        // --- CÀI ĐẶT ---
        } elseif ($action === 'update_settings' && $_SESSION['role'] === 'admin') {
            $keys = ['library_name' => 'lib_name', 'fine_rate' => 'fine_rate', 'theme_color' => 'theme_color', 'shift_morning_start' => 'shift_morning_start', 'shift_afternoon_start' => 'shift_afternoon_start', 'shift_evening_start' => 'shift_evening_start', 'max_books' => 'max_books', 'default_loan_days' => 'default_loan_days', 'library_rules' => 'library_rules', 'smtp_host' => 'smtp_host', 'smtp_email' => 'smtp_email', 'smtp_pass' => 'smtp_pass', 'vnpay_tmncode' => 'vnpay_tmncode', 'vnpay_hashsecret' => 'vnpay_hashsecret', 'bank_name' => 'bank_name', 'bank_account' => 'bank_account', 'bank_account_name' => 'bank_account_name', 'vip_upgrade_fee' => 'vip_upgrade_fee'];
            foreach($keys as $dbKey => $postKey) {
                if(isset($_POST[$postKey])) {
                    $db->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?")->execute([$_POST[$postKey], $dbKey]);
                }
            }
            addLog('Cập nhật cài đặt hệ thống');
            setFlash('success', 'Đã lưu cấu hình hệ thống!');
        
        // --- NHÂN SỰ (CHẤM CÔNG & LỊCH LÀM) ---
        } elseif ($action === 'staff_checkin') {
            $db = getDB();
            $sched = $db->prepare("SELECT shift_name FROM schedules WHERE user_id = ? AND shift_date = CURRENT_DATE AND status = 'Assigned'");
            $sched->execute([$_SESSION['user_id']]); $sRow = $sched->fetch();
            
            $status = 'Present';
            if ($sRow) {
                $shiftTimeStr = '';
                preg_match('/(\d{1,2}:\d{2})/', $sRow['shift_name'], $matches);
                if ($matches) { $shiftTimeStr = $matches[1]; }
                else {
                    if(strpos($sRow['shift_name'], 'Sáng') !== false) $shiftTimeStr = SHIFT_MORNING;
                    elseif(strpos($sRow['shift_name'], 'Chiều') !== false) $shiftTimeStr = SHIFT_AFTERNOON;
                    elseif(strpos($sRow['shift_name'], 'Tối') !== false) $shiftTimeStr = SHIFT_EVENING;
                    else $shiftTimeStr = '08:00';
                }
                
                $startTime = strtotime(date('Y-m-d ') . $shiftTimeStr);
                if(time() > $startTime + 600) $status = 'Late';
            }
            $db->prepare("INSERT INTO attendance (user_id, date, check_in, status) VALUES (?, ?, ?, ?)")->execute([$_SESSION['user_id'], date('Y-m-d'), date('H:i:s'), $status]);
            addLog('Chấm công vào (Thủ công)', 'Trạng thái: '.$status);
            setFlash(($status == 'Late' ? 'error' : 'success'), 'Đã chấm công VÀO lúc ' . date('H:i') . ($status == 'Late' ? ' (BẠN ĐI MUỘN!)' : ''));
        } elseif ($action === 'staff_checkout') {
            $now = date('H:i:s');
            $db->prepare("UPDATE attendance SET check_out = ? WHERE user_id = ? AND check_out IS NULL ORDER BY id DESC LIMIT 1")
               ->execute([$now, $_SESSION['user_id']]);
            
            $stmt = $db->prepare("SELECT check_in, check_out FROM attendance WHERE user_id = ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$_SESSION['user_id']]);
            $att = $stmt->fetch();
            $msg = 'Đã chấm công RA lúc ' . date('H:i');
            if ($att && $att['check_in'] && $att['check_out']) {
                $diff = strtotime($att['check_out']) - strtotime($att['check_in']);
                $h = floor($diff / 3600); $m = floor(($diff % 3600) / 60);
                $msg .= " (Tổng thời gian làm: {$h} giờ {$m} phút)";
            }
            
            addLog('Điểm danh ra về'); setFlash('success', $msg);
        } elseif ($action === 'assign_schedule' && $_SESSION['role'] === 'admin') {
            $db->prepare("INSERT INTO schedules (user_id, shift_date, shift_name, status) VALUES (?, ?, ?, 'Assigned')")
               ->execute([(int)$_POST['user_id'], $_POST['shift_date'], sanitize($_POST['shift_name'])]);
            addLog('Phân công lịch làm', 'User: '.$_POST['user_id']); setFlash('success', 'Đã phân công lịch làm việc!');
        } elseif ($action === 'update_staff_info' && $_SESSION['role'] === 'admin') {
            $db->prepare("UPDATE users SET full_name=?, email=?, phone=?, address=?, warning_msg=?, role=? WHERE id=?")
               ->execute([sanitize($_POST['full_name']), sanitize($_POST['email']), sanitize($_POST['phone']), sanitize($_POST['address']), sanitize($_POST['warning_msg']), $_POST['role'], (int)$_POST['id']]);
            addLog('Cập nhật thông tin NV', 'ID: '.$_POST['id']); setFlash('success', 'Đã cập nhật hồ sơ nhân viên!');
        } elseif ($action === 'clear_warning') {
            $db->prepare("UPDATE users SET warning_msg = NULL WHERE id = ?")->execute([$_SESSION['user_id']]);
            setFlash('success', 'Đã xác nhận lời nhắc từ Admin.');
        } elseif ($action === 'register_shift') {
            if (isset($_POST['edit_sched_id'])) {
                $db->prepare("UPDATE schedules SET shift_name = ? WHERE id = ? AND user_id = ? AND status = 'Pending'")
                   ->execute([sanitize($_POST['shift_name']), (int)$_POST['edit_sched_id'], $_SESSION['user_id']]);
                addLog('Cập nhật lịch làm', 'ID: ' . $_POST['edit_sched_id']); setFlash('success', 'Đã cập nhật yêu cầu đăng ký lịch!');
            } else {
                $db->prepare("INSERT INTO schedules (user_id, shift_date, shift_name, status) VALUES (?, ?, ?, 'Pending')")
                   ->execute([$_SESSION['user_id'], $_POST['shift_date'], sanitize($_POST['shift_name'])]);
                addLog('Đăng ký lịch làm', $_POST['shift_date']); setFlash('success', 'Đã gửi yêu cầu đăng ký lịch làm!');
            }
        } elseif ($action === 'register_weekly_shift') {
            $startDate = new DateTime($_POST['week_start']);
            $shifts = $_POST['shifts']; // Array of shift names
            $stmt = $db->prepare("INSERT INTO schedules (user_id, shift_date, shift_name, status) VALUES (?, ?, ?, 'Pending')");
            foreach ($shifts as $i => $shiftName) {
                if (!empty(trim($shiftName))) {
                    $currentDate = clone $startDate;
                    $currentDate->modify("+$i day");
                    
                    // Kiểm tra xem ngày đó đã đăng ký lịch chưa, nếu có thì UPDATE, chưa có thì INSERT
                    $check = $db->prepare("SELECT id FROM schedules WHERE user_id = ? AND shift_date = ?");
                    $check->execute([$_SESSION['user_id'], $currentDate->format('Y-m-d')]);
                    if (!$check->fetch()) {
                        $stmt->execute([$_SESSION['user_id'], $currentDate->format('Y-m-d'), sanitize($shiftName)]);
                    } else {
                        $db->prepare("UPDATE schedules SET shift_name = ?, status = 'Pending' WHERE user_id = ? AND shift_date = ?")->execute([sanitize($shiftName), $_SESSION['user_id'], $currentDate->format('Y-m-d')]);
                    }
                }
            }
            addLog('Đăng ký lịch tuần', 'Từ ngày: ' . $_POST['week_start']);
            setFlash('success', 'Đã gửi yêu cầu đăng ký lịch làm việc cho cả tuần!');
        } elseif ($action === 'delete_schedule') {
            // Chỉ xóa được nếu đang ở trạng thái Pending
            $db->prepare("DELETE FROM schedules WHERE id = ? AND user_id = ? AND status = 'Pending'")
               ->execute([(int)$_POST['id'], $_SESSION['user_id']]);
            setFlash('success', 'Đã hủy yêu cầu đăng ký lịch.');
        } elseif ($action === 'approve_schedule' && $_SESSION['role'] === 'admin') {
            $db->prepare("UPDATE schedules SET status = 'Assigned' WHERE id = ?")->execute([(int)$_POST['id']]);
            addLog('Duyệt lịch làm', 'ID: '.$_POST['id']); setFlash('success', 'Đã duyệt lịch làm việc.');
        } elseif ($action === 'reject_schedule' && $_SESSION['role'] === 'admin') {
            $db->prepare("UPDATE schedules SET status = 'Rejected' WHERE id = ?")->execute([(int)$_POST['id']]);
            addLog('Từ chối lịch làm', 'ID: '.$_POST['id']); setFlash('error', 'Đã từ chối lịch làm việc.');
        } elseif ($action === 'update_profile') {
            if ($_SESSION['role'] === 'member') {
                $db->prepare("UPDATE members SET full_name=?, phone=?, email=? WHERE id=?")
                   ->execute([sanitize($_POST['full_name']), sanitize($_POST['phone']), sanitize($_POST['email'] ?? ''), $_SESSION['member_id']]);
                $_SESSION['full_name'] = $_POST['full_name'];
                addLog('Cập nhật thông tin cá nhân', 'Member ID: ' . $_SESSION['member_id']); 
                setFlash('success', 'Đã cập nhật thông tin cá nhân của bạn!');
            } else {
                $db->prepare("UPDATE users SET full_name=?, email=?, phone=?, address=? WHERE id=?")
                   ->execute([sanitize($_POST['full_name']), sanitize($_POST['email']), sanitize($_POST['phone']), sanitize($_POST['address']), $_SESSION['user_id']]);
                $_SESSION['full_name'] = $_POST['full_name'];
                addLog('Cập nhật thông tin cá nhân'); setFlash('success', 'Đã cập nhật thông tin cá nhân của bạn!');
            }
        
        // --- GIAO VIỆC (TASKS) ---
        } elseif ($action === 'add_task' && $_SESSION['role'] === 'admin') {
            $db->prepare("INSERT INTO tasks (user_id, title, description, due_date) VALUES (?, ?, ?, ?)")
               ->execute([(int)$_POST['user_id'], sanitize($_POST['title']), sanitize($_POST['description']), $_POST['due_date']]);
            addLog('Giao việc mới', 'User ID: '.$_POST['user_id'].' | '.$_POST['title']); setFlash('success', 'Đã giao công việc mới!');
        } elseif ($action === 'complete_task') {
            $taskId = (int)$_POST['id'];
            if (($_SESSION['role'] ?? '') !== 'admin') {
                $ownTask = $db->prepare("SELECT id FROM tasks WHERE id = ? AND user_id = ?");
                $ownTask->execute([$taskId, $_SESSION['user_id']]);
                if (!$ownTask->fetch()) {
                    setFlash('error', 'Bạn chỉ có thể hoàn thành nhiệm vụ được giao cho mình.');
                    $targetPage = $_GET['page'] ?? 'tasks';
                    redirect("?page={$targetPage}");
                }
            }
            $db->prepare("UPDATE tasks SET status = 'Completed', completed_at = CURRENT_TIMESTAMP WHERE id = ?")
               ->execute([$taskId]);
            addLog('Hoàn thành công việc', 'Task ID: '.$_POST['id']); setFlash('success', 'Chúc mừng! Bạn đã hoàn thành công việc.');
        } elseif ($action === 'delete_task' && $_SESSION['role'] === 'admin') {
            $db->prepare("DELETE FROM tasks WHERE id = ?")->execute([(int)$_POST['id']]);
            addLog('Xóa công việc', 'Task ID: '.$_POST['id']); setFlash('success', 'Đã xóa công việc.');
        } elseif ($action === 'change_password') {
            $old = $_POST['old_password']; $new = $_POST['new_password']; $confirm = $_POST['confirm_password'];
            $id = $_SESSION['user_id'] ?? $_SESSION['member_id'];
            $table = isset($_SESSION['user_id']) ? 'users' : 'members';
            $stmt = $db->prepare("SELECT password, phone FROM $table WHERE id = ?"); $stmt->execute([$id]);
            $u = $stmt->fetch();
            
            $validOld = ($u['password'] && password_verify($old, $u['password'])) || (!$u['password'] && $old === $u['phone']);
            
            if ($validOld) {
                if ($new === $confirm) {
                    $db->prepare("UPDATE $table SET password = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $id]);
                    setFlash('success', 'Mật khẩu đã được cập nhật!');
                } else { setFlash('error', 'Mật khẩu mới không khớp!'); }
            } else { setFlash('error', 'Mật khẩu cũ không chính xác!'); }
        } elseif ($action === 'update_personal_settings') {
            $prefs = [
                'email_notif' => isset($_POST['email_notif']) ? '1' : '0',
                'sms_notif' => isset($_POST['sms_notif']) ? '1' : '0',
                'profile_visibility' => sanitize($_POST['profile_visibility'] ?? 'public')
            ];
            $prefJson = json_encode($prefs);
            if (isset($_SESSION['member_id']) && $_SESSION['role'] === 'member') {
                $db->prepare("UPDATE members SET preferences = ? WHERE id = ?")->execute([$prefJson, $_SESSION['member_id']]);
            } else {
                $db->prepare("UPDATE users SET preferences = ? WHERE id = ?")->execute([$prefJson, $_SESSION['user_id']]);
            }
            addLog('Cập nhật cài đặt cá nhân'); setFlash('success', 'Đã lưu các tùy chọn cài đặt cá nhân!');
        } elseif ($action === 'report_issue' && isset($_SESSION['user_id'])) {
            $type = sanitize($_POST['issue_type']);
            $msg = sanitize($_POST['message']);
            $db->prepare("INSERT INTO logs (user_id, action, details) VALUES (?, ?, ?)")
               ->execute([$_SESSION['user_id'], 'Báo cáo sự cố: '.$type, $msg]);
            $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, 'Sự cố nhân sự', ? FROM users WHERE role='admin'")
               ->execute(["Nhân viên {$_SESSION['username']} báo cáo: $type - $msg"]);
            setFlash('success', 'Đã gửi báo cáo cho quản trị viên.');
        } elseif ($action === 'assign_standin' && $_SESSION['role'] === 'admin') {
            $db->prepare("UPDATE attendance SET standin_id = ?, status = 'Stand-in' WHERE id = ?")
               ->execute([(int)$_POST['standin_id'], (int)$_POST['attendance_id']]);
            setFlash('success', 'Đã phân công nhân viên trực thay thành công!');
        } elseif ($action === 'update_staff_info' && $_SESSION['role'] === 'admin') {
            $db->prepare("UPDATE users SET full_name=?, position=?, salary=?, email=?, phone=?, address=?, warning_msg=? WHERE id=?")
               ->execute([sanitize($_POST['full_name']), sanitize($_POST['position']), (int)$_POST['salary'], sanitize($_POST['email']), sanitize($_POST['phone']), sanitize($_POST['address']), sanitize($_POST['warning_msg']), (int)$_POST['id']]);
            addLog('Cập nhật hồ sơ nhân viên', 'ID: '.$_POST['id']); setFlash('success', 'Đã cập nhật hồ sơ nhân viên thành công!');
        } elseif ($action === 'add_staff' && $_SESSION['role'] === 'admin') {
            $pass = password_hash($_POST['phone'], PASSWORD_DEFAULT); // Mặc định pass là số điện thoại
            $db->prepare("INSERT INTO users (username, password, full_name, role, position, salary, email, phone) VALUES (?, ?, ?, 'librarian', ?, ?, ?, ?)")
               ->execute([sanitize($_POST['username']), $pass, sanitize($_POST['full_name']), sanitize($_POST['position']), (int)$_POST['salary'], sanitize($_POST['email']), sanitize($_POST['phone'])]);
            addLog('Thêm nhân viên mới', $_POST['username']); setFlash('success', 'Đã thêm nhân viên mới thành công!');
        } elseif ($action === 'checkin' && isset($_SESSION['user_id'])) {
            $db->prepare("INSERT INTO cham_cong (nhan_vien_id, thoi_gian_vao) VALUES (?, NOW())")
               ->execute([$_SESSION['user_id']]);
            setFlash('success', 'Check-in thành công! Chúc bạn một ngày làm việc hiệu quả.');
            redirect("?page=dashboard");
        } elseif ($action === 'request_borrow' && $_SESSION['role'] === 'member') {
            $book_id = (int)$_POST['book_id'];
            $qty = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
            if ($qty < 1) $qty = 1;

            // KIỂM TRA LẠI KHO TRƯỚC KHI CHO MƯỢN ONLINE (Tránh bị âm kho nếu nhiều người click cùng lúc)
            $checkAvail = $db->prepare("SELECT (quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = books.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = books.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) FROM books WHERE id = ?");
            $checkAvail->execute([$book_id]);
            $avail = $checkAvail->fetchColumn();
            if ($avail < $qty) {
                setFlash('error', 'Lỗi: Sách này hiện chỉ còn ' . ($avail > 0 ? $avail : 0) . ' cuốn trong kho, không đủ số lượng bạn muốn mượn!');
                $targetPage = $_GET['page'] ?? 'opac';
                redirect("?page={$targetPage}");
            }

            $statusQuery = getDB()->prepare("SELECT status, rank FROM members WHERE id = ?");
            $statusQuery->execute([$_SESSION['member_id']]);
            $memberData = $statusQuery->fetch();
            
            if ($memberData['status'] === 'Blacklist' || $memberData['status'] === 'Suspended') {
                setFlash('error', 'Tài khoản của bạn đang bị khóa. Vui lòng liên hệ thư viện!');
                $targetPage = $_GET['page'] ?? 'opac';
                redirect("?page={$targetPage}");
            }

            $checkDup = $db->prepare("SELECT id FROM borrow_requests WHERE member_id=? AND book_id=? AND status NOT IN ('Completed', 'Rejected', 'Tu_Huy')");
            $checkDup->execute([$_SESSION['member_id'], $book_id]);
            if ($checkDup->fetch()) {
                setFlash('warning', 'Bạn đã yêu cầu mượn cuốn sách này rồi! Vui lòng chờ xử lý.');
                $targetPage = $_GET['page'] ?? 'opac';
                redirect("?page={$targetPage}");
            }
            
            $limits = getMemberLimits($memberData['rank'] ?? 'Standard');
            $bStmt = $db->prepare("SELECT IFNULL(SUM(quantity), 0) FROM borrowings WHERE member_id=? AND status='borrowed'"); $bStmt->execute([$_SESSION['member_id']]);
            $rStmt = $db->prepare("SELECT IFNULL(SUM(quantity), 0) FROM borrow_requests WHERE member_id=? AND status NOT IN ('Completed', 'Rejected', 'Tu_Huy')"); $rStmt->execute([$_SESSION['member_id']]);
            $currentBorrowedCount = (int)$bStmt->fetchColumn();
            $currentRequestedCount = (int)$rStmt->fetchColumn();
            
            if ($currentBorrowedCount + $currentRequestedCount + $qty > $limits['max']) {
                setFlash('error', "Bạn đã đạt hoặc sắp vượt quá giới hạn mượn {$limits['max']} cuốn (hiện mượn: {$currentBorrowedCount}, yêu cầu: {$currentRequestedCount}, muốn mượn thêm: {$qty})!");
                $targetPage = $_GET['page'] ?? 'opac';
                redirect("?page={$targetPage}");
            }
            
            $ngay_hen = $_POST['ngay_hen_lay'] ?? date('Y-m-d', strtotime('+1 day'));
            $pickup_method = $_POST['pickup_method'];
            $shipping_fee = ($pickup_method === 'Delivery') ? 30000 : 0; // Phí ship cố định 30.000đ
            
            // Tính tiền cọc cho đơn mượn Online
            $bookPrice = $db->prepare("SELECT price FROM books WHERE id = ?"); $bookPrice->execute([$book_id]);
            $deposit_amount = ($bookPrice->fetchColumn() ?: 0) * $qty;
            // Miễn cọc nếu là nhân viên
            if(($memberData['rank'] ?? 'Standard') === 'Staff') $deposit_amount = 0;

            $db->beginTransaction();
            try {
                $lock = $db->prepare("SELECT id FROM books WHERE id = ? FOR UPDATE");
                $lock->execute([$book_id]);
                if (!$lock->fetchColumn()) {
                    throw new RuntimeException('Sách không tồn tại.');
                }

                $checkAvail = $db->prepare("SELECT (quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = books.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = books.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) FROM books WHERE id = ? FOR UPDATE");
                $checkAvail->execute([$book_id]);
                $avail = (int)$checkAvail->fetchColumn();
                if ($avail < $qty) {
                    throw new RuntimeException('Lỗi: Sách này hiện chỉ còn ' . max(0, $avail) . ' cuốn trong kho, không đủ số lượng bạn muốn mượn!');
                }

                $db->prepare("INSERT INTO borrow_requests (member_id, book_id, pickup_method, delivery_address, ngay_hen_lay, quantity, shipping_fee, deposit_amount, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')")
                   ->execute([$_SESSION['member_id'], $book_id, $pickup_method, sanitize($_POST['delivery_address'] ?? ''), $ngay_hen, $qty, $shipping_fee, $deposit_amount]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                setFlash('error', $e->getMessage());
                $targetPage = $_GET['page'] ?? 'opac';
                redirect("?page={$targetPage}");
            }
            
            $bookInfo = $db->prepare("SELECT title FROM books WHERE id = ?");
            $bookInfo->execute([$book_id]);
            $bTitle = $bookInfo->fetchColumn();
            $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, 'Yêu cầu mượn online mới', ? FROM users WHERE role IN ('admin', 'librarian')")
               ->execute(["Độc giả {$_SESSION['full_name']} vừa yêu cầu mượn {$qty} cuốn sách '{$bTitle}'."]);

            // --- GỬI MAIL HÓA ĐƠN & QR THANH TOÁN THỰC ---
            $mEmail = $db->query("SELECT email FROM members WHERE id = {$_SESSION['member_id']}")->fetchColumn();
            if($mEmail) {
                $bank_name = $settings['bank_name'] ?? '';
                $bank_acc = $settings['bank_account'] ?? '';
                $bank_acc_name = $settings['bank_account_name'] ?? '';
                $reqId = $db->lastInsertId();
                $mailBody = "<div style='font-family:sans-serif; padding:20px; background:#f8fafc;'>
                    <div style='max-width:500px; margin:auto; background:white; padding:30px; border-radius:10px; border-top:5px solid #3b82f6;'>
                        <h2 style='color:#1d4ed8;'>Xác nhận Đặt sách Online</h2>
                        <p>Xin chào <strong>{$_SESSION['full_name']}</strong>,</p>
                        <p>Bạn đã đặt mượn thành công <strong>$qty</strong> cuốn <strong>$bTitle</strong>.</p>
                        <p>Phương thức nhận: <strong>$pickup_method</strong></p>";
                
                if($shipping_fee > 0 && !empty($bank_name) && !empty($bank_acc)) {
                    $qrContent = "SHIP " . $reqId;
                    $bankQrUrl = "https://img.vietqr.io/image/{$bank_name}-{$bank_acc}-compact2.png?amount={$shipping_fee}&addInfo=".urlencode($qrContent)."&accountName=".urlencode($bank_acc_name);
                    $mailBody .= "<div style='background:#fffbeb; border:1px dashed #f59e0b; padding:15px; border-radius:8px; text-align:center; margin:20px 0;'><p style='margin:0 0 10px 0; color:#b45309; font-weight:bold;'>Phí giao hàng: ".number_format($shipping_fee)."đ</p><p style='font-size:13px; color:#92400e; margin-bottom:15px;'>Mở App Ngân hàng và quét mã QR thực bên dưới để thanh toán phí Ship:</p><img src='$bankQrUrl' style='width:200px; border-radius:10px; border:2px solid #fcd34d;' /><p style='font-size:12px; margin-top:10px; color:#d97706;'>Nội dung CK: <strong>$qrContent</strong></p></div>";
                }
                $mailBody .= "<p style='font-size:12px; color:#64748b;'>Vui lòng theo dõi trạng thái đơn mượn trên hệ thống.</p></div></div>";
                sendRealEmailSMTP($mEmail, 'Xác nhận mượn sách #'.$reqId, $mailBody);
            }

            setFlash('success', 'Đã đặt mượn online thành công! Sách đã được giữ cho bạn đến ngày ' . date('d/m/Y', strtotime($ngay_hen . ' + 2 days')) . '.');
        } elseif ($action === 'reserve_book' && $_SESSION['role'] === 'member') {
            $status = getDB()->prepare("SELECT status, rank FROM members WHERE id = ?");
            $status->execute([$_SESSION['member_id']]);
            $mData = $status->fetch();
        if ($mData['status'] === 'Blacklist' || $mData['status'] === 'Suspended') {
                setFlash('error', 'Tài khoản của bạn đang bị khóa. Không thể đặt trước sách!');
            $targetPage = $_GET['page'] ?? 'opac';
            redirect("?page={$targetPage}");
            }

            $maxRes = ($mData['rank'] === 'VIP') ? 10 : 3;
            $resCount = $db->prepare("SELECT COUNT(*) FROM reservations WHERE member_id = ? AND status = 'Pending'");
            $resCount->execute([$_SESSION['member_id']]);
            if ($resCount->fetchColumn() >= $maxRes) {
                setFlash('error', "Bạn đã đạt giới hạn đặt trước ($maxRes cuốn). Vui lòng chờ sách có sẵn!");
            $targetPage = $_GET['page'] ?? 'opac';
            redirect("?page={$targetPage}");
            }

            $book_id = (int)$_POST['book_id'];
            $check = $db->prepare("SELECT id FROM reservations WHERE member_id = ? AND book_id = ? AND status = 'Pending'");
            $check->execute([$_SESSION['member_id'], $book_id]);
            if ($check->fetch()) {
                setFlash('warning', 'Bạn đã đăng ký nhận thông báo cho sách này rồi!');
            } else {
                $db->prepare("INSERT INTO reservations (member_id, book_id) VALUES (?, ?)")->execute([$_SESSION['member_id'], $book_id]);
                
                $bookInfo = $db->prepare("SELECT title FROM books WHERE id = ?");
                $bookInfo->execute([$book_id]);
                $bTitle = $bookInfo->fetchColumn();
                $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, 'Yêu cầu đặt trước sách', ? FROM users WHERE role IN ('admin', 'librarian')")
                   ->execute(["Độc giả {$_SESSION['full_name']} vừa đặt trước sách '{$bTitle}'."]);

                setFlash('success', 'Đã đăng ký đặt chỗ thành công! Hệ thống sẽ thông báo khi sách có sẵn.');
            }
        } elseif ($action === 'request_book' && $_SESSION['role'] === 'member') {
            $db->prepare("INSERT INTO book_requests (member_id, title, author) VALUES (?, ?, ?)")
               ->execute([$_SESSION['member_id'], sanitize($_POST['title']), sanitize($_POST['author'])]);
            $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, 'Đề xuất sách mới', ? FROM users WHERE role IN ('admin', 'librarian')")
               ->execute(["Độc giả {$_SESSION['full_name']} vừa đề xuất nhập thêm sách '" . sanitize($_POST['title']) . "'."]);
            setFlash('success', 'Đã gửi đề xuất sách! Thư viện sẽ xem xét nhập cuốn này sớm nhất.');
        } elseif ($action === 'renew_book' && $_SESSION['role'] === 'member') {
            $id = (int)$_POST['id'];
            $stmt = $db->prepare("SELECT b.*, m.rank FROM borrowings b JOIN members m ON b.member_id = m.id WHERE b.id = ? AND b.member_id = ? AND b.status = 'borrowed'");
            $stmt->execute([$id, $_SESSION['member_id']]);
            $b = $stmt->fetch();
            if ($b) {
                $maxRenew = ($b['rank'] === 'VIP') ? 3 : 2;
                $renewDays = ($b['rank'] === 'VIP') ? 14 : 7;
                if (($b['renewal_count'] ?? 0) < $maxRenew) {
                    $newDue = date('Y-m-d', strtotime($b['due_date'] . " + $renewDays days"));
                    $db->prepare("UPDATE borrowings SET due_date = ?, renewal_count = IFNULL(renewal_count,0) + 1 WHERE id = ?")->execute([$newDue, $id]);
                    setFlash('success', "Đã gia hạn thêm $renewDays ngày thành công!");
                } else { setFlash('error', "Không thể gia hạn thêm (tối đa $maxRenew lần)!"); }
            } else { setFlash('error', 'Không tìm thấy phiếu mượn!'); }
        } elseif ($action === 'borrow_digital' && $_SESSION['role'] === 'member') {
            $book_id = (int)$_POST['book_id'];
            $due = date('Y-m-d', strtotime('+7 days'));
            $db->prepare("INSERT INTO borrowings (member_id, book_id, borrow_date, due_date, status, notes) VALUES (?, ?, CURRENT_DATE, ?, 'borrowed', 'Bản điện tử (Tự động khóa sau 7 ngày)')")
               ->execute([$_SESSION['member_id'], $book_id, $due]);
            setFlash('success', 'Đã mượn bản điện tử thành công! Bạn có 7 ngày để đọc trước khi file tự động khóa.');
        } elseif ($action === 'add_quote' && $_SESSION['role'] === 'member') {
            $db->prepare("INSERT INTO book_quotes (member_id, book_id, content) VALUES (?, ?, ?)")
               ->execute([$_SESSION['member_id'], (int)$_POST['book_id'], sanitize($_POST['content'])]);
            setFlash('success', 'Cảm ơn bạn đã chia sẻ trích dẫn hay!');
        } elseif ($action === 'add_review' && $_SESSION['role'] === 'member') {
            $db->prepare("INSERT INTO book_reviews (member_id, book_id, rating, comment) VALUES (?, ?, ?, ?)")
               ->execute([$_SESSION['member_id'], (int)$_POST['book_id'], (int)$_POST['rating'], sanitize($_POST['comment'])]);
            setFlash('success', 'Cảm ơn bạn đã đánh giá cuốn sách này!');
        } elseif ($action === 'join_event' && $_SESSION['role'] === 'member') {
            $db->prepare("INSERT IGNORE INTO event_participants (event_id, member_id) VALUES (?, ?)")
               ->execute([(int)$_POST['event_id'], $_SESSION['member_id']]);
            setFlash('success', 'Bạn đã đăng ký tham gia sự kiện thành công!');
        } elseif ($action === 'add_event' && $_SESSION['role'] === 'admin') {
            $db->prepare("INSERT INTO events (title, description, event_date, location, max_participants) VALUES (?, ?, ?, ?, ?)")
               ->execute([sanitize($_POST['title']), sanitize($_POST['description']), $_POST['event_date'], sanitize($_POST['location']), (int)$_POST['max_participants']]);
            setFlash('success', 'Đã tạo sự kiện mới!');
        } elseif ($action === 'toggle_wishlist' && $_SESSION['role'] === 'member') {
            $book_id = (int)$_POST['book_id'];
            $check = $db->prepare("SELECT id FROM wishlist WHERE member_id = ? AND book_id = ?");
            $check->execute([$_SESSION['member_id'], $book_id]);
            if ($check->fetch()) {
                $db->prepare("DELETE FROM wishlist WHERE member_id = ? AND book_id = ?")->execute([$_SESSION['member_id'], $book_id]);
                setFlash('success', 'Đã bỏ lưu cuốn sách này khỏi Tủ sách yêu thích.');
            } else {
                $db->prepare("INSERT INTO wishlist (member_id, book_id) VALUES (?, ?)")->execute([$_SESSION['member_id'], $book_id]);
                setFlash('success', 'Đã lưu sách vào Tủ sách yêu thích!');
            }
        } elseif ($action === 'mark_read_notifs' && $_SESSION['role'] === 'member') {
            $db->prepare("UPDATE notifications SET is_read = 1 WHERE member_id = ?")->execute([$_SESSION['member_id']]);
            setFlash('success', 'Đã đánh dấu đọc tất cả thông báo!');
        } elseif ($action === 'member_report_book' && $_SESSION['role'] === 'member') {
            $borrow_id = (int)$_POST['borrow_id'];
            $issue = sanitize($_POST['issue_type']);
            $desc = sanitize($_POST['description']);
            
            $stmt = $db->prepare("SELECT bk.title FROM borrowings b JOIN books bk ON b.book_id = bk.id WHERE b.id = ? AND b.member_id = ?");
            $stmt->execute([$borrow_id, $_SESSION['member_id']]);
            $bInfo = $stmt->fetch();
            if ($bInfo) {
                $noteUpdate = "Báo cáo: $issue - $desc";
                $db->prepare("UPDATE borrowings SET notes = CONCAT(IFNULL(notes, ''), ' | ', ?) WHERE id = ?")->execute([$noteUpdate, $borrow_id]);
                $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, 'Báo cáo sự cố sách', ? FROM users WHERE role IN ('admin', 'librarian')")
                   ->execute(["Độc giả {$_SESSION['full_name']} báo cáo sách '{$bInfo['title']}': $issue - $desc"]);
                setFlash('success', 'Đã gửi báo cáo tình trạng sách! Vui lòng mang sách đến quầy để được hỗ trợ xử lý.');
            } else { setFlash('error', 'Không tìm thấy phiếu mượn!'); }
        } elseif ($action === 'send_support_message') {
            $subject = sanitize($_POST['subject']);
            $message = sanitize($_POST['message']);
            $sender = isset($_SESSION['full_name']) ? $_SESSION['full_name'] : 'Khách chưa đăng nhập';
            
            $db->prepare("INSERT INTO notifications (user_id, title, message) SELECT id, ?, ? FROM users WHERE role IN ('admin', 'librarian')")
               ->execute(["Yêu cầu hỗ trợ từ: $sender", "Chủ đề: $subject\nNội dung: $message"]);
            
            setFlash('success', 'Cảm ơn bạn! Yêu cầu hỗ trợ đã được gửi trực tiếp đến Ban quản trị thư viện.');
        }
        elseif ($action === 'topup_fund' && $_SESSION['role'] === 'member') {
            $amount = (int)$_POST['amount'];
            if ($amount >= 10000) {
                $db->prepare("UPDATE members SET balance = IFNULL(balance, 0) + ? WHERE id = ?")->execute([$amount, $_SESSION['member_id']]);
                $db->prepare("INSERT INTO transactions (member_id, type, amount, details) VALUES (?, 'Nạp tiền', ?, 'Nạp tiền vào ví qua ứng dụng MoMo')")->execute([$_SESSION['member_id'], $amount]);
                setFlash('success', 'Nạp tiền thành công! Số dư của bạn đã được cộng thêm ' . number_format($amount) . 'đ.');
            } else {
                setFlash('error', 'Số tiền nạp tối thiểu là 10.000đ!');
            }
        }
        elseif ($action === 'transfer_fund' && $_SESSION['role'] === 'member') {
            $amount = (int)$_POST['amount'];
            $receiverIdentifier = sanitize($_POST['receiver']);
            
            if ($amount >= 10000) {
                $sender = $db->prepare("SELECT balance, full_name FROM members WHERE id = ?");
                $sender->execute([$_SESSION['member_id']]);
                $senderData = $sender->fetch();
                
                if ($senderData['balance'] >= $amount) {
                    $receiver = $db->prepare("SELECT id, full_name FROM members WHERE member_code = ? OR phone = ?");
                    $receiver->execute([$receiverIdentifier, $receiverIdentifier]);
                    $receiverData = $receiver->fetch();
                    
                    if ($receiverData) {
                        if ($receiverData['id'] == $_SESSION['member_id']) {
                            setFlash('error', 'Bạn không thể tự chuyển tiền cho chính mình!');
                        } else {
                            $db->beginTransaction();
                            try {
                                $db->prepare("UPDATE members SET balance = balance - ? WHERE id = ?")->execute([$amount, $_SESSION['member_id']]);
                                $db->prepare("INSERT INTO transactions (member_id, type, amount, details) VALUES (?, 'Chuyển tiền', ?, ?)")->execute([$_SESSION['member_id'], $amount, 'Chuyển tiền cho ' . $receiverData['full_name'] . ' (' . $receiverIdentifier . ')']);
                                
                                $db->prepare("UPDATE members SET balance = IFNULL(balance, 0) + ? WHERE id = ?")->execute([$amount, $receiverData['id']]);
                                $db->prepare("INSERT INTO transactions (member_id, type, amount, details) VALUES (?, 'Nhận tiền', ?, ?)")->execute([$receiverData['id'], $amount, 'Nhận tiền từ ' . $senderData['full_name']]);
                                
                                $db->prepare("INSERT INTO notifications (member_id, title, message) VALUES (?, 'Nhận tiền từ Ví Thư Viện', ?)")->execute([$receiverData['id'], 'Bạn vừa nhận được ' . number_format($amount) . 'đ từ ' . $senderData['full_name'] . '.']);
                                
                                $db->commit();
                                setFlash('success', 'Chuyển tiền thành công cho ' . $receiverData['full_name'] . '!');
                            } catch (Exception $e) {
                                $db->rollBack();
                                setFlash('error', 'Đã xảy ra lỗi trong quá trình chuyển khoản.');
                            }
                        }
                    } else {
                        setFlash('error', 'Không tìm thấy người nhận với thông tin đã nhập!');
                    }
                } else {
                    setFlash('error', 'Số dư trong ví không đủ để thực hiện giao dịch!');
                }
            } else {
                setFlash('error', 'Số tiền chuyển tối thiểu là 10.000đ!');
            }
        }
        
        $targetPage = $_GET['page'] ?? 'dashboard';
        redirect("?page={$targetPage}");
    }
}


// ==================== ROUTING ====================
$page = $_GET['page'] ?? 'dashboard';
if ($page === 'logout') { 
    if (!isGuest()) addLog('Đăng xuất hệ thống'); 
    
    session_unset();
    session_regenerate_id(true);
    
    setFlash('success', 'Đã đăng xuất an toàn khỏi hệ thống!');
    redirect('?page=login');
}

// Cho phép khách (Guest) xem trang khám phá và tra cứu sách
$publicPages = ['login', 'register', 'forgot_password', 'reset_password', 'discovery', 'opac'];
if (isGuest() && !in_array($page, $publicPages)) {
    // Nếu cố tình truy cập trang cá nhân/lịch sử, redirect về login hoặc discovery
    if (in_array($page, ['my_borrowings', 'schedules', 'profile', 'tasks'])) {
        setFlash('error', 'Vui lòng đăng nhập hoặc kích hoạt thẻ để sử dụng tính năng này!');
        redirect('?page=login');
    }
}

if (!isset($_SESSION['user_id']) && !isset($_SESSION['member_id']) && !in_array($page, $publicPages)) {
    redirect('?page=login');
}

// --- PHÂN QUYỀN TRUY CẬP TRANG NGHIÊM NGẶT ---
$adminPages = ['inventory', 'staff', 'logs', 'reports'];
$staffPages = ['books', 'borrowings', 'members', 'schedules', 'tasks'];

if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'member' && in_array($page, array_merge($adminPages, $staffPages))) {
        setFlash('error', 'Bạn không có quyền truy cập chức năng này!');
        redirect('?page=dashboard');
    }
    if ($_SESSION['role'] === 'librarian' && in_array($page, $adminPages)) {
        setFlash('error', 'Chỉ quản trị viên mới có quyền truy cập!');
        redirect('?page=dashboard');
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title><?= LIB_NAME ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    
    <script>
        if(localStorage.getItem('theme') === 'dark') { document.documentElement.classList.add('dark-theme'); }
    </script>

    <style>
        :root { 
            --p: <?= THEME_COLOR ?>; 
            --p-light: <?= THEME_COLOR ?>15; /* Thêm độ trong suốt cho màu nhạt */
            --s: #f472b6; --s-light: #fff1f2; --danger: #e11d48; --danger-light: #fff1f2; --bg: #fff5f7; --white: #ffffff; --text: #831843; --sub: #be185d; --border: #fbcfe8; 
        }
        
        html.dark-theme { --bg: #1a0b14; --white: #2a1220; --text: #fbcfe8; --sub: #f472b6; --border: #4a1d34; --p-light: #3a1528; --danger-light: #4c0f1c; }

        * { margin:0; padding:0; box-sizing:border-box; font-family:'Inter', sans-serif; }
        body { background: var(--bg); color: var(--text); display: flex; min-height: 100vh; overflow-x: hidden; transition: background 0.3s, color 0.3s; }
        
        html.dark-theme .header, html.dark-theme .card, html.dark-theme td { background: var(--white); border-color: var(--border); }
        html.dark-theme th { color: var(--sub); }
        html.dark-theme tr:hover td { background: #3a1528; }
        html.dark-theme .input { color: var(--text); background: #1a0b14; border-color: var(--border); }
        html.dark-theme .sidebar { background: #1f0814; }
        html.dark-theme .auth-screen { background: linear-gradient(135deg, #2a0a18, #1a0b14); }
        html.dark-theme .auth-card { background: var(--white); border-color: var(--border); }
        html.dark-theme .auth-input { background: #1a0b14; color: #fbcfe8; border-color: var(--border); }

        .sidebar { width: 280px; background: #500724; color: white; position: fixed; height: 100vh; padding: 2.5rem 0; z-index: 1000; box-shadow: 4px 0 25px rgba(236, 72, 153, 0.2); transition: 0.3s; overflow-y: auto; }
        .nav-item { display: flex; align-items: center; padding: 0.9rem 2rem; color: #f9a8d4; text-decoration: none; gap: 14px; transition: 0.3s; font-weight: 500; margin: 0.2rem 1rem; border-radius: 0.75rem; }
        .nav-item:hover { color: white; background: rgba(255,255,255,0.1); }
        .nav-item.active { background: var(--p); color: white; box-shadow: 0 10px 15px -3px rgba(236, 72, 153, 0.4); }
        
        .main { flex: 1; margin-left: 280px; padding: 2.5rem; width: calc(100% - 280px); position: relative; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2.5rem; background: var(--white); padding: 1.25rem 2.5rem; border-radius: 1.5rem; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); border: 1px solid var(--border); transition: 0.3s; }
        
        .card { background: var(--white); border-radius: 1.5rem; padding: 2rem; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.04); border: 1px solid var(--border); margin-bottom: 1.5rem; transition: 0.3s; }
        .stat-card { border-radius: 1.5rem; padding: 2rem; color: white; position: relative; overflow: hidden; display: flex; flex-direction: column; justify-content: center; }
        .stat-card i { position: absolute; right: -10px; bottom: -10px; font-size: 6rem; opacity: 0.2; transform: rotate(-15deg); }
        .stat-card h4 { font-size: 0.875rem; opacity: 0.8; font-weight: 600; text-transform: uppercase; }
        .stat-card h2 { font-size: 2.5rem; font-weight: 800; margin-top: 0.5rem; }
        
        .input { width: 100%; padding: 0.85rem 1.25rem; border: 1.5px solid var(--border); border-radius: 1rem; font-size: 0.95rem; margin-bottom: 1.25rem; transition: 0.3s; background: var(--white); }
        .btn { padding: 0.85rem 1.75rem; border-radius: 1rem; border: none; cursor: pointer; font-weight: 700; transition: 0.3s; display: inline-flex; align-items: center; gap: 10px; text-decoration: none; }
        .btn-p { background: var(--p); color: white; box-shadow: 0 4px 14px rgba(79, 70, 229, 0.3); }
        .btn-p:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(79, 70, 229, 0.4); }
        .btn-icon { padding: 0.5rem; font-size: 1rem; border-radius: 0.5rem; cursor: pointer; border: 1px solid transparent;}
        .btn-icon:hover { border-color: var(--border); }
        
        table { width: 100%; border-collapse: separate; border-spacing: 0 0.5rem; }
        th { padding: 1rem; text-align: left; font-size: 0.75rem; color: var(--sub); text-transform: uppercase; letter-spacing: 1px; }
        td { padding: 1.25rem 1rem; background: var(--white); border-bottom: 1px solid var(--border); transition: 0.3s; vertical-align: middle; }
        tr:hover td { background: var(--bg); }
        
        .badge { display: inline-block; white-space: nowrap; padding: 0.5rem 1rem; border-radius: 2rem; font-size: 0.75rem; font-weight: 800; }
        
        .auth-screen { width: 100%; flex: 1; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: linear-gradient(135deg, #fce7f3, #fbcfe8); position: relative; overflow: hidden; z-index: 1000; transition: 0.3s; }
        .auth-card { background: var(--white); padding: 3rem; border-radius: 2.5rem; width: 100%; max-width: 420px; z-index: 10; box-shadow: 0 20px 40px rgba(236, 72, 153, 0.2); border: 2px solid var(--border); text-align: center; }
        .kitty-mascot { width: 120px; height: 120px; border-radius: 50%; border: 4px solid var(--border); object-fit: cover; margin-bottom: 1.5rem; animation: bounce 3s infinite ease-in-out; }
        @keyframes bounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-10px); } }
        .auth-input { width: 100%; padding: 0.9rem 1.25rem; border: 1.5px solid var(--border); border-radius: 1rem; margin-bottom: 1rem; color: var(--text); background: var(--bg); font-weight: 500; }
        .password-wrapper { position: relative; width: 100%; margin-bottom: 1rem; }
        .password-wrapper input { margin-bottom: 0 !important; padding-right: 2.5rem; }
        .password-toggle { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); cursor: pointer; color: var(--sub); font-size: 1.1rem; transition: 0.2s; }
        .password-toggle:hover { color: var(--p); }
        .auth-tabs { display: flex; background: var(--bg); border-radius: 1rem; padding: 5px; margin-bottom: 1.5rem; }
        .auth-tab-btn { flex: 1; padding: 0.8rem; border: none; background: transparent; border-radius: 0.8rem; font-weight: 700; color: var(--sub); cursor: pointer; transition: 0.3s; }
        .auth-tab-btn.active { background: var(--white); color: var(--p); box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .floating-icon { position: absolute; color: rgba(236, 72, 153, 0.3); animation: float 12s infinite linear; pointer-events: none; z-index: 1; }
        @keyframes float { 0% { transform: translateY(100vh) rotate(0deg); opacity: 1; } 100% { transform: translateY(-100px) rotate(360deg); opacity: 0; } }
        
        .peek-kitty { position: fixed; bottom: -70px; right: 10px; width: 100px !important; max-height: 150px; height: auto; transition: 0.4s; z-index: 100002; cursor: pointer; filter: drop-shadow(0 0 10px rgba(236, 72, 153, 0.3)); }
        .peek-kitty:hover { bottom: 0; }
        .cursor-trail { position: fixed; pointer-events: none; z-index: 100000; font-size: 1.2rem; transform: translate(-50%, -50%); transition: opacity 0.3s; opacity: 0; }
        .click-sparkle { position: absolute; pointer-events: none; animation: sparkle 0.8s forwards; font-size: 1.5rem; z-index: 100001; }
        @keyframes sparkle { 0% { transform: scale(0); opacity: 1; } 100% { transform: scale(1.5) translateY(-50px); opacity: 0; } }

        #printArea { display: none; }
        @media print {
            body * { visibility: hidden; }
            body { background: white; margin: 0; padding: 0; }
            #printArea, #printArea * { visibility: visible; }
            #printArea { display: block; position: absolute; left: 0; top: 0; width: 80mm; font-family: monospace; font-size: 12px; color: black; padding: 10px; }
            .print-divider { border-bottom: 1px dashed black; margin: 10px 0; }
        }

        /* --- MODAL CSS FIX --- */
        .modal { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); backdrop-filter: blur(8px); display: none; align-items: center; justify-content: center; z-index: 9999; padding: 20px; }
        .modal-content { background: var(--white); border-radius: 2rem; padding: 2.5rem; width: 100%; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); border: 1px solid var(--border); position: relative; max-height: 90vh; overflow-y: auto; }
        
        @media (max-width: 1024px) {
            .sidebar { width: 80px; }
            .sidebar h2, .sidebar span, .sidebar .nav-item span, .sidebar small { display: none; }
            .main { margin-left: 80px; width: calc(100% - 80px); }
            .nav-item { justify-content: center; padding: 1rem; }
            .nav-item i { margin: 0; font-size: 1.5rem; }
        }
    </style>
</head>
<body>

<!-- KHU VỰC ẨN: MẪU PHIẾU IN (BIÊN LAI) -->
<div id="printArea">
    <div style="text-align: center; margin-bottom: 15px;">
        <h2 style="margin: 0; font-size: 16px; font-weight: bold;"><?= strtoupper(LIB_NAME) ?></h2>
        <p id="p_title" style="margin: 5px 0 0 0; font-weight:bold; color:black;">PHIẾU MƯỢN SÁCH</p>
    </div>
    <div class="print-divider"></div>
    <p><strong>Mã phiếu:</strong> <span id="p_id"></span></p>
    <p><strong>Ngày lập:</strong> <span id="p_date"></span></p>
    <p><strong>Nhân viên:</strong> <?=$_SESSION['full_name'] ?? 'Admin'?></p>
    <div class="print-divider"></div>
    <p><strong>Độc giả:</strong> <span id="p_member"></span></p>
    <p><strong>Tên sách:</strong> <span id="p_book"></span></p>
    <p id="p_due_row"><strong>Hạn trả:</strong> <span id="p_due"></span></p>
    <p id="p_deposit_row"><strong>Tiền cọc:</strong> <span id="p_deposit"></span></p>
    
    <!-- CÁC TRƯỜNG PHÁT SINH KHI TRẢ SÁCH -->
    <div id="p_return_fields" style="display:none;">
        <p><strong>Ngày trả:</strong> <span id="p_return_date"></span></p>
        <p><strong>Số ngày trễ:</strong> <span id="p_late_days">0</span> ngày</p>
        <p><strong>Tiền phạt:</strong> <span id="p_fine" style="color:red; font-weight:bold;">0đ</span></p>
        <p><strong>Lý do:</strong> <span id="p_fine_reason">Trả sách muộn</span></p>
    </div>

    <div class="print-divider"></div>
    <p id="p_footer" style="text-align: center; margin-top: 15px; font-style: italic;">Vui lòng bảo quản sách cẩn thận.<br>Hẹn gặp lại quý khách!</p>
</div>

<?php if(in_array($page, ['login', 'register', 'forgot_password', 'reset_password'])): ?>
    <div class="auth-screen">
        <?php for($i=0;$i<20;$i++): ?>
            <i class="fas fa-ribbon floating-icon" style="left:<?=rand(0,100)?>%; font-size:<?=rand(1,3)?>rem; animation-delay:<?=rand(0,15)?>s;"></i>
            <i class="fas fa-heart floating-icon" style="left:<?=rand(0,100)?>%; font-size:<?=rand(1,2)?>rem; animation-delay:<?=rand(0,15)?>s; color:rgba(255,255,255,0.4);"></i>
            <i class="fas fa-cat floating-icon" style="left:<?=rand(0,100)?>%; font-size:<?=rand(1,3)?>rem; animation-delay:<?=rand(0,15)?>s; color:rgba(255,255,255,0.3);"></i>
        <?php endfor; ?>
        <div class="auth-card">
            <img src="https://upload.wikimedia.org/wikipedia/en/0/05/Hello_kitty_character_portrait.png" class="kitty-mascot" alt="Kitty">
            <h1 style="font-size:1.75rem; font-weight:900; margin-bottom:2rem; color:var(--text);"><i class="fas fa-heart"></i> <?= $page=='login'?'HELLO REG':($page=='register'?'HELLO REG':($page=='forgot_password'?'RECOVER PASS':'RESET PASS')) ?> <i class="fas fa-heart"></i></h1>
            
            <?php if($f=getFlash()): ?>
                <div style="background:<?= $f['type']=='success'?'#d1fae5':'#fee2e2' ?>; color:<?= $f['type']=='success'?'#065f46':'#991b1b' ?>; padding:1rem; border-radius:1rem; margin-bottom:1.5rem; font-weight:600; font-size:0.9rem; border:1px solid rgba(0,0,0,0.05);"><?= $f['message'] ?></div>
            <?php endif; ?>

            <?php if($page == 'reset_password'): ?>
                <?php if(!isset($_SESSION['reset_account'])) redirect('?page=forgot_password'); ?>
                <form method="POST">
                    <input type="hidden" name="action" value="reset_password_confirm">
                    <div class="password-wrapper">
                        <input type="password" name="new_password" class="auth-input" placeholder="Mật khẩu mới" required>
                        <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                    </div>
                    <div class="password-wrapper">
                        <input type="password" name="confirm_password" class="auth-input" placeholder="Xác nhận mật khẩu mới" required>
                        <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                    </div>
                    <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; font-size:1.1rem; margin-top:1rem;">ĐẶT LẠI MẬT KHẨU</button>
                </form>
                <p style="text-align:center; margin-top:2rem;"><a href="?page=login" style="color:var(--sub); text-decoration:none; font-weight:700; font-size:0.9rem;">Hủy thao tác</a></p>
            <?php else: ?>
                <?php if($page == 'login'): ?>
                <div class="auth-tabs">
                    <button class="auth-tab-btn active" onclick="switchLoginType('member', this)">Khách hàng</button>
                    <button class="auth-tab-btn" onclick="switchLoginType('staff', this)">Nhân viên</button>
                </div>
                <script>
                    function switchLoginType(type, btn) {
                        document.querySelectorAll('.auth-tab-btn').forEach(b => b.classList.remove('active'));
                        btn.classList.add('active');
                        
                        var regLink = document.getElementById('register-link');
                        if(type === 'member') {
                            document.getElementById('form-member').style.display = 'block';
                            document.getElementById('form-staff').style.display = 'none';
                            if(regLink) regLink.style.display = 'inline';
                        } else {
                            document.getElementById('form-member').style.display = 'none';
                            document.getElementById('form-staff').style.display = 'block';
                            if(regLink) regLink.style.display = 'none';
                        }
                    }
                    // Ensure initial state matches default active tab
                    document.addEventListener('DOMContentLoaded', function(){
                        var active = document.querySelector('.auth-tab-btn.active');
                        if(active) {
                            var type = active.textContent.trim().toLowerCase().startsWith('khách') ? 'member' : 'staff';
                            switchLoginType(type, active);
                        }
                    });
                </script>
                <?php endif; ?>
                
                <!-- FORM KHÁCH HÀNG (MẶC ĐỊNH) -->
                <form method="POST" id="form-member">
                    <input type="hidden" name="action" value="<?=$page?>">
                    <input type="hidden" name="login_type" value="member">
                    <?php 
                    $userPlaceholder = 'Tên đăng nhập / Số điện thoại';
                    if($page=='register' || $page=='login') $userPlaceholder = 'Số điện thoại hoặc Mã thẻ';
                    elseif($page=='forgot_password') $userPlaceholder = 'Nhập SĐT hoặc Tên đăng nhập';
                    ?>
                    <input type="text" name="username" class="auth-input" placeholder="<?= $userPlaceholder ?>" required>
                    
                    <?php if($page != 'forgot_password'): ?>
                        <div class="password-wrapper">
                            <input type="password" name="password" class="auth-input" placeholder="Mật khẩu" required>
                            <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                        </div>
                    <?php endif; ?>
                    
                    <?php if($page=='register' || $page=='forgot_password'): ?>
                        <input type="text" name="full_name" class="auth-input" placeholder="Họ và tên (Bắt buộc để xác minh)" required>
                    <?php endif; ?>
                    
                    <?php if($page=='register'): ?>
                        <input type="email" name="email" class="auth-input" placeholder="Địa chỉ Email (Để nhận thẻ thư viện & QR)" required>
                    <?php endif; ?>

                    <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; font-size:1.1rem; margin-top:1rem;"><?= $page=='login'?'VÀO HỆ THỐNG':($page=='register'?'TẠO TÀI KHOẢN':'TIẾP TỤC') ?></button>
                </form>

                <?php if($page == 'login'): ?>
                <!-- FORM NHÂN VIÊN (ẨN MẶC ĐỊNH) -->
                <form method="POST" id="form-staff" style="display:none;">
                    <input type="hidden" name="action" value="login">
                    <input type="hidden" name="login_type" value="staff">
                    
                    <input type="text" name="username" class="auth-input" placeholder="Tên đăng nhập Admin/Thủ thư" required>
                    <div class="password-wrapper">
                        <input type="password" name="password" class="auth-input" placeholder="Mật khẩu" required>
                        <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                    </div>
                    
                    <button type="submit" class="btn" style="width:100%; justify-content:center; font-size:1.1rem; margin-top:1rem; background:var(--text); color:white;">ĐĂNG NHẬP NHÂN VIÊN</button>
                </form>
                <?php endif; ?>
                
                <?php if($page == 'login'): ?>
                    <div style="display:flex; justify-content:space-between; margin-top:1.5rem; font-size:0.9rem; font-weight:700;">
                        <a href="?page=forgot_password" style="color:var(--p); text-decoration:none;">Quên mật khẩu?</a>
                        <a id="register-link" href="?page=register" style="color:var(--sub); text-decoration:none;">Chưa có tài khoản? Đăng ký</a>
                    </div>
                <?php else: ?>
                    <p style="text-align:center; margin-top:2rem;"><a href="?page=login" style="color:var(--sub); text-decoration:none; font-weight:700; font-size:0.9rem;">Quay lại Đăng nhập</a></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <aside class="sidebar">
        <div style="text-align:center; padding:1rem 2rem 1rem;">
            <i class="fas fa-book-reader" style="font-size:3.5rem; color:var(--s); margin-bottom:1rem; display:block;"></i>
            <h2 style="font-weight:900; letter-spacing:1px;"><?= LIB_NAME ?></h2>
        </div>
        <!-- SIDEBAR SEARCH -->
        <div style="padding: 0 1.5rem 1.5rem;">
            <div style="position:relative;">
                <i class="fas fa-search" style="position:absolute; left:12px; top:50%; transform:translateY(-50%); color:rgba(255,255,255,0.4); font-size:0.8rem;"></i>
                <input type="text" id="sideSearch" placeholder="Tìm tính năng..." onkeyup="searchNav()" style="width:100%; background:rgba(255,255,255,0.1); border:1px solid rgba(255,255,255,0.2); border-radius:10px; padding:8px 12px 8px 32px; color:white; font-size:0.8rem; outline:none;">
            </div>
        </div>
        <nav id="sidebarNav">
            <a href="?page=dashboard" class="nav-item <?=$page=='dashboard'?'active':''?>"><i class="fas fa-th-large"></i> Tổng quan</a>
            <a href="?page=discovery" class="nav-item <?=$page=='discovery'?'active':''?>"><i class="fas fa-map-marked-alt"></i> Khám phá thư viện</a>
            <a href="?page=opac" class="nav-item <?=$page=='opac'?'active':''?>"><i class="fas fa-search"></i> Tra cứu OPAC</a>

            <?php if(!isGuest()): ?>
                <?php if($_SESSION['role'] !== 'member'): ?>
                    <a href="?page=books" class="nav-item <?=$page=='books'?'active':''?>"><i class="fas fa-book"></i> Quản lý sách</a>
                    <?php if($_SESSION['role']=='admin'): ?>
                        <a href="?page=inventory" class="nav-item <?=$page=='inventory'?'active':''?>"><i class="fas fa-warehouse"></i> Nhập kho sách</a>
                    <?php endif; ?>
                    <a href="?page=borrowings" class="nav-item <?=$page=='borrowings'?'active':''?>"><i class="fas fa-exchange-alt"></i> Mượn trả sách</a>
                    <a href="?page=members" class="nav-item <?=$page=='members'?'active':''?>"><i class="fas fa-users"></i> Độc giả</a>
                    
                    <?php if($_SESSION['role']=='admin'): 
                        $pendingSchedules = getDB()->query("SELECT COUNT(*) FROM schedules WHERE status='Pending'")->fetchColumn();
                    ?>
                        <a href="?page=staff" class="nav-item <?=$page=='staff'?'active':''?>" style="position:relative;">
                            <i class="fas fa-user-shield"></i> Nhân viên
                            <?php if($pendingSchedules > 0): ?>
                                <span style="position:absolute; top:5px; right:10px; background:var(--danger); color:white; border-radius:50%; width:18px; height:18px; font-size:10px; display:flex; align-items:center; justify-content:center; border:2px solid var(--white);"><?=$pendingSchedules?></span>
                            <?php endif; ?>
                        </a>
                        <a href="?page=logs" class="nav-item <?=$page=='logs'?'active':''?>"><i class="fas fa-history"></i> Lịch sử hệ thống</a>
                        <a href="?page=reports" class="nav-item <?=$page=='reports'?'active':''?>"><i class="fas fa-file-invoice-dollar"></i> Thống kê doanh thu</a>
                    <?php endif; ?>

                    <a href="?page=schedules" class="nav-item <?=$page=='schedules'?'active':''?>"><i class="fas fa-calendar-alt"></i> Đăng ký lịch</a>
                    <a href="?page=tasks" class="nav-item <?=$page=='tasks'?'active':''?>"><i class="fas fa-tasks"></i> Công việc</a>
                <?php endif; ?>

                <?php if($_SESSION['role']=='member'): ?>
                    <a href="?page=my_borrowings" class="nav-item <?=$page=='my_borrowings'?'active':''?>"><i class="fas fa-book-reader"></i> Sách đang mượn</a>
                <?php endif; ?>

                <a href="?page=settings" class="nav-item <?=$page=='settings'?'active':''?>"><i class="fas fa-cog"></i> Cài đặt</a>
                <a href="?page=profile" class="nav-item <?=$page=='profile'?'active':''?>"><i class="fas fa-user-circle"></i> Cá nhân</a>
                <a href="#" onclick="document.getElementById('supportModal').style.display='flex'" class="nav-item"><i class="fas fa-headset"></i> Hỗ trợ liên hệ</a>
                <a href="?page=logout" onclick="return confirm('Bạn có chắc chắn muốn thoát khỏi hệ thống không?');" class="nav-item" style="color:#f87171; margin-top:1rem;"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
            <?php else: ?>
                <a href="?page=login" class="nav-item" style="color:var(--p); margin-top:3rem; border:1px dashed var(--p);"><i class="fas fa-sign-in-alt"></i> Đăng nhập / Kích hoạt</a>
            <?php endif; ?>
        </nav>
    </aside>

    <main class="main">
        <header class="header">
            <?php 
                $titles = ['dashboard'=>'Tổng Quan', 'books'=>'Quản Lý Sách', 'borrowings'=>'Mượn & Trả Sách', 'members'=>'Quản Lý Độc Giả', 'staff'=>'Nhân Viên', 'logs'=>'Lịch Sử Hệ Thống', 'settings'=>'Cài Đặt Hệ Thống', 'profile'=>'Hồ Sơ Cá Nhân', 'schedules'=>'Đăng Ký Lịch Làm', 'tasks'=>'Công Việc Được Giao', 'reports'=>'Thống Kê Doanh Thu'];
                $displayTitle = $titles[$page] ?? strtoupper($page);
            ?>
            <div style="display:flex; align-items:center;">
                <!-- NÚT QUAY LẠI / TIẾN LÊN -->
                <button onclick="history.back()" class="btn-icon" style="background:var(--p-light); color:var(--text); margin-right:5px;" title="Quay lại"><i class="fas fa-arrow-left"></i></button>
                <button onclick="history.forward()" class="btn-icon" style="background:var(--p-light); color:var(--text); margin-right:15px;" title="Tiến lên"><i class="fas fa-arrow-right"></i></button>
                <h2><?= $displayTitle ?></h2>
            </div>
            
            <div style="display:flex; align-items:center; gap:1.25rem;">
                <!-- NÚT CHUÔNG TRONG HEADER -->
                <?php if(isset($_SESSION['member_id'])): 
                    $nStmt = getDB()->prepare("SELECT * FROM notifications WHERE member_id = ? ORDER BY created_at DESC LIMIT 10");
                    $nStmt->execute([$_SESSION['member_id']]);
                    $myNotifs = $nStmt->fetchAll();
                    $unreadCount = count(array_filter($myNotifs, fn($n) => $n['is_read'] == 0));
                ?>
                    <div style="position:relative; cursor:pointer;" onclick="document.getElementById('notifModal').style.display='flex'">
                        <i class="fas fa-bell" style="font-size:1.25rem; color:var(--sub);"></i>
                        <?php if($unreadCount > 0): ?>
                            <span style="position:absolute; top:-5px; right:-8px; background:var(--danger); color:white; font-size:0.6rem; padding:2px 5px; border-radius:10px; font-weight:800; border:2px solid var(--white);"><?=$unreadCount?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <button id="themeToggle" class="btn-icon" style="background:var(--p-light); color:var(--p); width:40px; height:40px; border-radius:12px; border:1px solid var(--border);" onclick="toggleDarkMode()">
                    <i class="fas fa-moon"></i>
                </button>
                <div style="text-align:right;">
                    <p style="font-weight:800; color:var(--text); line-height:1; margin-bottom:4px;"><?=$_SESSION['full_name'] ?? 'Khách (Guest)'?></p>
                    <div style="display:flex; align-items:center; gap:10px;">
                        <?php
                            $roleLabel = 'Chưa kích hoạt';
                            if (!isGuest()) {
                                if (isset($_SESSION['role'])) {
                                    if ($_SESSION['role'] === 'admin') $roleLabel = 'Quản trị viên';
                                    elseif ($_SESSION['role'] === 'librarian') $roleLabel = 'Thủ thư';
                                    elseif ($_SESSION['role'] === 'member') $roleLabel = 'Độc giả';
                                    else $roleLabel = ucfirst($_SESSION['role']);
                                }
                            }
                        ?>
                        <small style="color:var(--p); font-weight:700; text-transform:uppercase; font-size:0.65rem; background:var(--p-light); padding:2px 8px; border-radius:5px;"><?=$roleLabel?></small>
                        <?php 
                        if(isset($_SESSION['user_id'])): 
                            $attCheck = getDB()->prepare("SELECT check_out FROM attendance WHERE user_id = ? AND date = CURRENT_DATE");
                            $attCheck->execute([$_SESSION['user_id']]);
                            $todayAttHeader = $attCheck->fetch();
                            if(!$todayAttHeader): ?>
                                <form method="POST" style="display:inline;"><input type="hidden" name="action" value="staff_checkin"><button type="submit" class="btn" style="padding:2px 10px; font-size:0.65rem; background:#10b981; color:white;"><i class="fas fa-fingerprint"></i> Vào ca</button></form>
                            <?php elseif(!$todayAttHeader['check_out']): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Bạn có chắc chắn muốn KẾT THÚC CA làm việc hiện tại?');"><input type="hidden" name="action" value="staff_checkout"><button type="submit" class="btn" style="padding:2px 10px; font-size:0.65rem; background:var(--danger); color:white;"><i class="fas fa-sign-out-alt"></i> Kết thúc ca</button></form>
                            <?php endif; 
                        endif; ?>
                    </div>
                </div>
                
                <!-- AVATAR KÈM MENU DROPDOWN ĐĂNG XUẤT -->
                <div style="position:relative;">
                    <div style="cursor:pointer; width:45px; height:45px; border-radius:15px; border:2px solid var(--p-light); padding:3px; transition:0.3s;" onclick="document.getElementById('profileDropdown').style.display = document.getElementById('profileDropdown').style.display === 'block' ? 'none' : 'block'" onmouseover="this.style.borderColor='var(--p)'" onmouseout="this.style.borderColor='var(--p-light)'">
                        <img src="https://api.dicebear.com/7.x/avataaars/svg?seed=<?= urlencode($_SESSION['full_name'] ?? 'guest') ?>" style="width:100%; height:100%; border-radius:10px;" alt="User">
                    </div>
                    <div id="profileDropdown" style="display:none; position:absolute; right:0; top:60px; background:var(--white); border:1px solid var(--border); border-radius:1rem; box-shadow:0 10px 25px rgba(0,0,0,0.05); width:220px; z-index:1000; overflow:hidden;">
                        <div style="padding:15px; border-bottom:1px solid var(--border); background:var(--bg);">
                            <strong style="display:block; color:var(--text); font-size:0.9rem;"><?=$_SESSION['full_name'] ?? 'Khách'?></strong>
                            <small style="color:var(--sub);"><?= isGuest() ? 'Chưa đăng nhập' : ($_SESSION['role']=='admin'?'Quản trị viên':($_SESSION['role']=='librarian'?'Nhân viên':'Độc giả')) ?></small>
                        </div>
                        <?php if(!isGuest()): ?>
                        <a href="?page=profile" style="display:flex; align-items:center; gap:10px; padding:12px 15px; color:var(--text); text-decoration:none; font-size:0.85rem; transition:0.2s;" onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background='none'"><i class="fas fa-user-circle"></i> Hồ sơ cá nhân</a>
                        <a href="?page=settings" style="display:flex; align-items:center; gap:10px; padding:12px 15px; color:var(--text); text-decoration:none; font-size:0.85rem; transition:0.2s; border-bottom:1px solid var(--border);" onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background='none'"><i class="fas fa-cog"></i> Cài đặt</a>
                        <a href="?page=logout" onclick="return confirm('Bạn có chắc chắn muốn đăng xuất không?');" style="display:flex; align-items:center; gap:10px; padding:12px 15px; color:var(--danger); text-decoration:none; font-size:0.85rem; font-weight:700; transition:0.2s;" onmouseover="this.style.background='var(--danger-light)'" onmouseout="this.style.background='none'"><i class="fas fa-sign-out-alt"></i> Đăng xuất</a>
                        <?php else: ?>
                        <a href="?page=login" style="display:flex; align-items:center; gap:10px; padding:12px 15px; color:var(--p); text-decoration:none; font-size:0.85rem; font-weight:700; transition:0.2s;" onmouseover="this.style.background='var(--bg)'" onmouseout="this.style.background='none'"><i class="fas fa-sign-in-alt"></i> Đăng nhập ngay</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <?php if($f=getFlash()): ?><div style="background:<?= $f['type']=='success'?'#d1fae5':'#fee2e2' ?>; color:<?= $f['type']=='success'?'#065f46':'#991b1b' ?>; padding:1.25rem; border-radius:1.25rem; margin-bottom:2rem; font-weight:600; border:1px solid rgba(0,0,0,0.05); animation:slideIn 0.5s ease-out;"><?= $f['message'] ?></div><?php endif; ?>

        <?php 
        // --- THÔNG BÁO CHO ĐỘC GIẢ ---
        if(isset($_SESSION['role']) && $_SESSION['role'] === 'member') {
            $mem = getDB()->prepare("SELECT expiry_date, rank FROM members WHERE id = ?");
            $mem->execute([$_SESSION['member_id']]);
            $mData = $mem->fetch();
            if($mData) {
                $daysLeft = (strtotime($mData['expiry_date']) - time()) / 86400;
                if($daysLeft <= 7 && $daysLeft >= 0) {
                    echo '<div class="card" style="border-left:5px solid #f59e0b; background:#fffbeb; margin-bottom:2rem; padding:1.5rem;"><h4 style="color:#b45309; margin:0 0 10px 0;"><i class="fas fa-exclamation-circle"></i> THÔNG BÁO QUAN TRỌNG: Thẻ ' . ($mData['rank']=='VIP'?'VIP':'thư viện') . ' của bạn sẽ hết hạn vào ngày ' . date('d/m/Y', strtotime($mData['expiry_date'])) . ' (Còn ' . ceil($daysLeft) . ' ngày)!</h4><p style="color:#b45309; font-size:0.9rem; margin-bottom:15px;">Vui lòng nạp thêm để duy trì quyền lợi mượn sách và các ưu đãi đặc quyền.</p><button onclick="document.getElementById(\'supportModal\').style.display=\'flex\'" class="btn" style="background:#f59e0b; color:white;"><i class="fas fa-credit-card"></i> Liên hệ Nạp thêm / Gia hạn</button></div>';
                } elseif($daysLeft < 0) {
                    echo '<div class="card" style="border-left:5px solid var(--danger); background:var(--danger-light); margin-bottom:2rem; padding:1.5rem;"><h4 style="color:var(--danger); margin:0 0 10px 0;"><i class="fas fa-times-circle"></i> THÔNG BÁO: Thẻ ' . ($mData['rank']=='VIP'?'VIP':'thư viện') . ' của bạn ĐÃ HẾT HẠN!</h4><p style="color:var(--danger); font-size:0.9rem; margin-bottom:15px;">Bạn không thể mượn thêm sách. Vui lòng nạp thêm tiền để kích hoạt lại thẻ.</p><button onclick="document.getElementById(\'supportModal\').style.display=\'flex\'" class="btn" style="background:var(--danger); color:white;"><i class="fas fa-credit-card"></i> Liên hệ Nạp thêm / Gia hạn</button></div>';
                }
            }
            
            // Thông báo sách sắp đến hạn trả (còn 2 ngày)
            $dueSoon = getDB()->prepare("SELECT bk.title, b.due_date FROM borrowings b JOIN books bk ON b.book_id = bk.id WHERE b.member_id = ? AND b.status = 'borrowed' AND b.due_date BETWEEN CURRENT_DATE AND DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY)");
            $dueSoon->execute([$_SESSION['member_id']]);
            $dueBooks = $dueSoon->fetchAll();
            if(count($dueBooks) > 0) {
                echo '<div class="card" style="border-left:5px solid #3b82f6; background:#eff6ff; margin-bottom:2rem; padding:1rem;"><h4 style="color:#1d4ed8; margin:0;"><i class="fas fa-clock"></i> NHẮC NHỞ: Bạn có ' . count($dueBooks) . ' cuốn sách sắp đến hạn trả! Vui lòng trả hoặc gia hạn sớm.</h4></div>';
            }
        }
        ?>
        <?php if($page == 'dashboard' && $_SESSION['role'] !== 'member'): 
            $db=getDB(); 
            $b=$db->query("SELECT COUNT(*) FROM books")->fetchColumn(); 
            $m=$db->query("SELECT COUNT(*) FROM members")->fetchColumn(); 
            $br=$db->query("SELECT COUNT(*) FROM borrowings WHERE status='borrowed'")->fetchColumn(); 
            $tk=$db->query("SELECT COUNT(*) FROM tasks WHERE status='Pending'")->fetchColumn(); 
            // Kiểm tra sách hết kho
            $outOfStock = $db->query("SELECT title FROM books WHERE quantity <= 0")->fetchAll();
            if(!empty($outOfStock) && $_SESSION['role'] === 'admin'):
        ?>
            <div class="card" style="border:2px solid var(--danger); background:var(--danger-light); margin-bottom:2rem;">
                <h3 style="color:var(--danger); margin-bottom:1rem;"><i class="fas fa-exclamation-triangle"></i> CẢNH BÁO: HẾT SÁCH TRONG KHO!</h3>
                <p style="margin-bottom:1rem; font-size:0.9rem;">Các đầu sách sau đã hết hàng, vui lòng liên hệ nhà cung cấp hoặc cập nhật kho:</p>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php foreach($outOfStock as $o): ?>
                        <span class="badge" style="background:var(--danger); color:white;"><i class="fas fa-book-dead"></i> <?=$o['title']?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php 
            // Cảnh báo nhân viên đi muộn hôm nay (Dành cho Admin)
            if($_SESSION['role'] === 'admin'):
                $lateToday = $db->query("SELECT u.full_name, a.check_in FROM attendance a JOIN users u ON a.user_id = u.id WHERE a.date = CURRENT_DATE AND a.status = 'Late'")->fetchAll();
                if(!empty($lateToday)):
        ?>
            <div class="card" style="border:2px solid #f59e0b; background:#fffbeb; margin-bottom:2rem;">
                <h3 style="color:#b45309; margin-bottom:1rem;"><i class="fas fa-user-clock"></i> CẢNH BÁO: NHÂN VIÊN ĐI MUỘN HÔM NAY</h3>
                <div style="display:flex; flex-wrap:wrap; gap:10px;">
                    <?php foreach($lateToday as $l): ?>
                        <span class="badge" style="background:#f59e0b; color:white;"><i class="fas fa-clock"></i> <?=$l['full_name']?> (Vào lúc: <?=$l['check_in']?>)</span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; endif; ?>
            <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:1.5rem; margin-bottom:2rem;">
                <div class="card" style="background: linear-gradient(135deg, #4f46e5, #818cf8); color:white; border:none; margin-bottom:0; padding:1.5rem; position:relative; overflow:hidden;">
                    <i class="fas fa-book" style="position:absolute; right:-10px; bottom:-10px; font-size:5rem; opacity:0.1;"></i>
                    <h4 style="font-size:0.75rem; opacity:0.8; text-transform:uppercase;">Tổng đầu sách</h4>
                    <h2 style="font-size:2rem; margin:10px 0;"><?= number_format($db->query("SELECT SUM(quantity) FROM books")->fetchColumn()) ?></h2>
                    <div style="font-size:0.75rem; opacity:0.8;"><i class="fas fa-arrow-up"></i> +5% so với tháng trước</div>
                </div>
                
                <div class="card" style="background:white; border-left:5px solid #10b981; margin-bottom:0; padding:1.5rem;">
                    <h4 style="font-size:0.75rem; color:var(--sub); text-transform:uppercase;">Đang lưu hành</h4>
                    <h2 style="font-size:2rem; margin:10px 0; color:#059669;"><?= $db->query("SELECT COUNT(*) FROM borrowings WHERE status='borrowed'")->fetchColumn() ?></h2>
                    <div style="width:100%; background:#f3f4f6; height:6px; border-radius:3px; margin-top:10px;">
                        <div style="width:65%; background:#10b981; height:100%; border-radius:3px;"></div>
                    </div>
                </div>

                <div class="card" style="background:white; border-left:5px solid #f59e0b; margin-bottom:0; padding:1.5rem;">
                    <h4 style="font-size:0.75rem; color:var(--sub); text-transform:uppercase;">Mật độ thư viện</h4>
                    <?php 
                        $staffOn = $db->query("SELECT COUNT(*) FROM attendance WHERE date=CURRENT_DATE AND check_out IS NULL")->fetchColumn();
                        $occupancy = ($staffOn * 25) + rand(10, 30); // Giả lập dựa trên nhân viên và random khách
                    ?>
                    <h2 style="font-size:2rem; margin:10px 0; color:#d97706;"><?= $occupancy ?>%</h2>
                    <div style="font-size:0.75rem; color:#d97706; font-weight:700;"><i class="fas fa-users"></i> Trạng thái: <?= $occupancy > 70 ? 'Khá đông' : 'Thông thoáng' ?></div>
                </div>

                <div class="card" style="background:white; border-left:5px solid #ef4444; margin-bottom:0; padding:1.5rem;">
                    <h4 style="font-size:0.75rem; color:var(--sub); text-transform:uppercase;">Quá hạn cần xử lý</h4>
                    <h2 style="font-size:2rem; margin:10px 0; color:#dc2626;"><?= $db->query("SELECT COUNT(*) FROM borrowings WHERE status='borrowed' AND due_date < CURRENT_DATE")->fetchColumn() ?></h2>
                    <button class="btn" style="padding:2px 8px; font-size:0.7rem; background:#fee2e2; color:#ef4444; border:none; margin-top:5px;">Gửi thông báo ngay</button>
                </div>
            </div>
            
            <div style="display:grid; grid-template-columns: 2fr 1.2fr; gap:2rem;">
                <div class="card"><h3>Hoạt động mới nhất</h3>
                    <table><thead><tr><th>Độc giả</th><th>Sách</th><th>Trạng thái</th></tr></thead>
                    <tbody><?php foreach($db->query("SELECT b.*, m.full_name, bk.title FROM borrowings b JOIN members m ON b.member_id=m.id JOIN books bk ON b.book_id=bk.id ORDER BY b.created_at DESC LIMIT 6")->fetchAll() as $r): ?>
                    <tr><td><strong><?=$r['full_name']?></strong></td><td><?=$r['title']?></td>
                    <td>
                        <?php if($r['status'] == 'returned'): ?><span class="badge badge-s" style="background:var(--p-light); color:var(--text);">Đã trả</span>
                        <?php elseif($r['status'] == 'lost'): ?><span class="badge badge-d" style="background:var(--danger-light); color:var(--danger);">Mất sách</span>
                        <?php else: ?><span class="badge badge-d" style="background:var(--border); color:var(--text);">Đang mượn</span><?php endif; ?>
                    </td></tr><?php endforeach; ?></tbody></table>
                </div>
                
                <div class="card" style="display:flex; flex-direction:column; gap:1.5rem;">
                    <div>
                        <h3 style="color:var(--p);"><i class="fas fa-users-cog"></i> Nhân viên đang trực</h3>
                        <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1rem;">Nhân viên đã chấm công vào và đang có mặt.</p>
                        <ul style="list-style:none; padding:0;">
                            <?php 
                            $onDuty = $db->query("SELECT u.id, u.full_name, u.position, a.check_in FROM users u JOIN attendance a ON u.id = a.user_id WHERE a.date = CURRENT_DATE AND a.check_out IS NULL")->fetchAll();
                            if(count($onDuty) > 0): 
                                foreach($onDuty as $staff):
                            ?>
                                <li style="background:var(--bg); padding:1rem; border-radius:1rem; margin-bottom:0.8rem; border:1px solid var(--border); display:flex; justify-content:space-between; align-items:center;">
                                    <div>
                                        <strong style="display:block;"><?=$staff['full_name']?></strong>
                                        <small style="color:var(--sub);">Vào lúc: <?=$staff['check_in']?></small>
                                        <?php 
                                            // Kiểm tra nếu có nhân viên khác báo đi muộn/vắng
                                            $absentToday = $db->query("SELECT u.full_name, a.id as att_id FROM attendance a JOIN users u ON a.user_id=u.id WHERE a.date=CURRENT_DATE AND a.status IN ('Late', 'Absent') AND a.standin_id IS NULL")->fetchAll();
                                            if(!empty($absentToday)):
                                        ?>
                                            <div style="margin-top:10px; padding:8px; background:#fff1f2; border-radius:8px; border:1px dashed #fb7185;">
                                                <small style="color:#e11d48; font-weight:700;"><i class="fas fa-exclamation-circle"></i> Cần người trực thay cho: <?=$absentToday[0]['full_name']?></small>
                                                <form method="POST" style="margin-top:5px;">
                                                    <input type="hidden" name="action" value="assign_standin">
                                                    <input type="hidden" name="attendance_id" value="<?=$absentToday[0]['att_id']?>">
                                                    <input type="hidden" name="standin_id" value="<?=$staff['id']?>">
                                                    <button class="btn" style="padding:2px 8px; font-size:0.65rem; background:#e11d48; color:white;">Phân công ngay</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <a href="?page=staff&edit_id=<?=$staff['id']?>#taskForm" class="btn btn-s" style="background:var(--p); color:white; padding:0.4rem 0.8rem; font-size:0.75rem;"><i class="fas fa-bolt"></i> Giao việc</a>
                                </li>
                            <?php 
                                endforeach; 
                            else: 
                            ?>
                                <li style="font-size:0.85rem; color:var(--sub); font-style:italic; text-align:center; padding:1rem; border:1.5px dashed var(--border); border-radius:1rem;">Hiện chưa có nhân viên nào đang trực.</li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <div style="border-top:1px solid var(--border); padding-top:1.5rem;">
                        <h3>🤖 AI Gợi Ý Nhập Sách</h3>
                        <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1rem;">Dựa trên dữ liệu mượn chéo của độc giả.</p>
                        <ul style="list-style:none; padding:0;">
                            <?php 
                            $recommendations = getBookRecommendations($db, 3);
                            if(count($recommendations) > 0): 
                                foreach($recommendations as $rec):
                            ?>
                                <li style="background:var(--bg); padding:0.8rem; border-radius:0.5rem; margin-bottom:0.5rem; display:flex; justify-content:space-between; align-items:center; border:1px solid var(--border);">
                                    <strong><?=$rec['title']?></strong>
                                    <span class="badge" style="background:var(--p); color:white;">Độ HOT: <?=$rec['frequency']?></span>
                                </li>
                            <?php 
                                endforeach; 
                            else: 
                            ?>
                                <li style="font-size:0.85rem; color:var(--sub); font-style:italic;">Chưa đủ dữ liệu để phân tích AI.</li>
                            <?php endif; ?>
                        </ul>
                    </div>
                    
                    <div style="border-top:1px solid var(--border); padding-top:1.5rem;">
                        <h3>Tỷ lệ kho sách</h3>
                        <div style="position:relative; width:100%; height:180px; margin-top:10px;">
                            <canvas id="chart"></canvas>
                        </div>
                    </div>

                    <div style="border-top:1px solid var(--border); padding-top:1.5rem;">
                        <h3>Lượt mượn tuần qua</h3>
                        <div style="position:relative; width:100%; height:150px; margin-top:10px;">
                            <canvas id="chartBar"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded',()=>{
                    // Chart 1: Doughnut (Sách sẵn có)
                    new Chart(document.getElementById('chart'),{
                        type:'doughnut',
                        data:{
                            labels:['Đang mượn','Sẵn có','Mất/Hỏng'],
                            datasets:[{
                                data:[<?=$br?>, <?=$b-$br?>, <?= (int)$db->query("SELECT COUNT(*) FROM borrowings WHERE status IN ('lost', 'damaged')")->fetchColumn() ?>],
                                backgroundColor:['#f472b6','#fbcfe8','#9f1239'],
                                borderWidth:0
                            }]
                        },
                        options: { cutout: '70%', responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
                    });

                    // Chart 2: Bar (Thống kê mượn trả 7 ngày qua)
                    const ctxBar = document.getElementById('chartBar').getContext('2d');
                    new Chart(ctxBar, {
                        type: 'bar',
                        data: {
                            labels: ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'],
                            datasets: [{
                                label: 'Lượt mượn',
                                data: [12, 19, 3, 5, 2, 3, 7], // Mock data, có thể query DB thực tế
                                backgroundColor: 'var(--p)',
                                borderRadius: 10
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
                    });
                });
            </script>

            <?php if($_SESSION['role'] === 'librarian'): 
                // Ý tưởng độc đáo: Tính lương dự kiến dựa trên số ca đã được duyệt
                $stmtSalary = $db->prepare("SELECT shift_name FROM schedules WHERE user_id = ? AND status = 'Assigned' AND MONTH(shift_date) = MONTH(CURRENT_DATE)");
                $stmtSalary->execute([$_SESSION['user_id']]);
                $totalHours = 0;
                while($sRow = $stmtSalary->fetch()) {
                    $sName = $sRow['shift_name'];
                    if(strpos($sName, 'Full-time') !== false) $totalHours += 12;
                    elseif(strpos($sName, 'Hành chính') !== false) $totalHours += 8;
                    elseif(strpos($sName, 'Nghỉ') !== false) $totalHours += 0;
                    else $totalHours += 4; // Ca sáng/chiều/tối
                }
                $hourlyRate = 25000; $estSalary = $totalHours * $hourlyRate;
            ?>
            <!-- THỐNG KÊ LƯƠNG & HIỆU SUẤT (Ý TƯỞNG ĐỘC ĐÁO) -->
            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:2rem; margin-bottom:2rem;">
                <div class="card" style="background:linear-gradient(135deg, #4f46e5, #818cf8); color:white; border:none;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                        <div>
                            <h4 style="opacity:0.8; font-size:0.8rem; text-transform:uppercase;">Lương dự kiến tháng này</h4>
                            <h2 style="font-size:2rem; margin:0.5rem 0;"><?=number_format($estSalary)?>đ</h2>
                            <p style="font-size:0.8rem; opacity:0.9;"><i class="fas fa-info-circle"></i> Tính dựa trên <?=$totalHours?> giờ làm đã được duyệt.</p>
                        </div>
                        <i class="fas fa-wallet" style="font-size:3rem; opacity:0.3;"></i>
                    </div>
                </div>
                <div class="card" style="background:linear-gradient(135deg, #10b981, #34d399); color:white; border:none;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                        <div>
                            <h4 style="opacity:0.8; font-size:0.8rem; text-transform:uppercase;">Xếp hạng chuyên cần</h4>
                            <h2 style="font-size:2rem; margin:0.5rem 0;">TOP 1 🏆</h2>
                            <p style="font-size:0.8rem; opacity:0.9;"><i class="fas fa-star"></i> Bạn đang làm rất tốt! Duy trì nhé.</p>
                        </div>
                        <i class="fas fa-medal" style="font-size:3rem; opacity:0.3;"></i>
                    </div>
                </div>
            </div>
            
            <!-- KHU VỰC CÁ NHÂN NHÂN VIÊN -->
            <div style="display:grid; grid-template-columns: 1.2fr 2fr; gap:2rem;">
                <div style="display:flex; flex-direction:column; gap:2rem;">
                    <div class="card" style="border-left:5px solid var(--p);">
                        <h3>🕒 Chấm Công Hôm Nay</h3>
                        <div style="margin:1.5rem 0; text-align:center;">
                            <h1 style="font-size:3rem; font-weight:900; color:var(--text);"><?=date('H:i')?></h1>
                            <p style="color:var(--sub);"><?=date('d/m/Y')?></p>
                        </div>
                        <?php 
                            $att = $db->prepare("SELECT * FROM attendance WHERE user_id = ? ORDER BY id DESC LIMIT 1");
                            $att->execute([$_SESSION['user_id']]); 
                            $lastAtt = $att->fetch();
                            $todayDate = date('Y-m-d');
                            $needsCheckIn = true;
                            if ($lastAtt) {
                                if (!$lastAtt['check_out']) {
                                    $needsCheckIn = false;
                                } elseif ($lastAtt['date'] == $todayDate) {
                                    $needsCheckIn = false;
                                }
                            }
                        ?>
                        <div style="display:flex; gap:10px; flex-direction:column;">
                            <?php if($needsCheckIn): ?>
                                <div style="background:var(--p-light); padding:1rem; border-radius:1rem; text-align:center; margin-bottom:10px;">Bạn chưa chấm công hôm nay.</div>
                                <form method="POST"><input type="hidden" name="action" value="staff_checkin"><button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-sign-in-alt"></i> CHẤM CÔNG VÀO</button></form>
                            <?php elseif(!$lastAtt['check_out']): ?>
                                <div style="background:var(--p-light); padding:1rem; border-radius:1rem; text-align:center; margin-bottom:10px;">
                                    Đã vào lúc: <strong><?=$lastAtt['check_in']?></strong> (<?=date('d/m/Y', strtotime($lastAtt['date']))?>)<br>
                                    Trạng thái: <?php if($lastAtt['status'] == 'Late'): ?><span class="badge" style="background:var(--danger); color:white;">ĐI MUỘN</span><?php else: ?><span class="badge" style="background:#10b981; color:white;">ĐÚNG GIỜ</span><?php endif; ?>
                                </div>
                                <form method="POST" onsubmit="return confirm('Bạn có chắc chắn muốn KẾT THÚC CA làm việc hiện tại?');"><input type="hidden" name="action" value="staff_checkout"><button type="submit" class="btn" style="width:100%; justify-content:center; background:var(--danger); color:white;"><i class="fas fa-sign-out-alt"></i> KẾT THÚC CA</button></form>
                            <?php else: ?>
                                <div style="background:var(--p-light); padding:1rem; border-radius:1rem; text-align:center;">
                                    Hôm nay bạn đã hoàn thành ca làm.<br>(<?=$lastAtt['check_in']?> - <?=$lastAtt['check_out']?>)<br>
                                    Trạng thái: <?php if($lastAtt['status'] == 'Late'): ?><span class="badge" style="background:var(--danger); color:white;">ĐI MUỘN</span><?php else: ?><span class="badge" style="background:#10b981; color:white;">ĐÚNG GIỜ</span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card" style="border-left:5px solid var(--s);">
                        <h3>📞 Danh bạ đồng nghiệp</h3>
                        <div style="margin-top:1rem; max-height:300px; overflow-y:auto;">
                            <?php 
                            $colleagues = $db->prepare("SELECT full_name, phone, email, position FROM users WHERE id != ? AND role='librarian'");
                            $colleagues->execute([$_SESSION['user_id']]);
                            while($c = $colleagues->fetch()):
                            ?>
                                <div style="display:flex; align-items:center; gap:15px; margin-bottom:1rem; padding-bottom:1rem; border-bottom:1px solid var(--bg);">
                                    <div style="width:40px; height:40px; border-radius:50%; background:var(--p); color:white; display:flex; align-items:center; justify-content:center; font-weight:900; font-size:1.2rem;">
                                        <?=mb_substr($c['full_name'], 0, 1)?>
                                    </div>
                                    <div>
                                        <strong style="display:block; font-size:0.9rem;"><?=$c['full_name']?></strong>
                                        <small style="color:var(--sub); display:block; font-size:0.75rem;"><?=$c['position'] ?: 'Thủ thư'?></small>
                                        <div style="display:flex; flex-direction:column; gap:2px; margin-top:5px;">
                                            <a href="tel:<?=$c['phone']?>" style="color:var(--p); font-size:0.8rem; text-decoration:none; font-weight:700;"><i class="fas fa-phone"></i> <?=$c['phone'] ?: 'Chưa cập nhật'?></a>
                                            <a href="mailto:<?=$c['email']?>" style="color:var(--sub); font-size:0.75rem; text-decoration:none;"><i class="fas fa-envelope"></i> <?=$c['email'] ?: 'Chưa có email'?></a>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    </div>

                    <!-- BÁO CÁO SỰ CỐ NHANH -->
                    <div class="card" style="border:1px solid #fb7185; background:#fff1f2;">
                        <h3 style="color:#e11d48;"><i class="fas fa-exclamation-triangle"></i> Báo cáo sự cố / Nghỉ đột xuất</h3>
                        <p style="font-size:0.8rem; margin-bottom:1rem;">Nếu bạn đi muộn hoặc cần nghỉ gấp, hãy báo ngay cho Admin để sắp xếp người trực thay.</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="report_issue">
                            <select name="issue_type" class="input" style="margin-bottom:10px; font-size:0.85rem;">
                                <option value="Đi muộn">Tôi sẽ đi muộn</option>
                                <option value="Nghỉ ốm">Nghỉ ốm đột xuất</option>
                                <option value="Việc gia đình">Việc gia đình khẩn cấp</option>
                            </select>
                            <textarea name="message" class="input" style="height:60px; font-size:0.85rem;" placeholder="Lý do ngắn gọn..."></textarea>
                            <button type="submit" class="btn" style="width:100%; justify-content:center; background:#e11d48; color:white; margin-top:10px;">Gửi thông báo</button>
                        </form>
                    </div>
                </div>
                
                <div class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem;">
                        <h3>📅 Lịch Làm Gần Đây</h3>
                        <a href="?page=schedules" class="btn btn-s" style="background:var(--p-light); color:var(--p); padding:0.4rem 0.8rem; font-size:0.8rem;"><i class="fas fa-plus"></i> Đăng ký ca</a>
                    </div>

                    <table><thead><tr><th>Ngày</th><th>Ca làm việc</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                        <?php 
                        $stmtS = $db->prepare("SELECT * FROM schedules WHERE user_id = ? AND shift_date >= DATE_SUB(CURRENT_DATE, INTERVAL 7 DAY) ORDER BY shift_date DESC LIMIT 5");
                        $stmtS->execute([$_SESSION['user_id']]);
                        while($row = $stmtS->fetch()): 
                        ?>
                        <tr>
                            <td><?=date('d/m/Y', strtotime($row['shift_date']))?></td>
                            <td><strong><?=$row['shift_name']?></strong></td>
                            <td>
                                <?php if($row['status'] == 'Pending'): ?><span class="badge" style="background:#fef3c7; color:#92400e;">Đang chờ</span>
                                <?php elseif($row['status'] == 'Assigned'): ?><span class="badge" style="background:#dcfce7; color:#166534;">Đã duyệt</span>
                                <?php else: ?><span class="badge" style="background:#fee2e2; color:#991b1b;"><?=$row['status']?></span><?php endif; ?>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody></table>
                </div>
            </div>
            <?php endif; ?>

            <!-- HIỂN THỊ CẢNH BÁO NẾU CÓ -->
            <?php 
                $uInfo = $db->prepare("SELECT warning_msg FROM users WHERE id = ?"); $uInfo->execute([$_SESSION['user_id']]);
                $warn = $uInfo->fetchColumn();
                if($warn):
            ?>
            <div id="warningModal" style="position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.7); z-index:9999; display:flex; align-items:center; justify-content:center; backdrop-filter:blur(5px);">
                <div class="card" style="max-width:500px; width:90%; border:3px solid var(--danger); text-align:center; padding:3rem;">
                    <i class="fas fa-exclamation-triangle" style="font-size:4rem; color:var(--danger); margin-bottom:1.5rem;"></i>
                    <h2 style="color:var(--danger); margin-bottom:1rem;">NHẮC NHỞ TỪ QUẢN TRỊ</h2>
                    <p style="font-size:1.1rem; margin-bottom:2rem; line-height:1.6;"><?=nl2br(htmlspecialchars($warn))?></p>
                    <form method="POST"><input type="hidden" name="action" value="clear_warning"><button type="submit" class="btn btn-p" style="width:100%; justify-content:center;">ĐÃ HIỂU & ĐÓNG</button></form>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif($page == 'tasks' && in_array($_SESSION['role'], ['admin', 'librarian'])): ?>
            <?php $db = getDB(); ?>

            <!-- CÔNG VIỆC -->
            <div style="margin-top:2rem;" id="tasksSection">
                <div class="card" style="border-top:5px solid #10b981;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                        <h3><i class="fas fa-tasks" style="color:#10b981;"></i> <?= $_SESSION['role'] === 'admin' ? 'Quản lý Công việc Nhân viên' : 'Công việc được giao' ?></h3>
                        <?php if($_SESSION['role'] === 'admin'): ?>
                            <button onclick="document.getElementById('adminTaskModal').style.display='flex'" class="btn" style="background:#10b981; color:white;"><i class="fas fa-plus"></i> Giao việc mới</button>
                        <?php else: ?>
                            <span class="badge" style="background:#dcfce7; color:#059669;">Cá nhân</span>
                        <?php endif; ?>
                    </div>
                    
                    <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap:1.5rem;">
                        <?php 
                        if($_SESSION['role'] === 'admin') {
                            $stmtT = $db->query("SELECT t.*, u.full_name as assignee_name FROM tasks t JOIN users u ON t.user_id = u.id WHERE t.status = 'Pending' ORDER BY t.due_date ASC");
                        } else {
                            $stmtT = $db->prepare("SELECT * FROM tasks WHERE user_id = ? AND status = 'Pending' ORDER BY due_date ASC");
                            $stmtT->execute([$_SESSION['user_id']]);
                        }
                        
                        $hasTasks = false;
                        while($t = $stmtT->fetch()): $hasTasks = true;
                            $isOverdueTask = (strtotime($t['due_date']) < time());
                        ?>
                            <div style="background:var(--bg); padding:1.5rem; border-radius:1rem; border:1px solid var(--border); position:relative; transition:0.3s;" class="task-card">
                                <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:1rem;">
                                    <div>
                                        <h4 style="color:var(--text); margin-bottom:5px;"><?=htmlspecialchars($t['title'])?></h4>
                                        <?php if($_SESSION['role'] === 'admin'): ?>
                                            <span style="font-size:0.8rem; color:var(--p);"><i class="fas fa-user-circle"></i> Giao cho: <strong><?=$t['assignee_name']?></strong></span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge" style="background:<?= $isOverdueTask ? 'var(--danger-light)' : 'var(--p-light)' ?>; color:<?= $isOverdueTask ? 'var(--danger)' : 'var(--p)' ?>; font-size:0.7rem;">
                                        Hạn: <?=date('d/m/Y', strtotime($t['due_date']))?>
                                    </span>
                                </div>
                                <p style="font-size:0.875rem; color:var(--sub); line-height:1.5; margin-bottom:1.5rem;"><?=nl2br(htmlspecialchars($t['description']))?></p>
                                
                                <form method="POST" style="display:flex; gap:10px;">
                                    <input type="hidden" name="id" value="<?=$t['id']?>">
                                    <?php if($_SESSION['role'] === 'admin'): ?>
                                        <input type="hidden" name="action" value="delete_task">
                                        <button type="submit" class="btn" style="width:100%; justify-content:center; background:var(--danger-light); color:var(--danger);" onclick="return confirm('Bạn có chắc chắn muốn thu hồi (xóa) công việc này không?');"><i class="fas fa-trash"></i> Thu hồi</button>
                                    <?php else: ?>
                                        <input type="hidden" name="action" value="complete_task">
                                        <button type="submit" class="btn" style="width:100%; justify-content:center; background:#10b981; color:white;"><i class="fas fa-check-circle"></i> Hoàn thành</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php endwhile; ?>
                        <?php if(!$hasTasks): ?>
                            <p style="grid-column: 1 / -1; text-align: center; color: var(--sub);">Hiện không có công việc nào <?= $_SESSION['role'] === 'admin' ? 'đang chờ xử lý' : 'cần xử lý' ?>.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- MODAL GIAO VIỆC DÀNH RIÊNG CHO ADMIN -->
            <?php if($_SESSION['role'] === 'admin'): ?>
            <div id="adminTaskModal" class="modal">
                <div class="modal-content" style="max-width:500px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                        <h2><i class="fas fa-tasks"></i> Giao việc mới</h2>
                        <button onclick="document.getElementById('adminTaskModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="action" value="add_task">
                        
                        <label>Chọn nhân viên thực hiện</label>
                        <select name="user_id" class="input" required style="cursor:pointer;">
                            <option value="">-- Click để chọn nhân viên --</option>
                            <?php foreach($db->query("SELECT id, full_name, position FROM users WHERE role = 'librarian'")->fetchAll() as $emp): ?>
                                <option value="<?=$emp['id']?>"><?=$emp['full_name']?> (<?=$emp['position']?>)</option>
                            <?php endforeach; ?>
                        </select>

                        <label>Tiêu đề công việc</label>
                        <input type="text" name="title" class="input" placeholder="Vd: Kiểm kê kệ sách A1" required>
                        <label>Mô tả chi tiết</label>
                        <textarea name="description" class="input" style="height:100px;" placeholder="Hướng dẫn nhân viên thực hiện..."></textarea>
                        <label>Hạn hoàn thành</label>
                        <input type="date" name="due_date" class="input" value="<?=date('Y-m-d')?>" required>
                        <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1rem; background:#10b981; border:none;"><i class="fas fa-paper-plane"></i> Giao nhiệm vụ</button>
                    </form>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif($page == 'books'): 
            $editBook = null;
            if(isset($_GET['edit_id'])) {
                $stmt = getDB()->prepare("SELECT * FROM books WHERE id = ?"); $stmt->execute([(int)$_GET['edit_id']]);
                $editBook = $stmt->fetch();
            }
        ?>
            <div style="margin-bottom: 1.5rem; display:flex; justify-content:space-between; align-items:center;">
                <input type="text" id="liveSearch" class="input" placeholder="🔍 Gõ tên sách, tác giả hoặc mã để tìm nhanh..." onkeyup="filterTable()" style="margin-bottom: 0; width:60%;">
                <a href="?action=export_books" class="btn btn-s" style="background:var(--p-light); color:var(--text);"><i class="fas fa-file-excel"></i> Xuất Excel (CSV)</a>
            </div>
            
            <div style="display:grid; grid-template-columns: 2fr 1fr; gap:2rem;">
                <div class="card" style="overflow-x:auto;"><h3>Danh mục sách trong kho</h3>
                    <table id="dataTable"><thead><tr><th>Sách</th><th>Tác giả</th><th>Phân loại</th><th>Vị trí / DDC</th><th>Số lượng</th><th style="text-align:right;">Lệnh</th></tr></thead>
                    <tbody><?php foreach(getDB()->query("SELECT b.*, c.name as cat_name, (b.quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = b.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = b.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) as avail FROM books b JOIN categories c ON b.category_id = c.id")->fetchAll() as $b): ?>
                    <tr style="<?= $b['avail'] <= 0 ? 'background:var(--danger-light);' : '' ?>">
                        <td>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <?php if(!empty($b['cover_image'])): ?><img src="<?=htmlspecialchars($b['cover_image'])?>" style="width:40px; height:55px; object-fit:cover; border-radius:5px;" alt="Cover"><?php else: ?><div style="width:40px; height:55px; background:var(--p-light); border-radius:5px; display:flex; align-items:center; justify-content:center; color:var(--p);"><i class="fas fa-book"></i></div><?php endif; ?>
                                <div><strong><?=$b['title']?></strong><br><small style="color:var(--sub)"><?=$b['isbn']?></small></div>
                            </div>
                        </td>
                        <td><?=$b['author']?></td>
                        <td><span class="badge" style="background:var(--p-light); color:var(--p);"><?=$b['cat_name']?></span></td>
                        <td>
                            <span style="font-size:0.85rem;"><i class="fas fa-map-marker-alt"></i> <?=$b['shelf_location'] ?: 'Chưa xếp'?></span><br>
                            <small style="color:var(--sub);">DDC: <?=$b['ddc_code'] ?: 'N/A'?></small>
                        </td>
                        <td><?=$b['quantity']?> (Sẵn có: <?=$b['avail']?>)</td>
                        <td style="text-align:right; white-space:nowrap;">
                            <a href="?page=books&edit_id=<?=$b['id']?>" class="btn-icon" style="background:var(--border); color:var(--text); margin-right:5px; text-decoration:none;"><i class="fas fa-edit"></i></a>
                            <button onclick="deleteItem('book', <?=$b['id']?>)" class="btn-icon" style="background:var(--danger); color:white; border:none;"><i class="fas fa-trash"></i></button>
                        </td>
                    </tr><?php endforeach; ?></tbody></table>
                </div>
                <div class="card">
                    <h3><?= $editBook ? '✏️ Cập nhật sách' : '➕ Thêm sách mới' ?></h3>
                    <form method="POST">
                        <input type="hidden" name="action" value="<?= $editBook ? 'edit_book' : 'add_book' ?>">
                        <?php if($editBook): ?><input type="hidden" name="id" value="<?=$editBook['id']?>"><?php endif; ?>
                        
                        <input type="text" name="title" class="input" placeholder="Tên sách" required value="<?= $editBook['title'] ?? '' ?>">
                        <input type="text" name="author" class="input" placeholder="Tác giả" required value="<?= $editBook['author'] ?? '' ?>">
                        <select name="category_id" class="input" required>
                            <option value="">-- Chọn thể loại --</option>
                            <?php foreach(getDB()->query("SELECT * FROM categories")->fetchAll() as $c): ?>
                                <option value="<?=$c['id']?>" <?= ($editBook && $editBook['category_id'] == $c['id']) ? 'selected' : '' ?>><?=$c['name']?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="isbn" class="input" placeholder="ISBN" value="<?= $editBook['isbn'] ?? '' ?>">
                        <input type="text" name="cover_image" class="input" placeholder="URL Hình ảnh bìa (VD: https://...)" value="<?= $editBook['cover_image'] ?? '' ?>">
                        
                      <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
    <div>
        <label style="font-size:0.8rem; color:var(--sub);">Vị trí Kệ/Ngăn</label>
        <input type="text" name="shelf_location" class="input" placeholder="Kệ A1" 
               value="<?= htmlspecialchars($editBook['shelf_location'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    </div>
    <div>
        <label style="font-size:0.8rem; color:var(--sub);">Mã DDC/UDC</label>
        <input type="text" name="ddc_code" class="input" placeholder="800.1" 
               value="<?= htmlspecialchars($editBook['ddc_code'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
    </div>
</div>

                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                            <div><label style="font-size:0.8rem; color:var(--sub);">Giá tiền (VNĐ)</label><input type="number" name="price" class="input" placeholder="Giá bìa" value="<?= $editBook['price'] ?? '0' ?>" required></div>
                            <div><label style="font-size:0.8rem; color:var(--sub);">Số lượng kho</label><input type="number" name="quantity" class="input" value="<?= $editBook['quantity'] ?? '1' ?>" required></div>
                        </div>
                        
                        <button type="submit" class="btn btn-p" style="width:100%; margin-bottom:10px;"><?= $editBook ? 'Lưu thay đổi' : 'Lưu sách' ?></button>
                        <?php if($editBook): ?>
                            <a href="?page=books" class="btn" style="width:100%; justify-content:center; background:var(--p-light); color:var(--text);">Hủy chỉnh sửa</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

        <?php elseif($page == 'members'): 
            $editMember = null;
            if(isset($_GET['edit_id'])) {
                $stmt = getDB()->prepare("SELECT * FROM members WHERE id = ?"); $stmt->execute([(int)$_GET['edit_id']]);
                $editMember = $stmt->fetch();
            }
        ?>
            <div style="margin-bottom: 1.5rem; display:flex; justify-content:space-between; align-items:center;">
                <input type="text" id="liveSearch" class="input" placeholder="🔍 Gõ tên độc giả, mã thẻ hoặc SĐT để tìm nhanh..." onkeyup="filterTable()" style="margin-bottom: 0; width:60%;">
                <a href="?action=export_members" class="btn" style="background:var(--success); color:white;"><i class="fas fa-file-excel"></i> Xuất Excel</a>
            </div>
            
            <div style="display:grid; grid-template-columns: 2fr 1fr; gap:2rem;">
                <div class="card" style="overflow-x:auto;"><h3>Danh sách độc giả</h3>
                    <table id="dataTable"><thead><tr><th>Độc giả</th><th>Liên hệ</th><th>Hạng</th><th>Trạng thái</th><th style="text-align:right;">Lệnh</th></tr></thead>
                    <tbody><?php foreach(getDB()->query("SELECT * FROM members ORDER BY id DESC")->fetchAll() as $m): ?>
                    <tr>
                        <td><strong style="cursor:pointer; color:var(--p);" onclick="openHistoryModal(<?=$m['id']?>)" title="Click để xem lịch sử mượn sách"><?=$m['full_name']?></strong><br><small style="color:var(--sub)"><?=$m['member_code']?></small></td>
                        <td><?=$m['phone']?><br><small>Hạn: <?=date('d/m/Y', strtotime($m['expiry_date']))?></small></td>
                        <td>
                            <?php if($m['rank'] == 'VIP'): ?>
                                <span class="badge" style="background:#fef3c7; color:#92400e;"><i class="fas fa-crown"></i> VIP</span>
                            <?php else: ?>
                                <span class="badge" style="background:var(--p-light); color:var(--p);">Standard</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if($m['status'] == 'Suspended'): ?>
                                <span class="badge" style="background:var(--danger); color:white;"><i class="fas fa-ban"></i> Bị khóa</span>
                            <?php else: ?>
                                <span class="badge" style="background:#dcfce7; color:#166534;">Hoạt động</span>
                            <?php endif; ?>
                        </td>
                        <td style="text-align:right; white-space:nowrap;">
                            <button onclick="openHistoryModal(<?=$m['id']?>)" class="btn-icon" style="background:var(--p-light); color:var(--p); border:none; margin-right:5px;" title="Xem lịch sử"><i class="fas fa-history"></i></button>
                            <a href="?page=members&edit_id=<?=$m['id']?>" class="btn-icon" style="background:var(--border); color:var(--text); text-decoration:none; margin-right:5px;" title="Sửa"><i class="fas fa-edit"></i></a>
                            <button onclick="deleteItem('member', <?=$m['id']?>)" class="btn-icon" style="background:var(--danger); color:white; border:none;" title="Xóa"><i class="fas fa-trash"></i></button>
                            
                            <div id="hist-<?=$m['id']?>" style="display:none;">
                                <?php 
                                $hist = getDB()->prepare("SELECT b.*, bk.title FROM borrowings b JOIN books bk ON b.book_id = bk.id WHERE b.member_id = ? ORDER BY b.borrow_date DESC");
                                $hist->execute([$m['id']]);
                                $records = $hist->fetchAll();
                                if(count($records) > 0): 
                                    foreach($records as $r):
                                ?>
                                <div style="padding:10px; border-bottom:1px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center;">
                                    <div><strong><?=$r['title']?></strong><br><small><?=date('d/m/Y', strtotime($r['borrow_date']))?></small></div>
                                    <span class="badge" style="background:<?= $r['status']=='returned' ? '#dcfce7;color:#166534' : ($r['status']=='lost' ? 'var(--danger);color:white' : 'var(--p-light);color:var(--p)') ?>"><?=$r['status']=='returned'?'Đã trả':($r['status']=='lost'?'Mất sách':'Đang mượn')?></span>
                                </div>
                                <?php endforeach; else: ?>
                                <p style="text-align:center; padding:20px; color:var(--sub);">Chưa có lịch sử mượn sách.</p>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr><?php endforeach; ?></tbody></table>
                </div>
                <div class="card">
                    <h3><?= $editMember ? '✏️ Sửa thông tin' : '➕ Thêm độc giả mới' ?></h3>
                    <form method="POST">
                        <input type="hidden" name="action" value="<?= $editMember ? 'edit_member' : 'add_member' ?>">
                        <?php if($editMember): ?><input type="hidden" name="id" value="<?=$editMember['id']?>"><?php endif; ?>
                        
                        <input type="text" name="full_name" class="input" placeholder="Họ tên" required value="<?= $editMember['full_name'] ?? '' ?>">
                        <input type="text" name="phone" class="input" placeholder="Số điện thoại" value="<?= $editMember['phone'] ?? '' ?>">
                        <label style="font-size:0.85rem; font-weight:600; margin-bottom:5px; display:block; color:var(--sub);">Hạn sử dụng thẻ:</label>
                        <input type="date" name="expiry_date" class="input" value="<?= $editMember['expiry_date'] ?? date('Y-m-d', strtotime('+1 year')) ?>">
                        
                        <button type="submit" class="btn btn-p" style="width:100%; margin-bottom:10px;"><?= $editMember ? 'Lưu thay đổi' : 'Tạo thẻ' ?></button>
                        <?php if($editMember): ?>
                            <a href="?page=members" class="btn" style="width:100%; justify-content:center; background:var(--p-light); color:var(--text);">Hủy chỉnh sửa</a>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

        <?php elseif($page == 'borrowings'): ?>
            <div style="margin-bottom: 1.5rem; display:flex; justify-content:space-between; align-items:center;">
                <input type="text" id="liveSearch" class="input" placeholder="🔍 Gõ tên sách hoặc tên độc giả để tìm nhanh..." onkeyup="filterTable()" style="margin-bottom: 0; width:60%;">
                <div style="display:flex; gap:10px;">
                    <button onclick="document.getElementById('addBorrowModal').style.display='flex'; updateDeposit();" class="btn btn-p"><i class="fas fa-plus"></i> Lập phiếu mượn</button>
                    <a href="?action=export_borrowings" class="btn" style="background:var(--success); color:white;"><i class="fas fa-file-excel"></i> Xuất Excel</a>
                </div>
            </div>
            
            <?php 
            $pendingReqs = getDB()->query("SELECT r.*, m.full_name, bk.title FROM borrow_requests r JOIN members m ON r.member_id=m.id JOIN books bk ON r.book_id=bk.id WHERE r.status != 'Completed' AND r.status != 'Rejected' ORDER BY r.created_at DESC")->fetchAll();
            if($pendingReqs): ?>
            <div class="card" style="border: 2px solid var(--p);">
                <h3 style="color:var(--p);"><i class="fas fa-bell"></i> Yêu cầu mượn Online (Mới)</h3>
                <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1.5rem;">Vui lòng chuẩn bị sách và cấp mã Locker hoặc gọi Shipper.</p>
                <table>
                    <thead><tr><th>Độc giả</th><th>Sách</th><th>SL</th><th>Phương thức</th><th>Địa chỉ / Locker</th><th>Phí Ship</th><th>Trạng thái</th><th style="text-align:right;">Xử lý</th></tr></thead>
                    <tbody>
                        <?php foreach($pendingReqs as $r): ?>
                        <tr>
                            <td><strong><?=$r['full_name']?></strong></td>
                            <td><?=$r['title']?></td>
                            <td><strong><?=$r['quantity'] ?? 1?></strong></td>
                            <td><span class="badge" style="background:var(--p-light); color:var(--p);"><?=$r['pickup_method']?></span></td>
                            <td>
                                <?php if($r['pickup_method'] == 'Delivery'): ?><small><?=$r['delivery_address']?></small>
                                <?php elseif($r['pickup_method'] == 'Locker'): ?><strong><?=$r['locker_code'] ?: 'Chưa cấp'?></strong>
                                <?php else: ?>Tại quầy<?php endif; ?>
                            </td>
                            <td><strong style="color:var(--danger);"><?=number_format($r['shipping_fee'] ?? 0)?>đ</strong></td>
                            <td><span class="badge" style="background:var(--border); color:var(--text);"><?=$r['status']?></span></td>
                            <td style="text-align:right;">
                                <form method="POST" style="display:inline-block;">
                                    <input type="hidden" name="action" value="process_borrow_request">
                                    <input type="hidden" name="id" value="<?=$r['id']?>">
                                    <?php if($r['status'] == 'Pending'): ?>
                                        <?php if($r['pickup_method'] == 'Locker'): ?>
                                            <input type="text" name="locker_code" placeholder="Mã Locker" class="input" style="width:100px; margin-bottom:0; display:inline-block; padding:5px;">
                                            <button name="status" value="Ready" class="btn btn-s" style="background:var(--p); color:white;">Để vào Locker</button>
                                        <?php elseif($r['pickup_method'] == 'Delivery'): ?>
                                            <button name="status" value="Shipping" class="btn btn-s" style="background:var(--p); color:white;">Gọi Shipper</button>
                                        <?php else: ?>
                                            <button name="status" value="Approved" class="btn btn-s" style="background:var(--p); color:white;">Duyệt</button>
                                        <?php endif; ?>
                                        <button name="status" value="Rejected" class="btn btn-s" style="background:var(--danger); color:white;">Từ chối</button>
                                    <?php elseif($r['status'] == 'Ready' || $r['status'] == 'Shipping' || $r['status'] == 'Approved'): ?>
                                        <button name="status" value="Completed" class="btn btn-s" style="background:#10b981; color:white;">Hoàn tất nhận sách</button>
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <?php 
            // TẢI DANH SÁCH ĐẶT CHỖ TRƯỚC SÁCH
            $reservations = getDB()->query("SELECT r.*, m.full_name, m.phone, bk.title FROM reservations r JOIN members m ON r.member_id=m.id JOIN books bk ON r.book_id=bk.id WHERE r.status = 'Pending' ORDER BY r.created_at ASC")->fetchAll();
            if($reservations): ?>
            <div class="card" style="border: 2px solid #f59e0b; margin-bottom: 2rem;">
                <h3 style="color:#f59e0b;"><i class="fas fa-bookmark"></i> Yêu cầu đặt trước (Chờ có sách)</h3>
                <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1.5rem;">Độc giả đã đặt chỗ trước vì sách hiện đang hết. Hãy bấm báo cáo khi sách được nhập về.</p>
                <table>
                    <thead><tr><th>Độc giả</th><th>Liên hệ</th><th>Sách</th><th>Ngày đặt</th><th style="text-align:right;">Xử lý</th></tr></thead>
                    <tbody>
                        <?php foreach($reservations as $r): ?>
                        <tr>
                            <td><strong><?=$r['full_name']?></strong></td>
                            <td><?=$r['phone']?></td>
                            <td><?=$r['title']?></td>
                            <td><?=date('d/m/Y H:i', strtotime($r['created_at']))?></td>
                            <td style="text-align:right;">
                                <form method="POST" style="display:inline-block;">
                                    <input type="hidden" name="action" value="process_reservation">
                                    <input type="hidden" name="id" value="<?=$r['id']?>">
                                    <button name="status" value="Notified" class="btn btn-s" style="background:#10b981; color:white;"><i class="fas fa-bullhorn"></i> Đã có sách</button>
                                    <button name="status" value="Cancelled" class="btn btn-s" style="background:var(--danger); color:white;" onclick="return confirm('Bạn có chắc chắn muốn hủy yêu cầu đặt trước này không?');"><i class="fas fa-times"></i> Hủy</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>

            <div style="display:flex; flex-direction:column; gap:2rem;">
                <div class="card" style="overflow-x:auto; width:100%;"><h3>Hoạt động mượn trả</h3>
                    <table id="dataTable"><thead><tr><th>Độc giả</th><th>Sách</th><th>SL</th><th>Ngày mượn</th><th>Phí hiện tại</th><th>Tiền cọc</th><th>TT</th><th>Lệnh</th></tr></thead>
                    <tbody><?php foreach(getDB()->query("SELECT b.*, m.full_name, bk.title FROM borrowings b JOIN members m ON b.member_id=m.id JOIN books bk ON b.book_id=bk.id ORDER BY b.created_at DESC")->fetchAll() as $b): 
                        $isOverdue = (strtotime($b['due_date']) < time() && $b['status'] == 'borrowed'); 
                        
                        // Tính phí tạm tính nếu đang mượn
                        $currentFee = 0;
                        if($b['status'] == 'borrowed') {
                            $due = new DateTime($b['due_date']);
                            $now = new DateTime();
                            if($now > $due) {
                                $days = $due->diff($now)->days;
                                if($days >= 1) $currentFee = $days * FINE_RATE;
                            }
                        } else {
                            $currentFee = $b['fine_amount'] ?? 0;
                        }
                        ?>
                        <tr style="<?= $isOverdue ? 'background:var(--danger-light)' : '' ?>">
                            <td><strong><?=$b['full_name']?></strong></td>
                            <td>
                                <?=$b['title']?>
                                <?php if(!empty($b['notes'])): ?><br><small style="color:var(--danger); font-size:0.75rem; font-weight:bold;"><i class="fas fa-exclamation-circle"></i> <?=$b['notes']?></small><?php endif; ?>
                            </td>
                            <td><span class="badge" style="background:var(--p-light); color:var(--text); font-weight:800;"><?= $b['quantity'] ?? 1 ?></span></td>
                            <td><small><?=date('d/m/Y', strtotime($b['borrow_date']))?></small></td>
                            <td style="color:var(--danger); font-weight:700;">-<?=number_format($currentFee)?>đ</td>
                            <td style="color:var(--sub); font-weight:700;"><?=number_format($b['deposit'] ?? 0)?>đ</td>
                            <td>
                                <?php if($b['status'] == 'returned'): ?><span class="badge" style="background:var(--p-light); color:var(--text);">Đã trả</span>
                                <?php elseif($b['status'] == 'lost'): ?><span class="badge" style="background:var(--danger-light); color:var(--danger);">Mất sách</span>
                                <?php else: ?><span class="badge" style="background:var(--border); color:var(--text);"><?=$isOverdue ? 'Quá hạn' : 'Đang mượn'?></span><?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if($b['status'] == 'borrowed'): ?>
                                    <button class="btn btn-p" onclick="openReturnModal(<?=$b['id']?>, '<?=htmlspecialchars(addslashes($b['title']))?>', <?=$currentFee?>)" style="padding:0.4rem 0.8rem; font-size:0.8rem;" title="Thu hồi sách"><i class="fas fa-undo-alt"></i> Nhận lại sách</button>
                                <?php endif; ?>
                                <?php if($b['status'] == 'returned'): ?>
                                    <button class="btn btn-icon" onclick="printReturnReceipt('BL-<?=str_pad($b['id'], 4, '0', STR_PAD_LEFT)?>', '<?=date('d/m/Y H:i', strtotime($b['created_at']))?>', '<?=htmlspecialchars(addslashes($b['full_name']))?>', '<?=htmlspecialchars(addslashes($b['title']))?>', '<?=date('d/m/Y', strtotime($b['return_date']))?>', '<?=$currentFee?>', '<?=date('Y-m-d', strtotime($b['due_date']))?>')" style="background:var(--p-light); color:var(--p); padding:0.4rem 0.6rem; font-size:0.8rem;" title="In biên lai trả sách"><i class="fas fa-print"></i></button>
                                <?php else: ?>
                                    <button class="btn btn-icon" onclick="printBill('PM-<?=str_pad($b['id'], 4, '0', STR_PAD_LEFT)?>', '<?=date('d/m/Y H:i', strtotime($b['created_at']))?>', '<?=htmlspecialchars(addslashes($b['full_name']))?>', '<?=htmlspecialchars(addslashes($b['title']))?>', '<?=date('d/m/Y', strtotime($b['due_date']))?>', '<?=number_format($b['deposit'] ?? 0)?>đ')" style="background:var(--border); color:var(--text); padding:0.4rem 0.6rem; font-size:0.8rem;" title="In phiếu mượn"><i class="fas fa-print"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr><?php endforeach; ?></tbody></table>
                </div>
            </div>

        <?php elseif($page == 'staff' && $_SESSION['role'] === 'admin'): 
            $editStaff = null;
            if(isset($_GET['edit_id'])) {
                $stmt = getDB()->prepare("SELECT * FROM users WHERE id = ?"); $stmt->execute([(int)$_GET['edit_id']]);
                $editStaff = $stmt->fetch();
            }
        ?>
            <!-- STAFF ANALYTICS OVERVIEW -->
            <!-- FINANCIAL & EVENT DASHBOARD (ADMIN ONLY) -->
            <?php if($_SESSION['role'] === 'admin'): ?>
            <div style="display:grid; grid-template-columns: 2fr 1fr; gap:2rem; margin-bottom:2rem;">
                <div class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                        <h3><i class="fas fa-chart-line"></i> Doanh thu & Dòng tiền (VNĐ)</h3>
                        <span class="badge" style="background:#dcfce7; color:#166534;">Tháng <?=date('m/Y')?></span>
                    </div>
                    <div style="display:grid; grid-template-columns: repeat(3, 1fr); gap:1rem; margin-bottom:2rem;">
                        <div style="background:#f0fdf4; padding:1.5rem; border-radius:1rem; border:1px solid #bbf7d0;">
                            <small style="color:#166534;">Tiền phạt thu được</small>
                            <h2 style="color:#15803d; margin:5px 0;"><?= number_format($db->query("SELECT SUM(fine_amount) FROM borrowings WHERE status='returned'")->fetchColumn() ?: 0) ?>đ</h2>
                        </div>
                        <div style="background:#eff6ff; padding:1.5rem; border-radius:1rem; border:1px solid #bfdbfe;">
                            <small style="color:#1d4ed8;">Tiền cọc đang giữ</small>
                            <h2 style="color:#1d4ed8; margin:5px 0;"><?= number_format($db->query("SELECT SUM(deposit) FROM borrowings WHERE status='borrowed'")->fetchColumn() ?: 0) ?>đ</h2>
                        </div>
                        <div style="background:#fff7ed; padding:1.5rem; border-radius:1rem; border:1px solid #ffedd5;">
                            <small style="color:#c2410c;">Tổng chi nhập sách</small>
                            <h2 style="color:#c2410c; margin:5px 0;"><?= number_format($db->query("SELECT SUM(total_amount) FROM book_imports")->fetchColumn() ?: 0) ?>đ</h2>
                        </div>
                    </div>
                    <div style="position:relative; width:100%; height:250px;">
                        <canvas id="revChart"></canvas>
                    </div>
                </div>
                
                <div class="card">
                    <h3><i class="fas fa-calendar-star"></i> Sự kiện sắp tới</h3>
                    <div style="display:flex; flex-direction:column; gap:15px; margin-top:1.5rem;">
                        <?php 
                        $evs = $db->query("SELECT e.*, (SELECT COUNT(*) FROM event_participants WHERE event_id=e.id) as joined FROM events e WHERE event_date >= NOW() ORDER BY event_date ASC LIMIT 3")->fetchAll();
                        if(!$evs) echo '<p style="color:var(--sub); font-size:0.85rem;">Chưa có sự kiện nào được lên lịch.</p>';
                        foreach($evs as $e):
                        ?>
                        <div style="padding:1rem; border-radius:1rem; border:1px solid var(--border); background:var(--bg);">
                            <small style="color:var(--p); font-weight:800;"><?= date('d/m | H:i', strtotime($e['event_date'])) ?></small>
                            <h4 style="margin:5px 0;"><?=$e['title']?></h4>
                            <div style="display:flex; justify-content:space-between; align-items:center;">
                                <small style="color:var(--sub);"><i class="fas fa-map-marker-alt"></i> <?=$e['location']?></small>
                                <span style="font-size:0.75rem; font-weight:700;"><?=$e['joined']?>/<?=$e['max_participants']?> khách</span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <button onclick="document.getElementById('eventModal').style.display='flex'" class="btn" style="width:100%; justify-content:center; background:var(--p-light); color:var(--p);"><i class="fas fa-plus"></i> Tạo sự kiện mới</button>
                    </div>
                </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    new Chart(document.getElementById('revChart'), {
                        type: 'line',
                        data: {
                            labels: ['Tháng 1', 'Tháng 2', 'Tháng 3', 'Tháng 4', 'Tháng 5', 'Tháng 6'],
                            datasets: [{
                                label: 'Doanh thu tiền phạt',
                                data: [500000, 850000, 420000, 1200000, 950000, 1500000],
                                borderColor: 'var(--p)',
                                tension: 0.4,
                                fill: true,
                                backgroundColor: 'rgba(79, 70, 229, 0.1)'
                            }]
                        },
                        options: { responsive: true, maintainAspectRatio: false }
                    });
                });
            </script>
            <?php endif; ?>
                <div class="card" style="background:var(--white); border-left:5px solid #6366f1; margin-bottom:0; display:flex; align-items:center; gap:20px; padding:1.5rem;">
                    <div style="background:#e0e7ff; color:#4f46e5; width:50px; height:50px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.5rem;"><i class="fas fa-users"></i></div>
                    <div><h4 style="font-size:0.75rem; color:var(--sub);">Tổng nhân sự</h4><h2 style="margin:0;"><?= getDB()->query("SELECT COUNT(*) FROM users WHERE role='librarian'")->fetchColumn() ?></h2></div>
                </div>
                <div class="card" style="background:var(--white); border-left:5px solid #10b981; margin-bottom:0; display:flex; align-items:center; gap:20px; padding:1.5rem;">
                    <div style="background:#dcfce7; color:#059669; width:50px; height:50px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.5rem;"><i class="fas fa-check-circle"></i></div>
                    <div><h4 style="font-size:0.75rem; color:var(--sub);">Đang trực</h4><h2 style="margin:0;"><?= getDB()->query("SELECT COUNT(*) FROM attendance WHERE date=CURRENT_DATE AND check_out IS NULL")->fetchColumn() ?></h2></div>
                </div>
                <div class="card" style="background:var(--white); border-left:5px solid #f59e0b; margin-bottom:0; display:flex; align-items:center; gap:20px; padding:1.5rem;">
                    <div style="background:#fef3c7; color:#d97706; width:50px; height:50px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.5rem;"><i class="fas fa-exclamation-circle"></i></div>
                    <div><h4 style="font-size:0.75rem; color:var(--sub);">Đi muộn tháng này</h4><h2 style="margin:0;"><?= getDB()->query("SELECT COUNT(*) FROM attendance WHERE status='Late' AND MONTH(date)=MONTH(CURRENT_DATE)")->fetchColumn() ?></h2></div>
                </div>
                <div class="card" style="background:var(--white); border-left:5px solid #ec4899; margin-bottom:0; display:flex; align-items:center; gap:20px; padding:1.5rem;">
                    <div style="background:#fce7f3; color:#db2777; width:50px; height:50px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.5rem;"><i class="fas fa-tasks"></i></div>
                    <div><h4 style="font-size:0.75rem; color:var(--sub);">Việc tồn đọng</h4><h2 style="margin:0;"><?= getDB()->query("SELECT COUNT(*) FROM tasks WHERE status='Pending'")->fetchColumn() ?></h2></div>
                </div>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 380px; gap:2rem;">
                <!-- DANH SÁCH NHÂN VIÊN & HIỆU SUẤT -->
                <div>
                    <div class="card" style="margin-bottom:2rem;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                            <h3><i class="fas fa-id-card"></i> Đội ngũ nhân sự Elite</h3>
                            <button onclick="document.getElementById('addStaffModal').style.display='flex'" class="btn btn-p" style="padding:0.6rem 1.2rem; font-size:0.85rem;"><i class="fas fa-plus"></i> Thêm nhân viên</button>
                        </div>
                        
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                            <?php 
                            $staffs = getDB()->query("SELECT * FROM users WHERE role='librarian' ORDER BY id DESC")->fetchAll();
                            foreach($staffs as $s): 
                                // KPI Calculation
                                $stmtKPI = getDB()->prepare("SELECT COUNT(*) FROM tasks WHERE user_id = ? AND status='Completed'");
                                $stmtKPI->execute([$s['id']]); $kpiTasks = $stmtKPI->fetchColumn();
                                
                                $stmtLate = getDB()->prepare("SELECT COUNT(*) FROM attendance WHERE user_id = ? AND status='Late' AND MONTH(date)=MONTH(CURRENT_DATE)");
                                $stmtLate->execute([$s['id']]); $kpiLate = $stmtLate->fetchColumn();
                                
                                // Salary Calculation
                                $base = (int)($s['salary'] ?: 5000000);
                                $bonus = $kpiTasks * 50000;
                                $penalty = $kpiLate * 100000;
                                $totalSal = $base + $bonus - $penalty;
                            ?>
                                <div class="card" style="margin-bottom:0; background:#f8fafc; border:1px solid var(--border); padding:1.5rem; transition:0.3s; position:relative; overflow:hidden;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; padding-bottom:1rem; border-bottom:1px solid var(--border);">
                                        <div style="display:flex; align-items:center; gap:12px;">
                                            <div style="width:40px; height:40px; border-radius:50%; background:var(--p-light); display:flex; align-items:center; justify-content:center; color:var(--p); font-weight:800;"><?= strtoupper(substr($s['full_name'], 0, 1)) ?></div>
                                            <div>
                                                <strong style="display:block; font-size:1rem;"><?=$s['full_name']?></strong>
                                                <small style="color:var(--sub); display:block; margin:2px 0;"><?=$s['position'] ?: 'Thủ thư'?></small>
                                                <div style="display:flex; flex-direction:column; gap:2px;">
                                                    <small>📞 <a href="tel:<?=$s['phone']?>" style="text-decoration:none; color:var(--text); font-weight:600;"><?=$s['phone']?></a></small>
                                                    <small>📧 <a href="mailto:<?=$s['email']?>" style="text-decoration:none; color:var(--sub);"><?=$s['email']?></a></small>
                                                    <?php if(!empty($s['emergency_phone'])): ?>
                                                        <small style="color:var(--danger); font-weight:700;">🆘 Khẩn cấp: <a href="tel:<?=$s['emergency_phone']?>" style="color:var(--danger); text-decoration:none;"><?=$s['emergency_phone']?></a></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:8px;">
                                            <a href="?page=staff&edit_id=<?=$s['id']?>" class="btn btn-s" title="Sửa hồ sơ"><i class="fas fa-edit"></i></a>
                                            <button onclick="openTaskModal('<?=$s['id']?>', '<?=$s['full_name']?>')" class="btn btn-s" style="background:var(--p); color:white;"><i class="fas fa-tasks"></i></button>
                                        </div>
                                    </div>
                                    <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-bottom:15px;">
                                        <div style="background:white; padding:8px; border-radius:8px; border:1px solid var(--border); text-align:center;">
                                            <small style="color:var(--sub); display:block; font-size:0.7rem;">Việc xong</small>
                                            <strong style="color:#059669;"><?=$kpiTasks?></strong>
                                        </div>
                                        <div style="background:white; padding:8px; border-radius:8px; border:1px solid var(--border); text-align:center;">
                                            <small style="color:var(--sub); display:block; font-size:0.7rem;">Lần muộn</small>
                                            <strong style="color:<?=$kpiLate>0?'var(--danger)':'#059669'?>;"><?=$kpiLate?></strong>
                                        </div>
                                    </div>

                                    <div style="background:var(--p-light); padding:10px; border-radius:10px; margin-bottom:15px;">
                                        <small style="display:block; font-size:0.7rem; color:var(--p); margin-bottom:2px;">Lương dự tính tháng này:</small>
                                        <strong style="color:var(--p); font-size:1.1rem;"><?=number_format($totalSal)?>đ</strong>
                                    </div>
                                    <?php if($kpiLate == 0 && $kpiTasks > 5): ?><div style="position:absolute; top:0; right:0; background:#facc15; color:#854d0e; padding:4px 12px; font-size:0.6rem; font-weight:900; border-radius:0 0 0 10px;"><i class="fas fa-star"></i> XUẤT SẮC</div><?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="card">
                        <h3><i class="fas fa-calendar-check"></i> Phê duyệt Lịch làm & Chấm công</h3>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                            <div>
                                <h4 style="margin-bottom:1rem; font-size:0.9rem; color:var(--p);">Yêu cầu đăng ký ca</h4>
                                <table style="font-size:0.85rem;">
                                    <tbody><?php foreach(getDB()->query("SELECT s.*, u.full_name FROM schedules s JOIN users u ON s.user_id=u.id WHERE s.status='Pending' ORDER BY s.shift_date ASC")->fetchAll() as $s): ?>
                                    <tr>
                                        <td><strong><?=date('d/m/Y', strtotime($s['shift_date']))?></strong><br><small><?=$s['full_name']?></small></td>
                                        <td><?=$s['shift_name']?></td>
                                        <td style="text-align:right;">
                                            <form method="POST" style="display:inline;"><input type="hidden" name="action" value="approve_schedule"><input type="hidden" name="id" value="<?=$s['id']?>"><button type="submit" class="btn-icon" style="background:#dcfce7; color:#166534;"><i class="fas fa-check"></i></button></form>
                                            <form method="POST" style="display:inline;"><input type="hidden" name="action" value="reject_schedule"><input type="hidden" name="id" value="<?=$s['id']?>"><button type="submit" class="btn-icon" style="background:#fee2e2; color:#991b1b;"><i class="fas fa-times"></i></button></form>
                                        </td>
                                    </tr><?php endforeach; ?></tbody>
                                </table>
                            </div>
                            <div>
                                <h4 style="margin-bottom:1rem; font-size:0.9rem; color:var(--p);">Chấm công mới nhất</h4>
                                <table style="font-size:0.85rem;">
                                    <tbody><?php foreach(getDB()->query("SELECT a.*, u.full_name FROM attendance a JOIN users u ON a.user_id=u.id ORDER BY a.date DESC LIMIT 5")->fetchAll() as $a): ?>
                                    <tr>
                                        <td><strong><?=$a['full_name']?></strong><br><small><?=date('d/m/Y', strtotime($a['date']))?></small></td>
                                        <td><?=$a['check_in']?> - <?=$a['check_out'] ?? '--:--'?></td>
                                        <td><span class="badge" style="font-size:0.6rem; background:<?=$a['status']=='Late'?'#fee2e2':'#dcfce7'?>; color:<?=$a['status']=='Late'?'#991b1b':'#166534'?>;"><?=$a['status']=='Late'?'Muộn':'OK'?></span></td>
                                    </tr><?php endforeach; ?></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- FORM CẬP NHẬT / CHI TIẾT (CỘT PHẢI) -->
                <div class="card" style="height: fit-content; position: sticky; top: 20px;">
                    <?php if($editStaff): ?>
                        <h3><i class="fas fa-user-edit"></i> Hồ sơ chi tiết</h3>
                        <form method="POST">
                            <input type="hidden" name="action" value="update_staff_info">
                            <input type="hidden" name="id" value="<?=$editStaff['id']?>">
                            
                            <label>Họ và tên</label><input type="text" name="full_name" class="input" value="<?=$editStaff['full_name']?>" required>
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                                <div><label>Chức vụ</label><input type="text" name="position" class="input" value="<?=$editStaff['position']?>"></div>
                                <div><label>Lương (VNĐ)</label><input type="number" name="salary" class="input" value="<?=$editStaff['salary']?>"></div>
                            </div>
                            <label>Email</label><input type="email" name="email" class="input" value="<?=$editStaff['email']?>">
                            <label>Số điện thoại</label><input type="text" name="phone" class="input" value="<?=$editStaff['phone']?>">
                            <label>Địa chỉ</label><textarea name="address" class="input" style="height:60px;"><?=$editStaff['address']?></textarea>
                            <label style="color:var(--danger); font-weight:800;">Cảnh báo / Lời nhắc khi Login</label>
                            <textarea name="warning_msg" class="input" style="border-color:var(--danger); background:var(--danger-light);"><?=$editStaff['warning_msg']?></textarea>
                            <button type="submit" class="btn btn-p" style="width:100%; margin-top:1rem;">Lưu hồ sơ</button>
                            <a href="?page=staff" class="btn" style="width:100%; justify-content:center; background:var(--bg); color:var(--text); margin-top:10px;">Hủy bỏ</a>
                        </form>
                    <?php else: ?>
                        <div style="text-align:center; padding:5rem 2rem; color:var(--sub);">
                            <i class="fas fa-user-shield" style="font-size:5rem; opacity:0.1; margin-bottom:2rem;"></i>
                            <p>Chọn hồ sơ nhân viên để xem hiệu suất làm việc và quản lý lương thưởng chi tiết.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif($page == 'inventory' && $_SESSION['role'] === 'admin'): ?>
            <div style="display:grid; grid-template-columns: 1fr 2fr; gap:2rem; margin-bottom:2rem;">
                <div class="card">
                    <h3><i class="fas fa-plus-circle"></i> Phiếu Nhập Kho</h3>
                    <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Số hóa hóa đơn nhập sách từ nhà cung cấp.</p>
                    <form method="POST">
                        <input type="hidden" name="action" value="import_books">
                        <label>Nhà cung cấp</label>
                        <select name="supplier_id" class="input" required>
                            <?php foreach(getDB()->query("SELECT * FROM suppliers")->fetchAll() as $s): ?>
                                <option value="<?=$s['id']?>"><?=$s['name']?></option>
                            <?php endforeach; ?>
                        </select>
                        <label>Ngày nhập</label>
                        <input type="date" name="import_date" class="input" value="<?=date('Y-m-d')?>" required>
                        
                        <label style="font-weight:800; color:var(--p); display:block; margin-bottom:10px;">Danh sách sách nhập:</label>
                        <div style="max-height:300px; overflow-y:auto; border:1px solid var(--border); padding:1rem; border-radius:1rem; background:var(--bg);">
                            <?php foreach(getDB()->query("SELECT id, title FROM books")->fetchAll() as $b): ?>
                                <div style="display:grid; grid-template-columns: 1fr 80px 100px; gap:10px; margin-bottom:10px; align-items:center;">
                                    <small style="font-weight:600;"><?=$b['title']?></small>
                                    <input type="number" name="items[<?=$b['id']?>][qty]" class="input" placeholder="SL" style="margin-bottom:0; padding:5px;">
                                    <input type="number" name="items[<?=$b['id']?>][price]" class="input" placeholder="Giá" style="margin-bottom:0; padding:5px;">
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1.5rem;"><i class="fas fa-file-import"></i> Xác nhận nhập kho</button>
                    </form>
                </div>
                
                <div style="display:flex; flex-direction:column; gap:2rem;">
                    <div class="card" style="margin-bottom:0;">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                            <h3><i class="fas fa-chart-pie"></i> Phân bổ Kho sách</h3>
                            <span class="badge" style="background:var(--p-light); color:var(--p);">Tổng: <?= number_format($db->query("SELECT SUM(quantity) FROM books")->fetchColumn()) ?> cuốn</span>
                        </div>
                        <div style="display:flex; gap:30px; align-items:center; flex-wrap:wrap;">
                            <div style="position:relative; width:180px; height:180px; margin:0 auto;">
                                <canvas id="stockPieChart"></canvas>
                            </div>
                            <div style="flex:1; min-width:200px;">
                                <ul style="list-style:none; padding:0; font-size:0.85rem;">
                                    <?php 
                                    $cats = $db->query("SELECT c.name, SUM(b.quantity) as qty FROM categories c JOIN books b ON c.id=b.category_id GROUP BY c.id")->fetchAll();
                                    $colors = ['#4f46e5', '#10b981', '#f59e0b', '#ec4899', '#3b82f6', '#8b5cf6'];
                                    foreach($cats as $index => $c):
                                        $color = $colors[$index % count($colors)];
                                    ?>
                                        <li style="display:flex; justify-content:space-between; padding:8px 0; border-bottom:1px solid var(--border);">
                                            <span style="display:flex; align-items:center; gap:8px;"><span style="width:12px; height:12px; border-radius:3px; background:<?=$color?>;"></span> <?=$c['name']?></span>
                                            <strong><?=$c['qty']?></strong>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                    
                    <div class="card" style="margin-bottom:0;">
                        <h3><i class="fas fa-history"></i> Lịch sử Nhập hàng</h3>
                        <table>
                            <thead><tr><th>Ngày</th><th>Nhà cung cấp</th><th>Tổng giá trị</th><th>Chi tiết</th></tr></thead>
                            <tbody>
                                <?php 
                                $imports = getDB()->query("SELECT i.*, s.name as s_name FROM book_imports i JOIN suppliers s ON i.supplier_id = s.id ORDER BY i.id DESC LIMIT 5")->fetchAll();
                                foreach($imports as $imp):
                                ?>
                                <tr>
                                    <td><?=date('d/m/Y', strtotime($imp['import_date']))?></td>
                                    <td><strong><?=$imp['s_name']?></strong></td>
                                    <td style="color:var(--p); font-weight:700;"><?=number_format($imp['total_amount'])?>đ</td>
                                    <td><button class="btn" style="padding:4px 8px; font-size:10px; background:var(--p-light);">Xem</button></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    new Chart(document.getElementById('stockPieChart'), {
                        type: 'doughnut',
                        data: {
                            labels: [<?php foreach($cats as $c) echo "'".$c['name']."',"; ?>],
                            datasets: [{
                                data: [<?php foreach($cats as $c) echo $c['qty'].","; ?>],
                                backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#ec4899', '#3b82f6', '#8b5cf6'],
                                borderWidth: 0
                            }]
                        },
                        options: { 
                            plugins: { legend: { display: false } }, 
                            cutout: '75%',
                            responsive: true,
                            maintainAspectRatio: false
                        }
                    });
                });
            </script>

        <?php elseif($page == 'logs' && $_SESSION['role'] === 'admin'): ?>
            <div style="margin-bottom: 1.5rem;">
                <input type="text" id="liveSearch" class="input" placeholder="🔍 Gõ tên tài khoản hoặc hành động để tìm nhanh..." onkeyup="filterTable()" style="margin-bottom: 0; width:60%;">
            </div>
            
            <div class="card" style="overflow-x:auto;">
                <h3><i class="fas fa-history" style="color:var(--p);"></i> Lịch sử đăng nhập & Hoạt động</h3>
                <table id="dataTable">
                    <thead><tr><th>Thời gian</th><th>Tài khoản</th><th>Hành động</th><th>Chi tiết</th></tr></thead>
                    <tbody>
                        <?php 
                        $logsQuery = "SELECT l.*, u.username, u.full_name FROM logs l LEFT JOIN users u ON l.user_id = u.id ORDER BY l.created_at DESC";
                        foreach(getDB()->query($logsQuery)->fetchAll() as $l): 
                            $isLogin = (strpos(strtolower($l['action']), 'đăng nhập') !== false);
                        ?>
                        <tr style="<?= $isLogin ? 'background:var(--p-light);' : '' ?>">
                            <td><small><?= date('d/m/Y - H:i:s', strtotime($l['created_at'])) ?></small></td>
                            <td><strong><?= htmlspecialchars($l['username'] ?? 'Hệ thống') ?></strong><br><small style="color:var(--sub)"><?= htmlspecialchars($l['full_name'] ?? '') ?></small></td>
                            <td><span class="badge" style="background:<?= $isLogin ? 'var(--p)' : 'var(--border)' ?>; color:<?= $isLogin ? 'white' : 'var(--text)' ?>;"><?= htmlspecialchars($l['action']) ?></span></td>
                            <td><small><?= htmlspecialchars($l['details']) ?></small></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

    <?php elseif($page == 'reports' && $_SESSION['role'] === 'admin'): ?>
        <?php
            $m = $_GET['m'] ?? date('m');
            $y = $_GET['y'] ?? date('Y');
            $startDate = "$y-$m-01";
            $endDate = date("Y-m-t", strtotime($startDate));

            $db = getDB();
            $fines = $db->query("SELECT SUM(fine_amount) FROM borrowings WHERE return_date BETWEEN '$startDate' AND '$endDate'")->fetchColumn() ?: 0;
            $lostDeps = $db->query("SELECT SUM(deposit) FROM borrowings WHERE status='lost' AND return_date BETWEEN '$startDate' AND '$endDate'")->fetchColumn() ?: 0;
            $imports = $db->query("SELECT SUM(total_amount) FROM book_imports WHERE import_date BETWEEN '$startDate' AND '$endDate'")->fetchColumn() ?: 0;
            $salaries = $db->query("SELECT SUM(salary) FROM users WHERE role='librarian'")->fetchColumn() ?: 0;
            
            $revDetails = $db->query("SELECT b.id, m.full_name, bk.title, b.fine_amount, b.deposit, b.status, b.return_date FROM borrowings b JOIN members m ON b.member_id=m.id JOIN books bk ON b.book_id=bk.id WHERE b.return_date BETWEEN '$startDate' AND '$endDate' AND (b.fine_amount > 0 OR b.status = 'lost')")->fetchAll();
            $impDetails = $db->query("SELECT i.id, s.name, i.total_amount, i.import_date FROM book_imports i JOIN suppliers s ON i.supplier_id=s.id WHERE i.import_date BETWEEN '$startDate' AND '$endDate'")->fetchAll();
        ?>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom: 2rem;">
            <form method="GET" style="display:flex; gap:10px; align-items:center;">
                <input type="hidden" name="page" value="reports">
                <select name="m" class="input" style="margin:0; width:auto;">
                    <?php for($i=1; $i<=12; $i++): $mon = str_pad($i,2,'0',STR_PAD_LEFT); ?>
                        <option value="<?=$mon?>" <?=$mon==$m?'selected':''?>>Tháng <?=$mon?></option>
                    <?php endfor; ?>
                </select>
                <input type="number" name="y" class="input" style="margin:0; width:100px;" value="<?=$y?>">
                <button type="submit" class="btn btn-p">Xem Dữ Liệu</button>
            </form>
            <button onclick="exportReportPDF()" class="btn" style="background:#ef4444; color:white;"><i class="fas fa-file-pdf"></i> Xuất Báo Cáo PDF</button>
        </div>

        <div id="pdfReportContent" style="background:white; padding:3rem; border-radius:1rem; color:black; border:1px solid var(--border);">
            <div style="text-align:center; margin-bottom:2rem; border-bottom:2px solid #e2e8f0; padding-bottom:1.5rem;">
                <h1 style="font-size:1.8rem; color:#1e293b; margin-bottom:0.5rem; font-weight:900;"><?=strtoupper(LIB_NAME)?></h1>
                <h2 style="font-size:1.3rem; color:#475569; font-weight:700;">BÁO CÁO TÀI CHÍNH THÁNG <?=$m?>/<?=$y?></h2>
                <p style="font-size:0.9rem; color:#64748b; margin-top:5px;">Ngày xuất: <?=date('d/m/Y')?> | Người lập: <?=$_SESSION['full_name']?></p>
            </div>

            <div style="display:grid; grid-template-columns: 1fr 1fr 1fr; gap:1.5rem; margin-bottom:2.5rem;">
                <div style="background:#f8fafc; padding:1.5rem; border:1px solid #e2e8f0; border-radius:0.75rem; text-align:center;">
                    <small style="color:#64748b; font-weight:bold; text-transform:uppercase;">Tổng Doanh Thu</small>
                    <h3 style="color:#16a34a; font-size:1.6rem; margin-top:0.5rem;"><?=number_format($fines + $lostDeps)?>đ</h3>
                </div>
                <div style="background:#f8fafc; padding:1.5rem; border:1px solid #e2e8f0; border-radius:0.75rem; text-align:center;">
                    <small style="color:#64748b; font-weight:bold; text-transform:uppercase;">Tổng Chi Phí</small>
                    <h3 style="color:#dc2626; font-size:1.6rem; margin-top:0.5rem;"><?=number_format($imports + $salaries)?>đ</h3>
                </div>
                <div style="background:#f8fafc; padding:1.5rem; border:1px solid #e2e8f0; border-radius:0.75rem; text-align:center;">
                    <small style="color:#64748b; font-weight:bold; text-transform:uppercase;">Lợi Nhuận Tạm Tính</small>
                    <h3 style="color:<?=($fines+$lostDeps - $imports - $salaries) >= 0 ? '#2563eb' : '#dc2626'?>; font-size:1.6rem; margin-top:0.5rem;"><?=number_format($fines+$lostDeps - $imports - $salaries)?>đ</h3>
                </div>
            </div>

            <h4 style="border-bottom:2px solid #cbd5e1; padding-bottom:0.5rem; margin-bottom:1rem; color:#334155; font-size:1.1rem;">1. CHI TIẾT DOANH THU (Phạt & Thu Cọc)</h4>
            <table style="width:100%; border-collapse:collapse; margin-bottom:2.5rem; font-size:0.9rem;">
                <thead>
                    <tr style="background:#f1f5f9; color:#1e293b;"><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Ngày</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Độc giả</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Sách</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Khoản thu</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:right;">Số tiền</th></tr>
                </thead>
                <tbody>
                    <?php if(!$revDetails): ?><tr><td colspan="5" style="text-align:center; padding:15px; border:1px solid #cbd5e1; color:#64748b;">Không có phát sinh doanh thu trong tháng này.</td></tr><?php endif; ?>
                    <?php foreach($revDetails as $r): ?>
                    <tr>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=date('d/m/Y', strtotime($r['return_date']))?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=$r['full_name']?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=$r['title']?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=$r['status']=='lost'?'Tịch thu cọc (Mất sách)':'Phạt trễ/hỏng'?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1; text-align:right; font-weight:bold; color:#16a34a;">+<?=number_format($r['status']=='lost'?$r['deposit']:$r['fine_amount'])?>đ</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <h4 style="border-bottom:2px solid #cbd5e1; padding-bottom:0.5rem; margin-bottom:1rem; color:#334155; font-size:1.1rem;">2. CHI TIẾT CHI PHÍ (Nhập Kho)</h4>
            <table style="width:100%; border-collapse:collapse; font-size:0.9rem;">
                <thead>
                    <tr style="background:#f1f5f9; color:#1e293b;"><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Ngày</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Mã Đơn</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:left;">Nhà Cung Cấp</th><th style="padding:10px; border:1px solid #cbd5e1; text-align:right;">Số Tiền</th></tr>
                </thead>
                <tbody>
                    <?php if(!$impDetails): ?><tr><td colspan="4" style="text-align:center; padding:15px; border:1px solid #cbd5e1; color:#64748b;">Không có phát sinh nhập kho trong tháng này.</td></tr><?php endif; ?>
                    <?php foreach($impDetails as $i): ?>
                    <tr>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=date('d/m/Y', strtotime($i['import_date']))?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1;">NK-<?=str_pad($i['id'], 4, '0', STR_PAD_LEFT)?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1;"><?=$i['name']?></td>
                        <td style="padding:10px; border:1px solid #cbd5e1; text-align:right; font-weight:bold; color:#dc2626;">-<?=number_format($i['total_amount'])?>đ</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <div style="margin-top: 4rem; display:flex; justify-content:flex-end;">
                <div style="text-align:center;">
                    <p style="margin:0; font-weight:bold; color:#1e293b; font-size:1.1rem;">Người duyệt báo cáo</p>
                    <p style="margin:5px 0 60px 0; font-style:italic; color:#64748b; font-size:0.9rem;">(Ký & ghi rõ họ tên)</p>
                    <p style="margin:0; font-weight:bold; color:#1e293b; font-size:1.1rem;"><?=$_SESSION['full_name']?></p>
                </div>
            </div>
        </div>

        <script>
            function exportReportPDF() {
                const element = document.getElementById('pdfReportContent');
                if (typeof html2pdf === 'undefined') {
                    alert('Hệ thống đang tải thư viện hỗ trợ PDF, vui lòng đợi vài giây và thử lại!');
                    return;
                }
                const opt = {
                    margin:       10,
                    filename:     'Bao_Cao_Tai_Chinh_Thang_<?=$m?>_<?=$y?>.pdf',
                    image:        { type: 'jpeg', quality: 0.98 },
                    html2canvas:  { scale: 2, useCORS: true },
                    jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' }
                };
                html2pdf().set(opt).from(element).save();
            }
        </script>

        <?php elseif($page == 'settings'): ?>
            <div style="display:grid; grid-template-columns: 1fr 1.5fr; gap:2rem;">
                <!-- SIDEBAR CÀI ĐẶT -->
                <div style="display:flex; flex-direction:column; gap:1rem;">
                    <div class="card" style="padding:1rem;">
                        <?php if($_SESSION['role'] === 'admin'): ?>
                            <button onclick="showTab('system')" class="btn tab-btn active" id="tab-system" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-university"></i> Thư viện</button>
                            <button onclick="showTab('shifts')" class="btn tab-btn" id="tab-shifts" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-clock"></i> Ca làm việc</button>
                            <button onclick="showTab('rules')" class="btn tab-btn" id="tab-rules" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-gavel"></i> Quy định mượn</button>
                        <button onclick="showTab('integrations')" class="btn tab-btn" id="tab-integrations" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-plug"></i> Tích hợp & API</button>
                            <button onclick="showTab('display')" class="btn tab-btn" id="tab-display" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-palette"></i> Giao diện</button>
                            <button onclick="showTab('account')" class="btn tab-btn" id="tab-account" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-user-shield"></i> Đổi mật khẩu</button>
                            <button onclick="showTab('personal')" class="btn tab-btn" id="tab-personal" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-sliders-h"></i> Cài đặt cá nhân</button>
                        <?php elseif($_SESSION['role'] === 'librarian'): ?>
                            <button onclick="showTab('account')" class="btn tab-btn active" id="tab-account" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-user-shield"></i> Đổi mật khẩu</button>
                            <button onclick="showTab('personal')" class="btn tab-btn" id="tab-personal" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-sliders-h"></i> Cài đặt cá nhân</button>
                        <?php elseif($_SESSION['role'] === 'member'): ?>
                            <button onclick="showTab('account')" class="btn tab-btn active" id="tab-account" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-user-circle"></i> Hồ sơ và Tài khoản</button>
                            <button onclick="showTab('personal')" class="btn tab-btn" id="tab-personal" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-bell"></i> Thông báo</button>
                            <button onclick="showTab('reading')" class="btn tab-btn" id="tab-reading" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-book-reader"></i> Thiết lập đọc</button>
                            <button onclick="showTab('privacy')" class="btn tab-btn" id="tab-privacy" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-shield-alt"></i> Riêng tư & Bảo mật</button>
                            <button onclick="showTab('subscriptions')" class="btn tab-btn" id="tab-subscriptions" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-star"></i> Đăng ký Dịch vụ</button>
                            <button onclick="showTab('support_help')" class="btn tab-btn" id="tab-support_help" style="width:100%; text-align:left; justify-content:flex-start; background:transparent; color:var(--text);"><i class="fas fa-life-ring"></i> Trợ giúp & Hỗ trợ</button>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Tab Cài đặt cá nhân (DÀNH CHO TẤT CẢ) -->
                    <?php 
                    $myPrefs = [];
                    if(isset($_SESSION['user_id']) || isset($_SESSION['member_id'])){
                        $table = isset($_SESSION['user_id']) ? 'users' : 'members';
                        $id = $_SESSION['user_id'] ?? $_SESSION['member_id'];
                        $prefStr = getDB()->query("SELECT preferences FROM $table WHERE id = $id")->fetchColumn();
                        if($prefStr) $myPrefs = safe_json_decode_array($prefStr);
                    }
                    $emailNotif = $myPrefs['email_notif'] ?? '1';
                    $smsNotif = $myPrefs['sms_notif'] ?? '1';
                    $visibility = $myPrefs['profile_visibility'] ?? 'public';
                    ?>
                    <div id="tab-content-personal" class="settings-tab" style="display:none;">
                        <div class="card" style="border-top:5px solid var(--s);">
                            <h3><i class="<?= $_SESSION['role']==='member' ? 'fas fa-bell' : 'fas fa-sliders-h' ?>"></i> <?= $_SESSION['role']==='member' ? 'Thiết lập Thông báo' : 'Tùy chọn cá nhân' ?></h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Tùy chỉnh cách hệ thống liên lạc với bạn.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_personal_settings">
                                <h4 style="margin-bottom:10px; font-size:0.95rem;"><i class="fas fa-bell" style="color:var(--p);"></i> Tùy chọn thông báo</h4>
                                <label style="display:flex; align-items:center; gap:15px; padding:15px; border:1px solid var(--border); border-radius:10px; margin-bottom:10px; cursor:pointer; background:var(--bg);">
                                    <input type="checkbox" name="email_notif" value="1" <?= $emailNotif ? 'checked' : '' ?> style="transform:scale(1.3);">
                                    <div><strong style="display:block; font-size:0.9rem;">Nhận thông báo qua Email</strong><small style="color:var(--sub);">Hệ thống sẽ gửi email khi sách sắp đến hạn trả hoặc có sự kiện mới.</small></div>
                                </label>
                                <label style="display:flex; align-items:center; gap:15px; padding:15px; border:1px solid var(--border); border-radius:10px; margin-bottom:20px; cursor:pointer; background:var(--bg);">
                                    <input type="checkbox" name="sms_notif" value="1" <?= $smsNotif ? 'checked' : '' ?> style="transform:scale(1.3);">
                                    <div><strong style="display:block; font-size:0.9rem;">Nhận tin nhắn SMS</strong><small style="color:var(--sub);">Tin nhắn sẽ được gửi khi bạn mượn, trả sách hoặc có cập nhật ca làm.</small></div>
                                </label>
                                <?php if($_SESSION['role'] !== 'member'): ?>
                                <h4 style="margin-bottom:10px; font-size:0.95rem;"><i class="fas fa-user-secret" style="color:var(--p);"></i> Quyền riêng tư</h4>
                                <select name="profile_visibility" class="input" style="margin-bottom:20px;">
                                    <option value="public" <?= $visibility=='public'?'selected':'' ?>>Công khai lịch sử đọc sách (Hiển thị trên bảng xếp hạng, cộng đồng)</option>
                                    <option value="private" <?= $visibility=='private'?'selected':'' ?>>Ẩn hoàn toàn (Chỉ mình tôi xem được)</option>
                                </select>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Lưu tùy chọn cá nhân</button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- NỘI DUNG CÀI ĐẶT -->
                <div id="settingsContent">
                    <!-- Tab Hệ thống -->
                    <?php if($_SESSION['role'] === 'admin'): ?>
                    <div id="tab-content-system" class="settings-tab">
                        <div class="card">
                            <h3><i class="fas fa-university"></i> Thông tin Thư viện</h3>
                            <form method="POST" style="margin-top:1.5rem;">
                                <input type="hidden" name="action" value="update_settings">
                                <label>Tên thư viện</label>
                                <input type="text" name="lib_name" class="input" value="<?=LIB_NAME?>">
                                <label>Phí phạt trễ / ngày (VNĐ)</label>
                                <input type="number" name="fine_rate" class="input" value="<?=FINE_RATE?>">
                                <button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Lưu cấu hình</button>
                            </form>
                            
                            <hr style="margin:2rem 0; border:none; border-top:1px solid var(--border);">
                            <h3 style="color:var(--danger);"><i class="fas fa-database"></i> Dữ liệu hệ thống</h3>
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1rem; margin-top:1rem;">
                                <a href="?action=backup_db" class="btn" style="background:var(--bg); border:1.5px solid var(--border); color:var(--text); justify-content:center;"><i class="fas fa-download"></i> Sao lưu SQL</a>
                                <button class="btn" style="background:var(--danger-light); color:var(--danger); justify-content:center; border:none;" onclick="alert('Tính năng này đang được phát triển!')"><i class="fas fa-trash-alt"></i> Xóa dữ liệu mẫu</button>
                            </div>
                        </div>
                    </div>

                    <!-- Tab Ca làm việc -->
                    <div id="tab-content-shifts" class="settings-tab" style="display:none;">
                        <div class="card">
                            <h3><i class="fas fa-clock"></i> Cấu hình Giờ làm việc</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Dùng để tính toán đi muộn/đúng giờ cho nhân viên.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1rem;">
                                    <div><label>Giờ bắt đầu Ca Sáng</label><input type="time" name="shift_morning_start" class="input" value="<?=SHIFT_MORNING?>"></div>
                                    <div><label>Giờ bắt đầu Ca Chiều</label><input type="time" name="shift_afternoon_start" class="input" value="<?=SHIFT_AFTERNOON?>"></div>
                                    <div><label>Giờ bắt đầu Ca Tối</label><input type="time" name="shift_evening_start" class="input" value="<?=SHIFT_EVENING?>"></div>
                                </div>
                                <button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Cập nhật giờ làm</button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab Quy định mượn -->
                    <div id="tab-content-rules" class="settings-tab" style="display:none;">
                        <div class="card">
                            <h3><i class="fas fa-gavel"></i> Quy định Mượn sách</h3>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <label>Số lượng sách tối đa / lần mượn</label>
                                <input type="number" name="max_books" class="input" value="<?=MAX_BOOKS?>">
                                <label>Số ngày mượn mặc định</label>
                                <input type="number" name="default_loan_days" class="input" value="<?=LOAN_DAYS?>">
                                <label>Nội quy thư viện chi tiết</label>
                                <textarea name="library_rules" class="input" style="height:150px; line-height:1.5;"><?=htmlspecialchars(LIB_RULES)?></textarea>
                                <button type="submit" class="btn btn-p"><i class="fas fa-save"></i> Lưu quy định</button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab Tích hợp & API -->
                    <div id="tab-content-integrations" class="settings-tab" style="display:none;">
                        <div class="card">
                            <h3><i class="fas fa-envelope-open-text"></i> Tích hợp Email (SMTP)</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cấu hình máy chủ gửi Email tự động cho độc giả (Nhắc trả sách, Khôi phục mật khẩu).</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <label>Máy chủ SMTP (Host)</label><input type="text" name="smtp_host" class="input" placeholder="smtp.gmail.com" value="<?= htmlspecialchars($settings['smtp_host'] ?? '') ?>">
                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                                    <div><label>Email gửi</label><input type="email" name="smtp_email" class="input" placeholder="library@gmail.com" value="<?= htmlspecialchars($settings['smtp_email'] ?? '') ?>"></div>
                                    <div><label>Mật khẩu ứng dụng (App Password)</label>
                                        <div class="password-wrapper" style="margin-bottom:1.25rem;">
                                            <input type="password" name="smtp_pass" class="input" placeholder="••••••••" value="<?= htmlspecialchars($settings['smtp_pass'] ?? '') ?>">
                                            <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                                        </div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-p" style="margin-bottom:2rem;"><i class="fas fa-save"></i> Lưu cấu hình Email</button>
                            </form>
                            
                            <hr style="border:none; border-top:1px solid var(--border); margin-bottom:2rem;">
                            
                            <h3><i class="fas fa-credit-card"></i> Cổng thanh toán (VNPay / MoMo)</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cấu hình API kết nối cổng thanh toán để độc giả nạp thẻ, đóng phạt trực tuyến.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <label>VNPay TMN Code (Terminal ID)</label><input type="text" name="vnpay_tmncode" class="input" placeholder="Nhập mã Terminal ID" value="<?= htmlspecialchars($settings['vnpay_tmncode'] ?? '') ?>">
                                <label>VNPay Hash Secret</label>
                                <div class="password-wrapper" style="margin-bottom:1.25rem;">
                                    <input type="password" name="vnpay_hashsecret" class="input" placeholder="Chuỗi bảo mật Hash Secret" value="<?= htmlspecialchars($settings['vnpay_hashsecret'] ?? '') ?>">
                                    <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                                </div>
                                <button type="submit" class="btn btn-p" style="background:#0ea5e9;"><i class="fas fa-save"></i> Lưu cấu hình Thanh toán</button>
                            </form>

                            <hr style="border:none; border-top:1px solid var(--border); margin-bottom:2rem; margin-top:2rem;">
                            
                            <h3><i class="fas fa-qrcode"></i> Thanh toán Chuyển khoản (Mã QR)</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cấu hình tài khoản ngân hàng để tự động tạo mã QR thanh toán phí phạt, phí ship hoặc nạp thẻ.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                                    <div><label>Mã Ngân hàng (VD: MB, VCB, ACB)</label><input type="text" name="bank_name" class="input" placeholder="Ví dụ: MB" value="<?= htmlspecialchars($settings['bank_name'] ?? '') ?>"></div>
                                    <div><label>Số tài khoản</label><input type="text" name="bank_account" class="input" placeholder="Nhập số tài khoản" value="<?= htmlspecialchars($settings['bank_account'] ?? '') ?>"></div>
                                </div>
                                <label>Tên chủ tài khoản (Viết không dấu)</label><input type="text" name="bank_account_name" class="input" placeholder="Ví dụ: NGUYEN VAN A" value="<?= htmlspecialchars($settings['bank_account_name'] ?? '') ?>">
                                <button type="submit" class="btn btn-p" style="background:#10b981;"><i class="fas fa-save"></i> Lưu cấu hình QR</button>
                            </form>

                            <hr style="border:none; border-top:1px solid var(--border); margin-bottom:2rem; margin-top:2rem;">
                            
                            <h3><i class="fas fa-crown"></i> Cấu hình Dịch vụ VIP</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cài đặt chi phí để độc giả nâng cấp lên hạng thẻ VIP (Thanh toán qua QR).</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_settings">
                                <label>Phí nâng cấp VIP 1 Năm (VNĐ)</label>
                                <input type="number" name="vip_upgrade_fee" class="input" placeholder="Ví dụ: 150000" value="<?= htmlspecialchars($settings['vip_upgrade_fee'] ?? '150000') ?>">
                                <button type="submit" class="btn btn-p" style="background:#f59e0b;"><i class="fas fa-save"></i> Lưu mức phí</button>
                            </form>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Tab Tài khoản -->
                    <div id="tab-content-account" class="settings-tab" style="<?= ($_SESSION['role']!=='admin' && $_SESSION['role']!=='member')?'':'display:none;' ?>">
                        <div class="card" style="border-top:5px solid var(--p);">
                            <h3><i class="fas fa-lock"></i> <?= $_SESSION['role']==='member' ? 'Hồ sơ & Đổi mật khẩu' : 'Đổi mật khẩu' ?></h3>
                            <?php if($_SESSION['role']==='member'): ?>
                                <p style="font-size:0.85rem; margin-bottom:1rem;">Truy cập <a href="?page=profile" style="color:var(--p); font-weight:700;">Hồ sơ cá nhân</a> để cập nhật Tên, SĐT, Địa chỉ của bạn.</p>
                            <?php endif; ?>
                            <form method="POST" style="margin-top:1.5rem;">
                                <input type="hidden" name="action" value="change_password">
                                <label>Mật khẩu cũ</label>
                                <div class="password-wrapper" style="margin-bottom: 1.25rem;">
                                    <input type="password" name="old_password" class="input" required>
                                    <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                                </div>
                                <label>Mật khẩu mới</label>
                                <div class="password-wrapper" style="margin-bottom: 1.25rem;">
                                    <input type="password" name="new_password" class="input" required>
                                    <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                                </div>
                                <label>Xác nhận mật khẩu mới</label>
                                <div class="password-wrapper" style="margin-bottom: 1.25rem;">
                                    <input type="password" name="confirm_password" class="input" required>
                                    <i class="fas fa-eye password-toggle" onclick="togglePassword(this)"></i>
                                </div>
                                <button type="submit" class="btn btn-p" style="background:var(--sub);"><i class="fas fa-key"></i> Cập nhật mật khẩu</button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab Giao diện -->
                    <div id="tab-content-display" class="settings-tab" style="display:none;">
                        <div class="card">
                            <h3><i class="fas fa-paint-brush"></i> Tùy chỉnh màu sắc</h3>
                            <form method="POST" style="margin-top:1.5rem;">
                                <input type="hidden" name="action" value="update_settings">
                                <input type="hidden" name="lib_name" value="<?=LIB_NAME?>">
                                <input type="hidden" name="fine_rate" value="<?=FINE_RATE?>">
                                <label>Màu chủ đạo (Theme Color)</label>
                                <div style="display:flex; gap:10px; align-items:center;">
                                    <input type="color" name="theme_color" value="<?=THEME_COLOR?>" style="width:50px; height:50px; border:none; background:none; cursor:pointer;">
                                    <span style="font-family:monospace;"><?=THEME_COLOR?></span>
                                </div>
                                <button type="submit" class="btn btn-p" style="margin-top:1.5rem;"><i class="fas fa-check"></i> Áp dụng màu mới</button>
                            </form>
                        </div>
                    </div>

                    <?php if($_SESSION['role'] === 'member'): ?>
                    <!-- Tab Thiết lập đọc -->
                    <div id="tab-content-reading" class="settings-tab" style="display:none;">
                        <div class="card" style="border-top:5px solid #8b5cf6;">
                            <h3><i class="fas fa-book-reader"></i> Thiết lập đọc & Hiển thị</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cá nhân hóa trải nghiệm đọc E-book và giao diện hiển thị.</p>
                            <form method="POST" action="javascript:void(0);" onsubmit="alert('Đã lưu thiết lập đọc!');">
                                <label>Cỡ chữ mặc định (E-reader)</label>
                                <select class="input">
                                    <option value="small">Nhỏ</option>
                                    <option value="medium" selected>Vừa (Khuyến nghị)</option>
                                    <option value="large">Lớn</option>
                                </select>
                                <label>Phông chữ mặc định</label>
                                <select class="input">
                                    <option value="serif" selected>Georgia (Serif - Dễ đọc sách)</option>
                                    <option value="sans-serif">Inter (Sans-serif - Hiện đại)</option>
                                </select>
                                <label>Chế độ nền E-reader</label>
                                <select class="input" style="margin-bottom:20px;">
                                    <option value="light">Sáng (Trắng/Đen)</option>
                                    <option value="sepia">Vàng nhạt (Bảo vệ mắt)</option>
                                    <option value="dark">Tối (Ban đêm)</option>
                                </select>
                                <button type="submit" class="btn btn-p" style="background:#8b5cf6;"><i class="fas fa-save"></i> Lưu thiết lập</button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab Riêng tư & Bảo mật -->
                    <div id="tab-content-privacy" class="settings-tab" style="display:none;">
                        <div class="card" style="border-top:5px solid #10b981;">
                            <h3><i class="fas fa-shield-alt"></i> Riêng tư và bảo mật</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Quản lý quyền riêng tư, nội dung hiển thị và các tương tác.</p>
                            <form method="POST">
                                <input type="hidden" name="action" value="update_personal_settings">
                                
                                <h4 style="margin-bottom:10px; font-size:0.95rem;">Quyền riêng tư hồ sơ</h4>
                                <select name="profile_visibility" class="input" style="margin-bottom:20px;">
                                    <option value="public" <?= $visibility=='public'?'selected':'' ?>>Công khai lịch sử đọc sách (Hiển thị trên bảng xếp hạng)</option>
                                    <option value="private" <?= $visibility=='private'?'selected':'' ?>>Ẩn hoàn toàn (Chế độ ẩn danh)</option>
                                </select>

                                <h4 style="margin-bottom:10px; font-size:0.95rem;">Thiết lập nội dung</h4>
                                <label style="display:flex; align-items:center; gap:10px; margin-bottom:20px;">
                                    <input type="checkbox" checked style="transform:scale(1.2);"> <span style="font-size:0.9rem;">Ẩn các sách có nội dung nhạy cảm (18+)</span>
                                </label>
                                
                                <h4 style="margin-top:20px; margin-bottom:10px; font-size:0.95rem;">Tương tác cộng đồng</h4>
                                <div style="background:var(--bg); border:1px solid var(--border); padding:1rem; border-radius:10px; margin-bottom:10px; display:flex; justify-content:space-between; align-items:center;">
                                    <div><strong>Tài khoản đã bị dừng tương tác (Muted)</strong><br><small style="color:var(--sub);">0 tài khoản</small></div>
                                    <button type="button" class="btn btn-s" style="background:var(--border); color:var(--text);" onclick="alert('Không có tài khoản nào.')">Quản lý</button>
                                </div>
                                <div style="background:var(--bg); border:1px solid var(--border); padding:1rem; border-radius:10px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center;">
                                    <div><strong>Tài khoản đã bị chặn (Blocked)</strong><br><small style="color:var(--sub);">0 tài khoản</small></div>
                                    <button type="button" class="btn btn-s" style="background:var(--border); color:var(--text);" onclick="alert('Không có tài khoản nào.')">Quản lý</button>
                                </div>

                                <button type="submit" class="btn btn-p" style="background:#10b981;"><i class="fas fa-save"></i> Lưu bảo mật</button>
                            </form>
                        </div>
                    </div>

                    <!-- Tab Đăng ký dịch vụ -->
                    <div id="tab-content-subscriptions" class="settings-tab" style="display:none;">
                        <div class="card" style="border-top:5px solid #f59e0b;">
                            <h3><i class="fas fa-star"></i> Quản lý Đăng ký (Subscriptions)</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Nâng cấp gói Premium, tùy chỉnh chủ đề (Themes) và theo dõi tác giả.</p>
                            
                            <div style="display:flex; flex-direction:column; gap:1.5rem;">
                                <div style="border:2px dashed #f59e0b; padding:1.5rem; border-radius:1rem; background:#fffbeb;">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <div>
                                            <h4 style="color:#b45309; margin-bottom:5px;"><i class="fas fa-gem"></i> Gói Premium (VIP)</h4>
                                            <p style="font-size:0.85rem; color:#92400e;">Truy cập kho sách Premium, Mượn tới 15 cuốn, Đọc E-book không giới hạn.</p>
                                        </div>
                                        <?php if(($_SESSION['rank'] ?? '') === 'VIP'): ?>
                                            <span class="badge" style="background:#10b981; color:white;">Đang sử dụng</span>
                                        <?php else: ?>
                                            <button class="btn" style="background:#f59e0b; color:white;" onclick="window.location.href='?page=my_borrowings'">Nâng cấp ngay</button>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div style="border:1px solid var(--border); padding:1.5rem; border-radius:1rem; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <div>
                                            <h4 style="color:var(--p); margin-bottom:5px;"><i class="fas fa-palette"></i> Tùy chỉnh chủ đề Premium</h4>
                                            <p style="font-size:0.85rem; color:var(--sub);">Mở khóa giao diện đặc quyền và biểu tượng tùy chỉnh.</p>
                                        </div>
                                        <button class="btn btn-s" style="background:var(--p-light); color:var(--p);" onclick="alert('Đang bảo trì!')">Khám phá</button>
                                    </div>
                                </div>

                                <div style="border:1px solid var(--border); padding:1.5rem; border-radius:1rem; background:var(--bg);">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <div>
                                            <h4 style="color:var(--text); margin-bottom:5px;"><i class="fas fa-user-edit"></i> Đăng ký Tác giả</h4>
                                            <p style="font-size:0.85rem; color:var(--sub);">Nhận thông báo ngay khi tác giả yêu thích của bạn ra mắt sách mới.</p>
                                        </div>
                                        <button class="btn btn-s" style="background:var(--border); color:var(--text);" onclick="const authorList = document.getElementById('authorSubscriptionList'); authorList.style.display = authorList.style.display === 'none' ? 'block' : 'none';">Quản lý</button>
                                    </div>
                                    
                                    <div id="authorSubscriptionList" style="display:none; margin-top:1.5rem; border-top:1px dashed var(--border); padding-top:1.5rem;">
                                        <div style="display:flex; gap:10px; margin-bottom:1rem;">
                                            <input type="text" class="input" placeholder="Nhập tên tác giả để theo dõi..." style="margin-bottom:0;">
                                            <button type="button" class="btn btn-p" onclick="alert('Đã đăng ký nhận thông báo từ tác giả này!')"><i class="fas fa-plus"></i></button>
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:10px;">
                                            <div style="display:flex; justify-content:space-between; align-items:center; padding:10px; background:var(--white); border:1px solid var(--border); border-radius:10px;">
                                                <div style="display:flex; align-items:center; gap:10px;">
                                                    <div style="width:30px; height:30px; border-radius:50%; background:var(--p-light); display:flex; align-items:center; justify-content:center; color:var(--p); font-weight:bold;">NN</div>
                                                    <strong>Nguyễn Nhật Ánh</strong>
                                                </div>
                                                <button type="button" class="btn btn-s" style="background:var(--danger-light); color:var(--danger); padding:4px 8px; font-size:0.75rem;" onclick="confirm('Hủy theo dõi tác giả này?')">Hủy</button>
                                            </div>
                                            <div style="display:flex; justify-content:space-between; align-items:center; padding:10px; background:var(--white); border:1px solid var(--border); border-radius:10px;">
                                                <div style="display:flex; align-items:center; gap:10px;">
                                                    <div style="width:30px; height:30px; border-radius:50%; background:var(--p-light); display:flex; align-items:center; justify-content:center; color:var(--p); font-weight:bold;">HK</div>
                                                    <strong>Higashino Keigo</strong>
                                                </div>
                                                <button type="button" class="btn btn-s" style="background:var(--danger-light); color:var(--danger); padding:4px 8px; font-size:0.75rem;" onclick="confirm('Hủy theo dõi tác giả này?')">Hủy</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab Hỗ trợ -->
                    <div id="tab-content-support_help" class="settings-tab" style="display:none;">
                        <div class="card" style="border-top:5px solid #3b82f6;">
                            <h3><i class="fas fa-life-ring"></i> Trợ giúp và Hỗ trợ</h3>
                            <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cần giúp đỡ? Đội ngũ Elite Library luôn sẵn sàng.</p>
                            
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem; margin-bottom:2rem;">
                                <div style="padding:1.5rem; background:#eff6ff; border-radius:1rem; text-align:center; cursor:pointer;" onclick="document.getElementById('supportModal').style.display='flex'">
                                    <i class="fas fa-headset" style="font-size:2rem; color:#3b82f6; margin-bottom:10px;"></i>
                                    <h4 style="color:#1d4ed8;">Liên hệ CSKH</h4>
                                    <small style="color:#2563eb;">Chat, gọi điện hoặc gửi email.</small>
                                </div>
                                <div style="padding:1.5rem; background:#f0fdf4; border-radius:1rem; text-align:center; cursor:pointer;" onclick="document.getElementById('supportModal').style.display='flex'">
                                    <i class="fas fa-question-circle" style="font-size:2rem; color:#10b981; margin-bottom:10px;"></i>
                                    <h4 style="color:#166534;">Câu hỏi thường gặp</h4>
                                    <small style="color:#15803d;">Quy định, phí phạt, hướng dẫn mượn.</small>
                                </div>
                            </div>
                            
                            <form method="POST">
                                <h4 style="margin-bottom:10px;">Gửi yêu cầu hỗ trợ trực tuyến</h4>
                                <input type="hidden" name="action" value="send_support_message">
                                <input type="text" name="subject" class="input" placeholder="Chủ đề (VD: Lỗi đăng nhập, Nạp thẻ...)" required>
                                <textarea name="message" class="input" style="height:100px;" placeholder="Mô tả vấn đề của bạn..." required></textarea>
                                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; background:#3b82f6;"><i class="fas fa-paper-plane"></i> Gửi Yêu Cầu</button>
                            </form>

                            <hr style="border:none; border-top:1px dashed var(--border); margin:2rem 0;">
                            
                            <h4 style="margin-bottom:1.5rem; color:var(--text);"><i class="fas fa-question-circle" style="color:var(--p);"></i> Câu hỏi thường gặp (FAQ) chi tiết</h4>
                            <div style="display:flex; flex-direction:column; gap:10px;">
                                <div style="border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--bg);">
                                    <div style="padding:15px; font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                                        <span style="font-size:0.95rem;">1. Làm sao để nâng cấp lên thẻ VIP?</span>
                                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                                    </div>
                                    <div style="padding:15px; display:none; font-size:0.9rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.6;">
                                        Bạn có thể vào tab <strong>Đăng ký Dịch vụ</strong> trong phần Cài đặt, sau đó chọn <strong>Nâng cấp ngay</strong>. Hoặc bạn có thể truy cập trang <strong>Sách đang mượn</strong> và quét mã QR thanh toán để hệ thống tự động nâng cấp tài khoản của bạn lên VIP.
                                    </div>
                                </div>

                                <div style="border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--bg);">
                                    <div style="padding:15px; font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                                        <span style="font-size:0.95rem;">2. Tôi có thể mượn tối đa bao nhiêu cuốn sách?</span>
                                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                                    </div>
                                    <div style="padding:15px; display:none; font-size:0.9rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.6;">
                                        Đối với hạng thẻ <strong>Tiêu chuẩn (Standard)</strong>, bạn có thể mượn tối đa <strong>5 cuốn sách</strong> trong 14 ngày. Nếu bạn nâng cấp lên <strong>Thẻ VIP</strong>, hạn mức sẽ tăng lên <strong>15 cuốn</strong> và thời gian mượn kéo dài tới 30 ngày.
                                    </div>
                                </div>

                                <div style="border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--bg);">
                                    <div style="padding:15px; font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                                        <span style="font-size:0.95rem;">3. Làm thế nào để mượn sách trực tuyến (Online)?</span>
                                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                                    </div>
                                    <div style="padding:15px; display:none; font-size:0.9rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.6;">
                                        Tại trang <strong>Tra cứu OPAC</strong>, hãy chọn những cuốn sách bạn muốn mượn và nhấn <strong>Mượn online</strong>. Bạn có thể chọn nhận sách tại quầy, qua tủ Locker thông minh, hoặc yêu cầu Giao hàng tận nơi (có tính phí ship).
                                    </div>
                                </div>

                                <div style="border:1px solid var(--border); border-radius:10px; overflow:hidden; background:var(--bg);">
                                    <div style="padding:15px; font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                                        <span style="font-size:0.95rem;">4. Phí phạt khi trả sách muộn hoặc làm hỏng/mất sách?</span>
                                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                                    </div>
                                    <div style="padding:15px; display:none; font-size:0.9rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.6;">
                                        Phí phạt trả muộn là <strong><?=number_format(FINE_RATE)?>đ/ngày/cuốn</strong>. Nếu bạn làm hỏng hoặc mất sách, hệ thống sẽ trừ trực tiếp vào tiền cọc sách của bạn. Vui lòng bảo quản sách cẩn thận!
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <script>
            function showTab(tabId) {
                document.querySelectorAll('.settings-tab').forEach(t => t.style.display = 'none');
                document.querySelectorAll('.tab-btn').forEach(b => {
                    b.classList.remove('active');
                    b.style.background = 'transparent';
                    b.style.color = 'var(--text)';
                });
                const content = document.getElementById('tab-content-' + tabId);
                if(content) content.style.display = 'block';
                const activeBtn = document.getElementById('tab-' + tabId);
                if(activeBtn) {
                    activeBtn.classList.add('active');
                    activeBtn.style.background = 'var(--p)';
                    activeBtn.style.color = 'white';
                }
            }
            // Init
            document.addEventListener('DOMContentLoaded', () => {
                showTab('<?= $_SESSION['role']==='admin'?'system':($_SESSION['role']==='member'?'account':'account') ?>');
            });
            </script>
        <?php elseif($page == 'profile'): 
            $isMem = ($_SESSION['role'] === 'member');
            if($isMem) {
                $u = getDB()->prepare("SELECT * FROM members WHERE id = ?"); $u->execute([$_SESSION['member_id']]); $me = $u->fetch();
                $me['position'] = 'Hạng ' . $me['rank'];
            } else {
                $u = getDB()->prepare("SELECT * FROM users WHERE id = ?"); $u->execute([$_SESSION['user_id']]); $me = $u->fetch();
            }
        ?>
            <div style="display:grid; grid-template-columns: 1.2fr 2fr; gap:2rem;">
                <div class="card" style="text-align:center; position:relative; overflow:hidden;">
                    <div style="position:absolute; top:0; left:0; width:100%; height:100px; background:linear-gradient(to right, var(--p), var(--s)); z-index:0;"></div>
                    <img src="https://upload.wikimedia.org/wikipedia/en/0/05/Hello_kitty_character_portrait.png" style="width:120px; height:120px; border-radius:50%; border:5px solid var(--white); position:relative; z-index:1; margin-top:30px; object-fit:cover; background:var(--white);">
                    <h2 style="margin-top:1rem;"><?= $me['full_name'] ?></h2>
                    <p style="color:var(--sub); font-weight:600;"><?= strtoupper($me['position'] ?: 'Thành viên') ?></p>
                    <div style="margin-top:2rem; text-align:left; background:var(--bg); padding:1.5rem; border-radius:1rem; border:1px solid var(--border);">
                        <?php if(!$isMem): ?><p style="margin-bottom:0.5rem;"><i class="fas fa-envelope" style="width:25px; color:var(--p);"></i> <?=$me['email']?></p><?php endif; ?>
                        <p style="margin-bottom:0.5rem;"><i class="fas fa-phone" style="width:25px; color:var(--p);"></i> <?=$me['phone']?></p>
                        <?php if(!$isMem): ?><p><i class="fas fa-map-marker-alt" style="width:25px; color:var(--p);"></i> <?=$me['address']?></p><?php endif; ?>
                        <?php if($isMem): ?><p><i class="fas fa-calendar-alt" style="width:25px; color:var(--p);"></i> Hạn thẻ: <?=date('d/m/Y', strtotime($me['expiry_date']))?></p><?php endif; ?>
                    </div>
                </div>
                <div class="card">
                    <h3>Cập nhật thông tin cá nhân</h3>
                    <form method="POST" style="margin-top:1.5rem;">
                        <input type="hidden" name="action" value="update_profile">
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                            <div><label>Họ và tên</label><input type="text" name="full_name" class="input" value="<?=$me['full_name']?>" required></div>
                            <div><label>Số điện thoại</label><input type="text" name="phone" class="input" value="<?=$me['phone']?>"></div>
                        </div>
                        <?php if($isMem): ?>
                        <div style="margin-top:1.5rem;">
                            <label>Email (Nhận thông báo & Hóa đơn)</label>
                            <input type="email" name="email" class="input" value="<?=$me['email'] ?? ''?>">
                        </div>
                        <?php endif; ?>
                        <?php if(!$isMem): ?>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem; margin-top:1.5rem;">
                            <div><label>Email</label><input type="email" name="email" class="input" value="<?=$me['email']?>"></div>
                            <div><label>Địa chỉ</label><input type="text" name="address" class="input" value="<?=$me['address']?>"></div>
                        </div>
                        <?php endif; ?>
                        <button type="submit" class="btn btn-p" style="margin-top:1rem; width:200px;"><i class="fas fa-save"></i> Lưu thông tin</button>
                    </form>
                </div>
            </div>
            
            <?php if($isMem): ?>
            <div class="card" style="margin-top:2rem;">
                <h3><i class="fas fa-history"></i> Lịch sử mượn sách & Thời hạn</h3>
                <p style="color:var(--sub); font-size:0.9rem; margin-bottom:1.5rem;">Theo dõi các cuốn sách bạn đang mượn và số ngày còn lại.</p>
                <div style="overflow-x:auto;">
                    <table>
                        <thead><tr><th>Sách</th><th>Ngày mượn</th><th>Hạn trả / Số ngày còn lại</th><th>Trạng thái</th></tr></thead>
                        <tbody>
                            <?php 
                            $stmt = getDB()->prepare("SELECT b.*, bk.title FROM borrowings b JOIN books bk ON b.book_id = bk.id WHERE b.member_id = ? ORDER BY b.borrow_date DESC");
                            $stmt->execute([$_SESSION['member_id']]);
                            foreach($stmt->fetchAll() as $b): 
                                $isOverdue = (strtotime($b['due_date']) < time() && $b['status'] == 'borrowed');
                            ?>
                            <tr style="<?= $isOverdue ? 'background:var(--danger-light);' : '' ?>">
                                <td><strong><?=$b['title']?></strong><br><small>Số lượng: <?=$b['quantity']?></small></td>
                                <td><?=date('d/m/Y', strtotime($b['borrow_date']))?></td>
                                <td>
                                    <?=date('d/m/Y', strtotime($b['due_date']))?><br>
                                    <?php 
                                    if($b['status'] == 'borrowed') {
                                        $daysLeft = ceil((strtotime($b['due_date']) - time()) / 86400);
                                        if($daysLeft > 0) echo '<small style="color:#166534; font-weight:700;"><i class="fas fa-clock"></i> Còn ' . $daysLeft . ' ngày</small>';
                                        elseif($daysLeft == 0) echo '<small style="color:#b45309; font-weight:700;"><i class="fas fa-exclamation-triangle"></i> Hết hạn hôm nay</small>';
                                        else echo '<small style="color:var(--danger); font-weight:700;"><i class="fas fa-exclamation-circle"></i> Trễ ' . abs($daysLeft) . ' ngày</small>';
                                    }
                                    ?>
                                </td>
                                <td>
                                    <?php if($b['status'] == 'returned'): ?><span class="badge" style="background:#dcfce7; color:#166534;">Đã trả</span>
                                    <?php elseif($b['status'] == 'lost'): ?><span class="badge" style="background:var(--danger); color:white;">Mất sách</span>
                                    <?php else: ?><span class="badge" style="background:<?= $isOverdue ? 'var(--danger)' : 'var(--p)' ?>; color:white;"><?=$isOverdue?'Quá hạn':'Đang mượn'?></span><?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>

        <?php elseif($page == 'schedules' && in_array($_SESSION['role'], ['admin', 'librarian'])): 
            $editSched = null;
            if(isset($_GET['sched_id'])) {
                $st = getDB()->prepare("SELECT * FROM schedules WHERE id = ? AND user_id = ? AND status = 'Pending'");
                $st->execute([(int)$_GET['sched_id'], $_SESSION['user_id']]);
                $editSched = $st->fetch();
            }
        ?>
            <div style="display:grid; grid-template-columns: 1fr 1.5fr; gap:2rem;">
                <div class="card" style="border-top:5px solid var(--p);">
                    <?php if($editSched): ?>
                        <h3>✏️ Sửa lịch làm việc</h3>
                        <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Cập nhật lại ca làm cho ngày <?=date('d/m/Y', strtotime($editSched['shift_date']))?></p>
                        <form method="POST">
                            <input type="hidden" name="action" value="register_shift">
                            <input type="hidden" name="edit_sched_id" value="<?=$editSched['id']?>">
                            <label>Ngày làm việc</label>
                            <input type="date" name="shift_date" class="input" value="<?=$editSched['shift_date']?>" readonly>
                            <label>Chọn ca mới</label>
                            <select name="shift_name" class="input" required>
                                <?php 
                                $shiftOptions = ['' => '-- Chọn ca làm --', 'Ca Sáng (08:00 - 12:00)' => 'Ca Sáng (08:00 - 12:00)', 'Ca Chiều (13:00 - 17:00)' => 'Ca Chiều (13:00 - 17:00)', 'Ca Tối (18:00 - 22:00)' => 'Ca Tối (18:00 - 22:00)', 'Full-time (08:00 - 21:00)' => 'Full-time (08:00 - 21:00)', 'Hành chính (08:00 - 17:30)' => 'Hành chính (08:00 - 17:30)', 'Nghỉ' => 'Nghỉ'];
                                foreach($shiftOptions as $v => $l): ?>
                                    <option value="<?=$v?>" <?=$editSched['shift_name']==$v?'selected':''?>><?=$l?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-save"></i> Cập nhật thay đổi</button>
                            <a href="?page=schedules" class="btn" style="width:100%; justify-content:center; margin-top:10px; background:var(--bg); color:var(--text);">Hủy bỏ</a>
                        </form>
                    <?php else: ?>
                        <h3>📝 Đăng ký lịch tuần</h3>
                        <p style="color:var(--sub); font-size:0.85rem; margin-bottom:1.5rem;">Đăng ký lịch làm việc cho cả tuần (7 ngày).</p>
                        <form method="POST" onsubmit="return confirm('Bạn có chắc chắn muốn gửi yêu cầu đăng ký lịch làm việc cho TOÀN BỘ tuần này không?');">
                            <input type="hidden" name="action" value="register_weekly_shift">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                                <label style="font-weight:700; display:block;">Tuần bắt đầu (Thứ 2)</label>
                                <button type="button" onclick="quickFill()" class="btn" style="padding:0.4rem 0.8rem; font-size:0.75rem; background:var(--bg); border:1px solid var(--border); color:var(--sub);"><i class="fas fa-magic"></i> Áp dụng nhanh cho cả tuần</button>
                            </div>
                            <input type="date" name="week_start" class="input" value="<?=date('Y-m-d', strtotime('next monday'))?>" required>
                            
                            <div style="background:var(--p-light); padding:1.5rem; border-radius:1rem; border:1px solid var(--border);">
                                <?php 
                                $days = ['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật']; 
                                $shiftOptions = [
                                    '' => '-- Chọn ca làm --',
                                    'Ca Sáng (08:00 - 12:00)' => 'Ca Sáng (08:00 - 12:00)',
                                    'Ca Chiều (13:00 - 17:00)' => 'Ca Chiều (13:00 - 17:00)',
                                    'Ca Tối (18:00 - 22:00)' => 'Ca Tối (18:00 - 22:00)',
                                    'Full-time (08:00 - 21:00)' => 'Full-time (08:00 - 21:00)',
                                    'Hành chính (08:00 - 17:30)' => 'Hành chính (08:00 - 17:30)',
                                    'Nghỉ' => 'Nghỉ'
                                ];
                                foreach($days as $i => $day): 
                                ?>
                                    <div style="display:grid; grid-template-columns: 100px 1fr; align-items:center; margin-bottom:12px; gap:15px;">
                                        <span style="font-weight:700; font-size:0.9rem; color:var(--text);"><?=$day?></span>
                                        <select name="shifts[]" class="shift-select input" style="margin-bottom:0; padding:0.6rem; font-size:0.85rem; border-radius:0.75rem;">
                                            <?php foreach($shiftOptions as $val => $label): ?>
                                                <option value="<?=$val?>"><?=$label?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <script>
                            function quickFill() {
                                const firstVal = document.querySelector('.shift-select').value;
                                if(!firstVal) { alert('Vui lòng chọn ca ở Thứ 2 trước khi áp dụng nhanh!'); return; }
                                document.querySelectorAll('.shift-select').forEach(s => s.value = firstVal);
                            }
                            </script>
                            
                            <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1.5rem;"><i class="fas fa-calendar-check"></i> Đăng ký trọn tuần</button>
                        </form>
                    <?php endif; ?>
                </div>
                
                <div class="card">
                    <h3>📅 Lịch sử & Linh hoạt thay đổi</h3>
                    <div style="overflow-x:auto; margin-top:1rem;">
                        <table>
                            <thead><tr><th>Ngày làm</th><th>Ca / Thời gian</th><th>Trạng thái</th><th style="text-align:right;">Hành động</th></tr></thead>
                            <tbody>
                                <?php 
                                $stmtS = getDB()->prepare("SELECT * FROM schedules WHERE user_id = ? ORDER BY shift_date DESC LIMIT 20");
                                $stmtS->execute([$_SESSION['user_id']]);
                                while($row = $stmtS->fetch()): 
                                ?>
                                <tr>
                                    <td><strong><?=date('d/m/Y', strtotime($row['shift_date']))?></strong><br><small><?=date('l', strtotime($row['shift_date']))?></small></td>
                                    <td><?=$row['shift_name']?></td>
                                    <td>
                                        <?php if($row['status'] == 'Pending'): ?><span class="badge" style="background:#fef3c7; color:#92400e;">Chờ duyệt</span>
                                        <?php elseif($row['status'] == 'Assigned'): ?><span class="badge" style="background:#dcfce7; color:#166534;">Đã duyệt</span>
                                        <?php elseif($row['status'] == 'Rejected'): ?><span class="badge" style="background:#fee2e2; color:#991b1b;">Từ chối</span>
                                        <?php else: ?><span class="badge" style="background:var(--border); color:var(--text);"><?=$row['status']?></span><?php endif; ?>
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <?php if($row['status'] == 'Pending'): ?>
                                            <a href="?page=schedules&sched_id=<?=$row['id']?>" class="btn-icon" style="background:var(--p-light); color:var(--p); text-decoration:none; margin-right:5px;" title="Sửa yêu cầu"><i class="fas fa-edit"></i></a>
                                            <form method="POST" onsubmit="return confirm('Hủy đăng ký này?')" style="display:inline;">
                                                <input type="hidden" name="action" value="delete_schedule">
                                                <input type="hidden" name="id" value="<?=$row['id']?>">
                                                <button type="submit" class="btn-icon" style="background:var(--danger-light); color:var(--danger); border:none;"><i class="fas fa-times"></i></button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        <?php elseif($page == 'dashboard' && $_SESSION['role'] === 'member'): ?>
            <div style="display:grid; grid-template-columns: 2fr 1fr; gap:2rem;">
                <div>
                    <h2 style="margin-bottom:1.5rem;">Chào mừng quay lại, <?=$_SESSION['full_name']?>!</h2>
                    
                    <!-- AI RECOMMENDATIONS -->
                    <div class="card" style="background: linear-gradient(135deg, var(--p), #be185d); color:white;">
                        <h3 style="color:white;"><i class="fas fa-magic"></i> Gợi ý riêng cho bạn (AI)</h3>
                        <p style="font-size:0.85rem; opacity:0.9; margin-bottom:1.5rem;">Dựa trên gu đọc sách của bạn, chúng tôi nghĩ bạn sẽ thích:</p>
                        <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:1rem;">
                            <?php 
                            // Lấy thể loại mượn nhiều nhất của user
                            $topCat = getDB()->prepare("SELECT b.category_id FROM borrowings br JOIN books b ON br.book_id=b.id WHERE br.member_id = ? GROUP BY b.category_id ORDER BY COUNT(*) DESC LIMIT 1");
                            $topCat->execute([$_SESSION['member_id']]);
                            $catId = $topCat->fetchColumn() ?: 1;
                            
                            $recs = getDB()->prepare("SELECT * FROM books WHERE category_id = ? AND id NOT IN (SELECT book_id FROM borrowings WHERE member_id = ?) ORDER BY RAND() LIMIT 3");
                            $recs->execute([$catId, $_SESSION['member_id']]);
                            foreach($recs->fetchAll() as $r):
                            ?>
                            <div style="background:rgba(255,255,255,0.1); padding:1rem; border-radius:1rem; backdrop-filter:blur(5px); border:1px solid rgba(255,255,255,0.2);">
                                <h4 style="font-size:0.9rem; margin-bottom:5px;"><?=$r['title']?></h4>
                                <small style="opacity:0.8;"><?=$r['author']?></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="card">
                        <h3><i class="fas fa-quote-left"></i> Bảng tin trích dẫn</h3>
                        <form method="POST" style="margin-bottom:2rem; background:var(--bg); padding:1rem; border-radius:1rem;">
                            <input type="hidden" name="action" value="add_quote">
                            <select name="book_id" class="input" style="font-size:0.8rem; padding:5px;">
                                <option value="">-- Chọn sách bạn đã đọc --</option>
                                <?php foreach(getDB()->query("SELECT b.id, b.title FROM borrowings br JOIN books b ON br.book_id=b.id WHERE br.member_id=".$_SESSION['member_id'])->fetchAll() as $b): ?>
                                    <option value="<?=$b['id']?>"><?=$b['title']?></option>
                                <?php endforeach; ?>
                            </select>
                            <textarea name="content" class="input" placeholder="Chia sẻ một câu nói tâm đắc..." style="height:60px; font-size:0.85rem;"></textarea>
                            <button type="submit" class="btn btn-p" style="padding:5px 15px; font-size:0.8rem;">Chia sẻ</button>
                        </form>

                        <div style="max-height:400px; overflow-y:auto;">
                            <?php 
                            $quotes = getDB()->query("SELECT q.*, m.full_name, m.preferences, b.title FROM book_quotes q JOIN members m ON q.member_id=m.id JOIN books b ON q.book_id=b.id ORDER BY q.created_at DESC LIMIT 10")->fetchAll();
                            foreach($quotes as $q):
                                $prefs = safe_json_decode_array($q['preferences']);
                                $isPrivate = ($prefs['profile_visibility'] ?? 'public') === 'private';
                                $qName = $isPrivate ? 'Độc giả Ẩn danh' : $q['full_name'];
                            ?>
                            <div style="border-left:3px solid var(--p); padding-left:1rem; margin-bottom:1.5rem;">
                                <p style="font-style:italic; font-size:0.95rem; margin-bottom:5px;">"<?=$q['content']?>"</p>
                                <small style="color:var(--sub);">-- <strong><?=$qName?></strong> chia sẻ từ <em><?=$q['title']?></em></small>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- THỐNG KÊ THÓI QUEN ĐỌC SÁCH -->
                    <div class="card">
                        <h3><i class="fas fa-chart-pie"></i> Thống kê thói quen đọc sách</h3>
                        <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1.5rem;">Phân tích các thể loại sách bạn thường xuyên mượn nhất.</p>
                        <?php 
                        $stmtHabit = getDB()->prepare("SELECT c.name, COUNT(*) as count FROM borrowings br JOIN books b ON br.book_id=b.id JOIN categories c ON b.category_id=c.id WHERE br.member_id = ? GROUP BY c.id");
                        $stmtHabit->execute([$_SESSION['member_id']]);
                        $habits = $stmtHabit->fetchAll();
                        if(count($habits) > 0): 
                            $hLabels = []; $hData = [];
                            foreach($habits as $h) {
                                $hLabels[] = "'".htmlspecialchars($h['name'], ENT_QUOTES)."'";
                                $hData[] = $h['count'];
                            }
                        ?>
                        <div style="position:relative; width:100%; height:250px; margin:0 auto;">
                            <canvas id="habitChart"></canvas>
                        </div>
                        <script>
                            document.addEventListener('DOMContentLoaded', () => {
                                new Chart(document.getElementById('habitChart'), {
                                    type: 'polarArea',
                                    data: {
                                        labels: [<?=implode(',', $hLabels)?>],
                                        datasets: [{
                                            data: [<?=implode(',', $hData)?>],
                                            backgroundColor: ['rgba(79, 70, 229, 0.7)', 'rgba(236, 72, 153, 0.7)', 'rgba(16, 185, 129, 0.7)', 'rgba(245, 158, 11, 0.7)', 'rgba(59, 130, 246, 0.7)', 'rgba(139, 92, 246, 0.7)', 'rgba(239, 68, 68, 0.7)'],
                                            borderWidth: 2,
                                            borderColor: '#fff'
                                        }]
                                    },
                                    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'right' } }, scales: { r: { ticks: { display: false } } } }
                                });
                            });
                        </script>
                        <?php else: ?>
                        <div style="text-align:center; padding:2rem; background:var(--bg); border-radius:1rem; border:1px dashed var(--border);">
                            <i class="fas fa-book-open" style="font-size:3rem; color:var(--border); margin-bottom:1rem;"></i>
                            <p style="color:var(--sub); font-size:0.9rem;">Bạn chưa mượn cuốn sách nào để hệ thống có thể phân tích.</p>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- BẢNG XẾP HẠNG ĐỘC GIẢ TÍCH CỰC -->
                    <div class="card" style="margin-top:2rem; border-left:5px solid #f59e0b;">
                        <h3 style="color:#f59e0b;"><i class="fas fa-trophy"></i> Bảng xếp hạng Độc giả tích cực</h3>
                        <p style="font-size:0.85rem; color:var(--sub); margin-bottom:1.5rem;">Tôn vinh những người yêu sách nhất thư viện. Hệ thống tôn trọng quyền riêng tư nếu bạn đã thiết lập ẩn danh.</p>
                        <div style="display:flex; flex-direction:column; gap:10px;">
                            <?php 
                            $topReaders = getDB()->query("
                                SELECT m.id, m.full_name, m.preferences, COUNT(b.id) as read_count 
                                FROM members m 
                                JOIN borrowings b ON m.id = b.member_id 
                                GROUP BY m.id 
                                ORDER BY read_count DESC 
                                LIMIT 5
                            ")->fetchAll();
                            
                            $rank = 1;
                            foreach($topReaders as $tr):
                                $prefs = safe_json_decode_array($tr['preferences']);
                                $isPrivate = ($prefs['profile_visibility'] ?? 'public') === 'private';
                                $displayName = $isPrivate ? 'Độc giả Ẩn danh' : $tr['full_name'];
                                $isMe = ($tr['id'] == $_SESSION['member_id']);
                                
                                $rankColor = '#94a3b8'; // Mặc định xám
                                if ($rank == 1) $rankColor = '#fbbf24'; // Vàng
                                elseif ($rank == 2) $rankColor = '#9ca3af'; // Bạc
                                elseif ($rank == 3) $rankColor = '#b45309'; // Đồng
                                
                                $badgeHtml = '';
                                if ($rank == 1) $badgeHtml = '<span class="badge" style="background:#fef3c7; color:#b45309; font-size:0.6rem; margin-top:3px; display:inline-block;"><i class="fas fa-crown"></i> Mọt sách Huyền thoại</span>';
                                elseif ($rank == 2) $badgeHtml = '<span class="badge" style="background:#f1f5f9; color:#475569; font-size:0.6rem; margin-top:3px; display:inline-block;"><i class="fas fa-gem"></i> Độc giả Ưu tú</span>';
                                elseif ($rank == 3) $badgeHtml = '<span class="badge" style="background:#ffedd5; color:#c2410c; font-size:0.6rem; margin-top:3px; display:inline-block;"><i class="fas fa-star"></i> Người yêu sách</span>';
                            ?>
                            <div style="display:flex; align-items:center; justify-content:space-between; padding:10px; background:<?= $isMe ? 'var(--p-light)' : 'var(--bg)' ?>; border-radius:10px; border:1px solid <?= $isMe ? 'var(--p)' : 'var(--border)' ?>;">
                                <div style="display:flex; align-items:center; gap:15px;">
                                    <div style="width:30px; height:30px; border-radius:50%; background:<?=$rankColor?>; color:white; display:flex; align-items:center; justify-content:center; font-weight:900; font-size:0.9rem;">
                                        <?=$rank?>
                                    </div>
                                    <div style="display:flex; align-items:center; gap:10px;">
                                        <div style="width:35px; height:35px; border-radius:50%; overflow:hidden; background:var(--border);">
                                            <img src="https://api.dicebear.com/7.x/avataaars/svg?seed=<?= urlencode($isPrivate ? 'anonymous'.$tr['id'] : $tr['full_name']) ?>" style="width:100%; height:100%;" alt="Avatar">
                                        </div>
                                        <div>
                                            <strong style="display:block; color:<?= $isPrivate ? 'var(--sub)' : 'var(--text)' ?>;"><?=$displayName?> <?= $isMe ? '(Bạn)' : '' ?></strong>
                                            <?= $badgeHtml ?>
                                            <?php if($isPrivate): ?><small style="color:var(--sub); font-size:0.7rem; display:block; margin-top:2px;"><i class="fas fa-user-secret"></i> Chế độ riêng tư</small><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div style="text-align:right;">
                                    <strong style="color:var(--p); font-size:1.1rem;"><?=$tr['read_count']?></strong>
                                    <small style="color:var(--sub); display:block; font-size:0.7rem;">lượt mượn</small>
                                </div>
                            </div>
                            <?php $rank++; endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- CƠ SỞ GẦN NHẤT -->
                <div class="card" style="margin-top:2rem; border-left:5px solid #3b82f6;">
                    <h3 style="color:#3b82f6;"><i class="fas fa-map-marker-alt"></i> Chi nhánh gần bạn nhất</h3>
                    <div id="dashboardNearestBranch" style="margin-top:1rem; padding:1.5rem; background:var(--bg); border:1px solid var(--border); border-radius:1rem; text-align:center;">
                        <i class="fas fa-location-arrow" style="font-size:2.5rem; color:var(--p); margin-bottom:1rem; opacity:0.5;"></i>
                        <p style="color:var(--text); font-size:0.95rem; margin-bottom:15px;">Cho phép truy cập vị trí để chúng tôi tìm cơ sở Elite Library gần bạn nhất.</p>
                        <button onclick="findNearestBranchDashboard()" class="btn btn-p" style="font-size:0.85rem; padding:0.6rem 1.2rem;"><i class="fas fa-crosshairs"></i> Xác định vị trí của tôi</button>
                    </div>
                </div>
                <script>
                    function findNearestBranchDashboard() {
                        if (!navigator.geolocation) {
                            alert("Trình duyệt không hỗ trợ định vị!"); return;
                        }
                        
                        const branches = [
                            { name: "Elite Central (CS1)", lat: 21.0285, lng: 105.8542, address: "Hoàn Kiếm, Hà Nội" },
                            { name: "Elite West (CS2)", lat: 21.0333, lng: 105.7833, address: "Cầu Giấy, Hà Nội" },
                            { name: "Elite South (CS3)", lat: 20.9833, lng: 105.8500, address: "Hoàng Mai, Hà Nội" },
                            { name: "Elite East (CS4)", lat: 21.0333, lng: 105.8833, address: "Long Biên, Hà Nội" },
                            { name: "Elite HCM (CS5)", lat: 10.7769, lng: 106.7009, address: "Quận 1, TP. HCM" }
                        ];

                        navigator.geolocation.getCurrentPosition(position => {
                            const userLat = position.coords.latitude;
                            const userLng = position.coords.longitude;
                            
                            const R = 6371; // km
                            const sorted = branches.map(b => {
                                const dLat = (b.lat - userLat) * Math.PI / 180;
                                const dLon = (b.lng - userLng) * Math.PI / 180;
                                const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(userLat * Math.PI / 180) * Math.cos(b.lat * Math.PI / 180) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
                                const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                                return { ...b, distance: R * c };
                            }).sort((a, b) => a.distance - b.distance);
                            
                            const nearest = sorted[0];
                            document.getElementById('dashboardNearestBranch').innerHTML = `
                                <h3 style="color:var(--text); margin-bottom:5px;">${nearest.name}</h3>
                                <p style="color:var(--sub); font-size:0.9rem; margin-bottom:15px;"><i class="fas fa-map-marker-alt"></i> ${nearest.address}</p>
                                <span class="badge" style="background:var(--p-light); color:var(--p); font-size:0.85rem; padding:8px 15px;"><i class="fas fa-location-arrow"></i> Cách bạn ${nearest.distance.toFixed(2)} km</span>
                            `;
                        });
                    }
                </script>

                <div>
                    <!-- SỰ KIỆN DÀNH CHO BẠN -->
                    <div class="card" style="border: 2px solid #10b981;">
                        <h3 style="color:#10b981;"><i class="fas fa-calendar-check"></i> Sự kiện dành cho bạn</h3>
                        <div style="display:flex; flex-direction:column; gap:10px; margin-top:1rem;">
                            <?php 
                            $mEvs = $db->query("SELECT * FROM events WHERE event_date >= NOW() ORDER BY event_date ASC LIMIT 2")->fetchAll();
                            foreach($mEvs as $me):
                                $isJoined = $db->prepare("SELECT id FROM event_participants WHERE event_id=? AND member_id=?");
                                $isJoined->execute([$me['id'], $_SESSION['member_id']]);
                            ?>
                            <div style="padding:10px; background:var(--bg); border-radius:10px; border:1px solid var(--border);">
                                <small style="color:var(--p); font-weight:800;"><?=date('d/m H:i', strtotime($me['event_date']))?></small>
                                <h4 style="margin:2px 0; font-size:0.9rem;"><?=$me['title']?></h4>
                                <?php if($isJoined->fetch()): ?>
                                    <span class="badge" style="background:#dcfce7; color:#166534; font-size:0.6rem; display:inline-block; margin-top:5px;"><i class="fas fa-check"></i> Đã đăng ký</span>
                                <?php elseif(!isGuest()): ?>
                                    <form method="POST"><input type="hidden" name="action" value="join_event"><input type="hidden" name="event_id" value="<?=$me['id']?>"><button class="btn" style="padding:2px 8px; font-size:0.7rem; background:#10b981; color:white; margin-top:5px;">Tham gia</button></form>
                                <?php else: ?>
                                    <small style="color:var(--sub); font-size:0.6rem;">Đăng nhập để tham gia</small>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <!-- SÁCH ĐANG MƯỢN (CÓ BẢN ĐIỆN TỬ) -->
                    <div class="card" style="background:var(--white); border:2px solid #8b5cf6;">
                        <h3 style="color:#8b5cf6;"><i class="fas fa-tablet-alt"></i> Thư viện số của bạn</h3>
                        <?php 
                        $digitals = getDB()->prepare("SELECT b.*, br.due_date FROM borrowings br JOIN books b ON br.book_id=b.id WHERE br.member_id = ? AND br.status='borrowed' AND br.notes LIKE '%Bản điện tử%'");
                        $digitals->execute([$_SESSION['member_id']]);
                        $dList = $digitals->fetchAll();
                        if(!$dList): ?><p style="font-size:0.8rem; color:var(--sub);">Bạn chưa mượn sách số nào.</p><?php endif;
                        foreach($dList as $d):
                        ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:1rem; padding-top:1rem; border-top:1px solid var(--border);">
                            <small style="font-weight:700;"><?=$d['title']?></small>
                            <button onclick="openReader('<?=htmlspecialchars($d['title'])?>')" class="btn" style="background:#8b5cf6; color:white; padding:4px 10px; font-size:0.75rem;">Đọc ngay</button>
                            <button onclick="openReviewModal(<?=$d['id']?>)" class="btn" style="background:var(--p-light); color:var(--p); padding:4px 10px; font-size:0.75rem;"><i class="fas fa-star"></i></button>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- SÁCH ĐÃ ĐỌC -->
                    <div class="card" style="margin-top:2rem; border-left:5px solid #10b981;">
                        <h3 style="color:#10b981;"><i class="fas fa-check-double"></i> Sách đã đọc</h3>
                        <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1rem;">Những cuốn sách bạn đã hoàn thành.</p>
                        <div style="display:flex; gap:15px; overflow-x:auto; padding-bottom:10px;">
                            <?php 
                            $readBooks = getDB()->prepare("SELECT b.*, MAX(br.return_date) as last_read FROM borrowings br JOIN books b ON br.book_id=b.id WHERE br.member_id = ? AND br.status = 'returned' GROUP BY b.id ORDER BY last_read DESC LIMIT 10");
                            $readBooks->execute([$_SESSION['member_id']]);
                            $rList = $readBooks->fetchAll();
                            if(!$rList): ?><p style="font-size:0.8rem; color:var(--sub);">Bạn chưa hoàn thành cuốn sách nào.</p><?php endif;
                            foreach($rList as $r):
                            ?>
                            <div style="min-width:120px; max-width:120px; background:var(--bg); border:1px solid var(--border); padding:10px; border-radius:10px; text-align:center;">
                                <?php if($r['cover_image']): ?><img src="<?=htmlspecialchars($r['cover_image'])?>" style="width:80px; height:110px; object-fit:cover; border-radius:5px; margin-bottom:10px;"><?php else: ?><div style="width:80px; height:110px; background:var(--border); border-radius:5px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center;"><i class="fas fa-book" style="color:var(--sub); font-size:2rem;"></i></div><?php endif; ?>
                                <h4 style="font-size:0.75rem; margin:0 0 5px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?=htmlspecialchars($r['title'])?>"><?=$r['title']?></h4>
                                <button onclick="openReviewModal(<?=$r['id']?>)" class="btn btn-s" style="background:var(--p-light); color:var(--p); padding:4px 8px; font-size:0.7rem; width:100%; justify-content:center;"><i class="fas fa-star"></i> Đánh giá</button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- TỦ SÁCH YÊU THÍCH (WISHLIST) -->
                    <div class="card" style="margin-top:2rem; border-left:5px solid #f43f5e;">
                        <h3 style="color:#f43f5e;"><i class="fas fa-heart"></i> Tủ sách yêu thích</h3>
                        <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1rem;">Những cuốn sách bạn đã lưu để mượn sau này.</p>
                        <div style="display:flex; gap:15px; overflow-x:auto; padding-bottom:10px;">
                            <?php 
                            $wishlist = getDB()->prepare("SELECT b.* FROM wishlist w JOIN books b ON w.book_id=b.id WHERE w.member_id = ? ORDER BY w.created_at DESC");
                            $wishlist->execute([$_SESSION['member_id']]);
                            $wList = $wishlist->fetchAll();
                            if(!$wList): ?><p style="font-size:0.8rem; color:var(--sub);">Bạn chưa lưu cuốn sách nào.</p><?php endif;
                            foreach($wList as $w):
                            ?>
                            <div style="min-width:120px; max-width:120px; background:var(--bg); border:1px solid var(--border); padding:10px; border-radius:10px; text-align:center;">
                                <?php if($w['cover_image']): ?><img src="<?=htmlspecialchars($w['cover_image'])?>" style="width:80px; height:110px; object-fit:cover; border-radius:5px; margin-bottom:10px;"><?php else: ?><div style="width:80px; height:110px; background:var(--border); border-radius:5px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center;"><i class="fas fa-book" style="color:var(--sub); font-size:2rem;"></i></div><?php endif; ?>
                                <h4 style="font-size:0.75rem; margin:0 0 5px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?=htmlspecialchars($w['title'])?>"><?=$w['title']?></h4>
                                <form method="POST">
                                    <input type="hidden" name="action" value="toggle_wishlist">
                                    <input type="hidden" name="book_id" value="<?=$w['id']?>">
                                    <button type="submit" class="btn btn-s" style="background:var(--danger-light); color:var(--danger); padding:4px 8px; font-size:0.7rem; width:100%; justify-content:center; margin-bottom:5px;"><i class="fas fa-trash"></i> Bỏ lưu</button>
                                </form>
                                <button onclick="location.href='?page=opac'" class="btn btn-s" style="background:var(--p); color:white; padding:4px 8px; font-size:0.7rem; width:100%; justify-content:center;"><i class="fas fa-book"></i> Xem sách</button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- LỊCH SỬ GIAO DỊCH -->
                    <div class="card" style="margin-top:2rem; border-left:5px solid #0ea5e9;">
                        <h3 style="color:#0ea5e9;"><i class="fas fa-wallet"></i> Lịch sử Giao dịch & Nạp tiền</h3>
                        <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1rem;">Theo dõi các khoản thanh toán, nạp thẻ và đóng phạt của bạn.</p>
                        <div style="overflow-x:auto;">
                            <table>
                                <thead><tr><th>Mã GD</th><th>Ngày giờ</th><th>Loại giao dịch</th><th>Chi tiết</th><th style="text-align:right;">Số tiền</th></tr></thead>
                                <tbody>
                                    <?php 
                                    $trans = getDB()->prepare("SELECT * FROM transactions WHERE member_id = ? ORDER BY created_at DESC LIMIT 10");
                                    $trans->execute([$_SESSION['member_id']]);
                                    $tList = $trans->fetchAll();
                                    if(!$tList): ?>
                                    <tr><td colspan="5" style="text-align:center; color:var(--sub); font-style:italic; padding:1.5rem;">Bạn chưa có giao dịch nào gần đây.</td></tr>
                                    <?php endif;
                                    foreach($tList as $t):
                                        $isAdd = in_array($t['type'], ['Nạp tiền', 'Hoàn cọc', 'Nạp VIP']);
                                        $color = $isAdd ? '#16a34a' : 'var(--danger)';
                                        $sign = $isAdd ? '+' : '-';
                                    ?>
                                    <tr>
                                        <td><strong>#TRX-<?=str_pad($t['id'], 5, '0', STR_PAD_LEFT)?></strong></td>
                                        <td><small><?=date('d/m/Y H:i', strtotime($t['created_at']))?></small></td>
                                        <td><span class="badge" style="background:var(--bg); color:var(--text); border:1px solid var(--border);"><?=$t['type']?></span></td>
                                        <td><small><?=$t['details']?></small></td>
                                        <td style="text-align:right; color:<?=$color?>; font-weight:bold;"><?=$sign?><?=number_format($t['amount'])?>đ</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- THẺ THƯ VIỆN ĐIỆN TỬ -->
                    <div class="card" id="digitalLibraryCard" style="background:linear-gradient(135deg, #1e293b, #334155); color:white; border:none; padding:1.5rem; position:relative; min-height:200px; margin-top:2rem; overflow:hidden;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; position:relative; z-index:2;">
                            <div>
                                <h3 style="color:#38bdf8; margin:0;"><i class="fas fa-id-card"></i> THẺ THƯ VIỆN</h3>
                                <p style="font-size:0.7rem; opacity:0.6; margin-bottom:1.5rem;">ELITE LIBRARY DIGITAL CARD</p>
                                <h2 style="font-size:1.2rem; margin:0;"><?= strtoupper($_SESSION['full_name']) ?></h2>
                                <p style="font-size:0.8rem; opacity:0.8;">Mã thẻ: LIB-<?= str_pad($_SESSION['member_id'], 5, '0', STR_PAD_LEFT) ?></p>
                                <span class="badge" style="background:#0ea5e9; color:white; font-size:0.65rem; margin-top:10px; display:inline-block;">HẠNG <?= $_SESSION['rank'] ?? 'Standard' ?></span>
                            </div>
                            <div style="text-align:right;">
                                <div style="background:white; padding:5px; border-radius:5px; display:inline-block; margin-bottom:10px;">
                                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=80x80&data=MEM-<?= $_SESSION['member_id'] ?>" style="width:70px; height:70px;" alt="QR" crossorigin="anonymous">
                                </div>
                                <br>
                                <button onclick="downloadLibraryCard()" class="btn" style="background:rgba(255,255,255,0.2); color:white; padding:4px 8px; font-size:0.7rem; border:none;" data-html2canvas-ignore><i class="fas fa-download"></i> Tải thẻ</button>
                            </div>
                        </div>
                        <div style="position:absolute; bottom:1rem; right:1rem; opacity:0.1; font-size:4rem; z-index:1;"><i class="fas fa-university"></i></div>
                    </div>

                    <!-- ĐỀ XUẤT NHẬP SÁCH -->
                    <div class="card">
                        <h3><i class="fas fa-paper-plane"></i> Đề xuất sách mới</h3>
                        <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1rem;">Hãy nói cho chúng tôi cuốn sách bạn mong muốn.</p>
                        <form method="POST">
                            <input type="hidden" name="action" value="request_book">
                            <input type="text" name="title" class="input" style="font-size:0.85rem;" placeholder="Tên sách bạn muốn mượn..." required>
                            <input type="text" name="author" class="input" style="font-size:0.85rem;" placeholder="Tên tác giả (nếu có)">
                            <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:5px;">Gửi đề xuất</button>
                        </form>
                    </div>
                </div>
                    </div>
                    <!-- BLIND DATE WITH A BOOK -->
                    <div class="card" style="border:2px dashed var(--p); background:var(--p-light);">
                        <h3><i class="fas fa-heart"></i> Blind Date with a Book</h3>
                        <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1rem;">Hãy chọn một cuốn sách dựa trên tâm trạng, chúng tôi sẽ giữ bí mật tên sách!</p>
                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:8px;">
                            <button onclick="blindDate('Happy')" class="btn" style="font-size:0.75rem; background:white; color:var(--text);">😊 Vui vẻ</button>
                            <button onclick="blindDate('Sad')" class="btn" style="font-size:0.75rem; background:white; color:var(--text);">😢 Cần an ủi</button>
                            <button onclick="blindDate('Motivation')" class="btn" style="font-size:0.75rem; background:white; color:var(--text);">🔥 Động lực</button>
                            <button onclick="blindDate('Chill')" class="btn" style="font-size:0.75rem; background:white; color:var(--text);">🍃 Thư giãn</button>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif($page == 'discovery'): ?>
            <div style="display:grid; grid-template-columns: 320px 1fr; gap:2rem; min-height: 700px;">
                <!-- CỘT TRÁI: TÌM KIẾM & DANH SÁCH -->
                <div class="card" style="margin-bottom:0; display:flex; flex-direction:column; padding:1.5rem; height: calc(100vh - 180px); position: sticky; top: 20px;">
                    <h3><i class="fas fa-search"></i> Tìm vị trí sách</h3>
                    <p style="font-size:0.8rem; color:var(--sub); margin-bottom:1.5rem;">Nhập tên sách để chúng tôi chỉ đường cho bạn.</p>
                    
                    <input type="text" id="mapSearch" class="input" placeholder="🔍 Gõ tên sách..." onkeyup="searchOnMap()" style="width:100%;">
                    
                    <div id="mapResultList" style="flex:1; overflow-y:auto; margin-top:1rem; border-top:1px solid var(--border); padding-top:1rem;">
                        <?php 
                        $allBooks = getDB()->query("SELECT title, shelf_location FROM books WHERE shelf_location IS NOT NULL AND shelf_location != ''")->fetchAll();
                        foreach($allBooks as $bk): ?>
                            <div class="nav-item" style="color:var(--text); padding:10px; margin:5px 0; cursor:pointer; background:var(--bg); border:1px solid transparent;" onclick="locateBook('<?=addslashes($bk['shelf_location'])?>', '<?=addslashes($bk['title'])?>')">
                                <small><strong><?=$bk['title']?></strong><br><i class="fas fa-map-marker-alt"></i> <?=$bk['shelf_location']?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- CỘT PHẢI: BẢN ĐỒ CHI TIẾT -->
                <div class="card" style="margin-bottom:0; padding:0; overflow:hidden; position:relative; background:#f8fafc; display:flex; flex-direction:column;">
                    <div style="padding:1.5rem 2rem; background:white; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; align-items:center;">
                        <div>
                            <h3 id="discoveryTitle">Sơ đồ tổng thể Thư viện</h3>
                            <p id="discoverySub" style="font-size:0.8rem; color:var(--sub); margin:0;">Chọn một kệ sách hoặc tìm kiếm để bắt đầu.</p>
                        </div>
                        <div style="display:flex; gap:15px;">
                            <div style="display:flex; align-items:center; gap:5px; font-size:0.75rem;"><span style="width:12px; height:12px; background:var(--p); border-radius:2px;"></span> Đích đến</div>
                            <div style="display:flex; align-items:center; gap:5px; font-size:0.75rem;"><span style="width:12px; height:12px; background:#f59e0b; border-radius:2px;"></span> Dịch vụ</div>
                        </div>
                    </div>

                    <div style="flex:1; padding:3rem; display:flex; align-items:center; justify-content:center;">
                         <!-- Library Layout Container (Trang độc lập) -->
                        <div style="position:relative; background:white; border:2px solid var(--border); border-radius:2rem; width:100%; max-width:800px; height:650px; box-shadow: 0 20px 50px rgba(0,0,0,0.05); padding:2rem;">
                            
                            <!-- Lối vào -->
                            <div style="position:absolute; bottom:0; left:50%; transform:translateX(-50%); background:#64748b; color:white; padding:12px 40px; border-radius:15px 15px 0 0; font-weight:800; font-size:0.9rem; letter-spacing:1px;">
                                <i class="fas fa-door-open"></i> LỐI VÀO CHÍNH
                            </div>

                            <!-- Quầy Mượn Trả -->
                            <div id="disc-counter" style="position:absolute; bottom:100px; left:50%; transform:translateX(-50%); width:240px; height:100px; background:#fef3c7; border:4px solid #f59e0b; border-radius:20px; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; transition:0.5s; box-shadow:0 10px 20px rgba(245,158,11,0.1);">
                                <i class="fas fa-concierge-bell" style="color:#f59e0b; font-size:2rem; margin-bottom:5px;"></i>
                                <span style="font-weight:900; font-size:0.9rem; color:#92400e;">QUẦY MƯỢN TRẢ</span>
                                <small style="color:#b45309; font-size:0.7rem;">(Hỗ trợ tìm kiếm & Đăng ký)</small>
                            </div>

                            <!-- Hệ thống kệ sách sắp xếp lại -->
                            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:80px; padding:130px 60px 20px;">
                                <div style="display:flex; flex-direction:column; gap:20px;">
                                    <?php 
                                        // Heatmap logic giả lập dựa trên lượt mượn thực tế
                                        function getShelfHeat($shelfId, $db) {
                                            $count = $db->query("SELECT COUNT(*) FROM books b JOIN borrowings br ON b.id=br.book_id WHERE b.shelf_location LIKE '%$shelfId%'")->fetchColumn();
                                            if($count > 10) return 'rgba(239, 68, 68, 0.2)'; // Hot
                                            if($count > 5) return 'rgba(245, 158, 11, 0.15)'; // Warm
                                            return 'transparent';
                                        }
                                    ?>
                                    <div class="disc-shelf" id="disc-A1" style="height:100px; background:<?=getShelfHeat('A1', $db)?>; border:2px solid #cbd5e1; border-radius:12px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-weight:800; transition:0.4s; cursor:pointer;" onclick="locateBook('A1', 'Khu vực sách Văn học')">
                                        <span style="font-size:1.2rem; opacity:0.2;">A1</span><br><small>VĂN HỌC</small>
                                        <?php if(getShelfHeat('A1', $db) !== 'transparent'): ?><small style="color:var(--danger); font-size:0.6rem;"><i class="fas fa-fire"></i> HOT</small><?php endif; ?>
                                    </div>
                                    <div class="disc-shelf" id="disc-A2" style="height:100px; background:<?=getShelfHeat('A2', $db)?>; border:2px solid #cbd5e1; border-radius:12px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-weight:800; transition:0.4s; cursor:pointer;" onclick="locateBook('A2', 'Khu vực sách Kinh tế')">
                                        <span style="font-size:1.2rem; opacity:0.2;">A2</span><br><small>KINH TẾ</small>
                                    </div>
                                </div>
                                
                                <div style="display:flex; flex-direction:column; gap:20px;">
                                    <div class="disc-shelf" id="disc-B1" style="height:100px; background:<?=getShelfHeat('B1', $db)?>; border:2px solid #cbd5e1; border-radius:12px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-weight:800; transition:0.4s; cursor:pointer;" onclick="locateBook('B1', 'Khu vực sách Kỹ thuật')">
                                        <span style="font-size:1.2rem; opacity:0.2;">B1</span><br><small>KỸ THUẬT</small>
                                    </div>
                                    <div class="disc-shelf" id="disc-B2" style="height:100px; background:<?=getShelfHeat('B2', $db)?>; border:2px solid #cbd5e1; border-radius:12px; display:flex; flex-direction:column; align-items:center; justify-content:center; font-weight:800; transition:0.4s; cursor:pointer;" onclick="locateBook('B2', 'Khu vực sách Khoa học')">
                                        <span style="font-size:1.2rem; opacity:0.2;">B2</span><br><small>KHOA HỌC</small>
                                    </div>
                                </div>
                            </div>

                            <!-- Khu vực đọc sách dời ra giữa phía trên -->
                            <div style="position:absolute; top:20px; left:50%; transform:translateX(-50%); width:300px; height:80px; background:#dcfce7; border:2px dashed #22c55e; border-radius:1rem; display:flex; align-items:center; justify-content:center; text-align:center; color:#166534; font-size:0.8rem; font-weight:800;">
                                <i class="fas fa-couch" style="margin-right:10px;"></i> KHU VỰC ĐỌC SÁCH TẠI CHỖ
                            </div>
                            
                            <div style="position:absolute; top:20px; right:20px; width:120px; height:120px; background:var(--p-light); border:2px solid var(--p); border-radius:1.5rem; display:flex; flex-direction:column; align-items:center; justify-content:center; text-align:center; color:var(--p); font-size:0.75rem; font-weight:900;">
                                <i class="fas fa-boxes" style="font-size:2rem; margin-bottom:8px;"></i>TỦ LOCKER
                            </div>

                            <!-- Mô phỏng định vị thực tế -->
                            <div id="user-pos" style="position:absolute; bottom:40px; left:50%; width:20px; height:20px; background:#3b82f6; border:4px solid white; border-radius:50%; box-shadow: 0 0 20px #3b82f6; transform:translateX(-50%); display:flex; align-items:center; justify-content:center; z-index:100;">
                                <div style="width:100%; height:100%; background:#3b82f6; border-radius:50%; animate: pulse 2s infinite;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <script>
                function searchOnMap() {
                    let val = document.getElementById('mapSearch').value.toLowerCase();
                    let items = document.querySelectorAll('#mapResultList .nav-item');
                    items.forEach(i => {
                        i.style.display = i.innerText.toLowerCase().includes(val) ? 'block' : 'none';
                    });
                }

                function locateBook(shelf, title) {
                    document.getElementById('discoveryTitle').innerText = title;
                    document.getElementById('discoverySub').innerText = 'Vị trí: ' + shelf;
                    
                    // Reset all
                    document.querySelectorAll('.disc-shelf').forEach(s => {
                        s.style.background = '#f1f5f9';
                        s.style.borderColor = '#cbd5e1';
                        s.style.color = 'inherit';
                        s.style.transform = 'scale(1)';
                        s.style.boxShadow = 'none';
                    });
                    document.getElementById('disc-counter').style.transform = 'translateX(-50%) scale(1)';
                    document.getElementById('disc-counter').style.boxShadow = 'none';

                    // Highlight logic
                    let found = false;
                    if(shelf.includes('A1')) { highlightShelf('disc-A1'); found = true; }
                    if(shelf.includes('A2')) { highlightShelf('disc-A2'); found = true; }
                    if(shelf.includes('B1')) { highlightShelf('disc-B1'); found = true; }
                    
                    if(!found) {
                        document.getElementById('disc-counter').style.transform = 'translateX(-50%) scale(1.1)';
                        document.getElementById('disc-counter').style.boxShadow = '0 0 30px #f59e0b';
                        document.getElementById('discoverySub').innerText += ' (Hãy đến quầy mượn để được trợ giúp)';
                    }
                }

                function highlightShelf(id) {
                    let el = document.getElementById(id);
                    el.style.background = 'var(--p)';
                    el.style.borderColor = 'var(--p)';
                    el.style.color = 'white';
                    el.style.transform = 'scale(1.05)';
                    el.style.boxShadow = '0 15px 35px var(--p-light)';
                }
            </script>

            <!-- TÍNH NĂNG TÌM CHI NHÁNH GẦN NHẤT -->
            <div class="card" style="margin-top:2rem; border:1px dashed var(--p);">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                    <h3><i class="fas fa-location-arrow"></i> Tìm chi nhánh gần bạn nhất</h3>
                    <button onclick="findNearestBranch()" class="btn btn-p" style="padding:0.5rem 1rem; font-size:0.8rem;"><i class="fas fa-crosshairs"></i> Lấy vị trí hiện tại</button>
                </div>
                <div id="branchList" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap:1rem;">
                    <p style="color:var(--sub); font-size:0.85rem; grid-column: 1/-1;">Nhấn nút để tìm các cơ sở của Elite Library xung quanh bạn.</p>
                </div>
            </div>

            <script>
                const branches = [
                    { name: "Elite Central (CS1)", lat: 21.0285, lng: 105.8542, address: "Hoàn Kiếm, Hà Nội" },
                    { name: "Elite West (CS2)", lat: 21.0333, lng: 105.7833, address: "Cầu Giấy, Hà Nội" },
                    { name: "Elite South (CS3)", lat: 20.9833, lng: 105.8500, address: "Hoàng Mai, Hà Nội" },
                    { name: "Elite East (CS4)", lat: 21.0333, lng: 105.8833, address: "Long Biên, Hà Nội" },
                    { name: "Elite HCM (CS5)", lat: 10.7769, lng: 106.7009, address: "Quận 1, TP. HCM" }
                ];

                function haversine(lat1, lon1, lat2, lon2) {
                    const R = 6371; // km
                    const dLat = (lat2 - lat1) * Math.PI / 180;
                    const dLon = (lon2 - lon1) * Math.PI / 180;
                    const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                              Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                              Math.sin(dLon / 2) * Math.sin(dLon / 2);
                    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
                    return R * c;
                }

                function findNearestBranch() {
                    if (!navigator.geolocation) {
                        alert("Trình duyệt không hỗ trợ định vị!"); return;
                    }
                    navigator.geolocation.getCurrentPosition(position => {
                        const userLat = position.coords.latitude;
                        const userLng = position.coords.longitude;
                        const sorted = branches.map(b => ({
                            ...b,
                            distance: haversine(userLat, userLng, b.lat, b.lng)
                        })).sort((a, b) => a.distance - b.distance);

                        const list = document.getElementById('branchList');
                        list.innerHTML = '';
                        sorted.forEach(b => {
                            const card = document.createElement('div');
                            card.className = "branch-card";
                            card.style = "background:var(--bg); border:1px solid var(--border); padding:1rem; border-radius:1rem; transition:0.3s;";
                            card.innerHTML = `
                                <h4 style="margin:0 0 5px 0;">${b.name}</h4>
                                <p style="font-size:0.75rem; color:var(--sub); margin-bottom:10px;"><i class="fas fa-map-marker-alt"></i> ${b.address}</p>
                                <div style="display:flex; justify-content:space-between; align-items:center;">
                                    <span class="badge" style="background:var(--p-light); color:var(--p); border:none;">Cách ${b.distance.toFixed(2)} km</span>
                                    <button class="btn" style="padding:2px 8px; font-size:0.7rem; background:var(--border); color:var(--text);">Chỉ đường</button>
                                </div>
                            `;
                            list.appendChild(card);
                        });
                    });
                }
            </script>

            <style>
                .branch-card:hover { border-color: var(--p); transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0,0,0,0.05); }
            </style>
            
            <style>
                @keyframes pulse {
                    0% { transform: scale(1); opacity: 1; }
                    100% { transform: scale(3); opacity: 0; }
                }
            </style>
            <script>
                window.onload = function() {
                    const urlParams = new URLSearchParams(window.location.search);
                    const shelf = urlParams.get('shelf');
                    const title = urlParams.get('title');
                    if (shelf) {
                        setTimeout(() => locateBook(shelf, title || 'Sách bạn chọn'), 500);
                    }
                };
            </script>

        <?php elseif($page == 'opac'): ?>
            <div style="margin-bottom: 2rem;">
                <h2 style="margin-bottom:0.5rem;"><i class="fas fa-search"></i> Tra cứu sách (OPAC)</h2>
                <p style="color:var(--sub);">Tìm kiếm và đặt sách trực tuyến từ thư viện.</p>
                <form method="GET" style="margin-top:1.5rem; display:flex; flex-wrap:wrap; gap:10px; background:var(--white); padding:1rem; border-radius:1rem; border:1px solid var(--border);">
                    <input type="hidden" name="page" value="opac">
                    
                    <div style="flex:1; min-width:250px; display:flex; align-items:center; background:var(--bg); border-radius:0.75rem; padding:0 15px;">
                        <i class="fas fa-search" style="color:var(--sub);"></i>
                        <input type="text" name="q" placeholder="Gõ tên sách, tác giả hoặc ISBN..." value="<?=htmlspecialchars($_GET['q']??'')?>" style="border:none; background:transparent; padding:12px; width:100%; outline:none; color:var(--text);">
                    </div>
                    
                    <select name="cat" style="padding:10px 15px; border-radius:0.75rem; border:1px solid var(--border); background:var(--bg); outline:none; color:var(--text);">
                        <option value="0">Tất cả thể loại</option>
                        <?php foreach(getDB()->query("SELECT * FROM categories")->fetchAll() as $c): ?>
                            <option value="<?=$c['id']?>" <?=(isset($_GET['cat']) && $_GET['cat']==$c['id'])?'selected':''?>><?=$c['name']?></option>
                        <?php endforeach; ?>
                    </select>
                    
                    <label style="display:flex; align-items:center; gap:8px; background:var(--bg); padding:10px 15px; border-radius:0.75rem; border:1px solid var(--border); cursor:pointer;">
                        <input type="checkbox" name="avail" value="1" <?=(isset($_GET['avail']) && $_GET['avail']==1)?'checked':''?>>
                        <span style="font-size:0.85rem; font-weight:600; color:var(--text);">Chỉ hiển thị sách CÒN SẴN</span>
                    </label>
                    
                    <button type="submit" class="btn btn-p" style="padding:10px 20px;"><i class="fas fa-filter"></i> Lọc kết quả</button>
                </form>
            </div>
            
            <?php if(empty($_GET['q'])): ?>
            <!-- GỢI Ý SÁCH NỔI BẬT TRÊN OPAC -->
            <div class="card" style="margin-bottom:2rem; border-left:5px solid #ec4899;">
                <h3 style="color:#ec4899;"><i class="fas fa-fire"></i> Gợi ý sách nổi bật</h3>
                <div style="display:flex; gap:15px; overflow-x:auto; padding:10px 0;">
                    <?php 
                    $recs = getDB()->query("SELECT b.*, c.name as cat FROM books b JOIN categories c ON b.category_id=c.id ORDER BY RAND() LIMIT 6")->fetchAll();
                    foreach($recs as $r):
                    ?>
                    <div style="min-width:160px; max-width:160px; background:var(--bg); border:1px solid var(--border); padding:10px; border-radius:10px; text-align:center;">
                        <?php if($r['cover_image']): ?><img src="<?=htmlspecialchars($r['cover_image'])?>" style="width:100px; height:140px; object-fit:cover; border-radius:5px; margin-bottom:10px;"><?php else: ?><div style="width:100px; height:140px; background:var(--border); border-radius:5px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center;"><i class="fas fa-book" style="color:var(--sub); font-size:2rem;"></i></div><?php endif; ?>
                        <h4 style="font-size:0.85rem; margin:0 0 5px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?=htmlspecialchars($r['title'])?>"><?=$r['title']?></h4>
                        <small style="color:var(--p); font-weight:700; display:block; margin-bottom:10px;"><?=$r['cat']?></small>
                        <button onclick="document.querySelector('input[name=\'q\']').value='<?=htmlspecialchars(addslashes($r['title']))?>'; document.querySelector('form[method=\'GET\']').submit();" class="btn btn-s" style="background:var(--p-light); color:var(--p); padding:4px 8px; font-size:0.75rem; width:100%; justify-content:center;">Xem chi tiết</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap:1.5rem;">
                <?php 
                $q = isset($_GET['q']) ? sanitize($_GET['q']) : '';
                $cat = isset($_GET['cat']) ? (int)$_GET['cat'] : 0;
                $avail = isset($_GET['avail']) ? (int)$_GET['avail'] : 0;
                
                $whereParams = [];
                if ($q) $whereParams[] = "(b.title LIKE '%$q%' OR b.author LIKE '%$q%' OR b.isbn LIKE '%$q%')";
                if ($cat > 0) $whereParams[] = "b.category_id = $cat";
                $whereStr = count($whereParams) > 0 ? implode(" AND ", $whereParams) : "1=1";
                
                $havingClause = $avail ? "HAVING avail > 0" : "";
                
                $countSql = "SELECT COUNT(*) FROM (SELECT b.id, (b.quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = b.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = b.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) as avail FROM books b WHERE $whereStr $havingClause) as sub";
                $totalBooks = getDB()->query($countSql)->fetchColumn();
                
                $limit = 12; // Hiển thị 12 cuốn/trang
                $p = isset($_GET['p']) ? (int)$_GET['p'] : 1;
                $totalPages = ceil($totalBooks / $limit) ?: 1;
                if($p < 1) $p = 1; if($p > $totalPages) $p = $totalPages;
                $offset = ($p - 1) * $limit;
                
                $books = getDB()->query("SELECT b.*, c.name as cat, (b.quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = b.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = b.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) as avail, (SELECT COUNT(*) FROM borrowings WHERE book_id = b.id) as borrow_count, (SELECT AVG(rating) FROM book_reviews WHERE book_id = b.id) as avg_rating, (SELECT COUNT(*) FROM book_reviews WHERE book_id = b.id) as review_count FROM books b JOIN categories c ON b.category_id = c.id WHERE $whereStr $havingClause LIMIT $limit OFFSET $offset")->fetchAll();
                foreach($books as $b): 
                ?>
                <div class="card" style="margin-bottom:0; display:flex; flex-direction:column; justify-content:space-between; position:relative;">
                    <?php if($b['avail'] <= 0): ?>
                        <div style="position:absolute; top:1rem; right:1rem; z-index:10;"><span class="badge" style="background:var(--danger); color:white;">Hết sách</span></div>
                    <?php endif; ?>
                    
                    <div style="width:100%; height:220px; background:var(--bg); border-radius:1rem; margin-bottom:1rem; overflow:hidden; display:flex; align-items:center; justify-content:center; border:1px solid var(--border);">
                        <?php if(!empty($b['cover_image'])): ?>
                            <img src="<?=htmlspecialchars($b['cover_image'])?>" style="width:100%; height:100%; object-fit:cover;" alt="Cover">
                        <?php else: ?>
                            <i class="fas fa-book-open" style="font-size:4rem; color:var(--sub); opacity:0.3;"></i>
                        <?php endif; ?>
                    </div>

                    <div>
                        <small style="color:var(--p); font-weight:800; text-transform:uppercase;"><?=$b['cat']?></small>
                        <h3 style="margin-top:0.5rem; font-size:1.1rem;"><?=$b['title']?></h3>
                        <p style="color:var(--sub); font-size:0.9rem;">Tác giả: <?=$b['author']?></p>
                            <p style="font-size:0.8rem; margin-top:5px; color:var(--text);"><i class="fas fa-chart-line" style="color:var(--p);"></i> Lượt mượn: <strong><?=$b['borrow_count']?></strong> lượt</p>
                            <p style="font-size:0.8rem; margin-top:5px; color:var(--text);"><i class="fas fa-star" style="color:#f59e0b;"></i> Đánh giá: <strong><?= $b['avg_rating'] ? number_format($b['avg_rating'], 1) . ' / 5' : 'Chưa có' ?></strong></p>
                            <p style="font-size:0.8rem; margin-top:5px; color:var(--text);"><i class="fas fa-comment-dots" style="color:var(--p);"></i> Nhận xét: <strong><?=$b['review_count']?></strong> lượt</p>
                        <p style="font-size:0.8rem; margin-top:5px; color:var(--p); font-weight:600;"><i class="fas fa-map-marker-alt"></i> Vị trí: <?=$b['shelf_location'] ?: 'Chưa cập nhật'?> <a href="?page=discovery&shelf=<?=urlencode($b['shelf_location'])?>&title=<?=urlencode($b['title'])?>" class="btn" style="padding:2px 5px; font-size:10px; background:white; border:1px solid var(--p); margin-left:5px; text-decoration:none;">Xem trên bản đồ</a></p>
                    </div>
                    <div style="margin-top:1.5rem; display:flex; flex-direction:column; gap:10px;">
                        <span style="font-weight:700; color:var(--text);"><?=$b['avail']?> cuốn sẵn có</span>
                        
                        <?php if(isset($_SESSION['role']) && $_SESSION['role'] === 'member'): ?>
                            <?php 
                                $wCheck = getDB()->prepare("SELECT id FROM wishlist WHERE member_id = ? AND book_id = ?");
                                $wCheck->execute([$_SESSION['member_id'], $b['id']]);
                                $inWishlist = (bool)$wCheck->fetch();
                            ?>
                            <form method="POST">
                                <input type="hidden" name="action" value="toggle_wishlist">
                                <input type="hidden" name="book_id" value="<?=$b['id']?>">
                                <button type="submit" class="btn" style="width:100%; justify-content:center; background:<?= $inWishlist ? 'var(--p-light)' : 'var(--bg)' ?>; color:var(--p); border:1px solid var(--p);"><i class="<?= $inWishlist ? 'fas' : 'far' ?> fa-heart"></i> <?= $inWishlist ? 'Đã lưu Yêu thích' : 'Lưu vào Yêu thích' ?></button>
                            </form>
                        <?php endif; ?>

                        <?php if($b['is_digital'] && !isGuest()): ?>
                            <form method="POST" style="display:inline;">
                                <input type="hidden" name="action" value="borrow_digital">
                                <input type="hidden" name="book_id" value="<?=$b['id']?>">
                                <button type="submit" class="btn" style="width:100%; background:#8b5cf6; color:white;"><i class="fas fa-tablet-alt"></i> Mượn bản điện tử</button>
                            </form>
                        <?php endif; ?>
                        
                        <?php if(!isGuest()): ?>
                            <?php if($b['avail'] > 0): ?>
                                <button onclick="openBorrowRequest(<?=$b['id']?>, '<?=htmlspecialchars(addslashes($b['title']))?>', <?=$b['avail']?>)" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-shopping-cart"></i> Mượn online</button>
                            <?php else: ?>
                                <form method="POST">
                                    <input type="hidden" name="action" value="reserve_book">
                                    <input type="hidden" name="book_id" value="<?=$b['id']?>">
                                    <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-bookmark"></i> Đặt sách trước</button>
                                </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <button onclick="location.href='?page=login'" class="btn" style="background:var(--bg); border:1px solid var(--p); color:var(--p); width:100%; justify-content:center;"><i class="fas fa-id-card"></i> Đăng nhập để mượn</button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if($totalPages > 1): $queryStr = "q=".urlencode($q)."&cat=$cat&avail=$avail"; ?>
            <div style="display:flex; justify-content:center; gap:10px; margin-top:3rem;">
                <?php if($p > 1): ?>
                    <a href="?page=opac&<?=$queryStr?>&p=<?=$p-1?>" class="btn" style="background:var(--white); border:1px solid var(--border); color:var(--text); text-decoration:none;"><i class="fas fa-chevron-left"></i> Trước</a>
                <?php endif; ?>
                
                <div style="display:flex; gap:5px;">
                    <?php for($i=1; $i<=$totalPages; $i++): ?>
                        <a href="?page=opac&<?=$queryStr?>&p=<?=$i?>" class="btn" style="background:<?=$i==$p?'var(--p)':'var(--white)'?>; color:<?=$i==$p?'white':'var(--text)'?>; border:1px solid <?=$i==$p?'var(--p)':'var(--border)'?>; text-decoration:none; padding: 0.5rem 1rem;"><?=$i?></a>
                    <?php endfor; ?>
                </div>
                
                <?php if($p < $totalPages): ?>
                    <a href="?page=opac&<?=$queryStr?>&p=<?=$p+1?>" class="btn" style="background:var(--white); border:1px solid var(--border); color:var(--text); text-decoration:none;">Sau <i class="fas fa-chevron-right"></i></a>
                <?php endif; ?>
            </div>
            <?php endif; ?>

        <?php elseif($page == 'my_borrowings' && $_SESSION['role'] === 'member'): 
            $mInfo = getDB()->prepare("SELECT * FROM members WHERE id = ?");
            $mInfo->execute([$_SESSION['member_id']]);
            $memberData = $mInfo->fetch();
        ?>
            <!-- TÀI KHOẢN CỦA TÔI -->
            <div class="card" style="background:linear-gradient(135deg, #1e293b, #334155); color:white; border:none; padding:2rem; margin-bottom:2rem; display:flex; justify-content:space-between; align-items:center;">
                <div>
                    <h2 style="margin:0 0 10px 0;"><i class="fas fa-user-circle"></i> <?=$memberData['full_name']?></h2>
                    <p style="margin:0; opacity:0.8;"><i class="fas fa-id-card"></i> Mã thẻ: <strong><?=$memberData['member_code']?></strong></p>
                    <div style="margin-top:15px; display:flex; gap:10px;">
                        <span class="badge" style="background:<?=$memberData['rank']=='VIP'?'#f59e0b':'#3b82f6'?>; color:white; font-size:0.8rem; padding:5px 10px;"><i class="fas <?=$memberData['rank']=='VIP'?'fa-crown':'fa-user'?>"></i> Hạng: <?=$memberData['rank']?></span>
                        <span class="badge" style="background:rgba(255,255,255,0.2); color:white; font-size:0.8rem; padding:5px 10px;"><i class="fas fa-calendar-alt"></i> Hạn thẻ: <?=date('d/m/Y', strtotime($memberData['expiry_date']))?></span>
                    </div>
                    <div style="margin-top: 15px; font-size: 0.85rem; color: rgba(255,255,255,0.8);">
                        <strong>Quyền lợi:</strong> Mượn tối đa <?=$memberData['rank']=='VIP'?15:5?> sách | Thời hạn: <?=$memberData['rank']=='VIP'?30:14?> ngày | Gia hạn: <?=$memberData['rank']=='VIP'?'3 lần (14 ngày/lần)':'2 lần (7 ngày/lần)'?> | Đặt trước: <?=$memberData['rank']=='VIP'?10:3?> sách
                    </div>
                </div>
                <div style="text-align:right;">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=MEM-<?=$memberData['id']?>" style="border-radius:10px; border:3px solid white;">
                </div>
            </div>
            
            <!-- NÂNG CẤP VIP BẰNG QR (Chỉ hiện cho hạng Standard) -->
            <?php if($memberData['rank'] === 'Standard'): 
                $vipFee = (int)($settings['vip_upgrade_fee'] ?? 150000);
                $qrVipContent = "NAP VIP " . $memberData['member_code'];
            ?>
            <div class="card" style="background: linear-gradient(to right, #fef3c7, #fde68a); border: 2px dashed #f59e0b; display:flex; gap:25px; align-items:center; margin-bottom:2rem; padding: 2rem;">
                <img src="qr.jpg" style="width:220px; height:auto; border-radius:12px; box-shadow:0 15px 25px rgba(245,158,11,0.3); border:4px solid white;">
                <div>
                    <h3 style="color:#b45309; margin-bottom:5px;"><i class="fas fa-gem"></i> Nâng cấp Đặc quyền VIP</h3>
                    <p style="color:#92400e; font-size:0.9rem; margin-bottom:10px;">Quét mã QR bên cạnh bằng App Ngân hàng để thanh toán <strong><?=number_format($vipFee)?>đ</strong>. Tài khoản sẽ tự động lên VIP trong vòng 5 phút!</p>
                    <span style="background:white; color:#b45309; padding:4px 10px; border-radius:5px; font-weight:700; font-size:0.8rem; font-family:monospace;">Nội dung CK: <?=$qrVipContent?></span>
                </div>
            </div>
            <?php endif; ?>

            <!-- NỘI QUY THƯ VIỆN CHI TIẾT -->
            <div class="card" style="margin-bottom:2rem; border-left:5px solid var(--p);">
                <h3 style="color:var(--p);"><i class="fas fa-scroll"></i> Nội quy & Quy định Thư viện</h3>
                <div style="font-size:0.9rem; line-height:1.6; color:var(--text); white-space:pre-wrap; margin-top:1rem; background:var(--bg); padding:1rem; border-radius:1rem; border:1px dashed var(--border);"><?=htmlspecialchars(LIB_RULES)?></div>
            </div>

            <!-- GỢI Ý SÁCH NỔI BẬT -->
            <div class="card" style="margin-bottom:2rem; border-left:5px solid #ec4899;">
                <h3 style="color:#ec4899;"><i class="fas fa-fire"></i> Gợi ý sách nổi bật cho bạn</h3>
                <div style="display:flex; gap:15px; overflow-x:auto; padding:10px 0;">
                    <?php 
                    $recs = getDB()->prepare("SELECT * FROM books WHERE id NOT IN (SELECT book_id FROM borrowings WHERE member_id = ?) ORDER BY RAND() LIMIT 4");
                    $recs->execute([$_SESSION['member_id']]);
                    foreach($recs->fetchAll() as $r):
                    ?>
                    <div style="min-width:150px; background:var(--bg); border:1px solid var(--border); padding:10px; border-radius:10px; text-align:center;">
                        <?php if($r['cover_image']): ?><img src="<?=htmlspecialchars($r['cover_image'])?>" style="width:100px; height:140px; object-fit:cover; border-radius:5px; margin-bottom:10px;"><?php else: ?><div style="width:100px; height:140px; background:var(--border); border-radius:5px; margin:0 auto 10px; display:flex; align-items:center; justify-content:center;"><i class="fas fa-book" style="color:var(--sub); font-size:2rem;"></i></div><?php endif; ?>
                        <h4 style="font-size:0.8rem; margin:0 0 5px 0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?=htmlspecialchars($r['title'])?>"><?=$r['title']?></h4>
                        <button onclick="location.href='?page=opac'" class="btn btn-s" style="background:var(--p-light); color:var(--p); padding:2px 8px; font-size:0.7rem;">Mượn ngay</button>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="card">
                <h3><i class="fas fa-book-reader"></i> Lịch sử & Theo dõi mượn sách</h3>
                <p style="color:var(--sub); font-size:0.9rem; margin-bottom:2rem;">Danh sách các cuốn sách bạn đang mượn và lịch sử trả sách.</p>
                
                <table id="dataTable">
                    <thead><tr><th>Sách</th><th>Ngày mượn</th><th>Hạn trả</th><th>Gia hạn</th><th>Trạng thái</th><th style="text-align:right;">Lệnh</th></tr></thead>
                    <tbody>
                        <?php 
                        $maxRenew = ($memberData['rank'] == 'VIP') ? 3 : 2;
                        $stmt = getDB()->prepare("SELECT b.*, bk.title FROM borrowings b JOIN books bk ON b.book_id = bk.id WHERE b.member_id = ? ORDER BY b.borrow_date DESC");
                        $stmt->execute([$_SESSION['member_id']]);
                        foreach($stmt->fetchAll() as $b): 
                            $isOverdue = (strtotime($b['due_date']) < time() && $b['status'] == 'borrowed');
                            $currentFee = 0;
                            if($b['status'] == 'borrowed') {
                                $due = new DateTime($b['due_date']);
                                $now = new DateTime();
                                if($now > $due) {
                                    $days = $due->diff($now)->days;
                                    if($days >= 1) $currentFee = $days * FINE_RATE;
                                }
                            } else {
                                $currentFee = $b['fine_amount'] ?? 0;
                            }
                        ?>
                        <tr style="<?= $isOverdue ? 'background:var(--danger-light);' : '' ?>">
                            <td>
                                <strong><?=$b['title']?></strong><br>
                                <small>SL: <?=$b['quantity']?></small>
                                <?php if($b['deposit'] > 0): ?><br><small style="color:var(--sub);"><i class="fas fa-shield-alt"></i> Cọc: <?=number_format($b['deposit'])?>đ</small><?php endif; ?>
                                <?php if($currentFee > 0): ?><br><small style="color:var(--danger); font-weight:700;"><i class="fas fa-exclamation-circle"></i> Phạt: <?=number_format($currentFee)?>đ</small><?php endif; ?>
                            </td>
                            <td><?=date('d/m/Y', strtotime($b['borrow_date']))?></td>
                            <td>
                                <?=date('d/m/Y', strtotime($b['due_date']))?><br>
                                <?php 
                                if($b['status'] == 'borrowed') {
                                    $daysLeft = ceil((strtotime($b['due_date']) - time()) / 86400);
                                    if($daysLeft > 0) echo '<small style="color:#166534; font-weight:700;">Còn ' . $daysLeft . ' ngày</small>';
                                    elseif($daysLeft == 0) echo '<small style="color:#b45309; font-weight:700;">Hết hạn hôm nay</small>';
                                    else echo '<small style="color:var(--danger); font-weight:700;">Trễ ' . abs($daysLeft) . ' ngày</small>';
                                }
                                ?>
                            </td>
                            <td><?=$b['renewal_count'] ?? 0?> / <?=$maxRenew?></td>
                            <td>
                                <?php if($b['status'] == 'returned'): ?><span class="badge" style="background:#dcfce7; color:#166534;">Đã trả</span>
                                <?php elseif($b['status'] == 'lost'): ?><span class="badge" style="background:var(--danger); color:white;">Mất sách</span>
                                <?php else: ?><span class="badge" style="background:<?= $isOverdue ? 'var(--danger)' : 'var(--p)' ?>; color:white;"><?=$isOverdue?'Quá hạn':'Đang mượn'?></span><?php endif; ?>
                            </td>
                            <td style="text-align:right;">
                                <?php if($b['status'] == 'borrowed'): ?>
                                    <?php if(($b['renewal_count'] ?? 0) < $maxRenew): ?>
                                    <form method="POST" style="display:inline; margin-right:5px;">
                                        <input type="hidden" name="action" value="renew_book">
                                        <input type="hidden" name="id" value="<?=$b['id']?>">
                                        <button type="submit" class="btn btn-s" style="background:var(--p-light); color:var(--p); padding:0.4rem 0.8rem; font-size:0.75rem;"><i class="fas fa-sync"></i> Gia hạn</button>
                                    </form>
                                    <?php endif; ?>
                                    <button class="btn btn-s" onclick="openReportModal(<?=$b['id']?>, '<?=htmlspecialchars(addslashes($b['title']))?>')" style="background:var(--danger-light); color:var(--danger); padding:0.4rem 0.8rem; font-size:0.75rem;" title="Báo cáo hỏng/mất"><i class="fas fa-exclamation-triangle"></i> Báo cáo</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <div class="card" style="margin-top:2rem;">
                <h3><i class="fas fa-shopping-cart"></i> Yêu cầu mượn Online</h3>
                <table>
                    <thead><tr><th>Sách</th><th>SL</th><th>Giao nhận</th><th>Địa chỉ / Code</th><th>Tiền cọc + Ship</th><th>Trạng thái</th><th style="text-align:right;">Thanh toán</th></tr></thead>
                    <tbody>
                        <?php 
                        $stmt = getDB()->prepare("SELECT r.*, bk.title FROM borrow_requests r JOIN books bk ON r.book_id = bk.id WHERE r.member_id = ? ORDER BY r.created_at DESC");
                        $stmt->execute([$_SESSION['member_id']]);
                        foreach($stmt->fetchAll() as $r): 
                        ?>
                        <tr>
                            <td><strong><?=$r['title']?></strong></td>
                            <td><strong><?=$r['quantity'] ?? 1?></strong></td>
                            <td><?=$r['pickup_method']?></td>
                            <td>
                                <?php if($r['pickup_method'] == 'Locker' && $r['locker_code']): ?>
                                    <span style="font-family:monospace; background:#000; color:#0f0; padding:2px 8px; border-radius:4px; font-weight:700;">CODE: <?=$r['locker_code']?></span>
                                <?php elseif($r['pickup_method'] == 'Delivery'): ?>
                                    <small><?=$r['delivery_address']?></small>
                                <?php else: ?>---<?php endif; ?>
                            </td>
                            <td>
                                <strong style="display:block; color:var(--text);"><?=number_format($r['deposit_amount'] ?? 0)?>đ <small style="color:var(--sub); font-weight:normal;">(Cọc)</small></strong>
                                <?php if($r['shipping_fee'] > 0): ?><strong style="color:var(--danger); font-size:0.8rem;">+<?=number_format($r['shipping_fee'])?>đ <small style="font-weight:normal;">(Ship)</small></strong><?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                    // Nâng cấp UI Tracking trạng thái mượn online
                                    $s = $r['status'];
                                    if($s == 'Pending') {
                                        echo '<span class="badge" style="background:#fef3c7; color:#92400e;"><i class="fas fa-hourglass-half"></i> Chờ thủ thư duyệt</span>';
                                    } elseif($s == 'Approved') {
                                        echo '<span class="badge" style="background:#e0e7ff; color:#3730a3;"><i class="fas fa-check-circle"></i> Đã duyệt, đang chuẩn bị</span>';
                                    } elseif($s == 'Ready') {
                                        echo '<span class="badge" style="background:#dcfce7; color:#166534; box-shadow: 0 0 10px rgba(22,101,52,0.2);"><i class="fas fa-box-open"></i> Sẵn sàng trong Locker</span>';
                                    } elseif($s == 'Shipping') {
                                        echo '<span class="badge" style="background:#dbeafe; color:#1d4ed8;"><i class="fas fa-shipping-fast"></i> Shipper đang giao</span>';
                                    } elseif($s == 'Completed') {
                                        echo '<span class="badge" style="background:var(--bg); color:var(--p); border: 1px solid var(--p);"><i class="fas fa-clipboard-check"></i> Đã nhận sách</span>';
                                    } elseif($s == 'Rejected' || $s == 'Tu_Huy') {
                                        echo '<span class="badge" style="background:#fee2e2; color:#991b1b;"><i class="fas fa-times-circle"></i> Đã hủy / Từ chối</span>';
                                    } else {
                                        echo '<span class="badge" style="background:var(--border); color:var(--text);">'.$s.'</span>';
                                    }
                                ?>
                            </td>
                            <td style="text-align:right;">
                                <?php 
                                $totalPay = ($r['deposit_amount'] ?? 0) + ($r['shipping_fee'] ?? 0);
                                if(($r['status'] == 'Pending' || $r['status'] == 'Approved') && $totalPay > 0 && !empty($settings['bank_account'])): 
                                    $qrCode = "https://img.vietqr.io/image/".urlencode($settings['bank_name'])."-".urlencode($settings['bank_account'])."-compact2.png?amount=".$totalPay."&addInfo=COC%20S".$r['id']."&accountName=".urlencode($settings['bank_account_name'] ?? '');
                                ?>
                                    <button onclick="showDepositQR('<?=$qrCode?>', <?= $totalPay ?>)" class="btn btn-s" style="background:var(--p); color:white; padding:4px 8px; font-size:0.75rem;"><i class="fas fa-qrcode"></i> Quét mã Cọc</button>
                                <?php else: ?>
                                    <span style="color:var(--sub); font-size:0.8rem;">---</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="card" style="margin-top:2rem;">
                <h3><i class="fas fa-bookmark"></i> Danh sách đặt sách</h3>
                <table>
                    <thead><tr><th>Sách</th><th>Ngày đăng ký</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                        <?php 
                        $stmt = getDB()->prepare("SELECT r.*, bk.title FROM reservations r JOIN books bk ON r.book_id = bk.id WHERE r.member_id = ? ORDER BY r.created_at DESC");
                        $stmt->execute([$_SESSION['member_id']]);
                        foreach($stmt->fetchAll() as $r): 
                        ?>
                        <tr>
                            <td><strong><?=$r['title']?></strong></td>
                            <td><?=date('d/m/Y', strtotime($r['created_at']))?></td>
                            <td><span class="badge" style="background:var(--border); color:var(--text);"><?=$r['status']?></span></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <!-- MODAL QUÉT QR CỌC SÁCH ONLINE (GLOBAL) -->
        <div id="depositQrModal" class="modal">
            <div class="modal-content" style="max-width:400px; text-align:center;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                    <h3 style="margin:0; color:var(--p);"><i class="fas fa-qrcode"></i> Thanh toán Cọc sách</h3>
                    <button onclick="document.getElementById('depositQrModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
                </div>
                <p style="color:var(--sub); font-size:0.9rem; margin-bottom:1.5rem;">Quét mã QR dưới đây bằng ứng dụng Ngân hàng để thanh toán trước tiền cọc & phí ship.</p>
                <img id="depositQrImg" src="" style="width:200px; height:200px; border-radius:10px; border:3px solid var(--border); margin-bottom:15px; box-shadow: 0 10px 25px rgba(0,0,0,0.1);">
                <h2 id="depositQrAmount" style="color:var(--danger); margin-bottom:5px;">0đ</h2>
                <p style="font-size:0.8rem; color:var(--text); font-weight:700;">Hệ thống sẽ tự động đối soát trong vòng 3-5 phút.</p>
            </div>
        </div>
        <script>
            function showDepositQR(url, amount) {
                document.getElementById('depositQrImg').src = url;
                document.getElementById('depositQrAmount').innerText = new Intl.NumberFormat('vi-VN').format(amount) + 'đ';
                document.getElementById('depositQrModal').style.display = 'flex';
            }
        </script>

        <footer style="margin-top:5rem; text-align:center; color:var(--sub); font-size:0.875rem;">&copy; <?=date('Y')?> <?=LIB_NAME?>. Thiết kế đẳng cấp bởi Nhóm 1 PKA.</footer>
    </main>

    <script>
        const CSRF_TOKEN = '<?=htmlspecialchars(csrf_token(), ENT_QUOTES, "UTF-8")?>';
        function attachCsrfToken(form) {
            if (!form || form.querySelector('input[name="csrf_token"]')) return;
            const token = document.createElement('input');
            token.type = 'hidden';
            token.name = 'csrf_token';
            token.value = CSRF_TOKEN;
            form.appendChild(token);
        }

        const injectCsrfIntoForms = () => {
            document.querySelectorAll('form[method="POST"], form[method="post"]').forEach(attachCsrfToken);
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', injectCsrfIntoForms);
        } else {
            injectCsrfIntoForms();
        }

    // --- IN PHIẾU MƯỢN SÁCH ---
    function printBill(id, date, member, book, due, deposit) {
        document.getElementById('p_title').innerText = 'PHIẾU MƯỢN SÁCH';
        document.getElementById('p_id').innerText = id;
        document.getElementById('p_date').innerText = date;
        document.getElementById('p_member').innerText = member;
        document.getElementById('p_book').innerText = book;
        document.getElementById('p_due').innerText = due;
        document.getElementById('p_deposit').innerText = deposit;
        
        document.getElementById('p_due_row').style.display = 'block';
        document.getElementById('p_deposit_row').style.display = 'block';
        document.getElementById('p_return_fields').style.display = 'none';
        document.getElementById('p_footer').innerText = 'Vui lòng trả sách đúng hạn.\nCảm ơn quý khách!';
        window.print();
    }

    // --- IN BIÊN LAI TRẢ SÁCH ---
    function printReturnReceipt(id, date, member, book, returnDate, fine, dueDate) {
        document.getElementById('p_title').innerText = 'BIÊN LAI TRẢ SÁCH';
        document.getElementById('p_id').innerText = id;
        document.getElementById('p_date').innerText = date;
        document.getElementById('p_member').innerText = member;
        document.getElementById('p_book').innerText = book;
        
        document.getElementById('p_due_row').style.display = 'none';
        document.getElementById('p_deposit_row').style.display = 'none';
        document.getElementById('p_return_fields').style.display = 'block';
        
        document.getElementById('p_return_date').innerText = returnDate;
        
        // Tính số ngày trễ dựa trên due_date và returnDate
        let lateDays = 0;
        if (dueDate && returnDate) {
            let dReturn = new Date(returnDate.split('/').reverse().join('-'));
            let dDue = new Date(dueDate);
            if (dReturn > dDue) {
                lateDays = Math.floor((dReturn - dDue) / (1000 * 60 * 60 * 24));
            }
        }
        
        let fineVal = parseInt(fine) || 0;
        let expectedLateFine = lateDays * 5000;
        
        document.getElementById('p_late_days').innerText = lateDays;
        document.getElementById('p_fine').innerText = new Intl.NumberFormat('vi-VN').format(fineVal) + 'đ';
        
        let reason = 'Không có';
        if (fineVal > 0) {
            if (fineVal > expectedLateFine) {
                reason = lateDays > 0 ? 'Trễ hạn & Sách bị hỏng' : 'Sách bị hỏng';
            } else {
                reason = 'Trả sách muộn';
            }
        }
        document.getElementById('p_fine_reason').innerText = reason;
        
        document.getElementById('p_footer').innerText = 'Hệ thống đã nhận lại sách.\nHẹn gặp lại quý khách!';
        window.print();
    }

    // --- BÁO MẤT SÁCH (TỊCH THU CỌC) ---
    function reportLost(id) {
        if(confirm('CẢNH BÁO: Độc giả làm MẤT SÁCH?\n- Tiền cọc sẽ bị tịch thu.\n- Số lượng sách trong kho sẽ bị trừ đi 1.\nHành động này không thể hoàn tác!')) {
            const f = document.createElement('form'); f.method = 'POST';
            const a = document.createElement('input'); a.name = 'action'; a.type = 'hidden'; a.value = 'report_lost';
            const i = document.createElement('input'); i.name = 'id'; i.type = 'hidden'; i.value = id;
            attachCsrfToken(f);
            f.appendChild(a); f.appendChild(i); document.body.appendChild(f); f.submit();
        }
    }

    // --- LIVE SEARCH SCRIPT ---
    function filterTable() {
        let input = document.getElementById("liveSearch").value.toLowerCase();
        let trs = document.querySelectorAll("#dataTable tbody tr"); 
        trs.forEach(tr => {
            let text = tr.innerText.toLowerCase();
            tr.style.display = text.includes(input) ? "" : "none";
        });
    }

    // --- XỬ LÝ QUÉT MÃ QR BẰNG CAMERA ---
    let html5QrcodeScanner;
    function startScanner() {
        const readerDiv = document.getElementById('reader');
        if(readerDiv.style.display === 'block') {
            html5QrcodeScanner.clear();
            readerDiv.style.display = 'none';
            return;
        }
        readerDiv.style.display = 'block';
        html5QrcodeScanner = new Html5QrcodeScanner("reader", { fps: 10, qrbox: {width: 250, height: 250} }, false);
        html5QrcodeScanner.render((decodedText, decodedResult) => {
            console.log(`Đã quét mã: ${decodedText}`);
            const bookSelect = document.getElementById('bookSelect');
            let optionExists = Array.from(bookSelect.options).some(opt => opt.value === decodedText);
            
            if(optionExists) {
                bookSelect.value = decodedText;
                alert('✅ Đã nhận diện sách thành công!');
                html5QrcodeScanner.clear();
                readerDiv.style.display = 'none';
            } else { alert('❌ Không tìm thấy sách này trong kho hoặc sách đã hết!'); }
        }, (errorMessage) => { });
    }

    // --- XỬ LÝ XÓA DỮ LIỆU ---
    function deleteItem(type, id) {
        let typeName = type === 'book' ? 'cuốn sách' : 'thẻ độc giả';
        if(confirm(`CẢNH BÁO: Bạn có chắc chắn muốn xóa ${typeName} này không?\nHành động này không thể hoàn tác!`)) {
            const f = document.createElement('form'); f.method = 'POST';
            const act = document.createElement('input'); act.name = 'action'; act.type = 'hidden'; act.value = 'delete_' + type;
            const idInput = document.createElement('input'); idInput.name = 'id'; idInput.type = 'hidden'; idInput.value = id;
            attachCsrfToken(f);
            f.appendChild(act); f.appendChild(idInput);
            document.body.appendChild(f); f.submit();
        }
    }

    // --- TRẢ SÁCH (HOÀN CỌC) ---
    function returnBook(id){
        if(confirm('Xác nhận độc giả ĐÃ TRẢ sách này?\nHệ thống sẽ tự động đối trừ Tiền Phạt (nếu có) vào Tiền Cọc để hiển thị số tiền cần hoàn trả.')){
            const f=document.createElement('form');f.method='POST';
            const a=document.createElement('input');a.name='action';a.value='return_book';f.appendChild(a);
            const i=document.createElement('input');i.name='id';i.value=id;f.appendChild(i);
            const d=document.createElement('input');d.name='return_date';d.value='<?=date('Y-m-d')?>';f.appendChild(d);
            attachCsrfToken(f);
            document.body.appendChild(f);f.submit();
        }
    }

    // --- XỬ LÝ DARK/LIGHT MODE ---
    const themeToggle = document.getElementById('themeToggle');
    const htmlEl = document.documentElement;
    if (themeToggle) {
        if (htmlEl.classList.contains('dark-theme')) { themeToggle.innerHTML = '<i class="fas fa-sun"></i>'; }
        themeToggle.addEventListener('click', () => {
            htmlEl.classList.toggle('dark-theme');
            const isDark = htmlEl.classList.contains('dark-theme');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            themeToggle.innerHTML = isDark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
        });
    }

    // --- BÁO HỎNG SÁCH (PHẠT THÊM) ---
    function reportDamaged(id) {
        let fine = prompt('Nhập số tiền phạt do làm hỏng sách (VNĐ):', '50000');
        if(fine !== null) {
            const f = document.createElement('form'); f.method = 'POST';
            const a = document.createElement('input'); a.name = 'action'; a.type = 'hidden'; a.value = 'report_damaged';
            const i = document.createElement('input'); i.name = 'id'; i.type = 'hidden'; i.value = id;
            const p = document.createElement('input'); p.name = 'damage_fine'; p.type = 'hidden'; p.value = fine;
            attachCsrfToken(f);
            f.appendChild(a); f.appendChild(i); f.appendChild(p); document.body.appendChild(f); f.submit();
        }
    }

    // --- ĐIỀU HƯỚNG BẢN ĐỒ ---
    function navigateToMap(shelf) {
        window.location.href = 'discover.php?target=' + shelf;
    }

    // --- Elegant Cursor Trail ---
    const dots = []; const mouse = { x: -100, y: -100 };
    for (let i = 0; i < 6; i++) {
        const d = document.createElement('div'); d.className = 'cursor-trail'; d.innerHTML = '💖'; d.style.fontSize = (15 - i) + 'px';
        document.body.appendChild(d); dots.push({ el: d, x: -100, y: -100 });
    }
    window.addEventListener('mousemove', (e) => { mouse.x = e.clientX; mouse.y = e.clientY; dots.forEach(d => d.el.style.opacity = 0.8); });
    function animateTrail() {
        let x = mouse.x; let y = mouse.y;
        dots.forEach((dot, index) => {
            dot.el.style.left = dot.x + 'px'; dot.el.style.top = dot.y + 'px';
            const next = dots[index + 1] || dots[0];
            dot.x = x; dot.y = y; x += (next.x - x) * 0.3; y += (next.y - y) * 0.3;
        });
        requestAnimationFrame(animateTrail);
    }
    animateTrail();

    document.addEventListener('mousedown', (e) => {
        const s = document.createElement('div'); s.className = 'click-sparkle'; s.innerHTML = '🌸';
        s.style.left = e.pageX + 'px'; s.style.top = e.pageY + 'px';
        document.body.appendChild(s); setTimeout(() => s.remove(), 800);
    });
    </script>
    <script>
    // --- LỊCH SỬ ĐỘC GIẢ ---
    function openHistoryModal(id) {
        let content = document.getElementById('hist-' + id).innerHTML;
        document.getElementById('memberHistoryContent').innerHTML = content;
        document.getElementById('memberHistoryModal').style.display = 'flex';
    }
    </script>

    <!-- MODAL LỊCH SỬ ĐỘC GIẢ -->
    <div id="memberHistoryModal" class="modal">
        <div class="modal-content" style="max-width:500px; max-height:80vh; display:flex; flex-direction:column;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h3><i class="fas fa-history"></i> Lịch sử mượn sách</h3>
                <button onclick="document.getElementById('memberHistoryModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <div id="memberHistoryContent" style="overflow-y:auto; flex:1; margin:-10px;">
                <!-- Dữ liệu được load từ JS -->
            </div>
        </div>
    </div>
<?php endif; ?>
    <!-- MODAL TRÌNH ĐỌC SÁCH SỐ CHUYÊN NGHIỆP -->
    <div id="readerModal" class="modal">
        <div class="modal-content" style="max-width:1100px; padding:0; overflow:hidden; display:flex; flex-direction:column; background:#0f172a; border:none; height:85vh; border-radius:1.5rem;">
            <div style="background:#1e293b; padding:1.25rem 2rem; display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid #334155;">
                <div style="display:flex; align-items:center; gap:15px;">
                    <div style="width:40px; height:40px; background:var(--p); border-radius:10px; display:flex; align-items:center; justify-content:center; color:white; font-weight:900;">E</div>
                    <div>
                        <h3 id="readerBookTitle" style="margin:0; font-size:1rem; color:white;">Elite Digital Reader</h3>
                        <small style="color:#94a3b8; font-size:0.7rem;"><i class="fas fa-user-shield"></i> Tài khoản: <?= htmlspecialchars($_SESSION['full_name'] ?? 'Khách (Guest)') ?></small>
                    </div>
                </div>
                <div style="display:flex; gap:12px;">
                    <button class="btn" style="background:#334155; color:white; padding:6px 12px; font-size:0.8rem;"><i class="fas fa-adjust"></i> Chế độ đọc</button>
                    <button onclick="document.getElementById('readerModal').style.display='none'" class="btn-icon" style="color:#94a3b8; background:transparent;"><i class="fas fa-times"></i></button>
                </div>
            </div>
            
            <div style="display:flex; flex:1; overflow:hidden;">
                <!-- Sidebar Chương (Có thể ẩn/hiện) -->
                <div style="width:260px; background:#0f172a; border-right:1px solid #334155; padding:2rem; overflow-y:auto;">
                    <h4 style="font-size:0.75rem; text-transform:uppercase; color:#475569; letter-spacing:1px; margin-bottom:1.5rem;">Mục lục chi tiết</h4>
                    <ul style="list-style:none; padding:0; font-size:0.85rem;">
                        <li style="padding:10px 0; color:var(--p); font-weight:700; border-bottom:1px solid #1e293b; cursor:pointer;">1. Giới thiệu tổng quan</li>
                        <li style="padding:10px 0; color:#94a3b8; cursor:pointer;">2. Nội dung cốt lõi</li>
                        <li style="padding:10px 0; color:#94a3b8; cursor:pointer;">3. Phân tích chuyên sâu</li>
                        <li style="padding:10px 0; color:#94a3b8; cursor:pointer;">4. Kết luận & Phụ lục</li>
                    </ul>
                </div>

                <!-- Main Reading Area with Watermark -->
                <div style="flex:1; padding:4rem 6rem; overflow-y:auto; position:relative; background:white; color:#1e293b; line-height:2.2; font-size:1.15rem; text-align:justify; font-family:'Georgia', serif; box-shadow: inset 0 0 50px rgba(0,0,0,0.05);">
                    <!-- Watermark Layer (Hidden in plain sight) -->
                    <div style="position:absolute; top:0; left:0; width:100%; height:100%; pointer-events:none; z-index:10; display:flex; flex-wrap:wrap; opacity:0.04; overflow:hidden; user-select:none;">
                        <?php for($i=0;$i<100;$i++): ?>
                            <div style="transform: rotate(-35deg); padding:30px; white-space:nowrap;">ELITE LIBRARY - ID:<?= htmlspecialchars($_SESSION['user_id'] ?? $_SESSION['member_id'] ?? 'Guest') ?> - COPY PROHIBITED</div>
                        <?php endfor; ?>
                    </div>
                    
                    <h1 style="text-align:center; font-family:'Inter', sans-serif; font-weight:800; margin-bottom:3rem; color:#0f172a;">CHƯƠNG 1: KỶ NGUYÊN SỐ</h1>
                    <p style="margin-bottom:2rem; text-indent:2rem;">Chào mừng độc giả đến với không gian đọc sách số hiện đại của Elite Library. Đây không chỉ là một trình xem file thông thường, mà là một môi trường tri thức được thiết kế để tối ưu hóa sự tập trung và trải nghiệm cá nhân hóa...</p>
                    <p style="margin-bottom:2rem;">Mọi nội dung trong trình đọc này đều được mã hóa theo tiêu chuẩn thư viện quốc tế. Elite cam kết bảo vệ quyền tác giả và mang đến những đầu sách chất lượng cao nhất cho cộng đồng.</p>
                    <p style="margin-bottom:2rem; color:#64748b; font-style:italic; border-left:4px solid var(--p); padding-left:1.5rem;">"Sách là nguồn tri thức vô tận, và công nghệ là đôi cánh giúp tri thức bay xa hơn."</p>
                    <p style="margin-bottom:2rem;">[Dữ liệu nội dung sách đang được tải lên từ máy chủ bảo mật...]</p>
                </div>
            </div>

            <div style="background:#1e293b; padding:1rem 2rem; border-top:1px solid #334155; display:flex; justify-content:space-between; align-items:center;">
                <div style="display:flex; gap:20px;">
                    <button class="btn" style="background:transparent; color:#94a3b8; font-size:0.8rem;"><i class="fas fa-chevron-left"></i> Trước</button>
                    <button class="btn" style="background:var(--p); color:white; font-size:0.8rem; padding:6px 20px;">Sau <i class="fas fa-chevron-right"></i></button>
                </div>
                <div style="display:flex; align-items:center; gap:15px; color:#94a3b8; font-size:0.8rem;">
                    <i class="fas fa-bookmark" style="cursor:pointer;" title="Đánh dấu trang"></i>
                    <span>Trang 1 / 150</span>
                    <i class="fas fa-search-plus" style="cursor:pointer;" title="Phóng to"></i>
                </div>
            </div>
        </div>
    </div>
    <script>
        function searchNav() {
            let val = document.getElementById('sideSearch').value.toLowerCase();
            document.querySelectorAll('#sidebarNav .nav-item').forEach(i => {
                i.style.display = i.innerText.toLowerCase().includes(val) ? 'flex' : 'none';
            });
        }
    </script>
        </div>
    </div>


    <!-- MODAL BLIND DATE -->
    <div id="blindModal" class="modal">
        <div class="modal-content" style="max-width:500px; text-align:center; background: linear-gradient(135deg, #be185d, #ec4899); color:white; border:none;">
            <i class="fas fa-gift" style="font-size:4rem; margin-bottom:1rem;" id="blindIcon"></i>
            <h2 id="blindTitleText">Bất ngờ dành cho bạn!</h2>
            <p id="blindDesc" style="margin:1.5rem 0; font-style:italic; font-size:1.1rem; line-height:1.6;"></p>
            
            <div id="blindRevealSection" style="display:none; margin-bottom:1.5rem;">
                <div style="background:white; padding:1.5rem; border-radius:1rem; color:var(--text);">
                    <img id="blindBookCover" src="" style="width:120px; height:160px; object-fit:cover; border-radius:10px; margin-bottom:10px; display:none; box-shadow:0 10px 15px rgba(0,0,0,0.1);">
                    <h3 id="blindBookName" style="margin-bottom:5px; color:var(--p);"></h3>
                </div>
            </div>

            <div id="blindSecretNote" style="background:rgba(255,255,255,0.2); padding:1rem; border-radius:1rem; margin-bottom:2rem;">
                <p>Chúng tôi đã chọn ngẫu nhiên một cuốn sách phù hợp với tâm trạng của bạn.</p>
                <small>Nhấn nút bên dưới để mở hộp quà và khám phá tựa sách!</small>
            </div>
            
            <button id="blindRevealBtn" onclick="revealBlindDate()" class="btn" style="background:white; color:var(--p); width:100%; justify-content:center; margin-bottom:10px;">Mở quà ngay!</button>
            <button id="blindBorrowBtn" style="display:none; background:var(--p-light); color:white; width:100%; justify-content:center; margin-bottom:10px;" class="btn" onclick="openBlindBorrow()">Mượn cuốn này</button>
            <button onclick="document.getElementById('blindModal').style.display='none'" class="btn" style="background:transparent; color:white; width:100%; justify-content:center; border:1px solid rgba(255,255,255,0.3);">Đóng</button>
        </div>
    </div>

    <script>
        function showMap(shelf) {
            document.getElementById('mapShelfName').innerText = shelf || 'Vị trí chưa xác định';
            document.querySelectorAll('.map-shelf').forEach(s => {
                s.style.background = '#f1f5f9';
                s.style.borderColor = '#cbd5e1';
                s.style.color = 'inherit';
                s.style.boxShadow = 'none';
            });
            
            // Highlight shelf
            let found = false;
            if(shelf) {
                if(shelf.includes('A1')) { document.getElementById('shelf-A1').style.background = 'var(--p)'; document.getElementById('shelf-A1').style.borderColor = 'var(--p)'; document.getElementById('shelf-A1').style.color = 'white'; document.getElementById('shelf-A1').style.boxShadow = '0 0 20px var(--p)'; found = true; }
                if(shelf.includes('A2')) { document.getElementById('shelf-A2').style.background = 'var(--p)'; document.getElementById('shelf-A2').style.borderColor = 'var(--p)'; document.getElementById('shelf-A2').style.color = 'white'; document.getElementById('shelf-A2').style.boxShadow = '0 0 20px var(--p)'; found = true; }
                if(shelf.includes('B1')) { document.getElementById('shelf-B1').style.background = 'var(--p)'; document.getElementById('shelf-B1').style.borderColor = 'var(--p)'; document.getElementById('shelf-B1').style.color = 'white'; document.getElementById('shelf-B1').style.boxShadow = '0 0 20px var(--p)'; found = true; }
                if(shelf.includes('B2')) { document.getElementById('shelf-B2').style.background = 'var(--p)'; document.getElementById('shelf-B2').style.borderColor = 'var(--p)'; document.getElementById('shelf-B2').style.color = 'white'; document.getElementById('shelf-B2').style.boxShadow = '0 0 20px var(--p)'; found = true; }
            }

            // Nếu không tìm thấy kệ cụ thể, highlight Quầy mượn để hướng dẫn độc giả đến hỏi
            if(!found) {
                document.getElementById('map-counter').style.boxShadow = '0 0 30px #f59e0b';
                document.getElementById('map-counter').style.transform = 'translateX(-50%) scale(1.1)';
            } else {
                document.getElementById('map-counter').style.boxShadow = 'none';
                document.getElementById('map-counter').style.transform = 'translateX(-50%) scale(1)';
            }

            document.getElementById('mapModal').style.display = 'flex';
        }

        const blindQuotes = {
            'Happy': 'Một hành trình tràn ngập tiếng cười và những góc nhìn lạc quan về cuộc sống...',
            'Sad': 'Những câu chữ nhẹ nhàng sẽ ôm lấy tâm hồn bạn trong những ngày mưa...',
            'Motivation': 'Cuốn sách sẽ đánh thức con quái vật đang ngủ say bên trong bạn...',
            'Chill': 'Một tách trà, một bản nhạc nhẹ và những trang sách bình yên đến lạ...'
        };

        <?php
        $blindBooks = [];
        $moodCats = [
            'Happy' => [1, 6], // Văn học, Thiếu nhi
            'Sad' => [1], // Văn học
            'Motivation' => [4, 5], // Kinh tế, Công nghệ
            'Chill' => [2, 3] // Khoa học, Lịch sử
        ];
        foreach($moodCats as $mood => $cats) {
            $catStr = implode(',', $cats);
            $bQuery = "SELECT id, title, cover_image, (quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = books.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = books.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) as avail FROM books";
            $b = getDB()->query($bQuery . " WHERE category_id IN ($catStr) ORDER BY RAND() LIMIT 1")->fetch();
            if(!$b) $b = getDB()->query($bQuery . " ORDER BY RAND() LIMIT 1")->fetch(); // Dự phòng nếu hết sách ở thể loại đó
            if($b) $blindBooks[$mood] = $b;
        }
        ?>
        const blindData = <?= json_encode($blindBooks) ?>;
        let currentBlindMood = '';

        function blindDate(mood) {
            currentBlindMood = mood;
            document.getElementById('blindDesc').innerText = '"' + blindQuotes[mood] + '"';
            document.getElementById('blindDesc').style.display = 'block';
            document.getElementById('blindIcon').className = 'fas fa-gift';
            document.getElementById('blindTitleText').innerText = 'Bất ngờ dành cho bạn!';
            
            document.getElementById('blindRevealSection').style.display = 'none';
            document.getElementById('blindSecretNote').style.display = 'block';
            
            document.getElementById('blindRevealBtn').style.display = 'flex';
            document.getElementById('blindBorrowBtn').style.display = 'none';
            
            document.getElementById('blindModal').style.display = 'flex';
        }
        
        function revealBlindDate() {
            const book = blindData[currentBlindMood];
            if(!book) { alert('Rất tiếc, hiện thư viện không có sách phù hợp với tâm trạng này!'); return; }
            
            document.getElementById('blindIcon').className = 'fas fa-book-open';
            document.getElementById('blindTitleText').innerText = 'Đây là cuốn sách của bạn!';
            document.getElementById('blindDesc').style.display = 'none';
            document.getElementById('blindSecretNote').style.display = 'none';
            document.getElementById('blindRevealBtn').style.display = 'none';
            
            document.getElementById('blindRevealSection').style.display = 'block';
            document.getElementById('blindBookName').innerText = book.title;
            const cover = document.getElementById('blindBookCover');
            if(book.cover_image) { cover.src = book.cover_image; cover.style.display = 'inline-block'; } else { cover.style.display = 'none'; }
            
            document.getElementById('blindBorrowBtn').style.display = 'flex';
            document.getElementById('blindBorrowBtn').innerText = book.avail > 0 ? 'Mượn cuốn này (' + book.avail + ' sẵn có)' : 'Hết sách (Đặt trước)';
        }
        
        function openBlindBorrow() {
            const book = blindData[currentBlindMood];
            document.getElementById('blindModal').style.display = 'none';
            if(book.avail > 0) { openBorrowRequest(book.id, book.title, book.avail); } 
            else {
                const f = document.createElement('form'); f.method = 'POST';
                const act = document.createElement('input'); act.type = 'hidden'; act.name = 'action'; act.value = 'reserve_book';
                const id = document.createElement('input'); id.type = 'hidden'; id.name = 'book_id'; id.value = book.id;
                attachCsrfToken(f);
                f.appendChild(act); f.appendChild(id); document.body.appendChild(f); f.submit();
            }
        }
    </script>


    <!-- MODAL GIAO VIỆC NHANH -->
    <div id="taskModal" class="modal">
        <div class="modal-content" style="max-width:500px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2 id="taskStaffTitle">Giao việc cho nhân viên</h2>
                <button onclick="document.getElementById('taskModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_task">
                <input type="hidden" name="user_id" id="taskStaffId">
                <label>Tiêu đề công việc</label>
                <input type="text" name="title" class="input" placeholder="Vd: Kiểm kê kệ sách A1" required>
                <label>Mô tả chi tiết</label>
                <textarea name="description" class="input" style="height:100px;" placeholder="Hướng dẫn nhân viên thực hiện..."></textarea>
                <label>Hạn hoàn thành</label>
                <input type="date" name="due_date" class="input" value="<?=date('Y-m-d')?>" required>
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1rem;"><i class="fas fa-paper-plane"></i> Gửi nhiệm vụ</button>
            </form>
        </div>
    </div>

    <!-- MODAL TẠO SỰ KIỆN -->
    <div id="eventModal" class="modal">
        <div class="modal-content" style="max-width:500px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2><i class="fas fa-calendar-plus"></i> Tạo sự kiện mới</h2>
                <button onclick="document.getElementById('eventModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_event">
                <label>Tên sự kiện</label><input type="text" name="title" class="input" placeholder="VD: Câu lạc bộ Sách tháng 5" required>
                <label>Mô tả ngắn</label><textarea name="description" class="input" style="height:80px;"></textarea>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                    <div><label>Thời gian</label><input type="datetime-local" name="event_date" class="input" required></div>
                    <div><label>Địa điểm</label><input type="text" name="location" class="input" placeholder="Phòng đọc A" required></div>
                </div>
                <label>Số lượng khách tối đa</label><input type="number" name="max_participants" class="input" value="30">
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1rem;"><i class="fas fa-check"></i> Đăng tải sự kiện</button>
            </form>
        </div>
    </div>

    <!-- MODAL ĐÁNH GIÁ SÁCH -->
    <div id="reviewModal" class="modal">
        <div class="modal-content" style="max-width:450px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h3><i class="fas fa-star"></i> Đánh giá sách</h3>
                <button onclick="document.getElementById('reviewModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_review">
                <input type="hidden" name="book_id" id="reviewBookId">
                <label>Số sao</label>
                <select name="rating" class="input">
                    <option value="5">⭐⭐⭐⭐⭐ Tuyệt vời</option>
                    <option value="4">⭐⭐⭐⭐ Rất tốt</option>
                    <option value="3">⭐⭐⭐ Bình thường</option>
                    <option value="2">⭐⭐ Tạm được</option>
                    <option value="1">⭐ Không thích</option>
                </select>
                <label>Cảm nhận của bạn</label>
                <textarea name="comment" class="input" style="height:100px;" placeholder="Viết vài dòng cảm nhận về cuốn sách này..."></textarea>
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center; margin-top:1rem;">Gửi đánh giá</button>
            </form>
        </div>
    </div>

    <!-- MODAL TRẢ SÁCH & BÁO TÌNH TRẠNG -->
    <div id="returnBookModal" class="modal">
        <div class="modal-content" style="max-width:500px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h3 id="returnModalTitle"><i class="fas fa-undo-alt"></i> Thu hồi sách</h3>
                <button type="button" onclick="document.getElementById('returnBookModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            
            <form method="POST" id="returnBookForm">
                <input type="hidden" name="id" id="returnBorrowId">
                <input type="hidden" name="return_date" value="<?=date('Y-m-d')?>">
                
                <div style="margin-bottom:1.5rem;">
                    <label style="font-weight:700; color:var(--p); display:block; margin-bottom:10px;">Đánh giá tình trạng sách khi trả:</label>
                    
                    <label style="display:flex; align-items:center; gap:10px; padding:10px; border:1px solid var(--border); border-radius:8px; margin-bottom:10px; cursor:pointer;" onclick="document.getElementById('fineAmountDiv').style.display='none'; document.getElementById('returnAction').value='return_book'; updateReturnQR();">
                        <input type="radio" name="condition" value="normal" checked>
                        <div>
                            <strong>Bình thường</strong><br>
                            <small style="color:var(--sub);">Sách nguyên vẹn, thu hồi bình thường.</small>
                        </div>
                    </label>
                    
                    <label style="display:flex; align-items:center; gap:10px; padding:10px; border:1px solid var(--border); border-radius:8px; margin-bottom:10px; cursor:pointer;" onclick="document.getElementById('fineAmountDiv').style.display='block'; document.getElementById('returnAction').value='report_damaged'; updateReturnQR();">
                        <input type="radio" name="condition" value="damaged">
                        <div>
                            <strong style="color:var(--danger);">Hư hỏng / Rách nát</strong><br>
                            <small style="color:var(--sub);">Sách bị hỏng, cần phạt thêm tiền.</small>
                        </div>
                    </label>
                    
                    <label style="display:flex; align-items:center; gap:10px; padding:10px; border:1px solid var(--border); border-radius:8px; margin-bottom:10px; cursor:pointer;" onclick="document.getElementById('fineAmountDiv').style.display='none'; document.getElementById('returnAction').value='report_lost'; updateReturnQR();">
                        <input type="radio" name="condition" value="lost">
                        <div>
                            <strong style="color:var(--danger);">Mất sách</strong><br>
                            <small style="color:var(--sub);">Khách làm mất sách. Sẽ thu toàn bộ tiền cọc.</small>
                        </div>
                    </label>
                </div>
                
                <div id="fineAmountDiv" style="display:none; margin-bottom:1.5rem;">
                    <label>Tiền phạt (VNĐ)</label>
                    <input type="number" name="fine" class="input" value="50000" min="0" oninput="updateReturnQR()">
                    <small style="color:var(--sub);">Nhập số tiền phạt (hệ thống sẽ tự đối trừ với tiền cọc).</small>
                </div>
                
                <!-- KHU VỰC HIỂN THỊ MÃ QR TỰ ĐỘNG -->
                <?php if(!empty($settings['bank_account']) && !empty($settings['bank_name'])): ?>
                <div id="returnQrContainer" style="display:none; text-align:center; background:#fffbeb; border:1px dashed #f59e0b; padding:1.5rem; border-radius:10px; margin-bottom:1.5rem;">
                    <p style="font-weight:700; color:#b45309; margin-bottom:10px;">Quét mã QR để thanh toán phí phạt: <br><span id="qrAmountDisplay" style="color:var(--danger); font-size:1.5rem;">0đ</span></p>
                    <img id="returnQrImage" src="" style="max-width:160px; border-radius:10px; box-shadow:0 4px 10px rgba(0,0,0,0.1); border:3px solid white;">
                    <p style="font-size:0.8rem; color:#b45309; margin-top:10px;">Nội dung CK: <strong id="qrContentDisplay"></strong></p>
                </div>
                <?php endif; ?>

                <div style="margin-bottom:1.5rem;">
                    <label>Ghi chú tình trạng sách (Tùy chọn)</label>
                    <textarea name="return_notes" class="input" style="height:60px;" placeholder="Ví dụ: Sách bị gập mép, rách 1 trang, trầy xước..."></textarea>
                </div>
                
                <input type="hidden" name="action" id="returnAction" value="return_book">
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-check-circle"></i> Xác nhận & In biên lai</button>
            </form>
        </div>
    </div>

    <!-- MODAL LẬP PHIẾU MƯỢN -->
    <div id="addBorrowModal" class="modal">
        <div class="modal-content" style="max-width:550px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2><i class="fas fa-plus-circle"></i> Lập phiếu mượn mới</h2>
                <button onclick="document.getElementById('addBorrowModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            
            <div style="display:flex; justify-content:flex-end; margin-bottom:1rem;">
                <button type="button" class="btn btn-s" onclick="startScanner()" style="background:var(--p-light); color:var(--text); padding:0.4rem 0.8rem; font-size:0.8rem;"><i class="fas fa-qrcode"></i> Quét mã sách</button>
            </div>
            
            <div id="reader" style="width:100%; display:none; margin-bottom:1rem; border-radius:1rem; overflow:hidden; border:2px dashed var(--border);"></div>

            <form method="POST">
                <input type="hidden" name="action" value="borrow_book">
                <label>Độc giả</label>
                <select name="member_id" class="input">
                    <?php foreach(getDB()->query("SELECT * FROM members")->fetchAll() as $m): ?>
                        <option value="<?=$m['id']?>"><?=$m['full_name']?> - <?=$m['phone']?></option>
                    <?php endforeach; ?>
                </select>
                <label>Sách</label>
                <select name="book_id" id="bookSelect" class="input" onchange="updateDeposit()">
                    <?php foreach(getDB()->query("SELECT b.*, (b.quantity - IFNULL((SELECT SUM(quantity) FROM borrowings WHERE book_id = b.id AND status = 'borrowed'), 0) - IFNULL((SELECT SUM(quantity) FROM borrow_requests WHERE book_id = b.id AND status NOT IN ('Completed','Rejected','Tu_Huy')), 0)) as avail FROM books b")->fetchAll() as $bk): if($bk['avail']>0): ?>
                        <option value="<?=$bk['id']?>" data-price="<?=$bk['price']?>"><?=$bk['title']?> (Còn <?=$bk['avail']?>) - <?=number_format($bk['price'])?>đ</option>
                    <?php endif; endforeach; ?>
                </select>
                <label>Hạn trả</label><input type="date" name="due_date" class="input" value="<?=date('Y-m-d', strtotime('+'.LOAN_DAYS.' days'))?>">
                
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:15px;">
                    <div><label>Tiền cọc (VNĐ)</label><input type="number" name="deposit" id="borrowDeposit" class="input" value="0" min="0"></div>
                    <div><label>Số lượng mượn</label><input type="number" name="quantity" id="borrowQuantity" class="input" value="1" min="1" onchange="updateDeposit()" oninput="updateDeposit()"></div>
                </div>
                
                <input type="hidden" name="borrow_date" value="<?=date('Y-m-d')?>">
                <button type="submit" class="btn btn-p" style="width:100%; margin-bottom:10px;"><i class="fas fa-check"></i> Xác nhận mượn</button>
            </form>
        </div>
    </div>

    <!-- MODAL THÊM NHÂN VIÊN MỚI -->
    <div id="addStaffModal" class="modal">
        <div class="modal-content" style="max-width:550px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2><i class="fas fa-user-plus"></i> Thêm nhân viên mới</h2>
                <button onclick="document.getElementById('addStaffModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="add_staff">
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                    <div><label>Tên đăng nhập</label><input type="text" name="username" class="input" required></div>
                    <div><label>Họ và tên</label><input type="text" name="full_name" class="input" required></div>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                    <div><label>Vị trí</label><input type="text" name="position" class="input" placeholder="Thủ thư"></div>
                    <div><label>Lương cơ bản</label><input type="number" name="salary" class="input" value="5000000"></div>
                </div>
                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:1.5rem;">
                    <div><label>Email</label><input type="email" name="email" class="input"></div>
                    <div><label>Số điện thoại</label><input type="text" name="phone" class="input" required></div>
                </div>
                <p style="font-size:0.75rem; color:var(--sub); margin:1rem 0;"><i class="fas fa-info-circle"></i> Mật khẩu mặc định sẽ là <strong>Số điện thoại</strong> của nhân viên.</p>
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-user-check"></i> Tạo tài khoản nhân viên</button>
            </form>
        </div>
    </div>

    <!-- MODAL MƯỢN ONLINE -->
    <div id="borrowRequestModal" class="modal">
        <div class="modal-content" style="max-width:500px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:2rem;">
                <h2 id="borrowBookTitle">Mượn sách Online</h2>
                <button onclick="document.getElementById('borrowRequestModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="request_borrow">
                <input type="hidden" name="book_id" id="borrowBookId">
                
                <label>Số lượng mượn (Tối đa <span id="onlineBorrowMax">1</span> cuốn)</label>
                <input type="number" name="quantity" id="onlineBorrowQuantity" class="input" value="1" min="1" required oninput="const max = parseInt(this.max); if(this.value > max) this.value = max; if(this.value < 1) this.value = 1;">

                <label>Phương thức nhận sách</label>
                <select name="pickup_method" class="input" onchange="toggleAddress(this.value)" required>
                    <option value="Counter">Tại quầy thư viện</option>
                    <option value="Locker">Tủ Locker thông minh</option>
                    <option value="Delivery">Giao hàng tận nơi (Phí: 30,000đ)</option>
                </select>
                
                <div id="addressField" style="display:none;">
                    <label>Địa chỉ giao hàng</label>
                    <textarea name="delivery_address" class="input" placeholder="Nhập địa chỉ nhận sách..."></textarea>
                </div>
                
                <label>Ngày hẹn đến lấy (Trong vòng 3 ngày tới)</label>
                <input type="date" name="ngay_hen_lay" class="input" min="<?=date('Y-m-d')?>" max="<?=date('Y-m-d', strtotime('+3 days'))?>" value="<?=date('Y-m-d', strtotime('+1 day'))?>" required>
                
                <p style="font-size:0.8rem; color:var(--sub); margin:1.5rem 0;">
                    <i class="fas fa-info-circle"></i> Hệ thống sẽ <strong>giữ sách</strong> trong kho để giữ chỗ cho bạn. 
                    Nếu sau 2 ngày kể từ ngày hẹn mà bạn không đến nhận, yêu cầu sẽ tự hủy và hoàn trả sách vào kho.
                </p>
                
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;"><i class="fas fa-check-circle"></i> Xác nhận mượn online</button>
            </form>
        </div>
    </div>

    <!-- MODAL BÁO CÁO TÌNH TRẠNG SÁCH (CHO ĐỘC GIẢ) -->
    <div id="reportBookModal" class="modal">
        <div class="modal-content" style="max-width:500px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h3 id="reportModalTitle"><i class="fas fa-exclamation-triangle" style="color:var(--danger);"></i> Báo cáo tình trạng sách</h3>
                <button type="button" onclick="document.getElementById('reportBookModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="member_report_book">
                <input type="hidden" name="borrow_id" id="reportBorrowId">
                
                <label>Tình trạng gặp phải</label>
                <select name="issue_type" class="input" required>
                    <option value="Sách bị rách/hỏng">Sách bị rách, hỏng, ướt</option>
                    <option value="Làm mất sách">Tôi đã làm mất sách</option>
                    <option value="Nhầm sách/Lỗi in ấn">Giao nhầm sách / Lỗi in ấn</option>
                    <option value="Khác">Vấn đề khác</option>
                </select>
                
                <label>Mô tả chi tiết</label>
                <textarea name="description" class="input" style="height:100px;" placeholder="Vui lòng mô tả rõ hơn về tình trạng sách..." required></textarea>
                
                <div style="background:var(--danger-light); padding:1rem; border-radius:0.5rem; margin-bottom:1rem; border:1px dashed var(--danger);">
                    <small style="color:var(--danger);"><strong>Lưu ý:</strong> Sau khi gửi báo cáo, bạn vẫn cần mang sách (nếu còn) đến trực tiếp quầy thư viện để thủ thư xác nhận và xử lý đền bù (nếu có).</small>
                </div>
                
                <button type="submit" class="btn" style="width:100%; justify-content:center; background:var(--danger); color:white;"><i class="fas fa-paper-plane"></i> Gửi báo cáo</button>
            </form>
        </div>
    </div>

    <!-- MODAL HỖ TRỢ LIÊN HỆ -->
    <div id="supportModal" class="modal">
        <div class="modal-content" style="max-width:500px; text-align:center;">
            <div style="display:flex; justify-content:flex-end;">
                <button onclick="document.getElementById('supportModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <div style="width:70px; height:70px; background:#eff6ff; color:#3b82f6; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:2rem; margin:0 auto 1.5rem;">
                <i class="fas fa-headset"></i>
            </div>
            <h2 style="margin-bottom:0.5rem; color:var(--text);">Hỗ trợ Khách hàng</h2>
            <p style="color:var(--sub); font-size:0.9rem; margin-bottom:1.5rem;">Chúng tôi luôn sẵn sàng lắng nghe và giải đáp mọi thắc mắc hoặc hỗ trợ nạp/gia hạn thẻ VIP của bạn.</p>
            
            <div style="display:flex; flex-direction:column; gap:10px; text-align:left;">
                <a href="tel:0987654321" style="display:flex; align-items:center; gap:15px; padding:15px; background:var(--bg); border:1px solid var(--border); border-radius:10px; text-decoration:none; color:var(--text); transition:0.2s;">
                    <div style="width:40px; height:40px; background:#dcfce7; color:#166534; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.2rem;"><i class="fas fa-phone-alt"></i></div>
                    <div>
                        <strong style="display:block;">Hotline 24/7</strong>
                        <span style="color:var(--sub); font-size:0.85rem;">0987.654.321</span>
                    </div>
                </a>
                <a href="https://zalo.me/0987654321" target="_blank" style="display:flex; align-items:center; gap:15px; padding:15px; background:var(--bg); border:1px solid var(--border); border-radius:10px; text-decoration:none; color:var(--text); transition:0.2s;">
                    <div style="width:40px; height:40px; background:#dbeafe; color:#1d4ed8; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.2rem;"><i class="fas fa-comment-dots"></i></div>
                    <div>
                        <strong style="display:block;">Chat qua Zalo</strong>
                        <span style="color:var(--sub); font-size:0.85rem;">Elite Support Team</span>
                    </div>
                </a>
                <a href="mailto:support@elitelibrary.com" style="display:flex; align-items:center; gap:15px; padding:15px; background:var(--bg); border:1px solid var(--border); border-radius:10px; text-decoration:none; color:var(--text); transition:0.2s;">
                    <div style="width:40px; height:40px; background:#fee2e2; color:#b91c1c; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:1.2rem;"><i class="fas fa-envelope"></i></div>
                    <div>
                        <strong style="display:block;">Gửi Email</strong>
                        <span style="color:var(--sub); font-size:0.85rem;">support@elitelibrary.com</span>
                    </div>
                </a>
            </div>
            
            <hr style="border:none; border-top:1px dashed var(--border); margin:1.5rem 0;">
            
            <h4 style="margin-bottom:1rem; text-align:left; color:var(--text);"><i class="fas fa-question-circle" style="color:var(--p);"></i> Câu hỏi thường gặp (FAQ)</h4>
            <div style="text-align:left; margin-bottom:1.5rem;">
                <div style="margin-bottom:10px; border:1px solid var(--border); border-radius:10px; overflow:hidden;">
                    <div style="padding:12px 15px; background:var(--bg); font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                        <span style="font-size:0.9rem;">Làm sao để gia hạn thẻ thư viện?</span>
                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                    </div>
                    <div style="padding:15px; display:none; font-size:0.85rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.5;">
                        Bạn có thể liên hệ trực tiếp nhân viên thư viện qua Hotline hoặc Zalo ở trên, hoặc đến quầy lễ tân để tiến hành gia hạn thẻ.
                    </div>
                </div>
                <div style="margin-bottom:10px; border:1px solid var(--border); border-radius:10px; overflow:hidden;">
                    <div style="padding:12px 15px; background:var(--bg); font-weight:600; cursor:pointer; display:flex; justify-content:space-between; align-items:center;" onclick="const ans = this.nextElementSibling; const icon = this.querySelector('i'); if(ans.style.display==='block'){ans.style.display='none';icon.classList.replace('fa-chevron-up','fa-chevron-down');}else{ans.style.display='block';icon.classList.replace('fa-chevron-down','fa-chevron-up');}">
                        <span style="font-size:0.9rem;">Phí phạt khi trả sách muộn là bao nhiêu?</span>
                        <i class="fas fa-chevron-down" style="color:var(--sub); font-size:0.8rem;"></i>
                    </div>
                    <div style="padding:15px; display:none; font-size:0.85rem; color:var(--sub); background:var(--white); border-top:1px solid var(--border); line-height:1.5;">
                        Phí phạt hiện hành là <strong><?=number_format(FINE_RATE)?>đ/ngày</strong> cho mỗi cuốn sách trễ hạn. Số tiền này sẽ được trừ trực tiếp vào tiền cọc sách của bạn khi làm thủ tục trả.
                    </div>
                </div>
            </div>

            <hr style="border:none; border-top:1px dashed var(--border); margin:1.5rem 0;">
            
            <h4 style="margin-bottom:1rem; text-align:left; color:var(--text);"><i class="fas fa-qrcode" style="color:var(--p);"></i> Thanh toán / Nạp thẻ qua QR Code</h4>
            <?php if(!empty($settings['bank_account']) && !empty($settings['bank_name'])): ?>
                <div style="background:var(--bg); border:1px solid var(--border); border-radius:10px; padding:1.5rem; text-align:center; margin-bottom:1.5rem;">
                    <img src="https://img.vietqr.io/image/<?=htmlspecialchars($settings['bank_name'])?>-<?=htmlspecialchars($settings['bank_account'])?>-compact2.png?accountName=<?=urlencode($settings['bank_account_name']??'')?>" style="max-width:200px; border-radius:10px; margin-bottom:10px; box-shadow:0 5px 15px rgba(0,0,0,0.1);">
                    <p style="font-size:0.9rem; margin-bottom:5px;">Ngân hàng: <strong><?=htmlspecialchars($settings['bank_name'])?></strong></p>
                    <p style="font-size:0.9rem; margin-bottom:5px;">STK: <strong><?=htmlspecialchars($settings['bank_account'])?></strong></p>
                    <p style="font-size:0.9rem; margin-bottom:5px;">Chủ TK: <strong><?=htmlspecialchars($settings['bank_account_name'])?></strong></p>
                    <div style="background:#fffbeb; color:#b45309; padding:10px; border-radius:5px; font-size:0.8rem; margin-top:10px; border:1px dashed #f59e0b;">
                        Nội dung CK: <strong>NAP [Mã thẻ hoặc SĐT]</strong> hoặc <strong>THANHTOAN [Mã Thẻ]</strong>
                    </div>
                </div>
            <?php else: ?>
                <p style="font-size:0.9rem; color:var(--sub); text-align:left; margin-bottom:1.5rem;">Thư viện chưa cấu hình thanh toán QR Code. Vui lòng liên hệ trực tiếp để được hỗ trợ.</p>
            <?php endif; ?>

            <hr style="border:none; border-top:1px dashed var(--border); margin:1.5rem 0;">

            <h4 style="margin-bottom:1rem; text-align:left; color:var(--text);"><i class="fas fa-paper-plane" style="color:var(--p);"></i> Hoặc gửi tin nhắn trực tiếp</h4>
            <form method="POST" style="text-align:left;">
                <input type="hidden" name="action" value="send_support_message">
                <input type="text" name="subject" class="input" placeholder="Chủ đề (VD: Tư vấn thẻ VIP, Lỗi mượn sách...)" required style="margin-bottom:10px;">
                <textarea name="message" class="input" style="height:80px; margin-bottom:10px;" placeholder="Mô tả chi tiết vấn đề của bạn để chúng tôi hỗ trợ tốt nhất..." required></textarea>
                <button type="submit" class="btn btn-p" style="width:100%; justify-content:center;">Gửi yêu cầu hỗ trợ</button>
            </form>
        </div>
    </div>

    <!-- MODAL THÔNG BÁO -->
    <?php if(isset($_SESSION['member_id'])): ?>
    <div id="notifModal" class="modal">
        <div class="modal-content" style="max-width:450px;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
                <h3 style="margin:0;"><i class="fas fa-bell" style="color:var(--p);"></i> Thông báo của bạn</h3>
                <button onclick="document.getElementById('notifModal').style.display='none'" class="btn-icon"><i class="fas fa-times"></i></button>
            </div>
            <div style="max-height:350px; overflow-y:auto; margin-bottom:1rem; padding-right:5px;">
                <?php if(empty($myNotifs)): ?>
                    <div style="text-align:center; color:var(--sub); padding:2rem 0;">
                        <i class="far fa-bell-slash" style="font-size:3rem; opacity:0.3; margin-bottom:1rem;"></i>
                        <p>Bạn chưa có thông báo nào.</p>
                    </div>
                <?php else: ?>
                    <?php foreach($myNotifs as $n): ?>
                        <div style="padding:15px; background:<?=$n['is_read']?'var(--bg)':'#f0fdf4'?>; border:1px solid <?=$n['is_read']?'var(--border)':'#bbf7d0'?>; border-radius:10px; margin-bottom:10px;">
                            <h4 style="margin:0 0 5px 0; font-size:0.95rem; color:<?=$n['is_read']?'var(--text)':'#166534'?>;"><?=$n['title']?></h4>
                            <p style="margin:0; font-size:0.85rem; color:var(--sub); line-height:1.4;"><?=$n['message']?></p>
                            <small style="display:block; margin-top:8px; color:#94a3b8; font-size:0.75rem;"><i class="far fa-clock"></i> <?=date('d/m/Y H:i', strtotime($n['created_at']))?></small>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if($unreadCount > 0): ?>
                <form method="POST">
                    <input type="hidden" name="action" value="mark_read_notifs">
                    <button type="submit" class="btn" style="width:100%; justify-content:center; background:var(--p-light); color:var(--p);"><i class="fas fa-check-double"></i> Đánh dấu tất cả đã đọc</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <script>
        function openBorrowRequest(id, title, maxAvail) {
            document.getElementById('borrowBookId').value = id;
            document.getElementById('borrowBookTitle').innerText = 'Mượn sách: ' + title;
            const qtyInput = document.getElementById('onlineBorrowQuantity');
            const maxSpan = document.getElementById('onlineBorrowMax');
            if (maxSpan) {
                maxSpan.innerText = maxAvail;
            }
            if (qtyInput) {
                qtyInput.max = maxAvail;
                qtyInput.value = 1;
            }
            document.getElementById('borrowRequestModal').style.display = 'flex';
        }
        function openReturnModal(id, title, points) {
            document.getElementById('returnBorrowId').value = id;
            document.getElementById('returnModalTitle').innerHTML = '<i class="fas fa-undo-alt"></i> Thu hồi sách: ' + title;
            document.getElementById('returnMemberPoints').innerText = points;
            document.getElementById('usePointsInput').max = points;
            document.getElementById('usePointsInput').value = 0;
            document.getElementById('returnBookModal').style.display = 'flex';
            
            // Reset to normal
            document.querySelector('input[name="condition"][value="normal"]').checked = true;
            document.getElementById('fineAmountDiv').style.display = 'none';
            document.getElementById('returnAction').value = 'return_book';
        }
        function toggleAddress(val) {
            document.getElementById('addressField').style.display = (val === 'Delivery') ? 'block' : 'none';
        }
    </script>

    <script>
        function updateDeposit() {
            const select = document.getElementById('bookSelect');
            const qty = document.getElementById('borrowQuantity').value || 0;
            const depositInput = document.getElementById('borrowDeposit');
            if(select && select.options.length > 0) {
                const opt = select.options[select.selectedIndex];
                if(opt && opt.dataset.price) {
                    depositInput.value = parseInt(opt.dataset.price) * qty;
                } else { depositInput.value = 0; }
            }
        }
    </script>

    <script>
        function openReader(title) {
            document.getElementById('readerBookTitle').innerText = 'Đang đọc: ' + title;
            document.getElementById('readerModal').style.display = 'flex';
        }
        function openTaskModal(id, name) {
            document.getElementById('taskStaffId').value = id;
            document.getElementById('taskStaffTitle').innerText = 'Giao việc cho: ' + name;
            document.getElementById('taskModal').style.display = 'flex';
        }
        function openReviewModal(bookId) {
            document.getElementById('reviewBookId').value = bookId;
            document.getElementById('reviewModal').style.display = 'flex';
        }
        function openReportModal(borrowId, title) {
            document.getElementById('reportBorrowId').value = borrowId;
            document.getElementById('reportModalTitle').innerHTML = '<i class="fas fa-exclamation-triangle" style="color:var(--danger);"></i> Báo cáo: ' + title;
            document.getElementById('reportBookModal').style.display = 'flex';
        }

        function openReceiptModal(id, title, returnDate, deposit, fine, status) {
            document.getElementById('receiptIdTitle').innerText = 'BIÊN LAI ĐIỆN TỬ #RT-' + String(id).padStart(5, '0');
            document.getElementById('receiptBookTitle').innerText = title;
            document.getElementById('receiptReturnDate').innerText = returnDate;
            document.getElementById('receiptStatus').innerText = status === 'lost' ? 'Mất sách' : 'Hoàn tất trả sách';
            
            document.getElementById('receiptDeposit').innerText = new Intl.NumberFormat('vi-VN').format(deposit);
            document.getElementById('receiptFine').innerText = new Intl.NumberFormat('vi-VN').format(fine);
            
            let refund = deposit - fine;
            let totalText = refund >= 0 ? "Hoàn lại Cọc: " + new Intl.NumberFormat('vi-VN').format(refund) + "đ" : "Nộp thêm (Nợ): " + new Intl.NumberFormat('vi-VN').format(Math.abs(refund)) + "đ";
            
            document.getElementById('receiptTotal').innerText = "Tổng kết: " + totalText;
            document.getElementById('receiptModal').style.display = 'flex';
        }

        function downloadReceiptPDF() {
            const element = document.getElementById('receiptPrintArea');
            if (typeof html2pdf === 'undefined') {
                alert('Hệ thống đang tải thư viện hỗ trợ PDF, vui lòng đợi vài giây và thử lại!');
                return;
            }
            const opt = {
                margin:       10,
                filename:     'Bien_Lai_Dien_Tu_' + document.getElementById('receiptIdTitle').innerText.split(' ')[3] + '.pdf',
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2, useCORS: true },
                jsPDF:        { unit: 'mm', format: 'a5', orientation: 'portrait' }
            };
            html2pdf().set(opt).from(element).save();
        }
    </script>
    <script>
        // --- TẢI THẺ THƯ VIỆN VỀ MÁY (DẠNG ẢNH) ---
        function downloadLibraryCard() {
            const card = document.getElementById('digitalLibraryCard');
            if (typeof html2canvas === 'undefined') {
                alert('Hệ thống đang tải thư viện hỗ trợ xuất ảnh, vui lòng đợi vài giây và thử lại!');
                return;
            }
            
            html2canvas(card, { useCORS: true, scale: 2 }).then(canvas => {
                const link = document.createElement('a');
                link.download = 'The_Thu_Vien_Elite_<?= $_SESSION['member_id'] ?? 'Guest' ?>.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
            });
        }
    </script>
    <script>
        function toggleDarkMode() {
            document.body.classList.toggle('dark-theme');
            const isDark = document.body.classList.contains('dark-theme');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
            document.getElementById('themeToggle').innerHTML = isDark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
        }
        if (localStorage.getItem('theme') === 'dark') {
            document.body.classList.add('dark-theme');
            const toggle = document.getElementById('themeToggle');
            if(toggle) toggle.innerHTML = '<i class="fas fa-sun"></i>';
        }
    </script>
    <script>
        function togglePassword(icon) {
            const input = icon.previousElementSibling;
            if (input.type === 'password') {
                input.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                input.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        }
    </script>
    <style>
        .dark-theme {
            --bg: #0f172a; --white: #1e293b; --text: #f1f5f9; --sub: #94a3b8; --border: #334155; background: #020617 !important;
        }
        .dark-theme .card, .dark-theme .sidebar { background: #1e293b !important; color: #f1f5f9; }
        .dark-theme .header { background: rgba(30, 41, 59, 0.8) !important; border-bottom: 1px solid #334155; }
        .dark-theme input, .dark-theme select, .dark-theme textarea { background: #0f172a; color: #f1f5f9; border-color: #334155; }
        .dark-theme table thead { background: #0f172a; color: #94a3b8; }
        .dark-theme table tr:hover { background: rgba(255,255,255,0.02) !important; }
        .dark-theme .badge { background: #334155; color: #f1f5f9; }
        .dark-theme .btn { color: white; }
        .dark-theme .nav-item { color: #94a3b8; }
        .dark-theme .nav-item.active { background: #334155; color: white; }
    </style>
    <!-- ==================== CHATBOT WIDGET ==================== -->
    <div id="chatbot-widget" style="position:fixed; bottom:120px; right:20px; z-index:9999; font-family:sans-serif;">
        <div id="chatbot-window" style="display:none; width:340px; background:white; border-radius:15px; box-shadow:0 10px 25px rgba(0,0,0,0.15); border:1px solid #e2e8f0; overflow:hidden; flex-direction:column; margin-bottom:15px; transition:all 0.3s ease;">
            <div style="background:var(--p); color:white; padding:15px; font-weight:bold; display:flex; justify-content:space-between; align-items:center;">
                <span><i class="fas fa-robot"></i> CSKH & Trợ lý Thư viện</span>
                <button onclick="toggleChat()" style="background:none; border:none; color:white; cursor:pointer;"><i class="fas fa-times"></i></button>
            </div>
            
            <div id="chat-messages" style="height:320px; overflow-y:auto; padding:15px; background:#f8fafc; display:flex; flex-direction:column; gap:10px; font-size:0.9rem;">
                <div style="align-self:flex-start; background:white; padding:10px 15px; border-radius:15px 15px 15px 0; border:1px solid #e2e8f0; max-width:85%; box-shadow: 0 1px 2px rgba(0,0,0,0.05); line-height:1.4;">Xin chào! Mình là Nhân viên CSKH ảo. Bạn cần hỗ trợ gì hôm nay?<br>Hãy chọn một gợi ý bên dưới hoặc gõ câu hỏi nhé!</div>
            </div>
            
            <!-- Quick Replies -->
            <div id="chat-quick-replies" style="padding:10px; background:#f1f5f9; border-top:1px solid #e2e8f0; display:flex; gap:8px; overflow-x:auto; white-space:nowrap; padding-bottom:5px;">
                <button onclick="sendQuickReply('Hướng dẫn mượn online')" style="background:white; border:1px solid var(--p-light); color:var(--p); padding:5px 10px; border-radius:15px; font-size:0.8rem; cursor:pointer; font-weight:600; white-space:nowrap;">📘 Mượn Online</button>
                <button onclick="sendQuickReply('Xem khuyến mãi VIP')" style="background:white; border:1px solid var(--p-light); color:var(--p); padding:5px 10px; border-radius:15px; font-size:0.8rem; cursor:pointer; font-weight:600; white-space:nowrap;">🎁 Ưu đãi VIP</button>
                <button onclick="sendQuickReply('Tư vấn sử dụng')" style="background:white; border:1px solid var(--p-light); color:var(--p); padding:5px 10px; border-radius:15px; font-size:0.8rem; cursor:pointer; font-weight:600; white-space:nowrap;">❓ HD Sử dụng</button>
                <button onclick="sendQuickReply('Gợi ý sách hay')" style="background:white; border:1px solid var(--p-light); color:var(--p); padding:5px 10px; border-radius:15px; font-size:0.8rem; cursor:pointer; font-weight:600; white-space:nowrap;">📚 Gợi ý sách</button>
            </div>
            
            <div style="padding:10px; background:white; border-top:1px solid #e2e8f0; display:flex; gap:10px;">
                <input type="text" id="chat-input" placeholder="Nhập câu hỏi..." style="flex:1; padding:8px 12px; border:1px solid #cbd5e1; border-radius:20px; outline:none;" onkeypress="if(event.key==='Enter') sendChat()">
                <button onclick="sendChat()" style="background:var(--p); color:white; border:none; width:36px; height:36px; border-radius:50%; cursor:pointer; display:flex; align-items:center; justify-content:center;"><i class="fas fa-paper-plane"></i></button>
            </div>
        </div>
        <button id="chatbot-toggle" onclick="toggleChat()" style="float:right; width:60px; height:60px; border-radius:50%; background:var(--p); color:white; border:none; box-shadow:0 4px 15px rgba(0,0,0,0.2); cursor:pointer; font-size:1.5rem; display:flex; align-items:center; justify-content:center; transition:transform 0.2s;">
            <i class="fas fa-headset"></i>
        </button>
    </div>
    
    <style>
        #chat-quick-replies::-webkit-scrollbar { height: 4px; }
        #chat-quick-replies::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
    </style>
    <script>
        function toggleChat() {
            const w = document.getElementById('chatbot-window');
            w.style.display = w.style.display === 'none' ? 'flex' : 'none';
        }
        
        function sendQuickReply(text) {
            document.getElementById('chat-input').value = text;
            sendChat();
        }
        
        async function sendChat() {
            const input = document.getElementById('chat-input');
            const msg = input.value.trim();
            if (!msg) return;
            
            const msgsDiv = document.getElementById('chat-messages');
            
            // Thêm tin nhắn user
            msgsDiv.innerHTML += `<div style="align-self:flex-end; background:var(--p); color:white; padding:10px 15px; border-radius:15px 15px 0 15px; max-width:85%; word-wrap:break-word; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">${msg.replace(/</g, '&lt;')}</div>`;
            input.value = '';
            msgsDiv.scrollTop = msgsDiv.scrollHeight;
            
            // Thêm loading
            const loadingId = 'loading-' + Date.now();
            msgsDiv.innerHTML += `<div id="${loadingId}" style="align-self:flex-start; background:white; padding:10px 15px; border-radius:15px 15px 15px 0; border:1px solid #e2e8f0; color:var(--sub);"><i class="fas fa-circle-notch fa-spin"></i> Đang gõ...</div>`;
            msgsDiv.scrollTop = msgsDiv.scrollHeight;
            
            try {
                const formData = new FormData();
                formData.append('ajax_action', 'chatbot');
                formData.append('message', msg);
                
                const res = await fetch('', { method: 'POST', body: formData });
                const data = await res.json();
                
                document.getElementById(loadingId).remove();
                msgsDiv.innerHTML += `<div style="align-self:flex-start; background:white; padding:10px 15px; border-radius:15px 15px 15px 0; border:1px solid #e2e8f0; max-width:85%; line-height:1.4; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">${data.reply}</div>`;
                msgsDiv.scrollTop = msgsDiv.scrollHeight;
            } catch (e) {
                document.getElementById(loadingId).remove();
                msgsDiv.innerHTML += `<div style="align-self:flex-start; background:#fee2e2; color:#991b1b; padding:10px 15px; border-radius:15px 15px 15px 0; border:1px solid #fecaca; max-width:85%;">Lỗi kết nối, vui lòng thử lại sau.</div>`;
            }
        }
    </script>
    <!-- ======================================================== -->

    <img src="https://upload.wikimedia.org/wikipedia/en/0/05/Hello_kitty_character_portrait.png" class="peek-kitty" alt="Hello Kitty">
</body>
</html>