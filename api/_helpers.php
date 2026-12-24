<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS");
header("Content-Type: application/json; charset=utf-8");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(204);
    exit;
}

date_default_timezone_set("Asia/Ho_Chi_Minh");

// Thư mục data/ giờ chỉ còn giữ khóa ký token (.jwt_secret); dữ liệu đã chuyển sang MySQL
define("DATA_DIR", dirname(__DIR__) . DIRECTORY_SEPARATOR . "data");

// Secret ký token: ưu tiên biến môi trường GODRIVE_JWT_SECRET, nếu không có thì
// tự sinh ngẫu nhiên một lần và lưu vào data/.jwt_secret (thư mục data bị chặn truy cập web).
function load_jwt_secret() {
    $env = getenv("GODRIVE_JWT_SECRET");
    if ($env !== false && strlen($env) >= 16) return $env;

    $file = DATA_DIR . DIRECTORY_SEPARATOR . ".jwt_secret";
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
    if (is_file($file)) {
        $secret = trim((string)file_get_contents($file));
        if (strlen($secret) >= 32) return $secret;
    }
    $secret = bin2hex(random_bytes(32));
    file_put_contents($file, $secret, LOCK_EX);
    return $secret;
}
define("JWT_SECRET", load_jwt_secret());

function body_json() {
    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function fail($message, $code = 400) {
    respond(["error" => $message], $code);
}

function base64url_encode($data) {
    return rtrim(strtr(base64_encode($data), "+/", "-_"), "=");
}

function base64url_decode($data) {
    $remainder = strlen($data) % 4;
    if ($remainder) {
        $data .= str_repeat("=", 4 - $remainder);
    }
    return base64_decode(strtr($data, "-_", "+/"));
}

function make_token($payload) {
    $payload["exp"] = time() + 7 * 24 * 3600;
    $body = base64url_encode(json_encode($payload));
    $sig = base64url_encode(hash_hmac("sha256", $body, JWT_SECRET, true));
    return $body . "." . $sig;
}

function verify_token($token) {
    $parts = explode(".", $token);
    if (count($parts) !== 2) return null;
    [$body, $sig] = $parts;
    $expected = base64url_encode(hash_hmac("sha256", $body, JWT_SECRET, true));
    if (!hash_equals($expected, $sig)) return null;
    $payload = json_decode(base64url_decode($body), true);
    if (!is_array($payload)) return null;
    if (!isset($payload["exp"]) || $payload["exp"] < time()) return null;
    return $payload;
}

function bearer_token() {
    $header = "";
    if (isset($_SERVER["HTTP_AUTHORIZATION"])) {
        $header = $_SERVER["HTTP_AUTHORIZATION"];
    } elseif (isset($_SERVER["REDIRECT_HTTP_AUTHORIZATION"])) {
        $header = $_SERVER["REDIRECT_HTTP_AUTHORIZATION"];
    } elseif (function_exists("apache_request_headers")) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strtolower($k) === "authorization") {
                $header = $v;
                break;
            }
        }
    }
    if (stripos($header, "Bearer ") === 0) {
        return trim(substr($header, 7));
    }
    return null;
}

// Dấu của mật khẩu hiện tại, ghi vào token. Đổi / đặt lại mật khẩu thì dấu đổi theo,
// nên mọi token cấp trước đó hết hiệu lực ngay mà không cần lưu danh sách token.
function password_stamp($hash) {
    return substr(hash("sha256", (string)$hash), 0, 16);
}

// Kiểm tra token và lấy tài khoản trong database: tài khoản đã xóa hoặc đã đổi mật khẩu thì token không dùng được nữa.
// Token của khách và của admin ký bằng cùng một secret, nên BẮT BUỘC phải so role ở đây,
// nếu không khách đăng nhập sẽ gọi được cả API quản trị.
function require_account($role, $table) {
    $token = bearer_token();
    if (!$token) fail("Chưa đăng nhập", 401);
    $payload = verify_token($token);
    if (!$payload) fail("Token không hợp lệ", 401);
    if (($payload["role"] ?? "admin") !== $role) fail("Không có quyền truy cập", 403);
    $account = db_one("SELECT * FROM $table WHERE id = ?", [(int)($payload["id"] ?? 0)]);   // $table là hằng ở 2 hàm dưới
    if (!$account) fail("Tài khoản không tồn tại", 401);
    if (!hash_equals(password_stamp($account["password_hash"]), (string)($payload["pwd"] ?? ""))) {
        fail("Phiên đăng nhập đã hết hạn", 401);
    }
    return $account;
}

