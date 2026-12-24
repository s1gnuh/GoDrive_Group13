<?php
require_once __DIR__ . "/_helpers.php";

$method = method();
$action = action();

if ($method === "GET" && $action === "lookup") {
    // Chỉ xem được đơn của CHÍNH MÌNH. Trước đây chỉ cần biết email là xem được đơn người khác,
    // nay đặt xe bắt buộc đăng nhập nên lấy email thẳng từ tài khoản, không nhận từ URL.
    $account = require_customer();
    $email = $account["email"];

    $result = array_map("booking_out",
        db_all("SELECT * FROM bookings WHERE customer_email = ? ORDER BY id DESC", [$email]));

    // Gắn tình trạng thanh toán để khách biết đơn đã trả tiền hay chưa
    if ($result) {
        $ids = array_column($result, "id");
        // Mỗi đơn lấy 1 giao dịch, ưu tiên giao dịch còn hiệu lực (chờ thu / đã thu) hơn đã hoàn tiền:
        // sắp xếp (status = 'refunded') tăng dần -> giao dịch chưa hoàn đứng trước
        $rows = db_all("SELECT booking_id, method, status, amount FROM payments
                        WHERE booking_id IN (" . db_placeholders(count($ids)) . ")
                        ORDER BY (status = 'refunded'), id", $ids);
        $payOf = [];
        foreach ($rows as $p) {
            $payOf[$p["booking_id"]] = $payOf[$p["booking_id"]] ?? $p;
        }
        foreach ($result as &$r) {
            $p = $payOf[$r["id"]] ?? null;
            $st = $r["status"];
            if ($st === "pending" || ($p && $st === "cancelled" && $p["status"] !== "refunded")) $p = null;
            $r["payment"] = $p ? ["method" => $p["method"] ?? "", "status" => $p["status"], "amount" => (int)$p["amount"]] : null;
        }
        unset($r);
    }

    // Hạng thành viên của chính tài khoản đang đăng nhập (luôn trả về, kể cả khi chưa có đơn nào)
    $member = null;
    $ranked = customers_ranked();
    foreach ($ranked as $c) {
        if ($c["id"] !== (int)$account["id"]) continue;
        $member = [
            "name" => $c["name"],
            "totalSpent" => $c["totalSpent"],
            "totalBookings" => $c["totalBookings"],
            "tier" => $c["tier"],
            "rank" => $c["rank"],
            "totalCustomers" => count($ranked)
        ];
        break;
    }
    respond(["bookings" => $result, "member" => $member]);
}

if ($method === "GET") {
    require_auth();
    respond(array_map("booking_out", db_all("SELECT * FROM bookings ORDER BY id DESC")));
}

// Mỗi khách giữ tối đa bấy nhiêu đơn chờ duyệt, để một người không giữ chỗ hết đội xe
const MAX_PENDING_BOOKINGS = 3;

if ($method === "POST" && $action === "") {
    // Đặt xe BẮT BUỘC đăng nhập: mỗi đơn luôn gắn với một tài khoản có thật.
    $account = require_customer();
    $body = body_json();
    $customerName = preg_replace('/\s+/u', " ", clean_text($body["customerName"] ?? "", 100, "Họ tên"));
    $customerPhone = clean_str($body["customerPhone"] ?? "", 20);
    // Email lấy thẳng từ tài khoản, không nhận từ client -> không thể đặt đơn mang tên người khác
    $customerEmail = $account["email"];
    $carId = (int)($body["carId"] ?? 0);
    $startDate = $body["startDate"] ?? "";
    $endDate = $body["endDate"] ?? "";
    $payMethod = $body["paymentMethod"] ?? "";

    if (!$customerName || !$customerPhone || !$carId || !$startDate || !$endDate) {
        fail("Thiếu thông tin đặt xe");
    }
    // Khách tự chọn hình thức thanh toán khi đặt; admin chỉ xác nhận lúc duyệt đơn
    if ($payMethod === "") fail("Vui lòng chọn hình thức thanh toán");
    require_enum($payMethod, PAYMENT_METHODS, "Hình thức thanh toán");
    if (!valid_name($customerName)) fail("Họ tên chỉ được chứa chữ cái, ít nhất 2 chữ");
    if (!valid_phone($customerPhone)) fail(PHONE_ERROR);
    $address = require_address($body["deliveryAddress"] ?? "");
    if (!valid_date($startDate) || !valid_date($endDate)) fail("Ngày không hợp lệ");
    if ($startDate < date("Y-m-d")) fail("Ngày nhận xe không được ở quá khứ");
    if ($startDate > date("Y-m-d", strtotime("+1 year"))) fail("Chỉ nhận đặt xe trước tối đa 1 năm");
    if ($endDate <= $startDate) fail("Ngày trả xe phải sau ngày nhận xe");
    if ((strtotime($endDate) - strtotime($startDate)) / 86400 > 90) fail("Thời gian thuê tối đa 90 ngày");

    $bookingId = db_tx(function () use ($customerName, $customerEmail, $customerPhone, $carId, $startDate, $endDate, $address, $payMethod, $account) {
        // FOR UPDATE khóa dòng xe này tới khi transaction kết thúc:
        // 2 người cùng đặt 1 xe cùng lúc sẽ phải xếp hàng, nên không thể cùng lọt qua bước kiểm tra trùng lịch
        $car = db_one("SELECT * FROM cars WHERE id = ? FOR UPDATE", [$carId]);
        if (!$car) fail("Không tìm thấy xe", 404);
        // Xe ở thành phố nào thì chỉ giao trong thành phố đó
        if ($address["city"] !== $car["location"]) fail("Xe này chỉ giao trong khu vực " . $car["location"]);

        $busy = car_busy_reason($car, car_schedules($carId), $startDate, $endDate);
        if ($busy) fail($busy);

        // Khóa dòng khách rồi mới đếm: gửi nhiều đơn cùng lúc cũng không vượt được giới hạn
        db_one("SELECT id FROM customers WHERE id = ? FOR UPDATE", [$account["id"]]);
        $waiting = db_value("SELECT COUNT(*) FROM bookings
                             WHERE customer_email = ? AND status = 'pending' AND end_date >= ?", [$customerEmail, date("Y-m-d")]);
        if ($waiting >= MAX_PENDING_BOOKINGS) {
            fail("Bạn đang có " . MAX_PENDING_BOOKINGS . " đơn chờ duyệt. Hãy đợi GoDrive xác nhận hoặc hủy bớt đơn trước khi đặt thêm");
        }

        $days = max(1, (int)ceil((strtotime($endDate) - strtotime($startDate)) / 86400));
        $total = $days * (int)$car["price"];

        $id = db_insert(
            "INSERT INTO bookings (customer_name, customer_email, customer_phone, car_id, car_name,
                                   start_date, end_date, location, delivery_address, total, payment_method)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$customerName, $customerEmail, $customerPhone, $carId, $car["name"],
             $startDate, $endDate, $car["location"], $address["text"], $total, $payMethod]
        );

        // Đếm số đơn ngay khi đặt; tiền thuê chỉ được cộng khi admin xác nhận đơn (xem phần PATCH).
        // Gắn thẳng theo id tài khoản, không phải dò lại theo email/số điện thoại như trước.
        // Đặt thành công thì địa chỉ giao xe được lưu vào tài khoản để điền sẵn cho lần sau
        // (cùng transaction: đơn không tạo được thì địa chỉ cũng không đổi).
        db_exec("UPDATE customers SET total_bookings = total_bookings + 1, address = ? WHERE id = ?",
            [$address["text"], $account["id"]]);
        return $id;
    });

    respond(booking_out(db_one("SELECT * FROM bookings WHERE id = ?", [$bookingId])));
}

