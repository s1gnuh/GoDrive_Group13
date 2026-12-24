<?php
// ===== Vận hành: bảo dưỡng, tài khoản admin, đổi mật khẩu =====

T::group("O. Bảo dưỡng");

T::test("danh sách bảo dưỡng: cần token, đúng khóa camelCase", function () {
    T::seed();
    T::err(T::req("GET", "/api/users.php?action=maintenance"), 401);
    $r = T::code(T::req("GET", "/api/users.php?action=maintenance", null, T::login()), 200)["json"];
    T::eq(count($r), 1);
    foreach (["id", "carId", "carName", "type", "cost", "startDate", "endDate", "status", "note"] as $k) {
        T::truthy(array_key_exists($k, $r[0]), "thiếu khóa $k");
    }
    T::eq($r[0]["carName"], "VinFast VF 8");
    T::eq($r[0]["cost"], 1200000);
});

T::test("thêm lịch bảo dưỡng: chụp lại tên xe, mặc định trạng thái đã lên lịch", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => 4, "type" => "Thay dầu", "cost" => 500000,
         "startDate" => "2027-01-10", "endDate" => "2027-01-11", "note" => "ghi chú"], $tok), 200)["json"];
    T::eq($r["carName"], "Honda City", "tên xe được chụp lại");
    T::eq($r["status"], "scheduled", "trạng thái mặc định");
    T::eq($r["cost"], 500000);
    T::eq(T::val("SELECT status FROM cars WHERE id = 4"), "available", "chỉ lên lịch thì chưa khóa xe");
});

T::test("thêm lịch bảo dưỡng: xe sai, ngày sai, chi phí âm, trạng thái sai", function () {
    $tok = T::login();
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 99999], $tok), 404, "Không tìm thấy xe");
    T::err(T::req("POST", "/api/users.php?action=maintenance", [], $tok), 404, "Không tìm thấy xe", "thiếu carId");
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 4, "startDate" => "2027-02-30"], $tok), 400, "Ngày bảo trì");
    T::err(T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => 4, "startDate" => "2027-03-10", "endDate" => "2027-03-09"], $tok), 400, "Ngày bảo trì", "kết thúc trước bắt đầu");
    T::code(T::req("POST", "/api/users.php?action=maintenance",
        ["carId" => 4, "type" => "Rửa xe", "startDate" => "2027-03-10", "endDate" => "2027-03-10"], $tok), 200, "cùng ngày thì hợp lệ");
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 4, "cost" => -1], $tok), 400, "Chi phí");
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 4, "status" => "dang-lam"], $tok), 400, "Trạng thái");
    T::err(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 4]), 401, null, "không token");
});

T::test("bắt đầu bảo dưỡng khóa xe, hoàn tất mở lại xe", function () {
    T::seed();
    $tok = T::login();
    $m = T::code(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 5, "type" => "Kiểm tra phanh"], $tok), 200)["json"];
    T::code(T::req("PATCH", "/api/users.php?action=maintenance&id=" . $m["id"], ["status" => "in_progress"], $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "maintenance", "xe bị khóa khi đang bảo dưỡng");
    T::err(book(bk(["carId" => 5, "startDate" => d(0), "endDate" => d(1)])), 400, "lịch bảo dưỡng", "khách không đặt được xe đang bảo dưỡng");
    T::code(T::req("PATCH", "/api/users.php?action=maintenance&id=" . $m["id"], ["status" => "completed"], $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 5"), "available", "hoàn tất thì xe sẵn sàng lại");
});

T::test("hoàn tất bảo dưỡng KHÔNG cướp xe đang được thuê", function () {
    T::seed();
    $tok = T::login();
    $m = T::code(T::req("POST", "/api/users.php?action=maintenance", ["carId" => 2, "type" => "Kiểm tra"], $tok), 200)["json"];   // xe #2 đang thuê
    T::code(T::req("PATCH", "/api/users.php?action=maintenance&id=" . $m["id"], ["status" => "completed"], $tok), 200);
    T::eq(T::val("SELECT status FROM cars WHERE id = 2"), "rented", "xe đang thuê vẫn giữ nguyên trạng thái");
});

T::test("sửa lịch bảo dưỡng từng phần", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["cost" => 2000000], $tok), 200)["json"];
    T::eq($r["cost"], 2000000);
    T::eq($r["type"], "Bảo dưỡng định kỳ", "trường khác giữ nguyên");
    T::eq($r["startDate"], "2026-09-18", "ngày giữ nguyên");
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["cost" => -5], $tok), 400, "Chi phí");
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["endDate" => "khong-phai-ngay"], $tok), 400, "Ngày bảo trì");
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["status" => "xong"], $tok), 400, "Trạng thái");
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=99999", ["cost" => 1], $tok), 404, "Không tìm thấy");
    T::eq((int)T::val("SELECT cost FROM maintenance WHERE id = 1"), 2000000, "các lỗi trên không ghi đè dữ liệu");
});

