<?php
// ===== Bền vững: SQL injection, Unicode, khóa dòng, đồng bộ hằng số =====

T::group("R. SQL injection & ký tự đặc biệt");

T::test("chuỗi tấn công trong tham số URL không phá được truy vấn", function () {
    T::seed();
    $before = T::fingerprint();
    $payloads = [
        "available' OR '1'='1",
        "'; DROP TABLE cars; --",
        "\" OR \"\"=\"",
        "1 UNION SELECT password_hash FROM admins",
        "available'/**/OR/**/1=1#",
        "%27%20OR%201%3D1",
    ];
    foreach ($payloads as $p) {
        $r = T::req("GET", "/api/products.php?status=" . rawurlencode($p));
        T::eq($r["code"], 200, "status=\"$p\" vẫn trả 200");
        T::eq(count($r["json"]), 0, "status=\"$p\" không được khớp xe nào");
        T::truthy(stripos($r["raw"], "$2y$") === false, "không rò hash: \"$p\"");
        T::truthy(stripos($r["raw"], "SQL") === false && stripos($r["raw"], "syntax") === false,
            "không rò lỗi SQL: \"$p\"");
        $r2 = T::req("GET", "/api/products.php?location=" . rawurlencode($p));
        T::eq(count($r2["json"]), 0, "location=\"$p\"");
        $r3 = T::req("GET", "/api/products.php?type=" . rawurlencode($p));
        T::eq(count($r3["json"]), 0, "type=\"$p\"");
    }
    T::eq((int)T::val("SELECT COUNT(*) FROM cars"), 6, "bảng cars còn nguyên");
    T::eq(T::fingerprint(), $before, "không dòng nào bị thay đổi");
});

T::test("chuỗi tấn công trong thân JSON được lưu nguyên văn, không thực thi", function () {
    T::seed();
    $tok = T::login();
    $evil = "Xe '; DROP TABLE bookings; -- <script>alert(1)</script>";
    $r = T::code(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => $evil, "price" => 500000], $tok), 200)["json"];
    T::eq($r["name"], $evil, "lưu và trả lại đúng nguyên văn, không escape sai");
    T::eq(T::val("SELECT name FROM cars WHERE id = ?", [$r["id"]]), $evil, "trong DB cũng nguyên văn");
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings"), 6, "bảng bookings còn nguyên");
    T::truthy(strpos(T::req("GET", "/api/products.php")["raw"], "<script>") !== false,
        "API trả JSON thô — việc chống XSS nằm ở esc() phía giao diện");
});

T::test("đăng nhập và tra cứu không bị vượt qua bằng SQL injection", function () {
    T::seed();
    foreach (["admin' --", "admin' OR '1'='1", "' OR 1=1 -- ", "admin'/*"] as $u) {
        $r = T::req("POST", "/api/login.php", ["username" => $u, "password" => "saibet"]);
        T::truthy($r["code"] === 401, "username \"$u\" phải bị từ chối, nhận " . $r["code"]);
        T::truthy(!isset($r["json"]["token"]), "không được cấp token cho \"$u\"");
    }
    foreach (["a' OR '1'='1", "mot@example.com' -- "] as $e) {
        $r = T::req("POST", "/api/auth.php?action=login", ["email" => $e, "password" => "saibet"]);
        T::eq($r["code"], 401, "khách đăng nhập bằng email \"$e\" phải bị từ chối");
    }
    T::eq((int)T::val("SELECT COUNT(*) FROM admins"), 1);
});

T::test("ký tự điều khiển bị loại khỏi chuỗi đầu vào", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("POST", "/api/products.php",
        ["brand" => "Toyota", "name" => "Xe\x00\x01\x07Test", "price" => 500000], $tok), 200)["json"];
    T::eq($r["name"], "XeTest", "ký tự NUL và điều khiển bị bỏ");
});

T::group("S. Unicode & giới hạn độ dài");

T::test("tiếng Việt có dấu và emoji đi trọn vòng (utf8mb4)", function () {
    T::seed();
    $tok = T::login();
    $name = "Xe Đặc Biệt — Ưu Đãi 😀🚗";
    $r = T::code(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => $name, "price" => 500000], $tok), 200)["json"];
    T::eq($r["name"], $name, "giữ nguyên qua API");
    T::eq(T::val("SELECT name FROM cars WHERE id = ?", [$r["id"]]), $name, "giữ nguyên trong DB");
    $again = current(array_filter(T::req("GET", "/api/products.php")["json"], fn($c) => $c["id"] === $r["id"]));
    T::eq($again["name"], $name, "giữ nguyên khi đọc lại");
});

