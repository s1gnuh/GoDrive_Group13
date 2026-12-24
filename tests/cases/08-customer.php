<?php
// ===== Tài khoản khách hàng: đăng ký, đăng nhập, phân quyền, cấp lại mật khẩu =====

/** thông tin đăng ký hợp lệ, cho phép ghi đè từng trường */
function reg(array $over = []) {
    return array_merge([
        "name" => "Trần Thị Mới", "email" => "moi@example.com",
        "phone" => "0901234567", "password" => "matkhau123",
    ], $over);
}

T::group("V. Tài khoản khách hàng");

T::test("đăng ký xong dùng được ngay, không cần xác nhận email", function () {
    T::seed();
    $r = T::code(T::req("POST", "/api/auth.php?action=register", reg()), 201);
    T::eq($r["json"]["customer"]["email"], "moi@example.com");
    T::truthy(strpos($r["raw"], '$2y$') === false, "không lộ hash mật khẩu");
    $me = T::code(T::req("GET", "/api/auth.php?action=me", null, $r["json"]["token"]), 200)["json"];
    T::eq($me["name"], "Trần Thị Mới");
    T::truthy(password_verify("matkhau123", T::val("SELECT password_hash FROM customers WHERE email = 'moi@example.com'")), "lưu bằng bcrypt");
    T::code(T::req("POST", "/api/orders.php", bk(), $r["json"]["token"]), 200, "đặt xe được ngay");
});

T::test("đăng ký: từ chối thông tin sai và không ghi gì", function () {
    T::seed();
    $before = T::fingerprint();
    foreach (["name", "email", "phone", "password"] as $k) {
        T::err(T::req("POST", "/api/auth.php?action=register", reg([$k => ""])), 400, "Thiếu thông tin", "thiếu $k");
    }
    foreach (["abc", "a@b", "a@@b.com", "@example.com"] as $e) {
        T::err(T::req("POST", "/api/auth.php?action=register", reg(["email" => $e])), 400, "Email không hợp lệ", $e);
    }
    T::err(T::req("POST", "/api/auth.php?action=register", reg(["name" => "A3"])), 400, "Họ tên");
    T::err(T::req("POST", "/api/auth.php?action=register", reg(["phone" => "123"])), 400, "Số điện thoại");
    T::err(T::req("POST", "/api/auth.php?action=register", reg(["password" => "12345"])), 400, "ít nhất 6");
    T::eq(T::fingerprint(), $before, "vân tay dữ liệu phải không đổi");
});

T::test("email đã có tài khoản thì không đăng ký lại được (không phân biệt hoa thường)", function () {
    T::seed();
    T::code(T::req("POST", "/api/auth.php?action=register", reg()), 201);
    T::err(T::req("POST", "/api/auth.php?action=register", reg(["email" => "MOI@example.com", "password" => "khac123"])), 409, "đã được đăng ký");
    T::eq((int)T::val("SELECT COUNT(*) FROM customers WHERE email = 'moi@example.com'"), 1);
});

T::test("HIỆN TRẠNG: khách cũ chưa có mật khẩu đăng ký thì nhận lại đơn cũ (không xác nhận email)", function () {
    T::seed();
    $r = T::code(T::req("POST", "/api/auth.php?action=register", reg(["email" => "mot@example.com"])), 201)["json"];
    T::eq($r["customer"]["id"], 1, "dùng lại hồ sơ cũ");
    $list = T::req("GET", "/api/orders.php?action=lookup", null, $r["token"])["json"]["bookings"];
    T::eq(count($list), 3, "vẫn còn 3 đơn cũ");
});

