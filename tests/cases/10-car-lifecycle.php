<?php
// ===== Vòng đời xe: giao xe, nhận lại xe, bảo dưỡng; giao dịch của đơn hủy; khách đổi mật khẩu =====

function car_status($id) { return T::val("SELECT status FROM cars WHERE id = ?", [$id]); }
function hand_over($id, $tok) { return T::req("PATCH", "/api/orders.php?action=mark-rented&id=$id", null, $tok); }
function take_back($id, $tok) { return T::req("PATCH", "/api/orders.php?action=mark-returned&id=$id", null, $tok); }
function set_booking($id, $status, $tok) { return T::req("PATCH", "/api/orders.php?id=$id", ["status" => $status], $tok); }

/** đặt xe #1 rồi duyệt, trả về mã đơn */
function confirmed_booking($from, $to, $tok, $carId = 1) {
    $id = T::code(book(bk(["carId" => $carId, "startDate" => d($from), "endDate" => d($to)])), 200, "đặt xe")["json"]["id"];
    T::code(set_booking($id, "confirmed", $tok), 200, "duyệt đơn");
    return $id;
}

/** tạo lịch bảo dưỡng, trả về id */
function maint($carId, $tok, $status = "scheduled") {
    return T::code(T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => $carId, "type" => "Kiểm tra", "status" => $status], $tok), 200, "tạo lịch")["json"]["id"];
}
function set_maint($id, $status, $tok) {
    return T::req("PATCH", "/api/users.php?action=maintenance&id=$id", ["status" => $status], $tok);
}

T::group("X. Vòng đời xe");

T::test("LỖI 1: hủy đơn khác KHÔNG giải phóng xe đang giao cho khách", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 3, $tok);
    $pending = T::code(book(bk(["startDate" => d(20), "endDate" => d(22)])), 200)["json"]["id"];
    $later = confirmed_booking(30, 32, $tok);
    T::code(hand_over($a, $tok), 200, "giao xe cho đơn A");
    T::code(set_booking($pending, "cancelled", $tok), 200, "hủy đơn chờ duyệt");
    T::eq(car_status(1), "rented", "xe vẫn đang ở chỗ khách A");
    T::code(set_booking($later, "cancelled", $tok), 200, "hủy đơn đã duyệt tuần sau");
    T::eq(car_status(1), "rented", "xe vẫn đang ở chỗ khách A");
    T::err(set_booking($a, "cancelled", $tok), 400, "đang giữ xe", "hủy chính đơn A");
    T::code(take_back($a, $tok), 200, "nhận lại xe của đơn A");
    T::eq(car_status(1), "available", "nhận lại xe thì xe mới về sẵn sàng");
});

T::test("LỖI 2: một xe không giao được cho hai đơn, không giao sớm, không giao hai lần", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 3, $tok);
    $b = confirmed_booking(20, 22, $tok);
    T::err(hand_over($b, $tok), 400, "Chưa tới ngày", "đơn 20 ngày nữa");
    $r = T::code(hand_over($a, $tok), 200)["json"];
    T::truthy(!empty($r["handedOverAt"]) && !isset($r["returnedAt"]), "đơn ghi nhận lúc bàn giao");
    T::err(hand_over($a, $tok), 400, "đã bàn giao", "bấm lần hai");
    T::current($b);
    T::err(hand_over($b, $tok), 400, "khách khác thuê", "xe đang ở chỗ khách A");
    T::eq(T::val("SELECT handed_over_at FROM bookings WHERE id = ?", [$b]), null, "đơn B không bị ghi nhận giao xe");
});

T::test("LỖI 2: xe đang bảo dưỡng hoặc đã xóa thì không bàn giao được", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 3, $tok);
    T::exec("UPDATE cars SET status = 'maintenance' WHERE id = 1");
    T::err(hand_over($a, $tok), 400, "bảo dưỡng");
    T::eq(car_status(1), "maintenance", "trạng thái xe giữ nguyên");
    T::exec("DELETE FROM cars WHERE id = 1");
    T::err(hand_over($a, $tok), 400, "đã bị xóa");
});