T::test("phản hồi JSON khai báo UTF-8 và không escape tiếng Việt thành \\u", function () {
    $r = T::req("GET", "/api/products.php");
    T::truthy(stripos($r["ctype"], "application/json") !== false, "Content-Type: " . $r["ctype"]);
    T::truthy(stripos($r["ctype"], "utf-8") !== false, "phải khai báo charset=utf-8");
    T::truthy(strpos($r["raw"], "Hà Nội") !== false, "tiếng Việt phải ở dạng UTF-8 thật");
});

T::test("chuỗi vượt giới hạn cột bị từ chối, không bị cắt bớt", function () {
    T::seed();
    $tok = T::login();
    $before = T::fingerprint();
    $post = fn($o) => T::req("POST", "/api/products.php", array_merge(["name" => "X", "brand" => "Toyota", "price" => 500000], $o), $tok);
    T::err($post(["name" => str_repeat("ă", 101)]), 400, "Tên xe tối đa 100");
    T::err($post(["brand" => str_repeat("B", 51)]), 400, "Hãng xe tối đa 50");
    T::eq(T::fingerprint(), $before, "không ghi gì");
});

T::test("đếm độ dài theo ký tự, không theo byte", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("POST", "/api/products.php",
        ["name" => str_repeat("ă", 100), "brand" => "Toyota", "price" => 500000], $tok), 200)["json"];
    T::eq(mb_strlen($r["name"]), 100, "100 ký tự có dấu vẫn hợp lệ");
});

T::group("T. Khóa dòng (ngăn đặt trùng & xóa hết admin)");

T::test("SELECT … FOR UPDATE thực sự khóa dòng xe", function () {
    T::seed();
    $a = T::conn();
    $b = T::conn();
    $a->beginTransaction();
    $a->query("SELECT * FROM cars WHERE id = 1 FOR UPDATE")->fetch();

    $b->exec("SET innodb_lock_wait_timeout = 1");
    $b->beginTransaction();
    $blocked = false;
    try {
        $b->query("SELECT * FROM cars WHERE id = 1 FOR UPDATE")->fetch();
    } catch (PDOException $e) {
        $blocked = strpos($e->getMessage(), "1205") !== false || stripos($e->getMessage(), "Lock wait") !== false;
    }
    $b->rollBack();
    $a->rollBack();
    T::truthy($blocked, "kết nối thứ hai phải bị chặn khi dòng đang bị khóa");
});

T::test("API đặt xe thực sự chờ khóa dòng của chiếc xe đó", function () {
    T::seed();
    $hold = T::conn();
    $hold->beginTransaction();
    $hold->query("SELECT * FROM cars WHERE id = 1 FOR UPDATE")->fetch();

    T::$timeout = 3;
    $r = book(bk(["startDate" => d(140), "endDate" => d(142)]));
    T::$timeout = 25;
    T::eq($r["code"], 0, "request phải bị treo vì đang chờ khóa (0 = hết thời gian chờ phía client)");
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings WHERE start_date = ?", [d(140)]), 0, "chưa ghi gì khi còn bị khóa");

    $hold->rollBack();   // nhả khóa -> request đang chờ sẽ chạy tiếp
    $ok = false;
    for ($i = 0; $i < 40 && !$ok; $i++) {
        usleep(250000);
        $ok = (int)T::val("SELECT COUNT(*) FROM bookings WHERE start_date = ?", [d(140)]) === 1;
    }
    T::truthy($ok, "nhả khóa xong thì đơn được ghi");
});

T::test("gửi song song nhiều đơn giống hệt nhau: chỉ 1 đơn được nhận", function () {
    T::seed();
    $spec = ["method" => "POST", "path" => "/api/orders.php", "token" => T::customer(),
             "body" => bk(["startDate" => d(150), "endDate" => d(152)])];
    $res = T::parallel([$spec, $spec, $spec, $spec, $spec]);
    $ok = count(array_filter($res, fn($r) => $r["code"] === 200));
    $clash = count(array_filter($res, fn($r) => $r["code"] === 400));
    T::eq($ok, 1, "đúng một đơn thành công");
    T::eq($clash, 4, "bốn đơn còn lại báo trùng lịch");
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings WHERE start_date = ?", [d(150)]), 1, "DB chỉ có 1 đơn");
    T::eq((int)T::val("SELECT total_bookings FROM customers WHERE email = 'kiem.thu@example.com'"), 1,
        "số đơn của khách cũng chỉ tăng 1");
    // Lưu ý: php -S xử lý tuần tự nên phép thử này không chứng minh được khóa dòng;
    // phần đó do hai ca kiểm thử ở trên đảm nhiệm.
});