T::test("đăng nhập: đúng thì có token, sai mật khẩu và email lạ báo giống nhau", function () {
    T::seed();
    T::customer();
    $r = T::code(T::req("POST", "/api/auth.php?action=login", ["email" => "kiem.thu@example.com", "password" => "matkhau123"]), 200)["json"];
    T::truthy(!empty($r["token"]), "phải có token");
    $a = T::err(T::req("POST", "/api/auth.php?action=login", ["email" => "kiem.thu@example.com", "password" => "saibet"]), 401);
    $b = T::err(T::req("POST", "/api/auth.php?action=login", ["email" => "la@example.com", "password" => "saibet"]), 401);
    $c = T::err(T::req("POST", "/api/auth.php?action=login", ["email" => "mot@example.com", "password" => "saibet"]), 401, null, "khách chưa tạo tài khoản");
    T::eq($a["json"], $b["json"], "không lộ email nào đã đăng ký");
    T::eq($a["json"], $c["json"]);
});

T::test("token khách KHÔNG gọi được API quản trị, token admin không dùng làm khách", function () {
    T::seed();
    $tok = T::customer();
    $before = T::fingerprint();
    foreach ([["GET", "/api/orders.php"], ["PATCH", "/api/orders.php?id=100"], ["GET", "/api/users.php"],
              ["GET", "/api/users.php?action=payments"], ["GET", "/api/users.php?action=maintenance"],
              ["POST", "/api/users.php?action=reset-password&id=1"], ["GET", "/api/login.php?action=admins"],
              ["GET", "/api/login.php?action=me"], ["POST", "/api/login.php?action=change-password"],
              ["POST", "/api/products.php"], ["DELETE", "/api/products.php?id=1"]] as [$m, $p]) {
        T::err(T::req($m, $p, $m === "GET" ? null : [], $tok), 403, "Không có quyền", "$m $p");
    }
    T::eq(T::fingerprint(), $before, "không thay đổi dữ liệu nào");
    T::err(T::req("GET", "/api/auth.php?action=me", null, T::login()), 403, "Không có quyền");
});

T::test("tài khoản đã bị xóa thì token hết dùng được", function () {
    T::seed();
    $tok = T::customer();
    T::exec("DELETE FROM customers WHERE email = 'kiem.thu@example.com'");
    T::err(T::req("GET", "/api/auth.php?action=me", null, $tok), 401, "không tồn tại");
});

T::test("admin cấp mật khẩu tạm: mật khẩu cũ hết tác dụng, mật khẩu tạm dùng được", function () {
    T::seed();
    T::customer();
    $id = T::val("SELECT id FROM customers WHERE email = 'kiem.thu@example.com'");
    $adm = T::login();
    T::err(T::req("POST", "/api/users.php?action=reset-password&id=$id", []), 401);
    T::err(T::req("POST", "/api/users.php?action=reset-password&id=1", [], $adm), 400, "chưa tạo tài khoản");
    T::err(T::req("POST", "/api/users.php?action=reset-password&id=99999", [], $adm), 404);
    $temp = T::code(T::req("POST", "/api/users.php?action=reset-password&id=$id", [], $adm), 200)["json"]["tempPassword"];
    T::err(T::req("POST", "/api/auth.php?action=login", ["email" => "kiem.thu@example.com", "password" => "matkhau123"]), 401);
    T::code(T::req("POST", "/api/auth.php?action=login", ["email" => "kiem.thu@example.com", "password" => $temp]), 200);
});

T::test("mã QR trên form đặt xe chỉ là minh họa và luôn có dòng chú thích", function () {
    $src = file_get_contents(T::$root . "/js/app.js");
    T::truthy(preg_match('/function fakeQrSvg.*?\n\}\r?\n/s', $src, $m) === 1, "phải có fakeQrSvg");
    T::truthy(strpos($m[0] ?? "", "DEMO") !== false, "mã QR phải ghi DEMO");
    T::truthy(!preg_match('~https?://|fetch\(|<img~', $m[0] ?? ""), "mã QR không được chứa hay tải đường dẫn nào");
    T::truthy(strpos($src, 'method === "Tiền mặt") return ""') !== false, "tiền mặt thì không hiện QR");
    T::truthy(strpos($src, 'esc(t("payQrNote"))') !== false, "có dòng chú thích dưới mã QR");
    T::seed();
});
