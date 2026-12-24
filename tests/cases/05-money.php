<?php
// ===== Tiền: duyệt đơn, hoàn tiền, hạng thành viên, giao dịch =====

T::group("L. Duyệt đơn — sự kiện ghi nhận tiền");

T::test("duyệt đơn: tạo giao dịch, đóng mốc duyệt, cộng tiền cho khách", function () {
    T::seed();
    $tok = T::login();
    $before = (int)T::val("SELECT total_spent FROM customers WHERE id = 1");
    $r = T::code(T::req("PATCH", "/api/orders.php?id=100",
        ["status" => "confirmed", "paymentMethod" => "Chuyển khoản", "paymentNote" => "ghi chú duyệt"], $tok), 200)["json"];

    T::eq($r["status"], "confirmed");
    T::eq($r["paymentMethod"], "Chuyển khoản", "hình thức thanh toán được ghi vào đơn");
    T::truthy(!empty($r["approvedAt"]), "phải có mốc duyệt");
    $p = $r["payment"];
    T::truthy($p !== null, "phải trả kèm giao dịch vừa tạo");
    T::eq($p["bookingId"], 100);
    T::eq($p["amount"], 1700000, "số tiền = tổng tiền đơn");
    T::eq($p["status"], "pending", "mặc định là chờ thu");
    T::eq($p["method"], "Chuyển khoản");
    T::eq($p["approvedBy"], "admin", "ghi nhận ai duyệt");
    T::eq($p["note"], "ghi chú duyệt");
    T::eq($p["paidAt"], "", "chờ thu thì mốc thu tiền là chuỗi rỗng");
    T::truthy(preg_match('/^TXN-\d{8}-[0-9A-F]{4}$/', $p["txnCode"]) === 1, "mã giao dịch sai dạng: " . $p["txnCode"]);
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), $before + 1700000, "tiền được cộng");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 100"), 1, "chỉ 1 giao dịch");
});

T::test("duyệt đơn dùng hình thức KHÁCH đã chọn khi đặt, admin không đổi được", function () {
    T::seed();
    $tok = T::login();
    $id = T::code(book([
        "customerName" => "Khách Chọn", "customerPhone" => "0977000111",
        "carId" => 4, "startDate" => date("Y-m-d", strtotime("+50 days")), "endDate" => date("Y-m-d", strtotime("+52 days")),
        "deliveryAddress" => addr("Đà Nẵng"), "paymentMethod" => "ZaloPay"]), 200)["json"]["id"];

    // Không gửi paymentMethod: lấy hình thức khách đã chọn
    $r = T::code(T::req("PATCH", "/api/orders.php?id=$id", ["status" => "confirmed"], $tok), 200)["json"];
    T::eq($r["paymentMethod"], "ZaloPay", "đơn giữ hình thức khách chọn");
    T::eq($r["payment"]["method"], "ZaloPay", "giao dịch dùng hình thức khách chọn");
    T::eq($r["payment"]["amount"], 2 * 650000, "số tiền = tổng tiền đơn");

    // Admin gửi hình thức khác: bị bỏ qua, vẫn theo khách
    T::code(T::req("PATCH", "/api/orders.php?id=$id", ["status" => "pending"], $tok), 200);
    $r = T::code(T::req("PATCH", "/api/orders.php?id=$id", ["status" => "confirmed", "paymentMethod" => "Tiền mặt"], $tok), 200)["json"];
    T::eq($r["payment"]["method"], "ZaloPay", "admin không ghi đè được lựa chọn của khách");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND status IN ('pending','paid')", [$id]), 1, "chỉ 1 giao dịch còn hiệu lực");
});

T::test("duyệt kèm paymentStatus=paid thì tự đóng mốc thu tiền", function () {
    T::seed();
    $tok = T::login();
    $p = T::code(T::req("PATCH", "/api/orders.php?id=100",
        ["status" => "confirmed", "paymentMethod" => "Tiền mặt", "paymentStatus" => "paid"], $tok), 200)["json"]["payment"];
    T::eq($p["status"], "paid");
    T::truthy(!empty($p["paidAt"]), "phải có mốc thu tiền");
});

