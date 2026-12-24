<?php
// =====================================================================
// "Model": chuyển 1 dòng trong bảng MySQL (tên cột snake_case)
// thành object JSON mà frontend đang dùng (tên khóa camelCase).
// Nhờ lớp này, js/app.js và js/admin.js KHÔNG phải sửa gì.
// =====================================================================

function car_out($r) {
    return [
        "id"       => (int)$r["id"],
        "name"     => $r["name"],
        "brand"    => $r["brand"],
        "type"     => $r["type"],
        "seats"    => (int)$r["seats"],
        "price"    => (int)$r["price"],
        "location" => $r["location"],
        "status"   => $r["status"],
        "rating"   => (float)$r["rating"],
        "featured" => (bool)$r["featured"],
        "image"    => $r["image"],
        "color"    => $r["color"],
    ];
}

function booking_out($r) {
    $out = [
        "id"            => (int)$r["id"],
        "userId"        => null,
        "customerName"  => $r["customer_name"],
        "customerEmail" => $r["customer_email"],
        "customerPhone" => $r["customer_phone"],
        "carId"         => $r["car_id"] === null ? null : (int)$r["car_id"],
        "carName"       => $r["car_name"],
        "startDate"     => $r["start_date"],
        "endDate"       => $r["end_date"],
        "location"      => $r["location"],
        "deliveryAddress" => $r["delivery_address"] ?? "",   // đơn cũ chưa có -> chuỗi rỗng
        "total"         => (int)$r["total"],
        "status"        => $r["status"],
        "createdAt"     => fmt_iso($r["created_at"]),
    ];
    // paymentMethod: khách chọn khi đặt (đơn cũ có thể chưa có); approvedAt: chỉ có sau khi duyệt
    if ($r["payment_method"] !== null) $out["paymentMethod"] = $r["payment_method"];
    if ($r["approved_at"] !== null) $out["approvedAt"] = fmt_iso($r["approved_at"]);
    // Có handedOverAt mà chưa có returnedAt = khách đang giữ xe
    if (($r["handed_over_at"] ?? null) !== null) $out["handedOverAt"] = fmt_iso($r["handed_over_at"]);
    if (($r["returned_at"] ?? null) !== null) $out["returnedAt"] = fmt_iso($r["returned_at"]);
    return $out;
}

// Câu SELECT giao dịch: tên khách và tên xe lấy từ bảng bookings bằng JOIN
const PAYMENT_SELECT = "SELECT p.*, b.customer_name, b.car_name
                        FROM payments p
                        JOIN bookings b ON b.id = p.booking_id";

function payment_out($r) {
    $out = [
        "id"           => (int)$r["id"],
        "txnCode"      => $r["txn_code"],
        "bookingId"    => (int)$r["booking_id"],
        "customerName" => $r["customer_name"],
        "carName"      => $r["car_name"],
        "amount"       => (int)$r["amount"],
        "method"       => $r["method"] ?? "",
        "status"       => $r["status"],
        "createdAt"    => fmt_minute($r["created_at"]),
        "paidAt"       => fmt_minute($r["paid_at"]),
        "note"         => $r["note"],
        "approvedBy"   => $r["approved_by"],
    ];
    if ($r["refunded_at"] !== null) $out["refundedAt"] = fmt_minute($r["refunded_at"]);
    if ((int)$r["amount_edited"] === 1) $out["amountEdited"] = true;
    if ($r["updated_at"] !== null) {
        $out["updatedAt"] = fmt_minute($r["updated_at"]);
        $out["updatedBy"] = (string)$r["updated_by"];
    }
    return $out;
}

function payment_find($id) {
    return db_one(PAYMENT_SELECT . " WHERE p.id = ?", [$id]);
}

