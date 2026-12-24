<?php
// ===== Kiểm tra dữ liệu nhập: mỗi ô trên giao diện đều phải được server kiểm tra lại =====

T::group("ZA. Kiểm tra dữ liệu nhập");

T::test("email: chỉ nhận địa chỉ có tên miền thật, tối đa 150 ký tự", function () {
    T::seed();
    $go = fn($e) => T::req("POST", "/api/auth.php?action=register", reg(["email" => $e]));
    foreach (["abc", "a@b", "a@b.c", "a b@c.com", "a..b@c.com", ".a@c.com", "a@-.com", "a@c..com", "tên@c.com", "a@c.com, b@c.com"] as $e) {
        T::err($go($e), 400, "Email không hợp lệ", $e);
    }
    T::err($go(str_repeat("a", 140) . "@example.com"), 400, "Email tối đa 150");
    T::code($go("Ten.Khach+thue_xe@mail.example.com.vn"), 201, "email hợp lệ");
});

T::test("họ tên: ít nhất 2 chữ cái, tối đa 100 ký tự", function () {
    T::seed();
    foreach (["A", "Đ", "1234", "Lê Văn 2", "---"] as $n) {
        T::err(T::req("POST", "/api/auth.php?action=register", reg(["name" => $n])), 400, "Họ tên", $n);
        T::err(book(bk(["customerName" => $n])), 400, "Họ tên", "đặt xe: $n");
    }
    T::err(T::req("POST", "/api/auth.php?action=register", reg(["name" => str_repeat("a", 101)])), 400, "Họ tên tối đa 100");
    T::code(T::req("POST", "/api/auth.php?action=register", reg(["name" => "Lê"])), 201, "tên 2 chữ cái");
});

T::test("số điện thoại khi đăng ký theo cùng quy tắc với khi đặt xe", function () {
    T::seed();
    foreach (["912345678", "0123456789", "09123456789", "+84912345678", "0912 345 678", "abc"] as $p) {
        T::err(T::req("POST", "/api/auth.php?action=register", reg(["phone" => $p])), 400, "Số điện thoại", $p);
    }
});

T::test("mật khẩu mới: 6-72 byte, không chỉ gồm khoảng trắng — ở cả khách lẫn admin", function () {
    T::seed();
    $tok = T::customer();
    $adm = T::login();
    $all = [
        "đăng ký"      => fn($p) => T::req("POST", "/api/auth.php?action=register", reg(["password" => $p])),
        "khách đổi"    => fn($p) => T::req("POST", "/api/auth.php?action=change-password", ["oldPassword" => "matkhau123", "newPassword" => $p], $tok),
        "admin đổi"    => fn($p) => T::req("POST", "/api/login.php?action=change-password", ["oldPassword" => "admin123", "newPassword" => $p], $adm),
        "tạo admin"    => fn($p) => T::req("POST", "/api/login.php?action=admins", ["username" => "nhanvien9", "name" => "NV", "password" => $p], $adm),
    ];
    foreach ($all as $where => $go) {
        T::err($go("12345"), 400, "ít nhất 6", $where);
        T::err($go(str_repeat("a", 73)), 400, "quá dài", $where);
        T::err($go("        "), 400, "khoảng trắng", $where);
    }
    T::truthy(T::login() !== null, "mật khẩu admin không bị đổi");
});

T::test("ngày đặt xe: chỉ đặt trước tối đa 1 năm", function () {
    T::seed();
    T::err(book(bk(["startDate" => d(370), "endDate" => d(372)])), 400, "tối đa 1 năm");
    T::err(book(bk(["startDate" => "9999-01-01", "endDate" => "9999-01-02"])), 400, "tối đa 1 năm");
    T::code(book(bk(["startDate" => d(360), "endDate" => d(362)])), 200, "trong vòng 1 năm");
});