T::test("ghi chú bảo dưỡng tối đa 500 ký tự", function () {
    $tok = T::login();
    $r = T::code(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["note" => str_repeat("ộ", 500)], $tok), 200)["json"];
    T::err(T::req("PATCH", "/api/users.php?action=maintenance&id=1", ["note" => str_repeat("ộ", 501)], $tok), 400, "Ghi chú tối đa 500");
    T::eq(mb_strlen($r["note"]), 500);
});

T::test("xóa lịch bảo dưỡng, id không tồn tại trả 404 (không báo thành công giả)", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("DELETE", "/api/users.php?action=maintenance&id=1"), 401, null, "không token");
    T::code(T::req("DELETE", "/api/users.php?action=maintenance&id=1", null, $tok), 200);
    T::eq((int)T::val("SELECT COUNT(*) FROM maintenance"), 0);
    T::err(T::req("DELETE", "/api/users.php?action=maintenance&id=1", null, $tok), 404, "Không tìm thấy", "xóa lại lần hai");
    T::err(T::req("DELETE", "/api/users.php?action=maintenance&id=99999", null, $tok), 404, "Không tìm thấy", "id không tồn tại");
    T::err(T::req("DELETE", "/api/users.php?action=maintenance", null, $tok), 404, "Không tìm thấy", "thiếu id");
    T::err(T::req("DELETE", "/api/users.php?action=maintenance&id=abc", null, $tok), 404, "Không tìm thấy", "id không phải số");
});

T::group("P. Tài khoản quản trị");

T::test("danh sách admin không bao giờ kèm mật khẩu", function () {
    T::seed();
    $res = T::code(T::req("GET", "/api/login.php?action=admins", null, T::login()), 200);
    T::truthy(stripos($res["raw"], "$2y$") === false, "phản hồi lộ hash bcrypt");
    T::truthy(stripos($res["raw"], "password") === false, "phản hồi có chữ password");
    $a = $res["json"][0];
    T::eq($a["username"], "admin");
    T::truthy(array_key_exists("createdAt", $a), "danh sách có mốc tạo");
    T::err(T::req("GET", "/api/login.php?action=admins"), 401, null, "không token");
});