T::test("gửi song song nhiều lệnh duyệt cùng một đơn: tiền chỉ cộng một lần", function () {
    T::seed();
    $tok = T::login();
    $spec = ["method" => "PATCH", "path" => "/api/orders.php?id=100", "token" => $tok,
             "body" => ["status" => "confirmed", "paymentMethod" => "Tiền mặt"]];
    T::parallel([$spec, $spec, $spec, $spec]);
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), 6800000 + 1700000, "chỉ cộng một lần");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 100"), 1, "chỉ một giao dịch");
});

T::test("gửi song song lệnh xóa admin: không bao giờ xóa hết sạch", function () {
    T::seed();
    $tok = T::login();
    $ids = [];
    foreach (["nva", "nvb", "nvc"] as $u) {
        $ids[] = T::code(T::req("POST", "/api/login.php?action=admins",
            ["username" => $u, "password" => "matkhau123", "name" => strtoupper($u)], $tok), 200)["json"]["id"];
    }
    $specs = array_map(fn($id) => ["method" => "DELETE", "path" => "/api/login.php?action=admins&id=" . $id, "token" => $tok], $ids);
    $specs[] = ["method" => "DELETE", "path" => "/api/login.php?action=admins&id=1", "token" => $tok];
    T::parallel($specs);
    T::truthy((int)T::val("SELECT COUNT(*) FROM admins") >= 1, "phải còn ít nhất 1 admin");
    T::eq((int)T::val("SELECT COUNT(*) FROM admins WHERE id = 1"), 1, "admin đang đăng nhập không tự xóa được mình");
});

T::group("U. Đồng bộ hằng số giữa PHP / SQL / JS");

/** thay mỗi ký tự UTF-8 bằng 1 byte để strlen() đếm theo ký tự */
function utf8_decode_safe($s) {
    return preg_replace('/./su', "x", $s);
}

/** đọc một mảng chuỗi trong file PHP: const TEN = ["a", "b"]; */
function php_const_list($file, $name) {
    $src = file_get_contents($file);
    if (!preg_match('/const\s+' . preg_quote($name, "/") . '\s*=\s*\[(.*?)\];/s', $src, $m)) return null;
    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $m[1], $v);
    return $v[1];
}

/** đọc danh sách giá trị của một cột ENUM trong schema.sql */
function sql_enum_list($table, $column) {
    $src = file_get_contents(T::$root . "/database/schema.sql");
    if (!preg_match('/CREATE TABLE[^;]*?`?' . $table . '`?\s*\((.*?)\n\)/s', $src, $t)) return null;
    if (!preg_match('/\b' . $column . '\s+ENUM\((.*?)\)/i', $t[1], $m)) return null;
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $m[1], $v);
    return $v[1];
}

/** đọc khóa của một object JS: const TEN = { "a": "x", … } */
function js_object_keys($file, $name) {
    $src = file_get_contents($file);
    if (!preg_match('/const\s+' . preg_quote($name, "/") . '\s*=\s*\{(.*?)\};/s', $src, $m)) return null;
    preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"\s*:/', $m[1], $v);
    return $v[1];
}

