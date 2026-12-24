<?php
// ===== Lịch xe, tìm xe theo ngày, giới hạn đơn, khách tự hủy, chặn dò mật khẩu =====

/** xe còn trống trong khoảng ngày theo API tìm kiếm */
function bookable($car, $from, $to) {
    $list = T::code(T::req("GET", "/api/products.php?startDate=" . d($from) . "&endDate=" . d($to)), 200)["json"];
    return array_column($list, "bookable", "id")[$car];
}
function set_car($id, $status, $tok) {
    return T::req("PATCH", "/api/products.php?action=status&id=$id", ["status" => $status], $tok);
}
/** kết quả tìm kiếm phải luôn khớp với việc đặt được hay không */
function check_slot($car, $from, $to, $free, $what) {
    T::eq(bookable($car, $from, $to), $free, "tìm kiếm: $what");
    $r = book(bk(["carId" => $car, "startDate" => d($from), "endDate" => d($to)]));
    T::code($r, $free ? 200 : 400, "đặt xe: $what");
    if ($r["code"] === 200) T::exec("DELETE FROM bookings WHERE id = ?", [$r["json"]["id"]]);
}

T::group("ZB. Lịch xe và tìm xe theo ngày");

T::test("tìm xe theo ngày: khớp với đơn đã đặt, ngày sai thì báo lỗi", function () {
    T::seed();
    T::code(book(bk(["startDate" => d(10), "endDate" => d(15)])), 200);
    check_slot(1, 12, 13, false, "nằm trong đơn");
    check_slot(1, 8, 11, false, "chồng đầu");
    check_slot(1, 15, 17, true, "nhận đúng ngày khách trước trả");
    check_slot(1, 8, 10, true, "trả đúng ngày khách sau nhận");
    T::truthy(!array_key_exists("bookable", T::req("GET", "/api/products.php")["json"][0]), "không gửi ngày thì không kèm bookable");
    foreach (["startDate=" . d(5), "startDate=" . d(5) . "&endDate=" . d(5), "startDate=abc&endDate=xyz", "startDate[]=1&endDate=" . d(5)] as $q) {
        T::err(T::req("GET", "/api/products.php?$q"), 400, "Ngày không hợp lệ", $q);
    }
});

T::test("xe đang cho thuê vẫn đặt được cho ngày sau khi khách trả", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 5, $tok);
    T::code(hand_over($a, $tok), 200);
    check_slot(1, 3, 6, false, "khách còn thuê");
    check_slot(1, 60, 62, true, "2 tháng sau");
    check_slot(2, 60, 62, false, "xe admin tự đặt 'đang thuê', không rõ ngày trả");
    // khách trả trễ: không biết bao giờ xe về thì không nhận đơn mới
    T::exec("UPDATE bookings SET start_date = ?, end_date = ? WHERE id = ?", [d(-5), d(-1), $a]);
    check_slot(1, 0, 2, false, "quá hạn chưa trả xe");
});

T::test("khách trả xe sớm thì chỗ được giải phóng từ ngày trả", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 20, $tok);
    T::code(hand_over($a, $tok), 200);
    check_slot(1, 5, 7, false, "chưa trả xe");
    T::code(take_back($a, $tok), 200);
    check_slot(1, 5, 7, true, "đã trả sớm");
    check_slot(1, 0, 2, true, "thuê lại ngay trong ngày trả");
});

T::test("lịch bảo dưỡng đã lên chặn khách đặt trùng ngày, và ngược lại", function () {
    T::seed();
    $tok = T::login();
    $post = fn($from, $to, $status = "scheduled") => T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => 1, "type" => "Bảo dưỡng", "startDate" => d($from), "endDate" => d($to), "status" => $status], $tok);
    $m = T::code($post(30, 33), 200)["json"]["id"];
    check_slot(1, 31, 32, false, "giữa lịch bảo dưỡng");
    check_slot(1, 33, 35, false, "ngày bảo dưỡng cuối");
    check_slot(1, 34, 35, true, "sau bảo dưỡng");
    check_slot(1, 28, 30, true, "trả xe đúng ngày bắt đầu bảo dưỡng");
    T::code(book(bk(["startDate" => d(50), "endDate" => d(55)])), 200);
    T::err($post(52, 53), 400, "có đơn đặt", "lên lịch trùng đơn");
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=$m", ["endDate" => d(51)], $tok), 400, "có đơn đặt", "dời lịch trùng đơn");
    T::code($post(55, 56), 200, "bắt đầu đúng ngày khách trả");
    T::code($post(52, 53, "in_progress"), 200, "xe hỏng đột xuất vẫn bắt đầu bảo dưỡng được");
});

