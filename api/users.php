<?php
require_once __DIR__ . "/_helpers.php";

$method = method();
$action = action();

if ($action === "payments") {
    $admin = require_auth();
    if ($method === "GET") {
        respond(payments_visible());
    }
    if ($method === "PATCH") {
        // Admin sửa giao dịch: hình thức, trạng thái, số tiền, thời điểm thu, ghi chú
        $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
        $data = body_json();

        $paymentId = db_tx(function () use ($id, $data, $admin) {
            $p = db_one("SELECT p.*, b.total AS booking_total, b.status AS booking_status,
                                b.customer_email, b.customer_phone FROM payments p
                         JOIN bookings b ON b.id = p.booking_id
                         WHERE p.id = ? FOR UPDATE", [$id]);
            if (!$p) fail("Không tìm thấy giao dịch", 404);
            $now = date("Y-m-d H:i:s");
            $countedBefore = booking_spent_counted($p["booking_id"]);

            if (array_key_exists("method", $data)) {
                $p["method"] = require_enum($data["method"], PAYMENT_METHODS, "Hình thức thanh toán");
            }
            if (array_key_exists("status", $data)) {
                $new = require_enum($data["status"], PAYMENT_STATUSES, "Trạng thái thanh toán");
                // Đơn không còn hiệu lực thì không thể "đang chờ thu" hay "đã thu"
                if ($p["booking_status"] !== "confirmed" && $new !== "refunded") {
                    fail("Đơn đã hủy thì giao dịch chỉ có thể là đã hoàn tiền");
                }
                if ($new === "paid" && $p["status"] !== "paid" && !$p["paid_at"]) $p["paid_at"] = $now;
                if ($new === "pending") { $p["paid_at"] = null; $p["refunded_at"] = null; }
                if ($new === "refunded" && !$p["refunded_at"]) $p["refunded_at"] = $now;
                if ($new === "paid") $p["refunded_at"] = null;
                $p["status"] = $new;
            }
            if (array_key_exists("paidAt", $data) && $p["status"] !== "pending") {
                $p["paid_at"] = clean_datetime($data["paidAt"]) ?: $now;
            }
            if (!empty($data["syncAmount"])) {
                // Lấy lại số tiền theo tổng tiền của đơn
                $p["amount"] = (int)$p["booking_total"];
                $p["amount_edited"] = 0;
            } elseif (array_key_exists("amount", $data)) {
                // Bỏ trống hoặc không phải số nguyên thì báo lỗi, không tự hiểu thành 0 đồng
                $amount = require_int($data["amount"], PHP_INT_MIN, PHP_INT_MAX, "Vui lòng nhập số tiền");
                if ($amount < 0 || $amount > 100000000000) fail("Số tiền phải từ 0 đến 100 tỷ đồng");
                if ($amount !== (int)$p["amount"]) $p["amount_edited"] = 1;
                $p["amount"] = $amount;
            }
            if (array_key_exists("note", $data)) $p["note"] = clean_text($data["note"], 120, "Ghi chú");
            if (!$p["method"] && $p["status"] !== "pending") fail("Cần chọn hình thức thanh toán trước");

            db_exec("UPDATE payments
                     SET method = ?, status = ?, paid_at = ?, refunded_at = ?, amount = ?, amount_edited = ?,
                         note = ?, updated_at = ?, updated_by = ?
                     WHERE id = ?",
                    [$p["method"], $p["status"], $p["paid_at"], $p["refunded_at"], $p["amount"],
                     $p["amount_edited"], $p["note"], $now, (string)($admin["username"] ?? ""), $id]);

            // Hoàn tiền thì khoản thuê không còn tính vào tổng chi tiêu (hạng thành viên); bỏ hoàn tiền thì tính lại
            $delta = (int)booking_spent_counted($p["booking_id"]) - (int)$countedBefore;
            if ($delta !== 0 && $p["booking_status"] === "confirmed") {
                $customer = customer_find($p["customer_email"], $p["customer_phone"]);
                if ($customer) {
                    db_exec("UPDATE customers SET total_spent = GREATEST(0, CAST(total_spent AS SIGNED) + ?) WHERE id = ?",
                        [$delta * (int)$p["booking_total"], $customer["id"]]);
                }
            }
            return $id;
        });
        respond(payment_out(payment_find($paymentId)));
    }
    fail("Không hỗ trợ yêu cầu này", 405);
}

const MAINT_COST_ERROR = "Chi phí phải là số nguyên từ 0 đến 1 tỷ đồng";

// Bắt đầu bảo dưỡng: ẩn xe khỏi trang khách. Xe đang ở chỗ khách thì phải nhận lại trước.
// Gọi trong transaction.
function maintenance_start($carId) {
    if ($carId === null) return;
    $car = db_one("SELECT * FROM cars WHERE id = ? FOR UPDATE", [$carId]);
    if (!$car) return;
    if ($car["status"] === "rented") fail("Xe đang được khách thuê, hãy nhận lại xe trước khi bảo dưỡng");
    db_exec("UPDATE cars SET status = 'maintenance' WHERE id = ?", [$carId]);
}

// Một lịch vừa xong / bị xóa / lùi lại: chỉ mở xe khi KHÔNG còn lịch nào khác đang làm trên xe đó
function maintenance_release($carId) {
    if ($carId === null) return;
    db_one("SELECT id FROM cars WHERE id = ? FOR UPDATE", [$carId]);
    if (db_value("SELECT COUNT(*) FROM maintenance WHERE car_id = ? AND status = 'in_progress'", [$carId])) return;
    db_exec("UPDATE cars SET status = 'available' WHERE id = ? AND status = 'maintenance'", [$carId]);
}

// Lên lịch bảo dưỡng trùng ngày khách đã đặt thì báo để chọn ngày khác. Bảo dưỡng chiếm xe tới hết ngày kết thúc.
// Chỉ áp dụng khi LÊN LỊCH: xe hỏng đột xuất vẫn bấm "Bắt đầu" được.
function maintenance_check_dates($carId, $start, $end) {
    if ($carId === null) return;
    db_one("SELECT id FROM cars WHERE id = ? FOR UPDATE", [$carId]);
    $bookings = car_schedules($carId)["bookings"][$carId] ?? [];
    if (bookings_overlap($bookings, $start, date("Y-m-d", strtotime("$end +1 day")))) {
        fail("Xe có đơn đặt trong khoảng ngày này, hãy chọn ngày khác");
    }
}

if ($action === "maintenance") {
    require_auth();
    if ($method === "GET") {
        respond(array_map("maintenance_out", db_all("SELECT * FROM maintenance ORDER BY id")));
    }
    if ($method === "POST") {
        $data = body_json();
        $carId = (int)($data["carId"] ?? 0);
        $car = db_one("SELECT id, name FROM cars WHERE id = ?", [$carId]);
        if (!$car) fail("Không tìm thấy xe", 404);
        $startDate = $data["startDate"] ?? date("Y-m-d");
        $endDate = $data["endDate"] ?? date("Y-m-d");
        if (!valid_date($startDate) || !valid_date($endDate) || $endDate < $startDate) fail("Ngày bảo trì không hợp lệ");
        $cost = require_int($data["cost"] ?? 0, 0, 1000000000, MAINT_COST_ERROR);
        $status = require_enum($data["status"] ?? "scheduled", MAINT_STATUSES, "Trạng thái");
        $note = clean_text($data["note"] ?? "", 500, "Ghi chú");
        $type = clean_text($data["type"] ?? "", 100, "Hạng mục");
        if ($type === "") fail("Vui lòng nhập hạng mục bảo trì");
        $newId = db_tx(function () use ($type, $note, $carId, $car, $cost, $startDate, $endDate, $status) {
            if ($status === "in_progress") maintenance_start($carId);
            if ($status === "scheduled") maintenance_check_dates($carId, $startDate, $endDate);
            return db_insert(
                "INSERT INTO maintenance (car_id, car_name, type, cost, start_date, end_date, status, note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$carId, $car["name"], $type, $cost, $startDate, $endDate, $status, $note]
            );
        });
        respond(maintenance_out(db_one("SELECT * FROM maintenance WHERE id = ?", [$newId])));
    }
    if ($method === "PATCH") {
        $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
        $data = body_json();
        $update = [];   // [tên cột => giá trị mới]
        if (array_key_exists("type", $data)) {
            $update["type"] = clean_text($data["type"], 100, "Hạng mục");
            if ($update["type"] === "") fail("Vui lòng nhập hạng mục bảo trì");
        }
        if (array_key_exists("note", $data)) $update["note"] = clean_text($data["note"], 500, "Ghi chú");
        if (array_key_exists("cost", $data)) $update["cost"] = require_int($data["cost"], 0, 1000000000, MAINT_COST_ERROR);
        foreach (["startDate" => "start_date", "endDate" => "end_date"] as $key => $col) {
            if (array_key_exists($key, $data)) {
                if (!valid_date($data[$key])) fail("Ngày bảo trì không hợp lệ");
                $update[$col] = $data[$key];
            }
        }
        if (array_key_exists("status", $data)) {
            $update["status"] = require_enum($data["status"], MAINT_STATUSES, "Trạng thái");
        }

        $row = db_tx(function () use ($id, $update) {
            $item = db_one("SELECT * FROM maintenance WHERE id = ? FOR UPDATE", [$id]);
            if (!$item) fail("Không tìm thấy", 404);
            // Sửa riêng một đầu ngày thì so với đầu còn lại đang lưu
            if (($update["end_date"] ?? $item["end_date"]) < ($update["start_date"] ?? $item["start_date"])) fail("Ngày bảo trì không hợp lệ");
            $old = $item["status"];
            $new = $update["status"] ?? $old;
            if ($new === "in_progress" && $old !== "in_progress") maintenance_start($item["car_id"]);
            if ($new === "scheduled" && ($old !== "scheduled" || isset($update["start_date"]) || isset($update["end_date"]))) {
                maintenance_check_dates($item["car_id"], $update["start_date"] ?? $item["start_date"], $update["end_date"] ?? $item["end_date"]);
            }
            if ($update) {
                $sets = array_map(fn($c) => "$c = ?", array_keys($update));
                db_exec("UPDATE maintenance SET " . implode(", ", $sets) . " WHERE id = ?",
                    array_merge(array_values($update), [$id]));
            }
            if ($old === "in_progress" && $new !== "in_progress") maintenance_release($item["car_id"]);
            return db_one("SELECT * FROM maintenance WHERE id = ?", [$id]);
        });
        respond(maintenance_out($row));
    }
    if ($method === "DELETE") {
        $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
        // Không có lịch này -> 404, giống PATCH và giống xóa xe (tránh báo thành công giả)
        db_tx(function () use ($id) {
            $item = db_one("SELECT * FROM maintenance WHERE id = ? FOR UPDATE", [$id]);
            if (!$item) fail("Không tìm thấy", 404);
            db_exec("DELETE FROM maintenance WHERE id = ?", [$id]);
            if ($item["status"] === "in_progress") maintenance_release($item["car_id"]);
        });
        respond(["success" => true]);
    }
    fail("Không hỗ trợ yêu cầu này", 405);
}

// Mật khẩu tạm để admin ĐỌC QUA ĐIỆN THOẠI cho khách, nên bỏ các ký tự dễ nghe nhầm
// (số 0 với chữ O, số 1 với chữ l và I).
function temp_password($length = 10) {
    $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789";
    $max = strlen($alphabet) - 1;
    $out = "";
    for ($i = 0; $i < $length; $i++) $out .= $alphabet[random_int(0, $max)];
    return $out;
}

// Khách quên mật khẩu -> gọi hotline -> admin bấm nút này rồi đọc mật khẩu tạm cho khách.
// Hosting miễn phí chặn gửi mail nên không dùng link đặt lại qua email.
if ($action === "reset-password") {
    require_auth();
    if ($method !== "POST") fail("Không hỗ trợ yêu cầu này", 405);
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

    $customer = db_one("SELECT * FROM customers WHERE id = ?", [$id]);
    if (!$customer) fail("Không tìm thấy khách hàng", 404);
    if ($customer["password_hash"] === null) fail("Khách này chưa tạo tài khoản", 400);

    $temp = temp_password();
    db_exec("UPDATE customers SET password_hash = ? WHERE id = ?",
        [password_hash($temp, PASSWORD_BCRYPT), $id]);

    // Chỉ trả mật khẩu gốc đúng một lần ở đây; database chỉ lưu bản mã hóa bcrypt,
    // nên xem lại sau là không thể, phải đặt lại lần nữa.
    respond([
        "tempPassword" => $temp,
        "name"         => $customer["name"],
        "email"        => $customer["email"]
    ]);
}

if ($method === "GET") {
    require_auth();
    // Hạng được tính lại từ tổng tiền thuê, kèm thứ hạng theo mức chi tiêu
    respond(customers_ranked());
}

fail("Không hỗ trợ yêu cầu này", 405);
