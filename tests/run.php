<?php
// =====================================================================
// Bộ test tự động của GoDrive.
//
//   php tests/run.php                      chạy tất cả
//   php tests/run.php --filter=đặt xe      chỉ chạy test khớp từ khóa
//   php tests/run.php --port=8222          đổi cổng web server của test
//   php tests/run.php --db=godrive_kiemthu đổi tên database test
//   php tests/run.php --keep-db            giữ lại database sau khi chạy (để soi)
//
// Mặc định dùng database "godrive_test" (XÓA và tạo lại mỗi lần chạy).
// KHÔNG bao giờ đụng tới database "godrive" đang dùng thật.
// Trả về mã thoát 0 nếu tất cả đạt, 1 nếu có test hỏng, 2 nếu không khởi động được.
// =====================================================================

if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Chỉ chạy bằng dòng lệnh.\n");
}
date_default_timezone_set("Asia/Ho_Chi_Minh");

$opt = [];
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/i', $arg, $m)) {
        $opt[strtolower($m[1])] = $m[2] ?? true;
    }
}
if (isset($opt["help"])) {
    echo file_get_contents(__FILE__, false, null, 0, 1400);
    exit(0);
}

require __DIR__ . "/lib.php";

T::line(str_repeat("═", 66));
T::line("GoDrive · bộ test tự động");
T::line(str_repeat("═", 66));
T::boot($opt);

$files = glob(__DIR__ . "/cases/*.php");
sort($files);
foreach ($files as $f) require $f;

exit(T::summary());