T::test("địa chỉ chi tiết phải có chữ hoặc số", function () {
    T::seed();
    foreach (["---", "!!!", "..."] as $x) {
        T::err(book(bk(["deliveryAddress" => addr("Hà Nội", ["detail" => $x])])), 400, "số nhà", $x);
    }
});

T::test("thông tin xe: giá và số chỗ phải là số nguyên, hãng bắt buộc, link ảnh không có khoảng trắng", function () {
    T::seed();
    $tok = T::login();
    $before = T::fingerprint();
    $post = fn($o) => T::req("POST", "/api/products.php", array_merge(["name" => "X", "brand" => "Kia", "price" => 500000], $o), $tok);
    foreach (["", null, "abc", "500k", 1000.5, true, ["1"]] as $v) T::err($post(["price" => $v]), 400, "Giá thuê", json_encode($v));
    foreach (["", "bốn", 4.5, true] as $v) T::err($post(["seats" => $v]), 400, "Số chỗ", json_encode($v));
    T::err($post(["brand" => "  "]), 400, "hãng xe");
    T::err($post(["rating" => "tốt"]), 400, "Điểm đánh giá");
    foreach (["https://a.com/x y.jpg", "https://", 'https://a.com/"onerror="x'] as $v) T::err($post(["image" => $v]), 400, "Link ảnh", $v);
    T::eq(T::fingerprint(), $before, "không ghi gì");
});

T::test("bảo dưỡng: hạng mục bắt buộc, chi phí hợp lệ, sửa riêng một đầu ngày vẫn được so", function () {
    T::seed();
    $tok = T::login();
    $post = fn($o) => T::req("POST", "/api/users.php?action=maintenance", array_merge(["carId" => 4, "type" => "Rửa xe"], $o), $tok);
    T::err($post(["type" => "  "]), 400, "hạng mục");
    T::err($post(["type" => str_repeat("a", 101)]), 400, "Hạng mục tối đa 100");
    foreach (["", "abc", 1.5, -1, 5000000000] as $v) T::err($post(["cost" => $v]), 400, "Chi phí", json_encode($v));
    $url = "/api/users.php?action=maintenance&id=1";   // 2026-09-18 -> 2026-09-20
    T::err(T::req("PATCH", $url, ["endDate" => "2026-09-17"], $tok), 400, "Ngày bảo trì");
    T::err(T::req("PATCH", $url, ["startDate" => "2026-09-21"], $tok), 400, "Ngày bảo trì");
    T::err(T::req("PATCH", $url, ["type" => ""], $tok), 400, "hạng mục");
    T::code(T::req("PATCH", $url, ["endDate" => "2026-09-25"], $tok), 200, "ngày hợp lệ");
});

T::test("tham số lạ trên URL không làm hỏng phản hồi JSON", function () {
    foreach (["/api/products.php?status[]=a", "/api/products.php?location[x]=1", "/api/products.php?action[]=a"] as $u) {
        $r = T::code(T::req("GET", $u), 200, $u);
        T::truthy(is_array($r["json"]) && count($r["json"]) > 0, "$u phải trả JSON hợp lệ");
    }
});

T::test("quy tắc email và số điện thoại trong JS trùng với PHP", function () {
    $app = file_get_contents(T::$root . "/js/app.js");
    $admin = file_get_contents(T::$root . "/js/admin.js");
    preg_match('/const EMAIL_RE = (.*);/', $app, $a);
    preg_match('/const EMAIL_RE = (.*);/', $admin, $b);
    T::truthy(!empty($a[1]) && trim($a[1]) === trim($b[1] ?? ""), "EMAIL_RE ở hai trang phải giống nhau");
    T::truthy(strpos($app, 'const PHONE_RE = /^0[35789]\\d{8}$/;') !== false, "PHONE_RE trong app.js");
    T::truthy(strpos(file_get_contents(T::$root . "/api/_helpers.php"), "'/^0[35789]\\d{8}\$/D'") !== false, "valid_phone trong _helpers.php");
    T::seed();
});