// Giao dịch hiển thị cho admin: của đơn đã duyệt, hoặc đơn đã hủy mà tiền đã thu / đã hoàn
// (đã đụng tới tiền thì luôn phải nhìn thấy, chỉ ẩn giao dịch chờ thu của đơn đã hủy)
// (bản JSON cũ làm việc này bằng vòng lặp PHP trong payments_visible())
function payments_visible() {
    $rows = db_all(PAYMENT_SELECT . "
        WHERE b.status = 'confirmed'
           OR (b.status = 'cancelled' AND p.status IN ('refunded', 'paid'))
        ORDER BY p.created_at DESC, p.id DESC");
    return array_map("payment_out", $rows);
}

function maintenance_out($r) {
    return [
        "id"        => (int)$r["id"],
        "carId"     => $r["car_id"] === null ? null : (int)$r["car_id"],
        "carName"   => $r["car_name"],
        "type"      => $r["type"],
        "cost"      => (int)$r["cost"],
        "startDate" => $r["start_date"],
        "endDate"   => $r["end_date"],
        "status"    => $r["status"],
        "note"      => $r["note"],
    ];
}

function customer_out($r) {
    $out = [
        "id"            => (int)$r["id"],
        "name"          => $r["name"],
        "email"         => $r["email"],
        "phone"         => $r["phone"],
        "address"       => $r["address"] ?? "",
        "joinedAt"      => $r["joined_at"],
        "totalBookings" => (int)$r["total_bookings"],
        "totalSpent"    => (int)$r["total_spent"],
        "tier"          => customer_tier($r["total_spent"]),   // tính, không lưu
        // Có mật khẩu = đã tạo tài khoản. Admin chỉ đặt lại mật khẩu được cho khách đã có tài khoản.
        "hasAccount"    => ($r["password_hash"] ?? null) !== null,
    ];
    if (isset($r["rank_no"])) $out["rank"] = (int)$r["rank_no"];
    return $out;
}

// Danh sách khách kèm thứ hạng (#1 = chi tiêu nhiều nhất).
// ROW_NUMBER() là "window function": đánh số thứ tự ngay trong SQL thay vì usort() trong PHP.
function customers_ranked() {
    $rows = db_all("
        SELECT c.*, ROW_NUMBER() OVER (ORDER BY total_spent DESC, joined_at ASC, id ASC) AS rank_no
        FROM customers c
        ORDER BY rank_no");
    return array_map("customer_out", $rows);
}

// Tìm khách theo email, nếu không có thì theo số điện thoại (bỏ khoảng trắng/dấu khi so sánh).
// Cột email dùng collation utf8mb4_unicode_ci -> so sánh KHÔNG phân biệt hoa thường.
function customer_find($email, $phone) {
    $email = trim((string)$email);
    if ($email !== "") {
        $row = db_one("SELECT * FROM customers WHERE email = ? ORDER BY id LIMIT 1", [$email]);
        if ($row) return $row;
    }
    $phone = phone_norm($phone);
    if ($phone !== "") {
        return db_one("SELECT * FROM customers
                       WHERE REGEXP_REPLACE(phone, '[^0-9]', '') = ?
                       ORDER BY id LIMIT 1", [$phone]);
    }
    return null;
}

// =====================================================================
// Lịch của xe: MỘT nơi duy nhất trả lời "xe này có trống từ ngày A tới ngày B không".
// Dùng chung cho đặt xe, duyệt đơn, lên lịch bảo dưỡng và tìm xe theo ngày.
// =====================================================================

// Đơn còn hiệu lực và lịch bảo dưỡng chưa xong, gom theo xe. $carId = null: lấy cho mọi xe.
function car_schedules($carId = null) {
    $where = $carId === null ? "car_id IS NOT NULL" : "car_id = ?";
    $params = $carId === null ? [] : [$carId];
    $out = ["bookings" => [], "jobs" => []];
    foreach (db_all("SELECT * FROM bookings WHERE $where AND status IN ('pending', 'confirmed')", $params) as $b) {
        $out["bookings"][$b["car_id"]][] = $b;
    }
    foreach (db_all("SELECT * FROM maintenance WHERE $where AND status <> 'completed'", $params) as $m) {
        $out["jobs"][$m["car_id"]][] = $m;
    }
    return $out;
}

// Khách đang giữ xe theo đơn này
function booking_has_car($b) {
    return $b["status"] === "confirmed" && ($b["handed_over_at"] ?? null) !== null && ($b["returned_at"] ?? null) === null;
}

// Đơn chiếm xe trong [start, end). Khách trả xe sớm thì chỗ được giải phóng từ ngày trả.
// Ngày trả của đơn trước trùng ngày nhận của đơn sau thì KHÔNG tính là trùng.
function bookings_overlap($bookings, $start, $end, $exceptId = 0) {
    foreach ($bookings as $b) {
        if ((int)$b["id"] === (int)$exceptId) continue;
        $until = $b["end_date"];
        if (($b["returned_at"] ?? null) !== null) $until = min($until, substr($b["returned_at"], 0, 10));
        if ($b["start_date"] < $end && $until > $start) return true;
    }
    return false;
}

// Lý do xe KHÔNG trống trong [start, end), hoặc null nếu trống.
// $datesOnly = true: chỉ xét lịch đã có ngày (duyệt đơn), bỏ qua tình trạng không rõ ngày kết thúc.
function car_busy_reason($car, $schedules, $start, $end, $exceptId = 0, $datesOnly = false) {
    $bookings = $schedules["bookings"][$car["id"]] ?? [];
    $jobs = $schedules["jobs"][$car["id"]] ?? [];
    $today = date("Y-m-d");
    if (bookings_overlap($bookings, $start, $end, $exceptId)) return "Xe đã có đơn trong khoảng thời gian này";

    $working = false;   // có lịch bảo dưỡng đang làm
    $unknown = false;   // không biết bao giờ xe rảnh: quá hạn trả, quá hạn bảo dưỡng
    foreach ($jobs as $m) {
        $from = $m["start_date"];
        if ($m["status"] === "in_progress") {
            $working = true;
            $from = min($from, $today);
            if ($m["end_date"] < $today) $unknown = true;
        }
        if ($from < $end && $m["end_date"] >= $start) return "Xe có lịch bảo dưỡng trong khoảng thời gian này";
    }
    if ($datesOnly) return null;

    $holder = null;
    foreach ($bookings as $b) if (booking_has_car($b) && (int)$b["id"] !== (int)$exceptId) $holder = $b;
    if ($holder && ($holder["end_date"] < $today || $start <= $today)) $unknown = true;
    // Admin tự đặt trạng thái mà không gắn với đơn / lịch nào
    if ($car["status"] === "rented" && !$holder) $unknown = true;
    if ($car["status"] === "maintenance" && !$working) $unknown = true;
    return $unknown ? "Xe không khả dụng" : null;
}

// Xe còn đơn chưa xong (đang ở chỗ khách, hoặc chưa qua ngày trả): không được xóa / chuyển thành phố
function car_has_open_bookings($carId) {
    foreach (car_schedules($carId)["bookings"][$carId] ?? [] as $b) {
        if (booking_has_car($b)) return true;
        if (($b["returned_at"] ?? null) === null && $b["end_date"] >= date("Y-m-d")) return true;
    }
    return false;
}

// Đơn đã duyệt có đang được tính vào tổng chi tiêu của khách không: có, trừ khi tiền đã hoàn hết
function booking_spent_counted($bookingId) {
    $rows = db_all("SELECT status FROM payments WHERE booking_id = ?", [$bookingId]);
    if (!$rows) return true;
    foreach ($rows as $p) if ($p["status"] !== "refunded") return true;
    return false;
}

function admin_out($r, $withCreated = true) {
    $out = [
        "id"       => (int)$r["id"],
        "username" => $r["username"],
        "name"     => $r["name"],
        "email"    => $r["email"] ?? "",
    ];
    if ($withCreated) $out["createdAt"] = fmt_iso($r["created_at"]);
    return $out;
}