T::test("duyệt lại đơn đã duyệt: không cộng tiền lần hai, không tạo giao dịch mới", function () {
    T::seed();
    $tok = T::login();
    $spent = (int)T::val("SELECT total_spent FROM customers WHERE id = 2");
    $payId = (int)T::val("SELECT id FROM payments WHERE booking_id = 103");
    $r = T::code(T::req("PATCH", "/api/orders.php?id=103",
        ["status" => "confirmed", "paymentMethod" => "Ví MoMo"], $tok), 200)["json"];
    T::eq($r["payment"], null, "đã duyệt rồi thì không tạo giao dịch mới");
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 2"), $spent, "tiền KHÔNG bị cộng hai lần");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 103"), 1, "vẫn chỉ 1 giao dịch");
    T::eq((int)T::val("SELECT id FROM payments WHERE booking_id = 103"), $payId, "vẫn là giao dịch cũ");
    T::eq(T::val("SELECT method FROM payments WHERE booking_id = 103"), "Tiền mặt", "không đổi hình thức qua đường duyệt lại");
});

T::test("duyệt lại đơn ĐÃ HỦY: dùng lại giao dịch chờ thu, không sinh thêm dòng", function () {
    T::seed();
    $tok = T::login();
    // đơn 104 đã hủy nhưng còn giao dịch 9004 ở trạng thái chờ thu
    $r = T::code(T::req("PATCH", "/api/orders.php?id=104",
        ["status" => "confirmed", "paymentMethod" => "VNPay"], $tok), 200)["json"];
    T::eq($r["payment"]["id"], 9004, "tái sử dụng giao dịch cũ");
    T::eq($r["payment"]["method"], "Ví MoMo", "giữ hình thức đã lưu trong đơn, không theo paymentMethod admin gửi");
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 104"), 1);
    T::eq((int)T::val("SELECT amount_edited FROM payments WHERE id = 9004"), 0, "cờ sửa tay được xóa");
});

T::test("duyệt rồi hủy đơn ĐÃ THU TIỀN: giao dịch thành hoàn tiền, trừ lại tiền", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?id=100",
        ["status" => "confirmed", "paymentMethod" => "Tiền mặt", "paymentStatus" => "paid"], $tok), 200);
    $after = (int)T::val("SELECT total_spent FROM customers WHERE id = 1");

    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"], $tok), 200);
    $p = T::row("SELECT status, refunded_at FROM payments WHERE booking_id = 100");
    T::eq($p["status"], "refunded", "giao dịch đã thu -> hoàn tiền");
    T::truthy($p["refunded_at"] !== null, "phải đóng mốc hoàn tiền");
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), $after - 1700000, "tiền được trừ lại");
});

T::test("hủy đơn CHƯA THU TIỀN: xóa hẳn giao dịch chờ thu", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Tiền mặt"], $tok), 200);
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 100"), 1);
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"], $tok), 200);
    T::eq((int)T::val("SELECT COUNT(*) FROM payments WHERE booking_id = 100"), 0, "giao dịch chờ thu bị xóa");
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), 6800000, "tiền về như cũ");
});

T::test("duyệt rồi chuyển về chờ duyệt cũng hoàn tác tiền", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Tiền mặt", "paymentStatus" => "paid"], $tok), 200);
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "pending"], $tok), 200);
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), 6800000, "tiền được trừ lại");
    T::eq(T::val("SELECT status FROM payments WHERE booking_id = 100"), "refunded");
});

T::test("hủy đi hủy lại không trừ tiền nhiều lần, và tổng chi không bao giờ âm", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Tiền mặt"], $tok), 200);
    for ($i = 0; $i < 3; $i++) {
        T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"], $tok), 200, "hủy lần " . ($i + 1));
    }
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), 6800000, "chỉ trừ đúng một lần");

    // tổng chi thấp hơn giá trị đơn -> GREATEST(0, …) phải chặn số âm trên cột UNSIGNED
    T::exec("UPDATE customers SET total_spent = 100 WHERE id = 1");
    T::exec("UPDATE bookings SET status = 'confirmed' WHERE id = 100");
    T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "cancelled"], $tok), 200, "hủy khi tổng chi nhỏ hơn đơn");
    T::eq((int)T::val("SELECT total_spent FROM customers WHERE id = 1"), 0, "bị kẹp về 0, không âm");
});

T::test("duyệt đơn của khách đã bị xóa khỏi bảng khách hàng vẫn chạy", function () {
    T::seed();
    $tok = T::login();
    T::exec("DELETE FROM customers WHERE id = 1");
    $r = T::code(T::req("PATCH", "/api/orders.php?id=100", ["status" => "confirmed", "paymentMethod" => "Tiền mặt"], $tok), 200)["json"];
    T::eq($r["status"], "confirmed", "đơn vẫn được duyệt dù không còn hồ sơ khách");
    T::truthy($r["payment"] !== null, "giao dịch vẫn được tạo");
});

