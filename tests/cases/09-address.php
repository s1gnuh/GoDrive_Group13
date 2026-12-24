<?php
// ===== Địa chỉ giao xe: chọn khi đặt, lưu vào tài khoản, khách tự đổi =====

/** địa chỉ đang lưu trong tài khoản khách */
function saved_address($email = "kiem.thu@example.com") {
    return T::val("SELECT address FROM customers WHERE email = ?", [$email]);
}

T::group("W. Địa chỉ giao xe");

T::test("đặt xe thành công thì địa chỉ được ghi vào đơn VÀ lưu vào đúng tài khoản", function () {
    T::seed();
    T::customer();
    T::eq(saved_address(), null, "tài khoản mới chưa có địa chỉ");
    $r = T::code(book(bk(["deliveryAddress" => addr("Hà Nội", ["detail" => "  Tầng 3,  số 25 ,"])])), 200)["json"];
    T::eq($r["deliveryAddress"], "Tầng 3, số 25, Hàng Bài, Phường Hàng Bài, Quận Hoàn Kiếm, Hà Nội", "ghép từ các cấp đã chọn");
    T::eq(saved_address(), $r["deliveryAddress"], "đã lưu vào tài khoản");
    T::eq(saved_address("mot@example.com"), null, "không đụng tới khách khác");
    $me = T::req("GET", "/api/auth.php?action=me", null, T::customer())["json"];
    T::eq($me["address"], $r["deliveryAddress"], "lần sau điền sẵn được");
    // đặt đơn thứ hai với địa chỉ khác: tài khoản theo địa chỉ mới, đơn đầu giữ nguyên
    $r2 = T::code(book(bk(["startDate" => d(60), "endDate" => d(61), "deliveryAddress" => addr("Hà Nội", ["detail" => "Số 99"])])), 200)["json"];
    T::eq(saved_address(), $r2["deliveryAddress"]);
    T::eq(T::val("SELECT delivery_address FROM bookings WHERE id = ?", [$r["id"]]), $r["deliveryAddress"], "đơn cũ giữ địa chỉ lúc đặt");
});

T::test("chỉ nhận 3 thành phố, mỗi cấp phải thuộc đúng cấp trên", function () {
    T::seed();
    T::customer();
    $before = T::fingerprint();
    $try = fn($a, $msg, $what) => T::err(book(bk(["deliveryAddress" => $a])), 400, $msg, $what);
    foreach (["", null, "12 Lê Lợi, Quận 1, TP. Hồ Chí Minh", []] as $a) $try($a, "Vui lòng chọn", json_encode($a, JSON_UNESCAPED_UNICODE));
    foreach (["Hải Phòng", "Sao Hỏa", "../hn"] as $c) $try(addr("Hà Nội", ["city" => $c]), "chỉ giao xe tại", $c);
    $try(addr("Hà Nội", ["district" => "Quận 1"]), "Quận/Huyện", "quận của TP.HCM");
    $try(addr("Hà Nội", ["ward" => "Phường Bến Nghé"]), "Phường/Xã", "phường của TP.HCM");
    $try(addr("Hà Nội", ["ward" => ["a"]]), "Phường/Xã", "phường là mảng");
    $try(addr("Hà Nội", ["street" => "Phố Không Có"]), "Đường/Phố", "phố lạ");
    $try(addr("Hà Nội", ["street" => ""]), "Đường/Phố", "chưa chọn phố");
    $try(addr("Hà Nội", ["detail" => "  , "]), "địa chỉ chi tiết", "chi tiết trống");
    $try(addr("Hà Nội", ["detail" => str_repeat("đ", 101)]), "tối đa 100", "chi tiết quá dài");
    T::eq(T::fingerprint(), $before, "không ghi gì");
});

