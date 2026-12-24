<?php
// ===== Đội xe: đọc, lọc, ghi, biên giá trị, xóa =====

T::group("F. Xe — đọc & lọc");

T::test("GET trả đủ xe, đúng tên khóa camelCase và kiểu dữ liệu", function () {
    $r = T::code(T::req("GET", "/api/products.php"), 200);
    T::eq(count($r["json"]), 6, "số xe");
    $c = $r["json"][0];
    foreach (["id", "name", "brand", "type", "seats", "price", "location", "status", "rating", "featured", "image", "color"] as $k) {
        T::truthy(array_key_exists($k, $c), "thiếu khóa $k");
    }
    T::truthy(is_int($c["id"]) && is_int($c["price"]) && is_int($c["seats"]), "id/price/seats phải là số nguyên");
    T::truthy(is_bool($c["featured"]), "featured phải là boolean, nhận " . gettype($c["featured"]));
    T::truthy(is_float($c["rating"]) || is_int($c["rating"]), "rating phải là số");
    T::truthy(!array_key_exists("password_hash", $c) && !array_key_exists("car_id", $c), "không được rò cột snake_case");
});

T::test("lọc theo trạng thái / loại / địa điểm và kết hợp", function () {
    $n = fn($q) => count(T::req("GET", "/api/products.php" . $q)["json"]);
    T::eq($n("?status=available"), 4, "available");
    T::eq($n("?status=rented"), 1, "rented");
    T::eq($n("?status=maintenance"), 1, "maintenance");
    T::eq($n("?type=SUV"), 3, "SUV");
    T::eq($n("?type=Sedan"), 2, "Sedan");
    T::eq($n("?type=Hatchback"), 1, "Hatchback");
    T::eq($n("?location=" . rawurlencode("Hà Nội")), 2, "Hà Nội");
    T::eq($n("?location=" . rawurlencode("Đà Nẵng")), 2, "Đà Nẵng");
    T::eq($n("?type=SUV&location=" . rawurlencode("Đà Nẵng")), 1, "SUV + Đà Nẵng");
    T::eq($n("?type=SUV&status=available"), 1, "SUV + available");
    T::eq($n("?status=khong-co"), 0, "trạng thái lạ");
    T::eq($n("?status=&type=&location="), 6, "tham số rỗng phải bị bỏ qua");
});

T::group("G. Xe — thêm/sửa và biên giá trị");

T::test("thêm xe hợp lệ, mặc định trạng thái available", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("POST", "/api/products.php", [
        "name" => "Xe Kiem Thu", "brand" => "Toyota", "type" => "SUV", "seats" => 7,
        "price" => 700000, "location" => "Hà Nội", "featured" => true, "color" => "teal"], $tok), 200);
    $c = $r["json"];
    T::eq($c["status"], "available", "trạng thái mặc định");
    T::eq($c["seats"], 7); T::eq($c["price"], 700000); T::eq($c["featured"], true); T::eq($c["color"], "teal");
    T::same($c["rating"], 4.8, "rating mặc định");
    T::eq($c["image"], "", "ảnh mặc định rỗng");
});

T::test("biên của giá thuê", function () {
    $tok = T::login();
    $post = fn($v) => T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "G", "price" => $v], $tok);
    T::err($post(0), 400, "Giá thuê", "giá 0");
    T::err($post(-1), 400, "Giá thuê", "giá âm");
    T::code($post(1), 200, "giá 1 đ");
    T::code($post(1000000000), 200, "giá 1 tỷ (biên trên)");
    T::err($post(1000000001), 400, "Giá thuê", "vượt 1 tỷ");
});

T::test("biên của số chỗ", function () {
    $tok = T::login();
    $post = fn($v) => T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "S", "price" => 500000, "seats" => $v], $tok);
    T::err($post(0), 400, "Số chỗ", "0 chỗ");
    T::err($post(-3), 400, "Số chỗ", "số chỗ âm");
    T::code($post(1), 200, "1 chỗ");
    T::code($post(50), 200, "50 chỗ (biên trên)");
    T::err($post(51), 400, "Số chỗ", "51 chỗ");
});

