<?php
// ===== Địa chỉ giao xe: nhập khi đặt, lưu vào tài khoản, khách tự đổi =====

/** địa chỉ đang lưu trong tài khoản khách */
function saved_address($email = "kiem.thu@example.com") {
    return T::val("SELECT address FROM customers WHERE email = ?", [$email]);
}

T::group("W. Địa chỉ giao xe");

T::test("đặt xe thành công thì địa chỉ được ghi vào đơn VÀ lưu vào đúng tài khoản", function () {
    T::seed();
    T::customer();
    T::eq(saved_address(), null, "tài khoản mới chưa có địa chỉ");
    $r = T::code(book(bk(["deliveryAddress" => "  25  Trần Phú,\n phường Điện Biên,  Ba Đình "])), 200)["json"];
    T::eq($r["deliveryAddress"], "25 Trần Phú, phường Điện Biên, Ba Đình", "gom khoảng trắng và xuống dòng");
    T::eq(saved_address(), $r["deliveryAddress"], "đã lưu vào tài khoản");
    T::eq(saved_address("mot@example.com"), null, "không đụng tới khách khác");
    $me = T::req("GET", "/api/auth.php?action=me", null, T::customer())["json"];
    T::eq($me["address"], $r["deliveryAddress"], "lần sau điền sẵn được");
    // đặt đơn thứ hai với địa chỉ khác: tài khoản theo địa chỉ mới, đơn đầu giữ nguyên
    T::code(book(bk(["startDate" => d(60), "endDate" => d(61), "deliveryAddress" => "99 Nguyễn Huệ, Quận 1"])), 200);
    T::eq(saved_address(), "99 Nguyễn Huệ, Quận 1");
    T::eq(T::val("SELECT delivery_address FROM bookings WHERE id = ?", [$r["id"]]), $r["deliveryAddress"], "đơn cũ giữ địa chỉ lúc đặt");
});

T::test("địa chỉ thiếu, quá ngắn, không có chữ hoặc quá dài đều bị từ chối", function () {
    T::seed();
    T::customer();
    $before = T::fingerprint();
    foreach (["", "   ", null, ["a"]] as $a) {
        T::err(book(bk(["deliveryAddress" => $a])), 400, "Vui lòng nhập địa chỉ", json_encode($a));
    }
    foreach (["Hà Nội", "0123456789 123"] as $a) {
        T::err(book(bk(["deliveryAddress" => $a])), 400, "chưa đủ cụ thể", $a);
    }
    T::err(book(bk(["deliveryAddress" => str_repeat("đ", 256)])), 400, "tối đa 255");
    T::eq(T::fingerprint(), $before, "không ghi gì");
    T::code(book(bk(["deliveryAddress" => str_repeat("đ", 255)])), 200, "đúng 255 ký tự");
});

T::test("đặt xe THẤT BẠI thì địa chỉ đã lưu không đổi", function () {
    T::seed();
    T::code(book(bk()), 200);
    $old = saved_address();
    T::err(book(bk(["deliveryAddress" => "77 Địa Chỉ Khác, Quận 3"])), 400, "đã có đơn", "trùng lịch");
    T::err(book(bk(["carId" => 2, "deliveryAddress" => "77 Địa Chỉ Khác, Quận 3"])), 400, "không khả dụng");
    T::eq(saved_address(), $old);
});

T::test("khách tự đổi và xóa địa chỉ, đơn đã đặt không bị ảnh hưởng", function () {
    T::seed();
    $tok = T::customer();
    $id = T::code(book(bk()), 200)["json"]["id"];
    $r = T::code(T::req("PATCH", "/api/auth.php?action=address", ["address" => "8 Hai Bà Trưng, Hoàn Kiếm", "id" => 1], $tok), 200)["json"];
    T::eq($r["address"], "8 Hai Bà Trưng, Hoàn Kiếm");
    T::eq(saved_address(), "8 Hai Bà Trưng, Hoàn Kiếm");
    T::eq(saved_address("mot@example.com"), null, "gửi kèm id khác cũng chỉ đổi tài khoản của mình");
    T::eq(T::val("SELECT delivery_address FROM bookings WHERE id = ?", [$id]), bk()["deliveryAddress"], "đơn giữ địa chỉ cũ");
    T::err(T::req("PATCH", "/api/auth.php?action=address", ["address" => "ngắn"], $tok), 400, "chưa đủ cụ thể");
    T::eq(saved_address(), "8 Hai Bà Trưng, Hoàn Kiếm", "lỗi thì giữ nguyên");
    $r = T::code(T::req("PATCH", "/api/auth.php?action=address", ["address" => ""], $tok), 200)["json"];
    T::eq($r["address"], "", "xóa địa chỉ");
    T::eq(saved_address(), null);
});

T::test("đổi địa chỉ cần đăng nhập bằng tài khoản khách; admin thấy địa chỉ giao xe", function () {
    T::seed();
    $body = ["address" => "8 Hai Bà Trưng, Hoàn Kiếm"];
    T::err(T::req("PATCH", "/api/auth.php?action=address", $body), 401, "Chưa đăng nhập");
    T::err(T::req("PATCH", "/api/auth.php?action=address", $body, T::login()), 403, "Không có quyền");
    $id = T::code(book(bk()), 200)["json"]["id"];
    $by = array_column(T::req("GET", "/api/orders.php", null, T::login())["json"], null, "id");
    T::eq($by[$id]["deliveryAddress"], bk()["deliveryAddress"]);
    T::eq($by[100]["deliveryAddress"], "", "đơn cũ chưa có địa chỉ thì trả chuỗi rỗng");
    T::seed();
});