T::test("xe đang bảo dưỡng: đặt được cho ngày sau khi xong, không đổi tay về sẵn sàng được", function () {
    T::seed();
    $tok = T::login();
    $m = T::code(T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => 1, "type" => "Sửa", "startDate" => d(0), "endDate" => d(3), "status" => "in_progress"], $tok), 200)["json"]["id"];
    foreach (["available", "rented"] as $s) T::err(set_car(1, $s, $tok), 400, "hoàn thành lịch bảo dưỡng", $s);
    T::eq(car_status(1), "maintenance");
    check_slot(1, 2, 5, false, "chưa xong");
    check_slot(1, 4, 6, true, "sau ngày dự kiến xong");
    check_slot(3, 30, 32, false, "xe #3 bảo dưỡng quá hạn, chưa biết khi nào xong");
    T::code(set_maint($m, "completed", $tok), 200);
    check_slot(1, 0, 2, true, "xong sớm thì đặt được ngay");
});

T::group("ZC. Đơn và xe");

T::test("không hủy được đơn khi khách đang giữ xe hoặc đã thuê xong", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 3, $tok);
    T::code(T::req("PATCH", "/api/users.php?action=payments&id=" . T::val("SELECT id FROM payments WHERE booking_id = ?", [$a]), ["status" => "paid"], $tok), 200);
    T::code(hand_over($a, $tok), 200);
    foreach (["cancelled", "pending"] as $s) T::err(set_booking($a, $s, $tok), 400, "đang giữ xe", $s);
    T::eq(car_status(1), "rented");
    T::code(take_back($a, $tok), 200);
    T::err(set_booking($a, "cancelled", $tok), 400, "trả xe xong");
    T::eq(T::val("SELECT status FROM payments WHERE booking_id = ?", [$a]), "paid", "tiền không bị hoàn");
});

T::test("duyệt / mở lại đơn: kiểm tra lại chỗ trống và ngày thuê", function () {
    T::seed();
    $tok = T::login();
    $a = T::code(book(bk()), 200)["json"]["id"];
    T::code(set_booking($a, "cancelled", $tok), 200);
    $b = confirmed_booking(30, 33, $tok);
    foreach (["confirmed", "pending"] as $s) T::err(set_booking($a, $s, $tok), 400, "đã có đơn", "mở lại thành $s");
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings WHERE car_id = 1 AND status = 'confirmed' AND start_date = ?", [d(30)]), 1, "không trùng lịch");
    T::code(set_booking($b, "cancelled", $tok), 200);
    T::code(set_booking($a, "confirmed", $tok), 200, "hết trùng thì duyệt lại được");
    // đơn 105 chờ duyệt từ 2026-03
    T::err(T::req("PATCH", "/api/orders.php?id=105", ["status" => "confirmed", "paymentMethod" => "Tiền mặt"], $tok), 400, "quá ngày thuê");
    T::code(set_booking(105, "cancelled", $tok), 200, "đơn quá ngày vẫn hủy được");
});

T::test("không xóa, không chuyển thành phố xe còn đơn chưa hoàn thành", function () {
    T::seed();
    $tok = T::login();
    $del = fn($id) => T::req("DELETE", "/api/products.php?id=$id", null, $tok);
    $move = fn($id, $c) => T::req("PUT", "/api/products.php?id=$id", ["location" => $c], $tok);
    $a = confirmed_booking(0, 3, $tok, 5);
    T::err($del(5), 400, "đơn chưa hoàn thành", "còn đơn sắp tới");
    T::err($move(5, "Hà Nội"), 400, "chưa chuyển thành phố");
    T::code(T::req("PUT", "/api/products.php?id=5", ["price" => 790000, "location" => "Đà Nẵng"], $tok), 200, "sửa giá, giữ thành phố thì được");
    T::code(hand_over($a, $tok), 200);
    T::exec("UPDATE bookings SET start_date = ?, end_date = ? WHERE id = ?", [d(-5), d(-1), $a]);
    T::err($del(5), 400, "đơn chưa hoàn thành", "khách trả trễ, xe chưa về");
    T::code(take_back($a, $tok), 200);
    T::code($move(5, "Hà Nội"), 200, "khách trả xe rồi thì chuyển được");
    T::code($del(5), 200, "và xóa được");
});

T::test("hoàn tiền trừ tổng chi tiêu đúng một lần", function () {
    T::seed();
    $tok = T::login();
    $spent = fn() => (int)T::val("SELECT total_spent FROM customers WHERE email = 'kiem.thu@example.com'");
    $a = confirmed_booking(10, 12, $tok);
    $total = (int)T::val("SELECT total FROM bookings WHERE id = ?", [$a]);
    $pay = T::val("SELECT id FROM payments WHERE booking_id = ?", [$a]);
    $set = fn($s) => T::code(T::req("PATCH", "/api/users.php?action=payments&id=$pay", ["status" => $s], $tok), 200, $s);
    T::eq($spent(), $total, "duyệt đơn thì cộng");
    $set("paid"); T::eq($spent(), $total, "thu tiền không cộng thêm");
    $set("refunded"); T::eq($spent(), 0, "hoàn tiền thì trừ");
    $set("refunded"); T::eq($spent(), 0, "hoàn lần nữa không trừ tiếp");
    $set("paid"); T::eq($spent(), $total, "bỏ hoàn tiền thì cộng lại");
    $set("refunded");
    T::exec("UPDATE customers SET total_spent = 5000000 WHERE email = 'kiem.thu@example.com'");
    T::code(set_booking($a, "cancelled", $tok), 200);
    T::eq($spent(), 5000000, "hủy đơn đã hoàn tiền không trừ lần hai");
});