T::test("điểm đánh giá bị kẹp về khoảng 0–5", function () {
    $tok = T::login();
    $mk = fn($v) => T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "R", "price" => 500000, "rating" => $v], $tok)["json"];
    T::same($mk(9)["rating"], 5, "9 -> 5");
    T::same($mk(-2)["rating"], 0, "-2 -> 0");
    T::same($mk(4.25)["rating"], 4.3, "4.25 -> làm tròn theo DECIMAL(2,1)");
});

T::test("tên xe quá dài hoặc rỗng bị từ chối, đúng 100 ký tự thì nhận", function () {
    $tok = T::login();
    T::err(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "   ", "price" => 500000], $tok), 400, "Tên xe");
    T::err(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => str_repeat("Đ", 101), "price" => 500000], $tok), 400, "Tên xe tối đa 100");
    $long = str_repeat("Đ", 100);   // ký tự nhiều byte: phải đếm theo KÝ TỰ, không theo byte
    $c = T::code(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => $long, "price" => 500000], $tok), 200)["json"];
    T::eq(mb_strlen($c["name"]), 100, "giữ đủ 100 ký tự");
});

T::test("link ảnh chỉ nhận http(s) và tối đa 2000 ký tự", function () {
    $tok = T::login();
    $img = fn($v) => T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "I", "price" => 500000, "image" => $v], $tok);
    T::code($img(""), 200, "để trống");
    T::code($img("http://example.com/a.jpg"), 200, "http");
    T::code($img("https://example.com/a.jpg"), 200, "https");
    foreach (["javascript:alert(1)", "ftp://x/y.jpg", "//example.com/a.jpg", "data:image/png;base64,AAAA",
              "  javascript:alert(1)"] as $bad) {
        T::err($img($bad), 400, "http", "ảnh \"$bad\"");
    }
    T::code($img("https://example.com/" . str_repeat("a", 1975) . ".jpg"), 200, "2000 ký tự");
    T::err($img("https://example.com/" . str_repeat("a", 2100) . ".jpg"), 400, "http", "hơn 2000 ký tự");
});

T::test("loại xe và màu chỉ nhận giá trị trong danh sách", function () {
    $tok = T::login();
    foreach (["Sedan", "SUV", "Hatchback"] as $t) {
        T::code(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "T", "price" => 500000, "type" => $t], $tok), 200, "loại $t");
    }
    foreach (["Coupe", "sedan", "SUV ", ""] as $t) {
        T::err(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "T", "price" => 500000, "type" => $t], $tok), 400, "Loại xe", "loại \"$t\"");
    }
    foreach (["", "purple", "blue", "red", "white", "black", "silver", "teal", "orange"] as $c) {
        T::code(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "C", "price" => 500000, "color" => $c], $tok), 200, "màu \"$c\"");
    }
    foreach (["hong", "BLUE", "#fff"] as $c) {
        T::err(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "C", "price" => 500000, "color" => $c], $tok), 400, "Màu xe", "màu \"$c\"");
    }
});

T::test("PUT chỉ sửa trường được gửi lên, trường khác giữ nguyên", function () {
    T::seed();
    $tok = T::login();
    $before = T::req("GET", "/api/products.php")["json"][0];
    $r = T::code(T::req("PUT", "/api/products.php?id=1", ["price" => 999000], $tok), 200)["json"];
    T::eq($r["price"], 999000, "giá đã đổi");
    T::eq($r["name"], $before["name"], "tên giữ nguyên");
    T::eq($r["type"], $before["type"], "loại giữ nguyên");
    T::eq($r["seats"], $before["seats"], "số chỗ giữ nguyên");
    T::eq($r["location"], $before["location"], "địa điểm giữ nguyên");
    T::eq($r["featured"], $before["featured"], "cờ nổi bật giữ nguyên");
    T::err(T::req("PUT", "/api/products.php?id=99999", ["price" => 1], $tok), 404, "Không tìm thấy xe");
    T::err(T::req("PUT", "/api/products.php", ["price" => 1], $tok), 404, "Không tìm thấy xe", "thiếu id");
});