// Quyền quản trị. Trả về dòng trong bảng admins.
function require_auth() {
    return require_account("admin", "admins");
}

// Quyền khách hàng đã đăng nhập. Trả về dòng trong bảng customers.
function require_customer() {
    return require_account("customer", "customers");
}

// ===== Chặn dò mật khẩu: sai 5 lần liên tiếp thì khóa 15 phút =====
// Đếm riêng theo tài khoản + địa chỉ IP, để người lạ nhập sai không khóa được chủ tài khoản thật.
const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_SECONDS = 900;

function login_key($scope, $name) {
    return hash("sha256", $scope . "|" . strtolower($name) . "|" . ($_SERVER["REMOTE_ADDR"] ?? ""));
}

// $step: "check" trước khi so mật khẩu, "fail" khi sai, "ok" khi đăng nhập được
function login_guard($step, $key) {
    $locked = false;
    try {
        if ($step === "check") {
            $row = db_one("SELECT fails, last_at FROM login_attempts WHERE id = ?", [$key]);
            $locked = $row && $row["fails"] >= LOGIN_MAX_FAILS && time() - $row["last_at"] < LOGIN_LOCK_SECONDS;
        } elseif ($step === "fail") {
            db_exec("INSERT INTO login_attempts (id, fails, last_at) VALUES (?, 1, ?)
                     ON DUPLICATE KEY UPDATE fails = IF(last_at < ?, 1, fails + 1), last_at = VALUES(last_at)",
                [$key, time(), time() - LOGIN_LOCK_SECONDS]);
            db_exec("DELETE FROM login_attempts WHERE last_at < ?", [time() - 86400]);
        } else {
            db_exec("DELETE FROM login_attempts WHERE id = ?", [$key]);
        }
    } catch (PDOException $e) {
        // Chưa import migrate_login_attempts.sql: vẫn cho đăng nhập như cũ
        error_log("GoDrive login_guard: " . $e->getMessage());
    }
    if ($locked) fail("Bạn nhập sai quá nhiều lần. Vui lòng thử lại sau 15 phút", 429);
}

function method() {
    return strtoupper($_SERVER["REQUEST_METHOD"] ?? "GET");
}

function action() {
    return is_string($_GET["action"] ?? null) ? $_GET["action"] : "";
}

// ===== Validate đầu vào =====
const BOOKING_STATUSES = ["pending", "confirmed", "cancelled"];
const CAR_STATUSES = ["available", "rented", "maintenance"];
const CAR_TYPES = ["Sedan", "SUV", "Hatchback"];
const MAINT_STATUSES = ["scheduled", "in_progress", "completed"];
// Hình thức thanh toán khách chọn khi đặt xe ("COD" giữ lại để đọc dữ liệu cũ)
const PAYMENT_METHODS = ["Tiền mặt", "Chuyển khoản", "Thẻ tín dụng", "Ví MoMo", "ZaloPay", "VNPay", "COD"];
const PAYMENT_STATUSES = ["pending", "paid", "refunded"];
const CAR_COLORS = ["", "purple", "blue", "red", "white", "black", "silver", "teal", "orange"];

function txn_code() {
    return "TXN-" . date("Ymd") . "-" . strtoupper(bin2hex(random_bytes(2)));
}

// Thời điểm thanh toán admin nhập: "Y-m-d H:i" hoặc "Y-m-d\TH:i" (ô datetime-local)
function clean_datetime($value) {
    $value = str_replace("T", " ", trim((string)$value));
    if ($value === "") return "";
    $value = substr($value, 0, 16);
    $d = DateTime::createFromFormat("Y-m-d H:i", $value);
    // So lại chuỗi: PHP tự đổi "2026-13-45" thành một ngày khác thay vì báo lỗi
    if (!$d || $d->format("Y-m-d H:i") !== $value) fail("Thời điểm thanh toán không hợp lệ");
    // Cho lệch 5 phút phòng khi đồng hồ máy admin chạy nhanh hơn server
    if ($d->getTimestamp() > time() + 300) fail("Thời điểm thanh toán không được ở tương lai");
    return $value;
}

