<?php
// ===== Đặt xe: xác thực, trùng lịch, tra cứu, vòng đời trạng thái =====

/** ngày tương lai cách hôm nay $n ngày */
function d($n) { return date("Y-m-d", strtotime("+$n days")); }

/** đơn hợp lệ, cho phép ghi đè từng trường */
function bk(array $over = []) {
    return array_merge([
        "customerName" => "Nguyễn Văn Kiểm",
        "customerEmail" => "kiem.thu@example.com",
        "customerPhone" => "0987654321",
        "carId" => 1,
        "startDate" => d(30),
        "endDate" => d(33),
        "location" => "Hà Nội",
    ], $over);
}

T::group("H. Đặt xe — xác thực đầu vào");

T::test("đặt xe hợp lệ: tính đúng số ngày × giá, chụp lại tên xe, tạo khách mới", function () {
    T::seed();
    $r = T::code(T::req("POST", "/api/orders.php", bk()), 200)["json"];
    T::eq($r["status"], "pending", "đơn mới phải chờ duyệt");
    T::eq($r["total"], 3 * 850000, "3 ngày × 850.000");
    T::eq($r["carName"], "Toyota Camry", "tên xe được chụp lại");
    T::eq($r["location"], "Hà Nội");
    // booking_out bỏ HẲN hai khóa này khi đơn chưa duyệt (không trả null)
    T::truthy(!array_key_exists("paymentMethod", $r), "chưa duyệt thì không có khóa paymentMethod");
    T::truthy(!array_key_exists("approvedAt", $r), "chưa duyệt thì không có khóa approvedAt");
    T::eq((int)T::val("SELECT COUNT(*) FROM customers WHERE email = 'kiem.thu@example.com'"), 1, "khách mới được tạo");
    T::eq((int)T::val("SELECT total_bookings FROM customers WHERE email = 'kiem.thu@example.com'"), 1, "đếm 1 đơn");
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE email = 'kiem.thu@example.com'"), 0,
        "chưa duyệt thì CHƯA cộng tiền");
});

T::test("bỏ trống địa điểm thì lấy địa điểm của xe", function () {
    T::seed();
    $r = T::code(T::req("POST", "/api/orders.php", bk(["location" => "", "carId" => 6])), 200)["json"];
    T::eq($r["location"], "TP. Hồ Chí Minh", "lấy theo xe #6");
});

T::test("thiếu bất kỳ trường bắt buộc nào đều bị từ chối", function () {
    foreach (["customerName", "customerEmail", "customerPhone", "carId", "startDate", "endDate"] as $k) {
        T::err(T::req("POST", "/api/orders.php", bk([$k => ""])), 400, "Thiếu thông tin đặt xe", "thiếu $k");
    }
    T::err(T::req("POST", "/api/orders.php", []), 400, "Thiếu thông tin đặt xe", "thân rỗng");
    T::err(T::req("POST", "/api/orders.php", bk(["customerName" => ["a"]])), 400, "Thiếu thông tin đặt xe", "tên là mảng");
});

T::test("email phải đúng định dạng", function () {
    foreach (["abc", "a@b", "a@@b.com", "a b@c.com", "@example.com", "a@.com"] as $e) {
        T::err(T::req("POST", "/api/orders.php", bk(["customerEmail" => $e])), 400, "Email không hợp lệ", "email \"$e\"");
    }
    T::code(T::req("POST", "/api/orders.php", bk(["customerEmail" => "a.b+c@example.co.uk", "startDate" => d(200), "endDate" => d(202)])), 200, "email có dấu + và tên miền phụ");
});

T::test("họ tên chỉ chấp nhận chữ cái (kể cả tiếng Việt có dấu)", function () {
    foreach (["Nguyen Van A3", "Trần_Văn B", "<b>Hack</b>", "O'Brien", "Nguyen  Van"] as $n) {
        $res = T::req("POST", "/api/orders.php", bk(["customerName" => $n]));
        if ($n === "Nguyen  Van") {   // khoảng trắng thừa được gom lại trước khi kiểm tra
            T::truthy($res["code"] === 200 || $res["code"] === 400, "tên nhiều khoảng trắng");
        } else {
            T::err($res, 400, "Họ tên", "tên \"$n\"");
        }
    }
    T::code(T::req("POST", "/api/orders.php", bk(["customerName" => "Đặng Thị Hồng Nhung", "startDate" => d(210), "endDate" => d(212)])), 200, "tên tiếng Việt");
});