T::test("tạo admin: kiểm tra định dạng username, email, độ dài mật khẩu", function () {
    T::seed();
    $tok = T::login();
    $mk = fn($o) => T::req("POST", "/api/login.php?action=admins",
        array_merge(["username" => "nhanvien1", "password" => "matkhau123", "name" => "Nhân Viên"], $o), $tok);
    T::err($mk(["username" => ""]), 400, "Thiếu thông tin");
    T::err($mk(["password" => ""]), 400, "Thiếu thông tin");
    T::err($mk(["name" => ""]), 400, "Thiếu thông tin");
    foreach (["ab", "nhan vien", "nhân-viên", "admin@2", "a"] as $u) {
        T::err($mk(["username" => $u]), 400, "Username chỉ gồm", "username \"$u\"");
    }
    T::err($mk(["password" => "12345"]), 400, "ít nhất 6 ký tự", "mật khẩu 5 ký tự");
    T::err($mk(["email" => "khong-phai-email"]), 400, "Email không hợp lệ");
    T::err($mk(["username" => "admin"]), 400, "Username đã tồn tại");
    T::err($mk(["email" => "admin@godrive.vn"]), 400, "Email đã tồn tại");
    T::eq((int)T::val("SELECT COUNT(*) FROM admins"), 1, "không có tài khoản rác nào được tạo");

    T::err($mk(["username" => str_repeat("a", 51)]), 400, "Username tối đa 50", "username 51 ký tự");
    T::code($mk(["username" => str_repeat("a", 50)]), 200, "đúng 50 ký tự");
});

T::test("tạo admin rồi đăng nhập được bằng tài khoản mới", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("POST", "/api/login.php?action=admins",
        ["username" => "nhanvien1", "password" => "matkhau123", "name" => "Nhân Viên", "email" => "nv1@godrive.vn"], $tok), 200);
    T::truthy(stripos($r["raw"], "matkhau123") === false, "không được trả lại mật khẩu thô");
    T::truthy(stripos($r["raw"], "$2y$") === false, "không được trả lại hash");
    $newId = $r["json"]["id"];
    $tok2 = T::login("nhanvien1", "matkhau123");
    T::truthy($tok2 !== "", "đăng nhập bằng tài khoản mới");
    T::code(T::req("GET", "/api/products.php"), 200);
    T::code(T::req("GET", "/api/users.php", null, $tok2), 200, "tài khoản mới có đủ quyền admin");
    T::code(T::req("DELETE", "/api/login.php?action=admins&id=" . $newId, null, $tok), 200, "xóa tài khoản vừa tạo");
    T::err(T::req("POST", "/api/login.php", ["username" => "nhanvien1", "password" => "matkhau123"]), 401, "không tồn tại", "đã xóa thì không đăng nhập được nữa");
});

T::test("username bỏ trống email thì lưu NULL, nhiều admin cùng email rỗng vẫn được", function () {
    T::seed();
    $tok = T::login();
    T::code(T::req("POST", "/api/login.php?action=admins", ["username" => "nv.a", "password" => "matkhau123", "name" => "A"], $tok), 200);
    T::code(T::req("POST", "/api/login.php?action=admins", ["username" => "nv-b", "password" => "matkhau123", "name" => "B"], $tok), 200);
    T::eq((int)T::val("SELECT COUNT(*) FROM admins WHERE email IS NULL"), 2, "cột UNIQUE vẫn cho nhiều NULL");
});

T::test("không được xóa chính mình và không được xóa admin cuối cùng", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("DELETE", "/api/login.php?action=admins&id=1", null, $tok), 400, "ít nhất 1 admin", "chỉ còn 1 tài khoản");
    $other = T::code(T::req("POST", "/api/login.php?action=admins",
        ["username" => "nhanvien2", "password" => "matkhau123", "name" => "NV2"], $tok), 200)["json"]["id"];
    T::err(T::req("DELETE", "/api/login.php?action=admins&id=1", null, $tok), 400, "chính mình");
    T::err(T::req("DELETE", "/api/login.php?action=admins&id=99999", null, $tok), 404, "Không tìm thấy");
    T::err(T::req("DELETE", "/api/login.php?action=admins", null, $tok), 404, "Không tìm thấy", "thiếu id");
    T::err(T::req("DELETE", "/api/login.php?action=admins&id=" . $other), 401, null, "không token");
    T::eq((int)T::val("SELECT COUNT(*) FROM admins"), 2, "chưa ai bị xóa");
    T::code(T::req("DELETE", "/api/login.php?action=admins&id=" . $other, null, $tok), 200);
    T::eq((int)T::val("SELECT COUNT(*) FROM admins"), 1);
});