// Khách tự hủy đơn của mình khi đơn còn chờ duyệt. Đơn đã duyệt có liên quan tới tiền nên phải gọi GoDrive.
if ($method === "PATCH" && $action === "cancel") {
    $account = require_customer();
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
    db_tx(function () use ($id, $account) {
        $booking = db_one("SELECT * FROM bookings WHERE id = ? AND customer_email = ? FOR UPDATE", [$id, $account["email"]]);
        if (!$booking) fail("Không tìm thấy đơn", 404);
        if ($booking["status"] === "cancelled") fail("Đơn này đã được hủy");
        if ($booking["status"] !== "pending") fail("Đơn đã được duyệt, vui lòng gọi GoDrive để hủy");
        db_exec("UPDATE bookings SET status = 'cancelled' WHERE id = ?", [$id]);
        db_exec("UPDATE customers SET total_bookings = GREATEST(0, CAST(total_bookings AS SIGNED) - 1) WHERE id = ?", [$account["id"]]);
    });
    respond(booking_out(db_one("SELECT * FROM bookings WHERE id = ?", [$id])));
}

if ($method === "PATCH") {
    $admin = require_auth();
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;

    if ($action === "mark-rented") {
        // Khóa đơn rồi khóa xe: 2 admin bấm cùng lúc cũng không giao một xe cho hai đơn được
        db_tx(function () use ($id) {
            $booking = db_one("SELECT * FROM bookings WHERE id = ? FOR UPDATE", [$id]);
            if (!$booking) fail("Không tìm thấy đơn", 404);
            if ($booking["status"] !== "confirmed") fail("Chỉ đơn đã xác nhận mới bàn giao xe được");
            if ($booking["handed_over_at"] !== null) fail("Đơn này đã bàn giao xe rồi");
            if ($booking["start_date"] > date("Y-m-d")) fail("Chưa tới ngày nhận xe của đơn này");
            if ($booking["end_date"] < date("Y-m-d")) fail("Đơn này đã quá ngày trả xe");
            $car = $booking["car_id"] === null ? null
                 : db_one("SELECT * FROM cars WHERE id = ? FOR UPDATE", [$booking["car_id"]]);
            if (!$car) fail("Xe của đơn này đã bị xóa");
            if ($car["status"] === "rented") fail("Xe đang được khách khác thuê, hãy nhận lại xe trước");
            if ($car["status"] === "maintenance") fail("Xe đang bảo dưỡng, chưa bàn giao được");
            db_exec("UPDATE cars SET status = 'rented' WHERE id = ?", [$car["id"]]);
            db_exec("UPDATE bookings SET handed_over_at = NOW() WHERE id = ?", [$id]);
        });
        respond(array_merge(["success" => true], booking_out(db_one("SELECT * FROM bookings WHERE id = ?", [$id]))));
    }

    if ($action === "mark-returned") {
        db_tx(function () use ($id) {
            $booking = db_one("SELECT * FROM bookings WHERE id = ? FOR UPDATE", [$id]);
            if (!$booking) fail("Không tìm thấy đơn", 404);
            if ($booking["status"] !== "confirmed" || $booking["handed_over_at"] === null) fail("Đơn này chưa bàn giao xe");
            if ($booking["returned_at"] !== null) fail("Đơn này đã nhận lại xe rồi");
            db_exec("UPDATE bookings SET returned_at = NOW() WHERE id = ?", [$id]);
            db_exec("UPDATE cars SET status = 'available' WHERE id = ? AND status = 'rented'", [$booking["car_id"]]);
        });
        respond(array_merge(["success" => true], booking_out(db_one("SELECT * FROM bookings WHERE id = ?", [$id]))));
    }

    $data = body_json();
    $status = $data["status"] ?? "";
    if ($status === "") fail("Thiếu trạng thái");
    require_enum($status, BOOKING_STATUSES, "Trạng thái");

    // Mọi thay đổi (đơn, giao dịch, khách hàng, xe) nằm trong 1 transaction:
    // lỗi ở bất kỳ bước nào thì tất cả quay về như cũ, không có chuyện đơn đã duyệt mà thiếu giao dịch
    [$booking, $payment] = db_tx(function () use ($id, $status, $data, $admin) {
        $booking = db_one("SELECT * FROM bookings WHERE id = ? FOR UPDATE", [$id]);
        if (!$booking) fail("Không tìm thấy đơn", 404);
        $oldStatus = $booking["status"];
        $total = (int)$booking["total"];

        // Đơn đã giao xe thì không quay lại được: phải nhận lại xe trước, và thuê xong rồi thì đơn đã hoàn thành
        if ($oldStatus === "confirmed" && $status !== "confirmed" && ($booking["handed_over_at"] ?? null) !== null) {
            if ($booking["returned_at"] === null) fail("Khách đang giữ xe, hãy nhận lại xe trước");
            fail("Khách đã thuê và trả xe xong, không hủy được đơn này");
        }
        // Duyệt đơn, hoặc mở lại đơn đã hủy: chỗ đó có thể đã qua ngày hoặc đã có người khác đặt
        if ($status !== $oldStatus && ($status === "confirmed" || $oldStatus === "cancelled")) {
            if ($booking["end_date"] < date("Y-m-d")) fail("Đơn này đã quá ngày thuê");
            if ($booking["car_id"] === null) fail("Xe của đơn này đã bị xóa");
            $car = db_one("SELECT * FROM cars WHERE id = ? FOR UPDATE", [$booking["car_id"]]);
            $busy = car_busy_reason($car, car_schedules($car["id"]), $booking["start_date"], $booking["end_date"], $id, true);
            if ($busy) fail($busy);
        }

        // Duyệt đơn: dùng hình thức thanh toán khách đã chọn khi đặt; giao dịch được ghi nhận từ thời điểm này.
        // Đơn cũ (đặt trước khi khách tự chọn) chưa có hình thức -> admin phải gửi kèm paymentMethod
        $approving = $status === "confirmed" && $oldStatus !== "confirmed";
        if ($approving) {
            $payMethod = (string)($booking["payment_method"] ?? "");
            if ($payMethod === "") $payMethod = $data["paymentMethod"] ?? "";
            require_enum($payMethod, PAYMENT_METHODS, "Hình thức thanh toán");
            $payStatus = require_enum($data["paymentStatus"] ?? "pending", ["pending", "paid"], "Trạng thái thanh toán");
            $payNote = clean_text($data["paymentNote"] ?? "", 120, "Ghi chú");
            db_exec("UPDATE bookings SET status = ?, payment_method = ?, approved_at = NOW() WHERE id = ?",
                [$status, $payMethod, $id]);
        } else {
            db_exec("UPDATE bookings SET status = ? WHERE id = ?", [$status, $id]);
        }

        $payment = null;
        if ($approving) {
            $existing = db_value("SELECT id FROM payments
                                  WHERE booking_id = ? AND status IN ('pending', 'paid')
                                  ORDER BY id LIMIT 1", [$id]);
            $paidAt = $payStatus === "paid" ? date("Y-m-d H:i:s") : null;
            $approvedBy = (string)($admin["username"] ?? "");
            if ($existing) {
                db_exec("UPDATE payments
                         SET amount = ?, amount_edited = 0, method = ?, status = ?, created_at = NOW(),
                             paid_at = ?, note = ?, approved_by = ?
                         WHERE id = ?",
                        [$total, $payMethod, $payStatus, $paidAt, $payNote, $approvedBy, $existing]);
                $paymentId = (int)$existing;
            } else {
                $paymentId = db_insert(
                    "INSERT INTO payments (txn_code, booking_id, amount, method, status, paid_at, note, approved_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [txn_code(), $id, $total, $payMethod, $payStatus, $paidAt, $payNote, $approvedBy]
                );
            }
            $payment = payment_out(payment_find($paymentId));
        } elseif ($oldStatus === "confirmed" && $status !== "confirmed") {
            $spentCounted = booking_spent_counted($id);
            // Đơn đã duyệt bị hủy: giao dịch chưa thu thì xóa, giao dịch đã thu chuyển sang hoàn tiền
            db_exec("DELETE FROM payments WHERE booking_id = ? AND status = 'pending'", [$id]);
            db_exec("UPDATE payments SET status = 'refunded', refunded_at = NOW()
                     WHERE booking_id = ? AND status = 'paid'", [$id]);
        }

        // Tổng tiền thuê của khách: cộng khi đơn được xác nhận, trừ lại nếu đơn đã xác nhận bị hủy.
        // Số đơn: không tính đơn đã hủy (hủy thì trừ 1, mở lại đơn đã hủy thì cộng lại 1).
        $countDelta = ($oldStatus === "cancelled" ? 1 : 0) - ($status === "cancelled" ? 1 : 0);
        $delta = 0;
        if ($oldStatus !== "confirmed" && $status === "confirmed") $delta = $total;
        // Đã hoàn tiền trong mục Thanh toán thì khoản này đã được trừ từ lúc đó, không trừ lần nữa
        if ($oldStatus === "confirmed" && $status !== "confirmed" && $spentCounted) $delta = -$total;
        if ($delta !== 0 || $countDelta !== 0) {
            $customer = customer_find($booking["customer_email"], $booking["customer_phone"]);
            if ($customer) {
                // CAST AS SIGNED: cột UNSIGNED không được âm, nên đổi sang có dấu rồi mới cộng/trừ
                db_exec("UPDATE customers SET total_spent = GREATEST(0, CAST(total_spent AS SIGNED) + ?),
                                              total_bookings = GREATEST(0, CAST(total_bookings AS SIGNED) + ?) WHERE id = ?",
                    [$delta, $countDelta, $customer["id"]]);
            }
        }

        return [db_one("SELECT * FROM bookings WHERE id = ?", [$id]), $payment];
    });

    respond(array_merge(booking_out($booking), ["payment" => $payment]));
}

fail("Không hỗ trợ yêu cầu này", 405);