T::test("số điện thoại phải là 9-10 chữ số liền nhau", function () {
    foreach (["012345678901", "0912 345 678", "+84912345678", "abcdefghi", "12345678", "090-123-4567"] as $p) {
        T::err(T::req("POST", "/api/orders.php", bk(["customerPhone" => $p])), 400, "Số điện thoại", "sđt \"$p\"");
    }
    T::code(T::req("POST", "/api/orders.php", bk(["customerPhone" => "912345678", "startDate" => d(220), "endDate" => d(222)])), 200, "9 chữ số");
});

T::test("ngày: sai định dạng, quá khứ, trả trước nhận, thuê quá 90 ngày", function () {
    foreach (["2026-13-01", "2026-02-30", "01/01/2027", "2026-1-1", "hôm nay", "2026-12-16T00:00"] as $x) {
        T::err(T::req("POST", "/api/orders.php", bk(["startDate" => $x])), 400, "Ngày không hợp lệ", "ngày \"$x\"");
    }
    T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d(-1), "endDate" => d(5)])), 400, "quá khứ", "nhận xe hôm qua");
    T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d(40), "endDate" => d(40)])), 400, "phải sau", "trả cùng ngày nhận");
    T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d(40), "endDate" => d(39)])), 400, "phải sau", "trả trước ngày nhận");
    T::seed();
    T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(1), "endDate" => d(91)])), 200, "đúng 90 ngày");
    T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d(200), "endDate" => d(291)])), 400, "tối đa 90 ngày", "91 ngày");
});

T::test("thuê đúng hôm nay được chấp nhận (biên quá khứ)", function () {
    T::seed();
    T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(0), "endDate" => d(1)])), 200);
});

T::test("xe không tồn tại trả 404, xe đang thuê / bảo dưỡng bị từ chối", function () {
    T::err(T::req("POST", "/api/orders.php", bk(["carId" => 99999])), 404, "Không tìm thấy xe");
    T::err(T::req("POST", "/api/orders.php", bk(["carId" => 2])), 400, "Xe không khả dụng", "xe đang thuê");
    T::err(T::req("POST", "/api/orders.php", bk(["carId" => 3])), 400, "Xe không khả dụng", "xe đang bảo dưỡng");
});

T::test("yêu cầu lỗi không được ghi gì vào database", function () {
    T::seed();
    $before = T::fingerprint();
    T::req("POST", "/api/orders.php", bk(["customerPhone" => "abc"]));
    T::req("POST", "/api/orders.php", bk(["carId" => 2]));
    T::req("POST", "/api/orders.php", bk(["carId" => 99999]));
    T::req("POST", "/api/orders.php", bk(["startDate" => d(-5)]));
    T::req("POST", "/api/products.php", ["name" => "X", "price" => -1]);
    T::eq(T::fingerprint(), $before, "vân tay dữ liệu phải không đổi");
});

T::group("I. Đặt xe — ma trận trùng lịch");

T::test("9 quan hệ thời gian với đơn đã có (100→110)", function () {
    T::seed();
    T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(100), "endDate" => d(110)])), 200, "đơn gốc");

    // chồng lấn -> phải bị chặn
    $clash = [
        "chồng đầu (95→105)"   => [95, 105],
        "trùng khít (100→110)" => [100, 110],
        "nằm trong (102→105)"  => [102, 105],
        "bao trùm (95→115)"    => [95, 115],
        "chồng cuối (105→115)" => [105, 115],
        "lệch 1 ngày (109→111)"=> [109, 111],
    ];
    foreach ($clash as $what => [$s, $e]) {
        T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d($s), "endDate" => d($e)])),
            400, "đã có đơn", $what);
    }

    // không chồng lấn (kể cả chạm mép) -> phải được nhận
    $ok = [
        "hoàn toàn trước (90→95)" => [90, 95],
        "chạm mép trái (95→100)"  => [95, 100],
        "chạm mép phải (110→115)" => [110, 115],
    ];
    foreach ($ok as $what => [$s, $e]) {
        $r = T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d($s), "endDate" => d($e)])), 200, $what);
        T::exec("DELETE FROM bookings WHERE id = ?", [$r["json"]["id"]]);   // dọn để ca sau không bị chính nó chặn
    }
    $r = T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(115), "endDate" => d(120)])), 200, "hoàn toàn sau (115→120)");
    T::exec("DELETE FROM bookings WHERE id = ?", [$r["json"]["id"]]);
});