T::test("?action=me trả đúng tài khoản đang đăng nhập", function () {
    T::seed();
    $tok = T::login();
    $r = T::code(T::req("GET", "/api/login.php?action=me", null, $tok), 200)["json"];
    T::eq($r["username"], "admin");
    T::eq($r["email"], "admin@godrive.vn");
    T::truthy(array_key_exists("createdAt", $r), "hồ sơ có mốc tạo");
    T::err(T::req("GET", "/api/login.php?action=me"), 401);
    $r2 = T::code(T::req("GET", "/api/login.php", null, $tok), 200)["json"];
    T::eq($r2["username"], "admin", "GET không kèm action cũng trả hồ sơ");
});

T::group("Q. Đổi mật khẩu");

T::test("đổi mật khẩu: sai mật khẩu cũ, mật khẩu mới quá ngắn, thiếu token", function () {
    T::seed();
    $tok = T::login();
    T::err(T::req("POST", "/api/login.php?action=change-password", ["oldPassword" => "admin123", "newPassword" => "12345"], $tok), 400, "ít nhất 6 ký tự");
    T::err(T::req("POST", "/api/login.php?action=change-password", ["oldPassword" => "", "newPassword" => "matkhaumoi"], $tok), 400, "nhập mật khẩu hiện tại", "thiếu mật khẩu cũ");
    T::err(T::req("POST", "/api/login.php?action=change-password", [], $tok), 400, "nhập mật khẩu hiện tại", "thân rỗng");
    T::err(T::req("POST", "/api/login.php?action=change-password", ["oldPassword" => "saibet", "newPassword" => "matkhaumoi"], $tok), 400, "Mật khẩu cũ sai");
    T::err(T::req("POST", "/api/login.php?action=change-password", ["oldPassword" => "admin123", "newPassword" => "matkhaumoi"]), 401, null, "không token");
    T::truthy(T::login() !== "", "mật khẩu cũ vẫn dùng được sau các lỗi trên");
});

T::test("đổi mật khẩu thành công: mật khẩu cũ và mọi phiên cũ hết tác dụng", function () {
    T::seed();
    $tok = T::login();
    $hashBefore = T::val("SELECT password_hash FROM admins WHERE id = 1");
    $new = T::code(T::req("POST", "/api/login.php?action=change-password",
        ["oldPassword" => "admin123", "newPassword" => "matkhaumoi1"], $tok), 200)["json"]["token"];
    T::truthy(T::val("SELECT password_hash FROM admins WHERE id = 1") !== $hashBefore, "hash phải đổi");
    T::err(T::req("POST", "/api/login.php", ["username" => "admin", "password" => "admin123"]), 401, "Sai mật khẩu", "mật khẩu cũ bị từ chối");
    T::truthy(T::login("admin", "matkhaumoi1") !== "", "đăng nhập bằng mật khẩu mới");
    T::err(T::req("GET", "/api/login.php?action=me", null, $tok), 401, "hết hạn", "token cũ bị thu hồi");
    T::code(T::req("GET", "/api/login.php?action=me", null, $new), 200, "phiên đang dùng nhận token mới");
    T::seed();
});

T::test("mật khẩu dài / nhiều ký tự đặc biệt vẫn hoạt động", function () {
    T::seed();
    $tok = T::login();
    $pass = "Mật khẩu #1 với dấu & ký tự 😀 dài 50+ ký tự ---------";
    T::code(T::req("POST", "/api/login.php?action=change-password",
        ["oldPassword" => "admin123", "newPassword" => $pass], $tok), 200);
    T::truthy(T::login("admin", $pass) !== "", "đăng nhập bằng mật khẩu nhiều ký tự đặc biệt");
    T::seed();
});
