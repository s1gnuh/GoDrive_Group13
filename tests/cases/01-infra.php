<?php
// ===== Hạ tầng: định tuyến, chặn truy cập, CORS =====

T::group("A. Định tuyến & trang tĩnh");

T::test("trang khách trả về HTML", function () {
    $r = T::code(T::req("GET", "/"), 200);
    T::truthy(str_contains($r["raw"], "GoDrive"), "trang chủ phải chứa chữ GoDrive");
    T::truthy(str_contains($r["ctype"], "text/html"), "content-type phải là text/html, nhận " . $r["ctype"]);
});

T::test("/admin và /admin.html cùng trả về trang quản trị", function () {
    $a = T::code(T::req("GET", "/admin"), 200);
    $b = T::code(T::req("GET", "/admin.html"), 200);
    T::eq(strlen($a["raw"]), strlen($b["raw"]), "hai đường dẫn phải cùng nội dung");
    T::truthy(str_contains($a["raw"], "GoDrive Admin"), "phải là trang admin");
});

T::test("trang tuyên bố miễn trừ và version.json", function () {
    T::code(T::req("GET", "/disclaimer.html"), 200);
    $v = T::code(T::req("GET", "/version.json"), 200);
    T::truthy(isset($v["json"]["version"]) && is_string($v["json"]["version"]), "version.json phải có khóa version dạng chuỗi");
});

T::test("tài nguyên tĩnh phục vụ được", function () {
    foreach (["/css/style.css" => "text/css", "/css/admin.css" => "text/css",
              "/js/app.js" => "javascript", "/js/admin.js" => "javascript",
              "/js/car-art.js" => "javascript", "/img/brands/toyota.png" => "image/png"] as $path => $type) {
        $r = T::code(T::req("GET", $path), 200, $path);
        T::truthy(str_contains($r["ctype"], $type), "$path: content-type mong chứa $type, nhận " . $r["ctype"]);
    }
});

T::test("đường dẫn không tồn tại trả 404", function () {
    T::code(T::req("GET", "/khong-co-trang-nay"), 404);
    T::code(T::req("GET", "/js/khong-co.js"), 404);
});

T::group("B. Chặn truy cập tệp nhạy cảm");

T::test("thư mục data/, database/ và dotfile bị chặn", function () {
    foreach (["/data/admins.json", "/data/cars.json", "/data/.jwt_secret",
              "/database/schema.sql", "/database/migrate_json.php",
              "/router.php", "/.gitignore", "/.htaccess"] as $p) {
        T::code(T::req("GET", $p), 403, $p);
    }
});

T::test("không có đường vòng qua ../ hoặc URL mã hóa", function () {
    foreach (["/data/../data/admins.json", "/api/../data/admins.json",
              "/%2e%2e/data/admins.json", "/data%2fadmins.json"] as $p) {
        $r = T::req("GET", $p);
        T::truthy($r["code"] !== 200 || !str_contains($r["raw"], "passwordHash"),
                  "$p (HTTP {$r['code']}) không được trả nội dung admins.json");
    }
});

T::test("tệp nội bộ trong /api không lộ mã nguồn", function () {
    foreach (["/api/_config.php", "/api/_db.php", "/api/_helpers.php", "/api/_models.php"] as $p) {
        $r = T::req("GET", $p);
        T::eq(trim($r["raw"]), "", "$p phải trả về rỗng (không lộ mã nguồn)");
        foreach (["getenv", "password", "PDO", "function db("] as $needle) {
            T::truthy(!str_contains($r["raw"], $needle), "$p làm lộ mã nguồn (thấy \"$needle\")");
        }
    }
});

T::group("C. Giao thức HTTP của API");

T::test("CORS và kiểu nội dung JSON", function () {
    $r = T::code(T::req("GET", "/api/products.php"), 200);
    T::truthy(stripos($r["headers"], "Access-Control-Allow-Origin: *") !== false, "thiếu header CORS");
    T::truthy(stripos($r["ctype"], "application/json") !== false, "content-type phải là application/json");
});

T::test("OPTIONS (preflight) trả 204 ở cả 4 endpoint", function () {
    foreach (["login", "products", "orders", "users"] as $e) {
        $r = T::code(T::req("OPTIONS", "/api/$e.php"), 204, $e);
        T::eq(trim($r["raw"]), "", "$e: thân phản hồi preflight phải rỗng");
    }
});

T::test("phương thức không hỗ trợ trả 405", function () {
    $tok = T::login();
    T::err(T::req("PUT", "/api/login.php?action=zzz", [], $tok), 405, "Không hỗ trợ");
    T::err(T::req("DELETE", "/api/orders.php?action=zzz", [], $tok), 405, "Không hỗ trợ");
    T::err(T::req("POST", "/api/users.php?action=zzz", [], $tok), 405, "Không hỗ trợ");
});

T::test("thân JSON hỏng được coi như rỗng, không gây lỗi 500", function () {
    $r = T::req("POST", "/api/orders.php", "{khong-phai-json", T::customer());
    T::err($r, 400, "Thiếu thông tin");
    $r2 = T::req("POST", "/api/login.php", "[]");
    T::err($r2, 400, "Thiếu thông tin");
});