T::test("mỗi khách tối đa 3 đơn chờ duyệt, kể cả gửi song song", function () {
    T::seed();
    $tok = T::login();
    $ids = [];
    foreach ([1, 5, 6] as $car) $ids[] = T::code(book(bk(["carId" => $car])), 200)["json"]["id"];
    T::err(book(bk(["carId" => 4])), 400, "3 đơn chờ duyệt");
    T::code(set_booking($ids[0], "confirmed", $tok), 200);
    T::code(book(bk(["carId" => 4])), 200, "đơn được duyệt thì đặt thêm được");
    T::seed();
    $spec = fn($n) => ["method" => "POST", "path" => "/api/orders.php", "token" => T::customer(), "body" => bk(["startDate" => d(10 * $n), "endDate" => d(10 * $n + 2)])];
    T::parallel(array_map($spec, [1, 2, 3, 4, 5, 6]));
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings WHERE customer_email = 'kiem.thu@example.com'"), 3);
});

T::test("khách tự hủy đơn chờ duyệt của mình", function () {
    T::seed();
    $tok = T::customer();
    $cancel = fn($id, $t) => T::req("PATCH", "/api/orders.php?action=cancel&id=$id", null, $t);
    $a = T::code(book(bk()), 200)["json"]["id"];
    T::err($cancel($a, null), 401);
    T::err($cancel($a, T::customer("mot@example.com")), 404, "Không tìm thấy", "đơn của người khác");
    T::err($cancel($a, T::login()), 403, null, "token admin");
    T::eq(T::code($cancel($a, $tok), 200)["json"]["status"], "cancelled");
    T::eq((int)T::val("SELECT total_bookings FROM customers WHERE email = 'kiem.thu@example.com'"), 0, "số đơn trừ đi");
    T::err($cancel($a, $tok), 400, "đã được hủy", "hủy lần hai");
    $b = confirmed_booking(30, 33, T::login());
    T::err($cancel($b, $tok), 400, "gọi GoDrive", "đơn đã duyệt");
});

T::group("ZD. Phiên đăng nhập và dò mật khẩu");

T::test("đổi / đặt lại mật khẩu khách thì các phiên cũ bị đăng xuất", function () {
    T::seed();
    $me = fn($t) => T::req("GET", "/api/auth.php?action=me", null, $t);
    $old = T::customer();
    $r = T::code(T::req("POST", "/api/auth.php?action=change-password", ["oldPassword" => "matkhau123", "newPassword" => "matkhaumoi"], $old), 200)["json"];
    T::err($me($old), 401, "hết hạn", "phiên ở máy khác");
    T::code($me($r["token"]), 200, "phiên đang dùng nhận token mới");
    T::truthy(strpos(json_encode($r), '$2y$') === false, "không lộ hash");
    $id = T::val("SELECT id FROM customers WHERE email = 'kiem.thu@example.com'");
    T::code(T::req("POST", "/api/users.php?action=reset-password&id=$id", [], T::login()), 200);
    T::err($me($r["token"]), 401, "hết hạn", "admin đặt lại mật khẩu");
});

T::test("sai mật khẩu 5 lần thì khóa 15 phút, đúng thì xóa bộ đếm", function () {
    foreach ([["/api/login.php", "username", "admin", "admin123"], ["/api/auth.php?action=login", "email", "kiem.thu@example.com", "matkhau123"]] as [$url, $key, $name, $right]) {
        T::seed();
        T::customer();
        $try = fn($p, $n = null) => T::req("POST", $url, [$key => $n ?? $name, "password" => $p]);
        for ($i = 1; $i <= 4; $i++) T::err($try("sai$i"), 401, null, "$name lần $i");
        T::code($try($right), 200, "đúng ở lần 5");
        for ($i = 1; $i <= 5; $i++) T::err($try("sai$i"), 401, null, "$name đếm lại từ đầu, lần $i");
        T::err($try($right), 429, "15 phút", "$name đang khóa thì mật khẩu đúng cũng không vào được");
        T::err($try("x", strtoupper($name)), 429, null, "$name viết hoa cũng tính chung");
        T::err($try("sai", "nguoi.khac@example.com"), 401, null, "tài khoản khác không bị khóa lây");
        T::exec("UPDATE login_attempts SET last_at = last_at - 901");
        T::code($try($right), 200, "hết 15 phút thì vào được");
    }
});

T::test("chưa import bảng login_attempts thì vẫn đăng nhập được", function () {
    T::seed();
    T::exec("RENAME TABLE login_attempts TO login_attempts_tam");
    $ok = T::login();
    $bad = T::req("POST", "/api/login.php", ["username" => "admin", "password" => "sai"]);
    T::exec("RENAME TABLE login_attempts_tam TO login_attempts");
    T::truthy($ok !== null, "đăng nhập đúng");
    T::err($bad, 401, "Sai mật khẩu");
    T::seed();
});