T::test("3 thành phố phục vụ khớp nhau giữa PHP, trang khách, trang admin và file dữ liệu", function () {
    $src = file_get_contents(T::$root . "/api/_helpers.php");
    preg_match('/const\s+SERVICE_CITIES\s*=\s*\[(.*?)\];/s', $src, $m);
    preg_match_all('/"([^"]+)"\s*=>\s*"([^"]+)"/', $m[1] ?? "", $v);
    $php = array_combine($v[1], $v[2]);
    T::eq(array_keys($php), ["Hà Nội", "TP. Hồ Chí Minh", "Đà Nẵng"], "chỉ 3 thành phố");
    preg_match('/const\s+ADDRESS_CITIES\s*=\s*\{(.*?)\};/s', file_get_contents(T::$root . "/js/app.js"), $m);
    preg_match_all('/"([^"]+)"\s*:\s*"([^"]+)"/', $m[1] ?? "", $v);
    T::eq(array_combine($v[1], $v[2]), $php, "ADDRESS_CITIES trong js/app.js");
    preg_match('/<select id="carLocation">(.*?)<\/select>/s', file_get_contents(T::$root . "/admin.html"), $m);
    preg_match_all('/value="([^"]+)"/', $m[1] ?? "", $v);
    T::eq($v[1], array_keys($php), "ô Địa điểm trong form xe");
    foreach ($php as $city => $file) {
        $d = json_decode((string)file_get_contents(T::$root . "/js/addr/$file.json"), true);
        T::eq($d["city"] ?? null, $city, "$file.json");
        $longest = 0;
        foreach ($d["districts"] as $q) {
            T::truthy($q["wards"] && $q["streets"], "$city / {$q["name"]} phải có phường và phố");
            $names = array_merge([$q["name"]], $q["wards"], $q["streets"]);
            T::truthy(!preg_grep('/,/', $names), "$city / {$q["name"]}: tên không được chứa dấu phẩy (dùng để tách địa chỉ)");
            T::eq(count(array_unique($q["wards"])), count($q["wards"]), "$city / {$q["name"]}: trùng phường");
            $len = fn($list) => max(array_map(fn($x) => strlen(utf8_decode_safe($x)), $list));
            $longest = max($longest, strlen(utf8_decode_safe($q["name"])) + $len($q["wards"]) + $len($q["streets"]));
        }
        T::truthy($longest + 100 + 8 + 20 <= 255, "$city: địa chỉ dài nhất phải vừa cột VARCHAR(255)");
    }
});

T::test("hằng số PHP khớp ENUM trong schema.sql", function () {
    $h = T::$root . "/api/_helpers.php";
    $map = [
        ["CAR_TYPES", "cars", "type"],
        ["CAR_STATUSES", "cars", "status"],
        ["CAR_COLORS", "cars", "color"],
        ["BOOKING_STATUSES", "bookings", "status"],
        ["PAYMENT_METHODS", "payments", "method"],
        ["PAYMENT_STATUSES", "payments", "status"],
        ["MAINT_STATUSES", "maintenance", "status"],
    ];
    foreach ($map as [$const, $table, $col]) {
        $php = php_const_list($h, $const);
        $sql = sql_enum_list($table, $col);
        T::truthy(is_array($php) && $php !== [], "không đọc được hằng số $const");
        T::truthy(is_array($sql) && $sql !== [], "không đọc được ENUM $table.$col");
        T::eq($php, $sql, "$const vs $table.$col");
    }
});

T::test("hình thức thanh toán trong JS khớp danh sách của PHP", function () {
    $php = php_const_list(T::$root . "/api/_helpers.php", "PAYMENT_METHODS");

    // Bảng dịch sang tiếng Anh phải phủ HẾT các hình thức, nếu không giao diện EN sẽ hiện chuỗi tiếng Việt
    foreach (["js/admin.js" => "METHOD_EN", "js/app.js" => "PAY_METHOD_EN"] as $file => $name) {
        $keys = js_object_keys(T::$root . "/" . $file, $name);
        T::truthy(is_array($keys), "không đọc được $name trong $file");
        foreach ($php as $m) {
            T::truthy(in_array($m, $keys, true), "$file: $name thiếu bản dịch cho \"$m\"");
        }
        foreach ($keys as $k) {
            T::truthy(in_array($k, $php, true), "$file: $name có \"$k\" mà PHP không chấp nhận");
        }
    }

    // Danh sách nút chọn (khách khi đặt xe, admin khi sửa giao dịch) được phép ít hơn
    // (COD là dữ liệu cũ, không cho chọn mới), nhưng không được chứa hình thức mà backend sẽ từ chối
    foreach (["js/admin.js", "js/app.js"] as $file) {
        $src = file_get_contents(T::$root . "/" . $file);
        preg_match('/const\s+PAY_METHODS\s*=\s*\[(.*?)\];/s', $src, $m);
        preg_match_all('/\[\s*"((?:[^"\\\\]|\\\\.)*)"/', $m[1] ?? "", $v);
        T::truthy($v[1] !== [], "không đọc được PAY_METHODS trong $file");
        foreach ($v[1] as $method) {
            T::truthy(in_array($method, $php, true), "$file: PAY_METHODS có \"$method\" mà backend không chấp nhận");
        }
        T::eq(array_values(array_diff($php, $v[1])), ["COD"], "$file: chỉ COD được phép vắng mặt trong nút chọn");
    }
});

