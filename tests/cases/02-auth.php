<?php
// ===== Đăng nhập, token, phân quyền =====

// Tự tạo token để thử giả mạo: phải khớp cách ký ở api/_helpers.php
function test_sign(array $payload, $secret = null)
{
    $secret = $secret ?? str_repeat("test-secret-", 4);
    $b64 = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "=");
    $body = $b64(json_encode($payload));
    return $body . "." . $b64(hash_hmac("sha256", $body, $secret, true));
}

T::group("D. Đăng nhập");

T::test("đăng nhập đúng trả token và hồ sơ (không kèm createdAt)", function () {
    $r = T::code(T::req("POST", "/api/login.php", ["username" => "admin", "password" => "admin123"]), 200);
    $j = $r["json"];
    T::truthy(!empty($j["token"]), "phải có token");
    T::eq($j["admin"]["username"] ?? null, "admin");
    T::eq($j["admin"]["id"] ?? null, 1);
    T::truthy(!isset($j["admin"]["createdAt"]), "phản hồi đăng nhập không kèm createdAt");
    T::truthy(!isset($j["admin"]["passwordHash"]) && !str_contains($r["raw"], "$2y$"),
              "KHÔNG được trả về hash mật khẩu");
});

T::test("sai mật khẩu / tài khoản không tồn tại đều trả 401", function () {
    T::err(T::req("POST", "/api/login.php", ["username" => "admin", "password" => "sai"]), 401, "Sai mật khẩu");
    T::err(T::req("POST", "/api/login.php", ["username" => "khongco", "password" => "admin123"]), 401, "không tồn tại");
});

T::test("username phân biệt hoa thường, email thì không", function () {
    T::err(T::req("POST", "/api/login.php", ["username" => "ADMIN", "password" => "admin123"]), 401, "không tồn tại");
    T::code(T::req("POST", "/api/login.php", ["username" => "admin@godrive.vn", "password" => "admin123"]), 200, "đăng nhập bằng email");
    T::code(T::req("POST", "/api/login.php", ["username" => "ADMIN@GODRIVE.VN", "password" => "admin123"]), 200, "email viết hoa");
});

T::test("thiếu thông tin đăng nhập", function () {
    T::err(T::req("POST", "/api/login.php", ["username" => "admin"]), 400, "Thiếu thông tin");
    T::err(T::req("POST", "/api/login.php", ["username" => "", "password" => "x"]), 400, "Thiếu thông tin");
    T::err(T::req("POST", "/api/login.php", ["username" => "admin", "password" => ""]), 400, "Thiếu thông tin");
    T::err(T::req("POST", "/api/login.php", ["username" => "admin", "password" => ["mang"]]), 400, "Thiếu thông tin");
});

T::group("E. Token & phân quyền");

T::test("endpoint cần quyền từ chối khi thiếu/ sai token", function () {
    foreach ([["GET", "/api/orders.php"], ["GET", "/api/users.php"],
              ["GET", "/api/users.php?action=payments"], ["GET", "/api/users.php?action=maintenance"],
              ["GET", "/api/login.php?action=admins"], ["POST", "/api/products.php"],
              ["DELETE", "/api/products.php?id=1"]] as [$m, $p]) {
        T::err(T::req($m, $p, $m === "GET" ? null : []), 401, "Chưa đăng nhập", "$m $p");
    }
});

T::test("token sai định dạng hoặc sai chữ ký bị từ chối", function () {
    foreach (["abc", "a.b.c", "", "....", "eyJhIjoxfQ.sai-chu-ky"] as $t) {
        $r = T::req("GET", "/api/orders.php", null, $t ?: "x");
        T::code($r, 401, "token \"$t\"");
    }
    // chữ ký đúng nhưng sửa phần payload -> phải hỏng
    $good = test_sign(["id" => 1, "username" => "admin", "exp" => time() + 3600]);
    [$body, $sig] = explode(".", $good);
    $tampered = rtrim(strtr(base64_encode(json_encode(["id" => 1, "username" => "hacker", "exp" => time() + 3600])), "+/", "-_"), "=") . "." . $sig;
    T::err(T::req("GET", "/api/orders.php", null, $tampered), 401, "không hợp lệ", "payload bị sửa");
});

T::test("token tự ký đúng khóa thì dùng được, hết hạn thì không", function () {
    $pwd = substr(hash("sha256", T::val("SELECT password_hash FROM admins WHERE id = 1")), 0, 16);
    $ok = test_sign(["id" => 1, "username" => "admin", "pwd" => $pwd, "exp" => time() + 600]);
    T::code(T::req("GET", "/api/orders.php", null, $ok), 200, "token hợp lệ tự ký");
    $expired = test_sign(["id" => 1, "username" => "admin", "pwd" => $pwd, "exp" => time() - 1]);
    T::err(T::req("GET", "/api/orders.php", null, $expired), 401, "không hợp lệ", "token đã hết hạn");
    $noExp = test_sign(["id" => 1, "username" => "admin", "pwd" => $pwd]);
    T::err(T::req("GET", "/api/orders.php", null, $noExp), 401, "không hợp lệ", "token thiếu exp");
    $wrongKey = test_sign(["id" => 1, "username" => "admin", "pwd" => $pwd, "exp" => time() + 600], "khoa-khac-hoan-toan");
    T::err(T::req("GET", "/api/orders.php", null, $wrongKey), 401, "không hợp lệ", "token ký bằng khóa khác");
});

T::test("header Authorization: chấp nhận 'bearer' thường, từ chối dạng khác", function () {
    $tok = T::login();
    T::code(T::req("GET", "/api/orders.php", null, null, ["Authorization: bearer $tok"]), 200, "chữ thường");
    T::code(T::req("GET", "/api/orders.php", null, null, ["Authorization: BEARER $tok"]), 200, "chữ hoa");
    T::err(T::req("GET", "/api/orders.php", null, null, ["Authorization: Basic $tok"]), 401, "Chưa đăng nhập", "Basic");
    T::err(T::req("GET", "/api/orders.php", null, null, ["Authorization: $tok"]), 401, "Chưa đăng nhập", "thiếu tiền tố");
});

T::test("admin đã bị xóa thì token hết dùng được ngay", function () {
    T::seed();
    $admin = T::login();
    $new = T::code(T::req("POST", "/api/login.php?action=admins", [
        "name" => "Tam Thoi", "username" => "tam.thoi", "password" => "matkhau123"], $admin), 200, "tạo admin tạm");
    $tok2 = T::login("tam.thoi", "matkhau123");
    T::code(T::req("GET", "/api/orders.php", null, $tok2), 200, "admin mới dùng được");
    T::code(T::req("DELETE", "/api/login.php?action=admins&id=" . $new["json"]["id"], null, $admin), 200, "xóa admin mới");
    foreach (["/api/orders.php", "/api/users.php", "/api/login.php?action=me"] as $u) {
        T::err(T::req("GET", $u, null, $tok2), 401, "không tồn tại", $u);
    }
    T::err(T::req("POST", "/api/login.php?action=admins", ["name" => "Cửa Sau", "username" => "cuasau", "password" => "matkhau123"], $tok2),
        401, "không tồn tại", "không tạo được admin mới");
    T::seed();
});

T::test("token thiếu dấu mật khẩu (cấp từ bản cũ) phải đăng nhập lại", function () {
    $old = test_sign(["id" => 1, "username" => "admin", "exp" => time() + 600]);
    T::err(T::req("GET", "/api/orders.php", null, $old), 401, "hết hạn");
});