T::group("M. Khách hàng — hạng và thứ hạng");

T::test("ngưỡng hạng thành viên (bao gồm các mốc biên)", function () {
    T::seed();
    $tok = T::login();
    $tierOf = function ($spent) use ($tok) {
        T::exec("UPDATE customers SET total_spent = ? WHERE id = 1", [$spent]);
        foreach (T::req("GET", "/api/users.php", null, $tok)["json"] as $c) {
            if ($c["id"] === 1) return $c["tier"];
        }
        return null;
    };
    $cases = [
        0 => "bronze", 1 => "bronze", 49999999 => "bronze",
        50000000 => "silver", 199999999 => "silver",
        200000000 => "gold", 499999999 => "gold",
        500000000 => "platinum", 1000000000 => "platinum",   // đúng 1 tỷ vẫn là bạch kim (mốc kim cương là > 1 tỷ)
        1000000001 => "diamond",
    ];
    foreach ($cases as $spent => $tier) {
        T::eq($tierOf($spent), $tier, number_format($spent) . " đ");
    }
});

T::test("hạng không được lưu trong database — luôn tính lại khi đọc", function () {
    $cols = T::rows("SHOW COLUMNS FROM customers");
    foreach ($cols as $c) {
        T::truthy(stripos($c["Field"], "tier") === false && stripos($c["Field"], "rank") === false,
            "bảng customers không được có cột " . $c["Field"]);
    }
});

T::test("thứ hạng: chi nhiều đứng trước, bằng nhau thì xét ngày tham gia rồi id", function () {
    T::seed();
    $tok = T::login();
    T::exec("INSERT INTO customers (id,name,email,phone,joined_at,total_bookings,total_spent)
             VALUES (3,'Khách Ba','ba@example.com','0903333003','2026-05-01',1,6800000),
                    (4,'Khách Bốn','bon@example.com','0904444004','2026-05-01',1,6800000),
                    (5,'Khách Năm','nam@example.com','0905555005','2026-01-01',1,0)");
    $r = T::req("GET", "/api/users.php", null, $tok)["json"];
    $order = array_column($r, "id");
    T::eq($order, [3, 4, 1, 5, 2], "cùng mức chi: ngày tham gia sớm hơn trước, rồi tới id nhỏ hơn");
    T::eq($r[0]["rank"], 1); T::eq($r[1]["rank"], 2); T::eq($r[4]["rank"], 5);
    T::seed();
});

T::test("danh sách khách hàng cần token và không lộ dữ liệu nhạy cảm", function () {
    T::err(T::req("GET", "/api/users.php"), 401);
    $c = T::req("GET", "/api/users.php", null, T::login())["json"][0];
    foreach (["id", "name", "email", "phone", "joinedAt", "totalBookings", "totalSpent", "tier", "rank"] as $k) {
        T::truthy(array_key_exists($k, $c), "thiếu khóa $k");
    }
    T::truthy(!array_key_exists("password_hash", $c) && !array_key_exists("total_spent", $c), "không rò cột thô");
});

T::group("N. Giao dịch thanh toán");

T::test("danh sách giao dịch chỉ hiện đơn đã duyệt hoặc đơn hủy đã hoàn tiền", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("GET", "/api/users.php?action=payments"), 401);
    $r = T::code(T::req("GET", "/api/users.php?action=payments", null, $tok), 200)["json"];
    $ids = array_column($r, "id");
    sort($ids);
    T::eq($ids, [9001, 9002, 9003], "9004 (hủy + chờ thu) và 9005 (đơn chờ duyệt) phải bị ẩn");
    $one = current(array_filter($r, fn($p) => $p["id"] === 9001));
    T::eq($one["customerName"], "Khách Một", "có tên khách lấy từ đơn");
    T::eq($one["carName"], "Mazda CX-5", "có tên xe lấy từ đơn");
});

T::test("sửa hình thức, trạng thái và các mốc thời gian của giao dịch", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["method" => "Ví MoMo"], $tok), 200)["json"];
    T::eq($r["method"], "Ví MoMo");
    T::eq($r["updatedBy"], "admin", "ghi nhận ai sửa");
    T::truthy(!empty($r["updatedAt"]), "phải có mốc sửa");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["status" => "paid"], $tok), 200)["json"];
    T::truthy(!empty($r["paidAt"]), "chuyển sang đã thu thì tự đóng mốc thu tiền");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["status" => "refunded"], $tok), 200)["json"];
    T::truthy(!empty($r["refundedAt"]), "chuyển sang hoàn tiền thì tự đóng mốc hoàn");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["status" => "pending"], $tok), 200)["json"];
    T::eq($r["paidAt"], "", "quay về chờ thu thì xóa mốc thu");
    T::truthy(!array_key_exists("refundedAt", $r), "quay về chờ thu thì xóa mốc hoàn");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9001", ["paidAt" => "2026-05-04T08:30"], $tok), 200)["json"];
    T::eq($r["paidAt"], "2026-05-04 08:30", "nhận định dạng của ô datetime-local");
});

