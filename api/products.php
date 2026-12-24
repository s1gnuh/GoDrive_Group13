<?php
require_once __DIR__ . "/_helpers.php";

$method = method();
$action = action();

// Lấy và kiểm tra các trường thông tin xe từ body (chỉ nhận các trường trong whitelist).
// $partial = true khi cập nhật: chỉ validate các trường được gửi lên.
function car_fields($data, $partial) {
    $out = [];
    if (!$partial || array_key_exists("name", $data)) {
        $out["name"] = clean_text($data["name"] ?? "", 100, "Tên xe");
        if ($out["name"] === "") fail("Tên xe không được để trống");
    }
    if (!$partial || array_key_exists("brand", $data)) {
        $out["brand"] = clean_text($data["brand"] ?? "", 50, "Hãng xe");
        if ($out["brand"] === "") fail("Vui lòng nhập hãng xe");
    }
    if (!$partial || array_key_exists("type", $data)) {
        $out["type"] = require_enum($data["type"] ?? "Sedan", CAR_TYPES, "Loại xe");
    }
    if (!$partial || array_key_exists("seats", $data)) {
        $out["seats"] = require_int($data["seats"] ?? 5, 1, 50, "Số chỗ phải là số nguyên từ 1 đến 50");
    }
    if (!$partial || array_key_exists("price", $data)) {
        $out["price"] = require_int($data["price"] ?? "", 1, 1000000000, "Giá thuê phải là số nguyên từ 1 đến 1 tỷ đồng");
    }
    if (!$partial || array_key_exists("location", $data)) {
        $out["location"] = clean_str($data["location"] ?? "Hà Nội", 100);
        if ($out["location"] === "") fail("Địa điểm không được để trống");
        if (!isset(SERVICE_CITIES[$out["location"]])) fail("Địa điểm phải là Hà Nội, Đà Nẵng hoặc TP. Hồ Chí Minh");
    }
    if (!$partial || array_key_exists("rating", $data)) {
        if (isset($data["rating"]) && !is_numeric($data["rating"])) fail("Điểm đánh giá không hợp lệ");
        $out["rating"] = max(0, min(5, (float)($data["rating"] ?? 4.8)));
    }
    if (!$partial || array_key_exists("featured", $data)) {
        $out["featured"] = !empty($data["featured"]);
    }
    if (!$partial || array_key_exists("image", $data)) {
        $out["image"] = clean_image_url($data["image"] ?? "");
    }
    // Màu sơn của hình minh họa khi xe chưa có ảnh ("" = tự chọn theo tên xe)
    if (!$partial || array_key_exists("color", $data)) {
        $out["color"] = require_enum((string)($data["color"] ?? ""), CAR_COLORS, "Màu xe");
    }
    return $out;
}

// Cột trong bảng cars tương ứng với các khóa JSON frontend gửi lên
const CAR_COLUMNS = [
    "name" => "name", "brand" => "brand", "type" => "type", "seats" => "seats", "price" => "price",
    "location" => "location", "rating" => "rating", "featured" => "featured", "image" => "image", "color" => "color"
];

function car_find($id) {
    $row = db_one("SELECT * FROM cars WHERE id = ?", [$id]);
    if (!$row) fail("Không tìm thấy xe", 404);
    return $row;
}

if ($method === "GET") {
    // Lọc bằng WHERE trong SQL thay vì array_filter trong PHP:
    // chỉ ghép những điều kiện được gửi lên, giá trị luôn đi qua dấu ?
    $where = [];
    $params = [];
    foreach (["status", "location", "type"] as $key) {
        $value = $_GET[$key] ?? "";
        if (is_string($value) && $value !== "") {
            $where[] = "$key = ?";       // $key lấy từ danh sách cố định ở trên, không phải từ người dùng
            $params[] = $value;
        }
    }
    $sql = "SELECT * FROM cars" . ($where ? " WHERE " . implode(" AND ", $where) : "") . " ORDER BY id";
    $cars = db_all($sql, $params);
    if (!isset($_GET["startDate"]) && !isset($_GET["endDate"])) respond(array_map("car_out", $cars));

    // Tìm xe theo ngày: mỗi xe kèm "bookable" = còn trống suốt khoảng ngày đó
    $start = $_GET["startDate"] ?? "";
    $end = $_GET["endDate"] ?? "";
    if (!valid_date($start) || !valid_date($end) || $end <= $start) fail("Ngày không hợp lệ");
    $schedules = car_schedules();
    respond(array_map(fn($c) => car_out($c) + ["bookable" => car_busy_reason($c, $schedules, $start, $end) === null], $cars));
}