function clean_str($value, $max = 200) {
    $value = is_scalar($value) ? trim((string)$value) : "";
    $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', "", $value) ?? "";
    // Cắt theo ký tự UTF-8 (không dùng mbstring vì hosting có thể không bật)
    if (preg_match('/^.{0,' . (int)$max . '}/su', $value, $m)) return $m[0];
    return substr($value, 0, $max);
}

// Chuỗi nhập vào dài quá thì báo lỗi, không lặng lẽ cắt bớt dữ liệu của người dùng
function clean_text($value, $max, $label) {
    $text = clean_str($value, $max + 1);
    if (!preg_match('/^.{0,' . (int)$max . '}$/su', $text)) fail("$label tối đa $max ký tự");
    return $text;
}

// Số nguyên trong khoảng cho phép. Bỏ trống, chữ, số lẻ đều là lỗi (ép kiểu (int) sẽ âm thầm biến chúng thành 0)
function require_int($value, $min, $max, $error) {
    $number = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
    if ($number === false || $number < $min || $number > $max) fail($error);
    return $number;
}

// Email: khớp với EMAIL_RE trong js/app.js và js/admin.js
function valid_email($value) {
    return strlen($value) <= 150 && filter_var($value, FILTER_VALIDATE_EMAIL)
        && preg_match('/^[A-Za-z0-9._%+-]+@(?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,}$/', $value);
}

// Mật khẩu mới: 6-72 byte (bcrypt chỉ dùng 72 byte đầu), không được chỉ gồm khoảng trắng
function check_new_password($password, $label = "Mật khẩu") {
    if (strlen($password) < 6) fail("$label ít nhất 6 ký tự");
    if (strlen($password) > 72) fail("$label quá dài (tối đa 72 ký tự)");
    if (trim($password) === "") fail("$label không được chỉ gồm khoảng trắng");
}

// Phạm vi hoạt động: chỉ 3 thành phố này. Giá trị là tên file dữ liệu quận / phường / phố trong js/addr/
// (trang khách đọc cùng những file đó nên danh sách chọn và phần kiểm tra ở đây luôn khớp nhau).
const SERVICE_CITIES = ["Hà Nội" => "hn", "TP. Hồ Chí Minh" => "hcm", "Đà Nẵng" => "dn"];

// Mã khách gửi lên khi đường/phố của họ không có trong danh sách (tên đường khi đó ghi ở ô chi tiết)
const ADDRESS_OTHER_STREET = "khac";

