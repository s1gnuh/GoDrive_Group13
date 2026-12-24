<?php
// =====================================================================
// Đăng nhập / đăng ký cho KHÁCH HÀNG (người đi thuê xe).
// Dùng email + mật khẩu, không cần xác nhận email: đăng ký xong dùng được ngay.
// Tài khoản quản trị nằm ở api/login.php, hoàn toàn tách biệt.
// =====================================================================
require_once __DIR__ . "/_helpers.php";

$method = method();
$action = action();

// role = "customer" để token này KHÔNG dùng được cho các API quản trị (xem require_auth).
function customer_session($customer) {
    return [
        "token"    => make_token([
            "id"    => (int)$customer["id"],
            "email" => $customer["email"],
            "role"  => "customer"
        ]),
        "customer" => customer_out($customer)
    ];
}

if ($method === "POST" && $action === "register") {
    $body = body_json();
    $name = preg_replace('/\s+/u', " ", clean_str($body["name"] ?? "", 100));
    $email = clean_str($body["email"] ?? "", 150);
    $phone = clean_str($body["phone"] ?? "", 20);
    $password = is_string($body["password"] ?? null) ? $body["password"] : "";

    if ($name === "" || $email === "" || $phone === "" || $password === "") fail("Thiếu thông tin đăng ký");
    if (!valid_name($name)) fail("Họ tên chỉ được chứa chữ cái");
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) fail("Email không hợp lệ");
    if (!valid_phone($phone)) fail("Số điện thoại chỉ được gồm 9-10 chữ số");
    if (strlen($password) < 6) fail("Mật khẩu ít nhất 6 ký tự");

    // Chỉ lưu bcrypt, không bao giờ lưu mật khẩu gốc
    $hash = password_hash($password, PASSWORD_BCRYPT);

    $customer = db_tx(function () use ($name, $email, $phone, $hash) {
        // FOR UPDATE khóa theo email: 2 người đăng ký cùng email cùng lúc sẽ phải xếp hàng.
        // Cột email UNIQUE trong database vẫn là lớp bảo vệ cuối cùng.
        $existing = db_one("SELECT * FROM customers WHERE email = ? FOR UPDATE", [$email]);
        if ($existing) {
            if ($existing["password_hash"] !== null) fail("Email này đã được đăng ký", 409);
            // Email đã từng đặt xe nhưng chưa có mật khẩu -> tạo mật khẩu cho chính khách đó,
            // nhờ vậy các đơn đã đặt trước đây vẫn thuộc về tài khoản này.
            db_exec("UPDATE customers SET name = ?, phone = ?, password_hash = ? WHERE id = ?",
                [$name, $phone, $hash, $existing["id"]]);
            return db_one("SELECT * FROM customers WHERE id = ?", [$existing["id"]]);
        }
        $id = db_insert(
            "INSERT INTO customers (name, email, phone, joined_at, password_hash)
             VALUES (?, ?, ?, CURDATE(), ?)",
            [$name, $email, $phone, $hash]
        );
        return db_one("SELECT * FROM customers WHERE id = ?", [$id]);
    });

    respond(customer_session($customer), 201);
}

if ($method === "POST" && ($action === "login" || $action === "")) {
    $body = body_json();
    $email = clean_str($body["email"] ?? "", 150);
    $password = is_string($body["password"] ?? null) ? $body["password"] : "";
    if ($email === "" || $password === "") fail("Thiếu email hoặc mật khẩu");

    $customer = db_one("SELECT * FROM customers WHERE email = ? LIMIT 1", [$email]);

    // Cùng một thông báo cho "email chưa đăng ký" và "sai mật khẩu":
    // không để người ngoài dò được email nào đã có tài khoản.
    if (!$customer
        || $customer["password_hash"] === null
        || !password_verify($password, $customer["password_hash"])) {
        fail("Email hoặc mật khẩu không đúng", 401);
    }
    respond(customer_session($customer));
}

// Kiểm tra token còn hiệu lực và lấy lại thông tin mới nhất (tên, hạng, tổng tiền thuê)
if ($method === "GET" && ($action === "me" || $action === "")) {
    respond(customer_out(require_customer()));
}

// Khách tự đổi địa chỉ giao xe đã lưu. Gửi chuỗi rỗng = xóa địa chỉ.
// Không ảnh hưởng các đơn đã đặt: mỗi đơn giữ địa chỉ riêng (bookings.delivery_address).
if ($method === "PATCH" && $action === "address") {
    $account = require_customer();
    $raw = clean_str(body_json()["address"] ?? "", 1000);
    $address = $raw === "" ? null : require_address($raw);
    db_exec("UPDATE customers SET address = ? WHERE id = ?", [$address, $account["id"]]);
    respond(customer_out(db_one("SELECT * FROM customers WHERE id = ?", [$account["id"]])));
}

fail("Không hỗ trợ yêu cầu này", 405);