T::test("PATCH đổi trạng thái xe", function () {
    $tok = T::login();
    foreach (["rented", "maintenance", "available"] as $s) {
        $r = T::code(T::req("PATCH", "/api/products.php?action=status&id=1", ["status" => $s], $tok), 200, $s);
        T::eq($r["json"]["status"], $s);
    }
    T::err(T::req("PATCH", "/api/products.php?action=status&id=1", ["status" => "ban"], $tok), 400, "Trạng thái");
    T::err(T::req("PATCH", "/api/products.php?action=status&id=1", [], $tok), 400, "Trạng thái", "thiếu trạng thái");
    T::err(T::req("PATCH", "/api/products.php?action=status&id=99999", ["status" => "rented"], $tok), 404, "Không tìm thấy xe");
});

T::test("XÓA xe không tồn tại trả 404 (không báo thành công giả)", function () {
    $tok = T::login();
    T::err(T::req("DELETE", "/api/products.php?id=99999", null, $tok), 404, "Không tìm thấy xe");
    T::err(T::req("DELETE", "/api/products.php", null, $tok), 404, "Không tìm thấy xe", "thiếu id");
    T::err(T::req("DELETE", "/api/products.php?id=abc", null, $tok), 404, "Không tìm thấy xe", "id không phải số");
});

T::test("xóa xe: đơn và lịch bảo trì cũ vẫn còn, giữ tên xe đã chụp lại", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("DELETE", "/api/products.php?id=3", null, $tok), 200, "xóa xe #3 (đang có lịch bảo trì)");
    T::eq((int)T::val("SELECT COUNT(*) FROM maintenance WHERE id = 1"), 1, "lịch bảo trì còn");
    T::eq(T::val("SELECT car_id FROM maintenance WHERE id = 1"), null, "car_id thành NULL");
    T::eq(T::val("SELECT car_name FROM maintenance WHERE id = 1"), "VinFast VF 8", "tên xe được giữ");

    T::code(T::req("DELETE", "/api/products.php?id=2", null, $tok), 200, "xóa xe #2 (đang có đơn)");
    $b = T::row("SELECT car_id, car_name FROM bookings WHERE id = 101");
    T::eq($b["car_id"], null, "đơn 101: car_id thành NULL");
    T::eq($b["car_name"], "Mazda CX-5", "đơn 101: tên xe được giữ");
    $out = T::req("GET", "/api/orders.php", null, $tok)["json"];
    $one = current(array_filter($out, fn($x) => $x["id"] === 101));
    T::eq($one["carId"], null, "JSON trả về carId = null");
    T::eq($one["carName"], "Mazda CX-5", "JSON vẫn có carName");
    T::seed();
});

T::test("địa điểm của xe chỉ nhận 3 thành phố phục vụ", function () {
    T::seed();
    $tok = T::login();
    foreach (["Sao Hỏa", "Hải Phòng", "hà nội"] as $x) {
        T::err(T::req("POST", "/api/products.php", ["brand" => "Toyota", "name" => "X", "price" => 500000, "location" => $x], $tok), 400, "Địa điểm phải là", $x);
        T::err(T::req("PUT", "/api/products.php?id=1", ["location" => $x], $tok), 400, "Địa điểm phải là", "sửa: $x");
    }
    T::code(T::req("PUT", "/api/products.php?id=3", ["location" => "Đà Nẵng"], $tok), 200, "xe không còn đơn nào");
    T::seed();
});