// Địa chỉ giao xe khách chọn từ danh sách: ["city", "district", "ward", "street", "detail"].
// Kiểm tra từng cấp thuộc đúng cấp trên rồi ghép thành một dòng để lưu:
//   "Số 12, Hàng Bài, Phường Hàng Bài, Quận Hoàn Kiếm, Hà Nội"
// Trả về ["city" => ..., "text" => ...].
function require_address($value) {
    if (!is_array($value)) fail("Vui lòng chọn địa chỉ giao xe");
    $get = fn($key) => clean_str($value[$key] ?? "", 100);

    $city = $get("city");
    if ($city === "") fail("Vui lòng chọn Tỉnh/Thành phố");
    if (!isset(SERVICE_CITIES[$city])) fail("GoDrive chỉ giao xe tại Hà Nội, Đà Nẵng và TP. Hồ Chí Minh");
    $file = dirname(__DIR__) . "/js/addr/" . SERVICE_CITIES[$city] . ".json";
    $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
    if (!$data) fail("Máy chủ thiếu dữ liệu địa chỉ", 500);

    $district = null;
    foreach ($data["districts"] as $d) {
        if ($d["name"] === $get("district")) { $district = $d; break; }
    }
    if (!$district) fail("Vui lòng chọn Quận/Huyện");
    $ward = $get("ward");
    if (!in_array($ward, $district["wards"], true)) fail("Vui lòng chọn Phường/Xã");
    $street = $get("street");
    $other = $street === ADDRESS_OTHER_STREET;
    if (!$other && !in_array($street, $district["streets"], true)) fail("Vui lòng chọn Đường/Phố");

    // Quá dài thì báo lỗi chứ không cắt bớt: địa chỉ bị cắt là giao nhầm chỗ
    $detail = trim(preg_replace('/\s+/u', " ", clean_str($value["detail"] ?? "", 1000)) ?? "", " ,");
    if ($detail === "") fail("Vui lòng nhập địa chỉ chi tiết");
    if (!preg_match('/[\p{L}\p{N}]/u', $detail)) fail("Địa chỉ chi tiết phải có số nhà hoặc tên tòa nhà");
    if (!preg_match('/^.{1,100}$/u', $detail)) fail("Địa chỉ chi tiết tối đa 100 ký tự");
    if ($other && !preg_match('/\p{L}{2,}/u', $detail)) fail("Hãy ghi tên đường/phố trong địa chỉ chi tiết");

    $parts = $other ? [$detail] : [$detail, $street];
    return ["city" => $city, "text" => implode(", ", array_merge($parts, [$ward, $district["name"], $city]))];
}

function valid_date($value) {
    if (!is_string($value)) return false;
    $d = DateTime::createFromFormat("Y-m-d", $value);
    return $d && $d->format("Y-m-d") === $value;
}

// Số di động Việt Nam: 10 số, bắt đầu bằng 03, 05, 07, 08 hoặc 09 (khớp với PHONE_RE trong js/app.js)
const PHONE_ERROR = "Số điện thoại phải gồm 10 số, bắt đầu bằng 03, 05, 07, 08 hoặc 09";
function valid_phone($value) {
    return (bool)preg_match('/^0[35789]\d{8}$/D', $value);
}

// Họ tên: chỉ gồm chữ cái (kể cả tiếng Việt có dấu), các từ cách nhau một khoảng trắng, ít nhất 2 chữ cái
function valid_name($value) {
    if (preg_match_all('/\p{L}/u', $value) < 2) return false;
    return (bool)preg_match('/^[\p{L}\p{M}]+(?: [\p{L}\p{M}]+)*$/u', $value);
}

// Chỉ cho phép ảnh http(s) hoặc để trống.
function clean_image_url($value) {
    $url = is_scalar($value) ? trim((string)$value) : "";
    if ($url === "") return "";
    if (strlen($url) > 2000 || !preg_match('#^https?://[^\s"\'<>]+$#i', $url)) {
        fail("Link ảnh phải bắt đầu bằng http:// hoặc https://");
    }
    return $url;
}

function require_enum($value, $allowed, $label) {
    if (!in_array($value, $allowed, true)) fail("$label không hợp lệ");
    return $value;
}

// ===== Hạng khách hàng =====
// Xếp theo tổng tiền thuê của các đơn ĐÃ XÁC NHẬN. Mức cao nhất là trên 1 tỷ đồng,
// các mức dưới 1 tỷ được xếp tự động theo mốc tiền bên dưới (sửa mốc tại đây và trong js/app.js, js/admin.js).
const CUSTOMER_TIERS = [
    // [mã hạng, số tiền tối thiểu, true = phải VƯỢT QUA mốc (>) thay vì chỉ đạt (>=)]
    ["diamond", 1000000000, true],
    ["platinum", 500000000, false],
    ["gold", 200000000, false],
    ["silver", 50000000, false],
    ["bronze", 0, false]
];

function customer_tier($spent) {
    $spent = (int)$spent;
    foreach (CUSTOMER_TIERS as [$code, $min, $strict]) {
        if ($strict ? $spent > $min : $spent >= $min) return $code;
    }
    return "bronze";
}

function phone_norm($phone) {
    return preg_replace('/\D+/', "", (string)$phone);
}

// ===== Kết nối database và lớp chuyển đổi dữ liệu =====
require_once __DIR__ . "/_db.php";
require_once __DIR__ . "/_models.php";
