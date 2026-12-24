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
            "role"  => "customer",
            "pwd"   => password_stamp($customer["password_hash"])
        ]),
        "customer" => customer_out($customer)
    ];
}

if ($method === "POST" && $action === "register") {
    $body = body_json();
    $name = preg_replace('/\s+/u', " ", clean_text($body["name"] ?? "", 100, "Họ tên"));
    $email = clean_text($body["email"] ?? "", 150, "Email");
    $phone = clean_str($body["phone"] ?? "", 20);
    $password = is_string($body["password"] ?? null) ? $body["password"] : "";

    if ($name === "" || $email === "" || $phone === "" || $password === "") fail("Thiếu thông tin đăng ký");
    if (!valid_name($name)) fail("Họ tên chỉ được chứa chữ cái, ít nhất 2 chữ");
    if (!valid_email($email)) fail("Email không hợp lệ");
    if (!valid_phone($phone)) fail(PHONE_ERROR);
    check_new_password($password);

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

    $key = login_key("customer", $email);
    login_guard("check", $key);
    $customer = db_one("SELECT * FROM customers WHERE email = ? LIMIT 1", [$email]);

    // Cùng một thông báo cho "email chưa đăng ký" và "sai mật khẩu":
    // không để người ngoài dò được email nào đã có tài khoản.
    if (!$customer
        || $customer["password_hash"] === null
        || !password_verify($password, $customer["password_hash"])) {
        login_guard("fail", $key);
        fail("Email hoặc mật khẩu không đúng", 401);
    }
    login_guard("ok", $key);
    respond(customer_session($customer));
}

// Kiểm tra token còn hiệu lực và lấy lại thông tin mới nhất (tên, hạng, tổng tiền thuê)
if ($method === "GET" && ($action === "me" || $action === "")) {
    respond(customer_out(require_customer()));
}

// Khách tự đổi mật khẩu (nhất là sau khi admin cấp mật khẩu tạm qua điện thoại)
if ($method === "POST" && $action === "change-password") {
    $account = require_customer();
    $body = body_json();
    $old = is_string($body["oldPassword"] ?? null) ? $body["oldPassword"] : "";
    $new = is_string($body["newPassword"] ?? null) ? $body["newPassword"] : "";
    if ($old === "") fail("Vui lòng nhập mật khẩu hiện tại");
    check_new_password($new, "Mật khẩu mới");
    if ($account["password_hash"] === null || !password_verify($old, $account["password_hash"])) fail("Mật khẩu hiện tại không đúng");
    if ($new === $old) fail("Mật khẩu mới phải khác mật khẩu hiện tại");
    $account["password_hash"] = password_hash($new, PASSWORD_BCRYPT);
    db_exec("UPDATE customers SET password_hash = ? WHERE id = ?", [$account["password_hash"], $account["id"]]);
    // Mọi phiên cũ hết hiệu lực; trả token mới để riêng phiên đang dùng không bị đăng xuất
    respond(["success" => true] + customer_session($account));
}

// Khách tự đổi địa chỉ giao xe đã lưu (cùng cấu trúc với deliveryAddress khi đặt xe). Gửi null = xóa địa chỉ.
// Không ảnh hưởng các đơn đã đặt: mỗi đơn giữ địa chỉ riêng (bookings.delivery_address).
if ($method === "PATCH" && $action === "address") {
    $account = require_customer();
    $raw = body_json()["address"] ?? null;
    $address = $raw === null ? null : require_address($raw)["text"];
    db_exec("UPDATE customers SET address = ? WHERE id = ?", [$address, $account["id"]]);
    respond(customer_out(db_one("SELECT * FROM customers WHERE id = ?", [$account["id"]])));
}

fail("Không hỗ trợ yêu cầu này", 405);