T::test("sửa số tiền: đánh dấu đã sửa tay, syncAmount lấy lại theo đơn", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => 1000000], $tok), 200)["json"];
    T::eq($r["amount"], 1000000);
    T::eq($r["amountEdited"] ?? false, true, "phải gắn cờ đã sửa tay");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["syncAmount" => true, "amount" => 5], $tok), 200)["json"];
    T::eq($r["amount"], 1560000, "lấy lại đúng tổng tiền đơn 103, bỏ qua amount gửi kèm");
    T::truthy(!array_key_exists("amountEdited", $r), "cờ đã sửa tay được gỡ");

    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => 1560000], $tok), 200)["json"];
    T::truthy(!array_key_exists("amountEdited", $r), "ghi lại đúng số cũ thì không coi là sửa");

    T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => 0], $tok), 200, "số tiền 0");
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => -1], $tok), 400, "Số tiền");
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => 100000000001], $tok), 400, "Số tiền");
    T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => 100000000000], $tok), 200, "biên trên");
});

T::test("số tiền bỏ trống / không phải số bị từ chối, không tự lưu thành 0 đồng", function () {
    T::seed();
    $tok = T::login();
    foreach (["", null, "abc", "12abc", 1.5, true, ["1"]] as $a) {
        T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["amount" => $a], $tok), 400, "Vui lòng nhập số tiền", json_encode($a));
    }
    T::eq((int)T::val("SELECT amount FROM payments WHERE id = 9003"), 1560000, "số tiền giữ nguyên");
});

T::test("thời điểm thu tiền: không nhận tương lai và ngày không có thật", function () {
    T::seed();
    $tok = T::login();
    foreach (["2030-01-01 10:00", date("Y-m-d H:i", time() + 3600)] as $x) {
        T::err(T::req("PATCH", "/api/users.php?action=payments&id=9001", ["paidAt" => $x], $tok), 400, "tương lai", $x);
    }
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9001", ["paidAt" => "2026-02-30 10:00"], $tok), 400, "không hợp lệ");
    T::code(T::req("PATCH", "/api/users.php?action=payments&id=9001", ["paidAt" => date("Y-m-d H:i")], $tok), 200, "ngay bây giờ");
});

T::test("giao dịch: giá trị enum sai, id sai, không có token", function () {
    $tok = T::login();
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["method" => "Bitcoin"], $tok), 400, "Hình thức thanh toán");
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["status" => "xong"], $tok), 400, "Trạng thái thanh toán");
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=99999", ["status" => "paid"], $tok), 404, "Không tìm thấy giao dịch");
    T::err(T::req("PATCH", "/api/users.php?action=payments", ["status" => "paid"], $tok), 404, "Không tìm thấy giao dịch", "thiếu id");
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["status" => "paid"]), 401, null, "không token");
    T::err(T::req("POST", "/api/users.php?action=payments", [], $tok), 405, null, "POST không được hỗ trợ");
    T::err(T::req("DELETE", "/api/users.php?action=payments&id=9003", null, $tok), 405, null, "không cho xóa giao dịch");
});

T::test("ghi chú giao dịch bị cắt còn 120 ký tự", function () {
    $tok = T::login();
    $r = T::code(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["note" => str_repeat("ă", 120)], $tok), 200)["json"];
    T::err(T::req("PATCH", "/api/users.php?action=payments&id=9003", ["note" => str_repeat("ă", 121)], $tok), 400, "Ghi chú tối đa 120");
    T::eq(mb_strlen($r["note"]), 120);
});

T::test("thân yêu cầu rỗng chỉ cập nhật dấu vết sửa, không đổi dữ liệu tiền", function () {
    T::seed();
    $tok = T::login();
    $before = T::row("SELECT amount, method, status FROM payments WHERE id = 9001");
    T::code(T::req("PATCH", "/api/users.php?action=payments&id=9001", [], $tok), 200);
    $after = T::row("SELECT amount, method, status FROM payments WHERE id = 9001");
    T::eq($after, $before, "số tiền / hình thức / trạng thái không đổi");
});