T::test("nhận lại xe: xe về sẵn sàng, rồi giao được cho đơn khác", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 1, $tok);
    T::err(take_back($a, $tok), 400, "chưa bàn giao");
    T::code(hand_over($a, $tok), 200);
    T::err(take_back($a, null), 401);
    $r = T::code(take_back($a, $tok), 200)["json"];
    T::truthy(!empty($r["returnedAt"]), "ghi nhận lúc nhận lại xe");
    T::eq(car_status(1), "available");
    T::err(take_back($a, $tok), 400, "đã nhận lại");
    T::err(hand_over($a, $tok), 400, "đã bàn giao", "đơn đã xong không giao lại");
    $b = confirmed_booking(5, 7, $tok);
    T::exec("UPDATE bookings SET start_date = ?, end_date = ? WHERE id = ?", [d(0), d(2), $b]);
    T::code(hand_over($b, $tok), 200, "giao cho khách kế tiếp");
    T::err(set_booking($a, "cancelled", $tok), 400, "trả xe xong", "hủy đơn A đã hoàn thành");
    T::eq(car_status(1), "rented", "không đụng tới xe đang ở chỗ khách B");
});

T::test("đổi tay trạng thái xe đang giao: sẵn sàng = đã nhận lại xe, bảo dưỡng thì bị chặn", function () {
    T::seed();
    $tok = T::login();
    $a = confirmed_booking(0, 3, $tok);
    T::code(hand_over($a, $tok), 200);
    $set = fn($s) => T::req("PATCH", "/api/products.php?action=status&id=1", ["status" => $s], $tok);
    T::err($set("maintenance"), 400, "đang được khách thuê");
    T::eq(car_status(1), "rented");
    T::code($set("available"), 200);
    T::truthy(T::val("SELECT returned_at FROM bookings WHERE id = ?", [$a]) !== null, "đơn được đóng phần bàn giao");
});

T::test("LỖI 3: xe đang thuê thì không bắt đầu bảo dưỡng được", function () {
    T::seed();
    $tok = T::login();
    $m = maint(2, $tok);   // xe #2 đang thuê
    T::err(set_maint($m, "in_progress", $tok), 400, "đang được khách thuê");
    T::eq(car_status(2), "rented", "xe vẫn đang thuê");
    T::eq(T::val("SELECT status FROM maintenance WHERE id = ?", [$m]), "scheduled", "lịch giữ nguyên");
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 2, "type" => "Kiểm tra", "status" => "in_progress"], $tok), 400, "đang được khách thuê");
});

T::test("LỖI 3: xóa hoặc lùi lịch đang bảo dưỡng thì xe về sẵn sàng", function () {
    T::seed();
    $tok = T::login();
    $m = maint(1, $tok, "in_progress");
    T::eq(car_status(1), "maintenance", "tạo lịch đang làm thì khóa xe luôn");
    T::code(T::req("DELETE", "/api/users.php?action=maintenance&id=$m", null, $tok), 200);
    T::eq(car_status(1), "available", "xóa lịch");
    $m = maint(1, $tok, "in_progress");
    T::code(set_maint($m, "scheduled", $tok), 200);
    T::eq(car_status(1), "available", "lùi về đã lên lịch");
    T::code(T::req("DELETE", "/api/users.php?action=maintenance&id=$m", null, $tok), 200);
    T::eq(car_status(1), "available", "xóa lịch chưa làm không đổi trạng thái xe");
});