if ($method === "POST") {
    require_auth();
    $fields = array_merge(
        ["rating" => 4.8, "featured" => false, "image" => ""],
        car_fields(body_json(), false)
    );
    $fields["featured"] = $fields["featured"] ? 1 : 0;
    $cols = array_keys($fields);
    $id = db_insert(
        "INSERT INTO cars (" . implode(", ", $cols) . ") VALUES (" . db_placeholders(count($cols)) . ")",
        array_values($fields)
    );   // status mặc định 'available', id do MySQL tự tăng
    respond(car_out(car_find($id)));
}

if ($method === "PUT") {
    require_auth();
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
    car_find($id);
    $fields = car_fields(body_json(), true);   // chỉ các trường được gửi lên
    if (array_key_exists("featured", $fields)) $fields["featured"] = $fields["featured"] ? 1 : 0;
    if ($fields) {
        db_tx(function () use ($id, $fields) {
            $car = db_one("SELECT * FROM cars WHERE id = ? FOR UPDATE", [$id]);
            // Địa chỉ giao của các đơn đã đặt nằm ở thành phố cũ
            if (isset($fields["location"]) && $fields["location"] !== $car["location"] && car_has_open_bookings($id)) {
                fail("Xe còn đơn chưa hoàn thành tại " . $car["location"] . ", chưa chuyển thành phố được");
            }
            $sets = array_map(fn($c) => CAR_COLUMNS[$c] . " = ?", array_keys($fields));
            db_exec("UPDATE cars SET " . implode(", ", $sets) . " WHERE id = ?",
                array_merge(array_values($fields), [$id]));
        });
    }
    respond(car_out(car_find($id)));
}

if ($method === "PATCH" && $action === "status") {
    require_auth();
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
    car_find($id);
    $data = body_json();
    $status = require_enum($data["status"] ?? "", CAR_STATUSES, "Trạng thái");
    db_tx(function () use ($id, $status) {
        // Đổi tay trạng thái của xe đang giao cho khách: "sẵn sàng" = khách đã trả xe, nên đóng luôn phần bàn giao của đơn
        $out = db_one("SELECT id FROM bookings
                       WHERE car_id = ? AND status = 'confirmed' AND handed_over_at IS NOT NULL AND returned_at IS NULL
                       LIMIT 1 FOR UPDATE", [$id]);
        if ($out && $status === "maintenance") fail("Xe đang được khách thuê, hãy nhận lại xe trước");
        // Lịch bảo dưỡng đang làm quyết định trạng thái xe, không đổi tay vượt qua được
        if ($status !== "maintenance" && db_value("SELECT COUNT(*) FROM maintenance WHERE car_id = ? AND status = 'in_progress'", [$id])) {
            fail("Xe đang bảo dưỡng, hãy hoàn thành lịch bảo dưỡng trước");
        }
        if ($out && $status === "available") db_exec("UPDATE bookings SET returned_at = NOW() WHERE id = ?", [$out["id"]]);
        db_exec("UPDATE cars SET status = ? WHERE id = ?", [$status, $id]);
    });
    respond(car_out(car_find($id)));
}

if ($method === "DELETE") {
    require_auth();
    $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
    car_find($id);   // không có xe này -> 404, giống PUT và PATCH
    // Khóa ngoại ON DELETE SET NULL: đơn đặt xe / lịch bảo dưỡng cũ của xe này vẫn còn, car_id thành NULL
    db_tx(function () use ($id) {
        db_one("SELECT id FROM cars WHERE id = ? FOR UPDATE", [$id]);   // không cho đặt thêm đơn trong lúc kiểm tra
        if (car_has_open_bookings($id)) fail("Xe còn đơn chưa hoàn thành, hãy hủy hoặc hoàn thành các đơn đó trước khi xóa xe");
        db_exec("DELETE FROM cars WHERE id = ?", [$id]);
    });
    respond(["success" => true]);
}

fail("Không hỗ trợ yêu cầu này", 405);