T::test("ngưỡng hạng thành viên giống nhau ở PHP và cả hai file JS", function () {
    $src = file_get_contents(T::$root . "/api/_helpers.php");
    preg_match('/const\s+CUSTOMER_TIERS\s*=\s*\[(.*?)\];/s', $src, $m);
    preg_match_all('/\[\s*"(\w+)"\s*,\s*(\d+)\s*,\s*(true|false)\s*\]/', $m[1], $v, PREG_SET_ORDER);
    $php = array_map(fn($r) => [$r[1], (int)$r[2], $r[3] === "true"], $v);
    T::eq(count($php), 5, "PHP phải có 5 hạng");

    foreach (["js/app.js", "js/admin.js"] as $file) {
        $js = file_get_contents(T::$root . "/" . $file);
        preg_match('/const\s+TIERS\s*=\s*\[(.*?)\];/s', $js, $jm);
        preg_match_all('/\{\s*code:\s*"(\w+)"\s*,\s*min:\s*(\d+)\s*(?:,\s*strict:\s*(true|false)\s*)?\}/', $jm[1], $jv, PREG_SET_ORDER);
        $tiers = array_map(fn($r) => [$r[1], (int)$r[2], ($r[3] ?? "false") === "true"], $jv);
        T::eq($tiers, $php, "$file: TIERS phải giống CUSTOMER_TIERS của PHP");
    }
});

T::test("quy tắc chặn file nhạy cảm giống nhau giữa .htaccess và router.php", function () {
    $rt = file_get_contents(T::$root . "/router.php");
    // Trên hosting, data/ và database/ bị chặn bằng .htaccess ĐẶT TRONG chính thư mục đó
    foreach (["data", "database"] as $dir) {
        $file = T::$root . "/$dir/.htaccess";
        T::truthy(is_file($file), "thiếu $dir/.htaccess (hosting sẽ để lộ thư mục này)");
        $ht = file_get_contents($file);
        T::truthy(stripos($ht, "Require all denied") !== false && stripos($ht, "Deny from all") !== false,
            "$dir/.htaccess phải chặn cho cả Apache 2.4 lẫn 2.2");
        T::truthy(stripos($rt, $dir) !== false, "router.php phải chặn thư mục $dir khi chạy local");
    }
    // File ẩn (vd. data/.jwt_secret) bị chặn ở .htaccess gốc
    T::truthy(strpos(file_get_contents(T::$root . "/.htaccess"), '<FilesMatch "^\.(?!htaccess)">') !== false,
        ".htaccess gốc phải chặn mọi file bắt đầu bằng dấu chấm");
    // Hai lớp chặn phải cho ra cùng kết quả khi chạy thật (đã kiểm ở nhóm B với router.php)
    foreach (["/data/cars.json", "/database/schema.sql", "/router.php", "/api/_config.php"] as $path) {
        $r = T::req("GET", $path);
        T::truthy($r["code"] === 403 || $r["raw"] === "", "$path phải bị chặn hoặc không trả nội dung (nhận " . $r["code"] . ")");
    }
});

T::test("số phiên bản trong version.json, meta và tham số ?v= khớp nhau", function () {
    $ver = json_decode(file_get_contents(T::$root . "/version.json"), true);
    T::truthy(!empty($ver["version"]), "version.json phải có trường version");
    foreach (["index.html", "admin.html", "disclaimer.html"] as $page) {
        $src = file_get_contents(T::$root . "/" . $page);
        // Chỉ hai trang có JS kiểm tra phiên bản mới cần thẻ meta; disclaimer.html không chạy JS
        if (preg_match('/<meta\s+name="app-version"\s+content="([^"]+)"/', $src, $m)) {
            T::eq($m[1], $ver["version"], "$page: meta app-version");
        } else {
            T::eq($page, "disclaimer.html", "$page thiếu thẻ meta app-version");
        }
        preg_match_all('/\?v=([0-9A-Za-z._-]+)/', $src, $vs);
        foreach (array_unique($vs[1]) as $v) {
            T::eq($v, $ver["version"], "$page: tham số ?v=$v");
        }
    }
});