T::test("LỖI 3: hai lịch cùng làm trên một xe, xong CẢ HAI thì xe mới sẵn sàng", function () {
    T::seed();
    $tok = T::login();
    $x = maint(1, $tok, "in_progress");
    $y = maint(1, $tok, "in_progress");
    T::code(set_maint($x, "completed", $tok), 200);
    T::eq(car_status(1), "maintenance", "còn một lịch đang làm");
    T::code(set_maint($y, "completed", $tok), 200);
    T::eq(car_status(1), "available", "xong hết");
});

T::group("Y. Giao dịch của đơn đã hủy");

T::test("LỖI 4: giao dịch của đơn đã hủy không đổi được sang đã thu / chờ thu", function () {
    T::seed();
    $tok = T::login();
    $url = "/api/users.php?action=payments&id=9002";   // đơn 102 đã hủy, đã hoàn tiền
    foreach (["paid", "pending"] as $s) T::err(T::req("PATCH", $url, ["status" => $s], $tok), 400, "Đơn đã hủy", $s);
    T::eq(T::val("SELECT status FROM payments WHERE id = 9002"), "refunded");
    T::code(T::req("PATCH", $url, ["status" => "refunded", "note" => "đã chuyển khoản lại"], $tok), 200, "vẫn sửa được ghi chú");
});

T::test("LỖI 4: giao dịch đã lỡ thành đã thu trước đây vẫn hiện và sửa lại được", function () {
    T::seed();
    $tok = T::login();
    T::exec("UPDATE payments SET status = 'paid' WHERE id = 9002");   // dữ liệu hỏng từ bản cũ
    $ids = fn() => array_column(T::req("GET", "/api/users.php?action=payments", null, $tok)["json"], "id");
    T::truthy(in_array(9002, $ids(), true), "phải hiện trong danh sách");
    T::code(T::req("PATCH", "/api/users.php?action=payments&id=9002", ["status" => "refunded"], $tok), 200);
    T::truthy(in_array(9002, $ids(), true), "sửa xong vẫn hiện");
});

T::group("Z. Khách tự đổi mật khẩu");

T::test("LỖI 5: đổi mật khẩu tạm do admin cấp, mật khẩu tạm hết tác dụng", function () {
    T::seed();
    $tok = T::customer();
    $id = T::val("SELECT id FROM customers WHERE email = 'kiem.thu@example.com'");
    $temp = T::code(T::req("POST", "/api/users.php?action=reset-password&id=$id", [], T::login()), 200)["json"]["tempPassword"];
    $login = fn($p) => T::req("POST", "/api/auth.php?action=login", ["email" => "kiem.thu@example.com", "password" => $p]);
    $tok = T::code($login($temp), 200)["json"]["token"];
    T::code(T::req("POST", "/api/auth.php?action=change-password", ["oldPassword" => $temp, "newPassword" => "rieng-cua-toi"], $tok), 200);
    T::err($login($temp), 401, null, "mật khẩu tạm không còn dùng được");
    T::code($login("rieng-cua-toi"), 200, "mật khẩu mới dùng được");
});

T::test("LỖI 5: đổi mật khẩu từ chối dữ liệu sai và không ghi gì", function () {
    T::seed();
    $tok = T::customer();
    $before = T::fingerprint();
    $go = fn($o, $n, $t) => T::req("POST", "/api/auth.php?action=change-password", ["oldPassword" => $o, "newPassword" => $n], $t);
    T::err($go("sai", "matkhaumoi", $tok), 400, "hiện tại không đúng");
    T::err($go("matkhau123", "12345", $tok), 400, "ít nhất 6");
    T::err($go("matkhau123", "matkhau123", $tok), 400, "phải khác");
    T::err($go("matkhau123", ["a"], $tok), 400, "ít nhất 6", "mật khẩu mới là mảng");
    T::err($go("matkhau123", "matkhaumoi", null), 401, "Chưa đăng nhập");
    T::err($go("admin123", "matkhaumoi", T::login()), 403, "Không có quyền", "token admin");
    T::eq(T::fingerprint(), $before, "vân tay dữ liệu phải không đổi");
    T::seed();
});