T::test("phố không có trong danh sách thì phải ghi tên phố ở ô chi tiết", function () {
    T::seed();
    T::err(book(bk(["deliveryAddress" => addr("Hà Nội", ["street" => "khac", "detail" => "12"])])), 400, "tên đường/phố");
    $r = T::code(book(bk(["deliveryAddress" => addr("Hà Nội", ["street" => "khac", "detail" => "12 Ngõ Mới"])])), 200)["json"];
    T::eq($r["deliveryAddress"], "12 Ngõ Mới, Phường Hàng Bài, Quận Hoàn Kiếm, Hà Nội");
});

T::test("xe ở đâu giao ở đó: địa chỉ khác thành phố của xe bị từ chối", function () {
    T::seed();
    T::err(book(bk(["carId" => 1, "deliveryAddress" => addr("Đà Nẵng")])), 400, "chỉ giao trong khu vực Hà Nội");
    T::err(book(bk(["carId" => 5, "deliveryAddress" => addr("Hà Nội")])), 400, "chỉ giao trong khu vực Đà Nẵng");
    T::eq((int)T::val("SELECT COUNT(*) FROM bookings"), 6, "không tạo đơn");
    foreach ([1, 5, 6] as $car) T::code(book(bk(["carId" => $car])), 200, "xe #$car giao đúng thành phố");
});

T::test("đặt xe THẤT BẠI thì địa chỉ đã lưu không đổi", function () {
    T::seed();
    T::code(book(bk()), 200);
    $old = saved_address();
    $new = addr("Hà Nội", ["detail" => "Số 77"]);
    T::err(book(bk(["deliveryAddress" => $new])), 400, "đã có đơn", "trùng lịch");
    T::err(book(bk(["carId" => 2])), 400, "không khả dụng");
    T::eq(saved_address(), $old);
});

T::test("khách tự đổi và xóa địa chỉ, đơn đã đặt không bị ảnh hưởng", function () {
    T::seed();
    $tok = T::customer();
    $b = T::code(book(bk()), 200)["json"];
    $url = "/api/auth.php?action=address";
    $new = "Số 12, Bạch Đằng, Phường Hải Châu I, Quận Hải Châu, Đà Nẵng";
    $r = T::code(T::req("PATCH", $url, ["address" => addr("Đà Nẵng"), "id" => 1], $tok), 200)["json"];
    T::eq($r["address"], $new, "tài khoản chọn được cả 3 thành phố");
    T::eq(saved_address(), $new);
    T::eq(saved_address("mot@example.com"), null, "gửi kèm id khác cũng chỉ đổi tài khoản của mình");
    T::eq(T::val("SELECT delivery_address FROM bookings WHERE id = ?", [$b["id"]]), $b["deliveryAddress"], "đơn giữ địa chỉ cũ");
    T::err(T::req("PATCH", $url, ["address" => addr("Hà Nội", ["city" => "Huế"])], $tok), 400, "chỉ giao xe tại");
    T::err(T::req("PATCH", $url, ["address" => ""], $tok), 400, "Vui lòng chọn địa chỉ");
    T::eq(saved_address(), $new, "lỗi thì giữ nguyên");
    $r = T::code(T::req("PATCH", $url, ["address" => null], $tok), 200)["json"];
    T::eq($r["address"], "", "xóa địa chỉ");
    T::eq(saved_address(), null);
});

T::test("đổi địa chỉ cần đăng nhập bằng tài khoản khách; admin thấy địa chỉ giao xe", function () {
    T::seed();
    $body = ["address" => addr()];
    T::err(T::req("PATCH", "/api/auth.php?action=address", $body), 401, "Chưa đăng nhập");
    T::err(T::req("PATCH", "/api/auth.php?action=address", $body, T::login()), 403, "Không có quyền");
    $b = T::code(book(bk()), 200)["json"];
    $by = array_column(T::req("GET", "/api/orders.php", null, T::login())["json"], null, "id");
    T::eq($by[$b["id"]]["deliveryAddress"], $b["deliveryAddress"]);
    T::eq($by[100]["deliveryAddress"], "", "đơn cũ chưa có địa chỉ thì trả chuỗi rỗng");
    T::seed();
});