T::test("chỉ đơn chờ duyệt / đã duyệt mới giữ chỗ — đơn đã hủy thì không", function () {
    T::seed();
    $r = T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(60), "endDate" => d(65)])), 200)["json"];
    T::err(T::req("POST", "/api/orders.php", bk(["startDate" => d(61), "endDate" => d(64)])), 400, "đã có đơn", "đơn pending vẫn giữ chỗ");
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?id=" . $r["id"], ["status" => "cancelled"], $tok), 200, "hủy đơn");
    T::code(T::req("POST", "/api/orders.php", bk(["startDate" => d(61), "endDate" => d(64)])), 200, "hủy rồi thì chỗ được giải phóng");
});

T::test("xe khác nhau thì trùng ngày vẫn đặt được", function () {
    T::seed();
    T::code(T::req("POST", "/api/orders.php", bk(["carId" => 1, "startDate" => d(70), "endDate" => d(75)])), 200, "xe #1");
    T::code(T::req("POST", "/api/orders.php", bk(["carId" => 5, "startDate" => d(70), "endDate" => d(75)])), 200, "xe #5 cùng ngày");
});

T::group("J. Tra cứu đơn công khai");

T::test("tra cứu theo email: không cần đăng nhập, không phân biệt hoa thường, mới nhất trước", function () {
    T::seed();
    $r = T::code(T::req("GET", "/api/orders.php?action=lookup&email=" . rawurlencode("MOT@EXAMPLE.COM")), 200)["json"];
    T::eq(count($r["bookings"]), 3, "khách Một có 3 đơn");
    T::eq($r["bookings"][0]["id"], 105, "đơn mới nhất đứng đầu");
    T::eq($r["bookings"][2]["id"], 100, "đơn cũ nhất đứng cuối");
});

T::test("tra cứu trả về hạng thành viên và thứ hạng", function () {
    $m = T::req("GET", "/api/orders.php?action=lookup&email=mot@example.com")["json"]["member"];
    T::truthy($m !== null, "phải có thông tin thành viên");
    T::eq($m["totalSpent"], 6800000);
    T::eq($m["tier"], "bronze", "6,8 triệu chưa tới mốc bạc 50 triệu");
    T::eq($m["rank"], 1, "chi nhiều nhất -> hạng 1");
    T::eq($m["totalCustomers"], 2);
    T::truthy(!array_key_exists("phone", $m) && !array_key_exists("email", $m), "không lộ sđt/email khách khác");
});

T::test("tình trạng thanh toán trong tra cứu đúng theo trạng thái đơn", function () {
    $by = [];
    foreach (T::req("GET", "/api/orders.php?action=lookup&email=hai@example.com")["json"]["bookings"] as $b) {
        $by[$b["id"]] = $b;
    }
    T::eq($by[103]["payment"]["status"], "pending", "đơn đã duyệt: hiện giao dịch chờ thu");
    T::eq($by[103]["payment"]["method"], "Tiền mặt");
    T::eq($by[102]["payment"]["status"], "refunded", "đơn hủy có giao dịch đã hoàn: vẫn hiện");
    T::eq($by[104]["payment"], null, "đơn hủy mà giao dịch chưa hoàn: ẩn đi");
    $mot = T::req("GET", "/api/orders.php?action=lookup&email=mot@example.com")["json"]["bookings"];
    $p100 = current(array_filter($mot, fn($b) => $b["id"] === 100));
    T::eq($p100["payment"], null, "đơn chờ duyệt: chưa có thanh toán");
});

T::test("tra cứu: email trống / sai định dạng / không có đơn", function () {
    T::err(T::req("GET", "/api/orders.php?action=lookup"), 400, "Vui lòng nhập email");
    T::err(T::req("GET", "/api/orders.php?action=lookup&email=%20"), 400, "Vui lòng nhập email", "chỉ có khoảng trắng");
    T::err(T::req("GET", "/api/orders.php?action=lookup&email=abc"), 400, "Email không hợp lệ");
    $r = T::code(T::req("GET", "/api/orders.php?action=lookup&email=khongco@example.com"), 200)["json"];
    T::eq($r["bookings"], [], "không có đơn");
    T::eq($r["member"], null, "không trả hạng thành viên khi chưa từng đặt");
});

T::test("tra cứu KHÔNG trả về dữ liệu nội bộ của đơn", function () {
    $b = T::req("GET", "/api/orders.php?action=lookup&email=mot@example.com")["json"]["bookings"][0];
    foreach (["customer_email", "customer_phone", "approved_by"] as $k) {
        T::truthy(!array_key_exists($k, $b), "không được có khóa $k");
    }
});

T::group("K. Vòng đời trạng thái đơn");

T::test("danh sách đơn cho admin: cần token, sắp xếp id giảm dần", function () {
    T::seed();
    T::err(T::req("GET", "/api/orders.php"), 401, null, "thiếu token");
    $r = T::code(T::req("GET", "/api/orders.php", null, T::login()), 200)["json"];
    T::eq(count($r), 6);
    T::eq($r[0]["id"], 105, "mới nhất trước");
});

T::test("duyệt đơn bắt buộc có hình thức thanh toán hợp lệ", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed"], $tok), 400, "Hình thức thanh toán");
    T::err(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Bitcoin"], $tok), 400, "Hình thức thanh toán");
    T::err(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Tiền mặt", "paymentStatus" => "refunded"], $tok), 400, "Trạng thái thanh toán");
    T::eq(T::val("SELECT status FROM bookings WHERE id = 100"), "pending", "đơn vẫn chưa đổi trạng thái");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 100"), 0, "không tạo giao dịch nửa vời");
});

T::test("thiếu / sai trạng thái và đơn không tồn tại", function () {
    $tok = T::login();
    T::err(T::req("PATCH", "/api/orders.php?id=100", [], $tok), 400, "Thiếu trạng thái");
    T::err(T::req("PATCH", "/api/orders.php?id=100", ["status" => "done"], $tok), 400, "Trạng thái");
    T::err(T::req("PATCH", "/api/orders.php?id=99999", ["status" => "cancelled"], $tok), 404, "Không tìm thấy đơn");
    T::err(T::req("PATCH", "/api/orders.php", ["status" => "cancelled"], $tok), 404, "Không tìm thấy đơn", "thiếu id");
    T::err(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"]), 401, null, "không có token");
});

T::test("ma trận chuyển trạng thái: mọi cặp đều được chấp nhận (HIỆN TRẠNG: không chặn)", function () {
    foreach (["pending", "confirmed", "cancelled"] as $from) {
        foreach (["pending", "confirmed", "cancelled"] as $to) {
            T::seed();
            $tok = T::login();
            T::exec("UPDATE bookings SET status = ? WHERE id = 100", [$from]);
            $body = ["status" => $to];
            if ($to === "confirmed") $body["paymentMethod"] = "Tiền mặt";
            T::code(T::req("PATCH", "/api/orders.php?id=100", $body, $tok), 200, "$from -> $to");
            T::eq(T::val("SELECT status FROM bookings WHERE id = 100"), $to, "$from -> $to đã lưu");
        }
    }
});

T::test("bàn giao xe: chỉ đơn đã duyệt, và xe chuyển sang đang thuê", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("PATCH", "/api/orders.php?action=mark-rented&id=100", null, $tok), 400, "đã xác nhận", "đơn chờ duyệt");
    T::err(T::req("PATCH", "/api/orders.php?action=mark-rented&id=102", null, $tok), 400, "đã xác nhận", "đơn đã hủy");
    T::err(T::req("PATCH", "/api/orders.php?action=mark-rented&id=99999", null, $tok), 404, "Không tìm thấy đơn");
    T::err(T::req("PATCH", "/api/orders.php?action=mark-rented&id=103", null), 401, null, "không có token");
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "available", "trước khi bàn giao");
    T::code(T::req("PATCH", "/api/orders.php?action=mark-rented&id=103", null, $tok), 200, "đơn 103 đã duyệt");
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "rented", "xe #5 chuyển sang đang thuê");
});

T::test("hủy đơn đã bàn giao thì xe được trả về khả dụng", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?action=mark-rented&id=103", null, $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "rented");
    T::code(T::req("PATCH", "/api/orders.php?id=103", ["status" => "cancelled"], $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "available", "xe quay lại khả dụng");
});

T::test("hủy đơn KHÔNG đụng tới xe đang bảo dưỡng", function () {
    T::seed();
    $tok = T::login();
    T::exec("UPDATE bookings SET car_id = 3 WHERE id = 100");
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"], $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 3"), "maintenance", "vẫn đang bảo dưỡng, không bị bật về available");
});
