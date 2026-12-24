<?php
// =====================================================================
// Khung test tự động cho GoDrive.
// Chạy trên DATABASE RIÊNG (mặc định godrive_test) nên không đụng dữ liệu thật:
// mỗi lần chạy sẽ tạo lại database từ database/schema.sql, nạp dữ liệu mẫu cố
// định, bật một web server riêng, chạy test rồi xóa database đó đi.
// =====================================================================

class T
{
    public static $pdo;            // kết nối tới database test
    public static $base;           // http://127.0.0.1:<cổng>
    public static $timeout = 25;   // giây, cho mỗi request
    public static $root;           // thư mục gốc dự án
    private static $proc;          // tiến trình php -S
    private static $pipes = [];
    private static $logFile;
    private static $cfg = [];

    private static $group = "";
    private static $pass = 0;
    private static $failures = [];     // [nhóm, tên test, chi tiết]
    private static $skipped = [];
    private static $current = null;    // test đang chạy
    private static $filter = "";

    // ---------------- Khởi động / dọn dẹp ----------------

    public static function boot(array $opt)
    {
        self::$root = dirname(__DIR__);
        // mb_strtolower: tên test có dấu tiếng Việt, strtolower() thường không hạ được chữ hoa có dấu
        self::$filter = mb_strtolower((string)($opt["filter"] ?? ""), "UTF-8");
        self::$cfg = [
            "host" => $opt["host"] ?? "127.0.0.1",
            "port" => $opt["dbport"] ?? "3306",
            "user" => $opt["user"] ?? "root",
            "pass" => $opt["pass"] ?? "",
            "name" => $opt["db"] ?? "godrive_test",
            "web"  => (int)($opt["port"] ?? 8111),
            "keep" => !empty($opt["keep-db"]),
        ];
        if (self::$cfg["name"] === "godrive") {
            self::bail("Từ chối chạy test trên database 'godrive' (dữ liệu thật). Dùng --db=godrive_test.");
        }

        self::line("Database test : " . self::$cfg["name"] . " trên " . self::$cfg["host"] . ":" . self::$cfg["port"]);
        self::createDatabase();
        self::seed();
        self::startServer();
        self::line("Web server    : " . self::$base);
        self::line("");
        register_shutdown_function([self::class, "shutdown"]);
    }

    public static function shutdown()
    {
        if (self::$proc) {
            proc_terminate(self::$proc);
            proc_close(self::$proc);
            self::$proc = null;
        }
        if (self::$pdo && !self::$cfg["keep"]) {
            try {
                self::$pdo->exec("DROP DATABASE IF EXISTS `" . self::$cfg["name"] . "`");
            } catch (Throwable $e) { /* bỏ qua */ }
        }
    }

    private static function dsn($withDb = true)
    {
        $c = self::$cfg;
        return "mysql:host={$c['host']};port={$c['port']}" . ($withDb ? ";dbname={$c['name']}" : "") . ";charset=utf8mb4";
    }

    private static function createDatabase()
    {
        $c = self::$cfg;
        try {
            $root = new PDO(self::dsn(false), $c["user"], $c["pass"], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $e) {
            self::bail("Không kết nối được MySQL: " . $e->getMessage() . "\n-> Bật MySQL rồi chạy lại.");
        }
        $root->exec("DROP DATABASE IF EXISTS `{$c['name']}`");
        $root->exec("CREATE DATABASE `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        self::$pdo = new PDO(self::dsn(), $c["user"], $c["pass"], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        self::$pdo->exec("SET time_zone = '+07:00'");

        // Dùng chính schema thật, chỉ đổi tên database sang database test
        $sql = file_get_contents(self::$root . "/database/schema.sql");
        if ($sql === false) self::bail("Không đọc được database/schema.sql");
        $sql = str_replace("godrive", $c["name"], $sql);
        $sql = preg_replace('/^\s*--.*$/m', "", $sql);          // bỏ chú thích
        $sql = preg_replace('/CREATE DATABASE.*?;/is', "", $sql); // database đã tạo ở trên
        $sql = preg_replace('/USE\s+\S+;/i', "", $sql);
        foreach (array_filter(array_map("trim", explode(";", $sql))) as $stmt) {
            self::$pdo->exec($stmt);
        }
        $n = self::$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " .
             self::$pdo->quote($c["name"]))->fetchColumn();
        if ((int)$n !== 7) self::bail("schema.sql chỉ tạo được $n/7 bảng");
    }

    // Dữ liệu mẫu CỐ ĐỊNH cho test (không phụ thuộc data/*.json)
    public static function seed()
    {
        $db = self::$pdo;
        foreach (["payments", "maintenance", "bookings", "customers", "cars", "admins"] as $t) {
            $db->exec("DELETE FROM $t");
            $db->exec("ALTER TABLE $t AUTO_INCREMENT = 1");
        }
        $db->exec("DELETE FROM login_attempts");
        $db->prepare("INSERT INTO admins (id, username, name, email, password_hash) VALUES (1,'admin','Administrator','admin@godrive.vn',?)")
           ->execute([password_hash("admin123", PASSWORD_BCRYPT)]);

        $cars = [
            [1, "Toyota Camry",  "Toyota",  "Sedan",     5,  850000, "Hà Nội",          "available",   1, "",      4.9],
            [2, "Mazda CX-5",    "Mazda",   "SUV",       5,  950000, "TP. Hồ Chí Minh", "rented",      1, "blue",  4.8],
            [3, "VinFast VF 8",  "VinFast", "SUV",       5, 1100000, "Hà Nội",          "maintenance", 1, "red",   4.9],
            [4, "Honda City",    "Honda",   "Sedan",     5,  650000, "Đà Nẵng",         "available",   0, "",      4.7],
            [5, "Kia Seltos",    "Kia",     "SUV",       5,  780000, "Đà Nẵng",         "available",   1, "teal",  4.8],
            [6, "Honda Brio",    "Honda",   "Hatchback", 5,  480000, "TP. Hồ Chí Minh", "available",   0, "white", 4.6],
        ];
        $st = $db->prepare("INSERT INTO cars (id,name,brand,type,seats,price,location,status,featured,color,rating)
                            VALUES (?,?,?,?,?,?,?,?,?,?,?)");
        foreach ($cars as $c) $st->execute($c);

        $st = $db->prepare("INSERT INTO customers (id,name,email,phone,joined_at,total_bookings,total_spent)
                            VALUES (?,?,?,?,?,?,?)");
        $st->execute([1, "Khách Một", "mot@example.com", "0901111001", "2026-06-12", 8, 6800000]);
        $st->execute([2, "Khách Hai", "hai@example.com", "0912 345 678", "2026-07-03", 2, 0]);

        // Đơn mẫu nằm trong quá khứ hoặc rất xa (sau hơn 1 năm) -> không chặn các đơn test đặt cho ngày tương lai.
        // Đơn 100 và 104 phải ở tương lai vì đơn quá ngày thì không duyệt được.
        $far = fn($n) => date("Y-m-d", strtotime("+" . (400 + $n) . " days"));
        $b = $db->prepare("INSERT INTO bookings (id,customer_name,customer_email,customer_phone,car_id,car_name,
                           start_date,end_date,location,total,status,payment_method,approved_at)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)");
        $rows = [
            [100, "Khách Một", "mot@example.com", "0901111001", 1, "Toyota Camry", $far(0), $far(2), "Hà Nội", 1700000, "pending",   null,           null],
            [101, "Khách Một", "mot@example.com", "0901111001", 2, "Mazda CX-5",   "2026-01-10", "2026-01-12", "TP. Hồ Chí Minh", 1900000, "confirmed", "Chuyển khoản", "2026-01-09 09:00:00"],
            [102, "Khách Hai", "hai@example.com", "0912 345 678", 4, "Honda City", "2026-02-01", "2026-02-02", "Đà Nẵng", 650000, "cancelled", "Thẻ tín dụng", "2026-01-31 08:00:00"],
            [103, "Khách Hai", "hai@example.com", "0912 345 678", 5, "Kia Seltos", "2026-02-10", "2026-02-12", "Đà Nẵng", 1560000, "confirmed", "Tiền mặt",     "2026-02-09 10:00:00"],
            [104, "Khách Hai", "hai@example.com", "0912 345 678", 4, "Honda City", $far(0), $far(1), "Đà Nẵng", 650000, "cancelled", "Ví MoMo",      "2026-02-28 10:00:00"],
            [105, "Khách Một", "mot@example.com", "0901111001", 6, "Honda Brio",   "2026-03-05", "2026-03-06", "TP. Hồ Chí Minh", 480000, "pending", null,       null],
        ];
        foreach ($rows as $r) $b->execute($r);

        // Ma trận hiển thị giao dịch: chỉ đơn confirmed, hoặc cancelled+refunded mới được hiện
        $p = $db->prepare("INSERT INTO payments (id,txn_code,booking_id,amount,method,status,created_at,paid_at,refunded_at,approved_by)
                           VALUES (?,?,?,?,?,?,?,?,?,?)");
        $p->execute([9001, "TXN-TEST-0001", 101, 1900000, "Chuyển khoản", "paid",     "2026-01-09 09:00:00", "2026-01-09 10:00:00", null, "admin"]);
        $p->execute([9002, "TXN-TEST-0002", 102, 650000,  "Thẻ tín dụng", "refunded", "2026-01-31 08:00:00", "2026-01-31 09:00:00", "2026-02-02 10:00:00", "admin"]);
        $p->execute([9003, "TXN-TEST-0003", 103, 1560000, "Tiền mặt",     "pending",  "2026-02-09 10:00:00", null, null, "admin"]);
        $p->execute([9004, "TXN-TEST-0004", 104, 650000,  "Ví MoMo",      "pending",  "2026-02-28 10:00:00", null, null, "admin"]);
        $p->execute([9005, "TXN-TEST-0005", 105, 480000,  "VNPay",        "pending",  "2026-03-04 10:00:00", null, null, "admin"]);

        $db->prepare("INSERT INTO maintenance (id,car_id,car_name,type,cost,start_date,end_date,status,note)
                      VALUES (1,3,'VinFast VF 8','Bảo dưỡng định kỳ',1200000,'2026-09-18','2026-09-20','in_progress','ghi chú mẫu')")
           ->execute();
    }

    private static function startServer()
    {
        $c = self::$cfg;
        self::$base = "http://127.0.0.1:" . $c["web"];
        $env = getenv();
        $env["GODRIVE_DB_HOST"] = $c["host"];
        $env["GODRIVE_DB_PORT"] = $c["port"];
        $env["GODRIVE_DB_NAME"] = $c["name"];
        $env["GODRIVE_DB_USER"] = $c["user"];
        $env["GODRIVE_DB_PASS"] = $c["pass"];
        // Khóa ký cố định -> không ghi vào data/.jwt_secret của dự án
        $env["GODRIVE_JWT_SECRET"] = str_repeat("test-secret-", 4);

        self::$logFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "godrive-test-server.log";
        @unlink(self::$logFile);
        $desc = [1 => ["file", self::$logFile, "a"], 2 => ["file", self::$logFile, "a"]];
        self::$proc = proc_open(
            [PHP_BINARY, "-S", "127.0.0.1:" . $c["web"], "router.php"],
            $desc, self::$pipes, self::$root, $env
        );
        if (!is_resource(self::$proc)) self::bail("Không bật được php -S");

        for ($i = 0; $i < 60; $i++) {
            $fp = @fsockopen("127.0.0.1", $c["web"], $errno, $errstr, 0.3);
            if ($fp) { fclose($fp); return; }
            usleep(200000);
        }
        self::bail("Web server không phản hồi ở cổng " . $c["web"]);
    }

    public static function serverLog()
    {
        return self::$logFile && is_file(self::$logFile) ? (string)file_get_contents(self::$logFile) : "";
    }

    // ---------------- HTTP ----------------

    public static function req($method, $path, $body = null, $token = null, array $extraHeaders = [])
    {
        $ch = curl_init(self::$base . $path);
        $h = array_merge(["Accept: application/json"], $extraHeaders);
        if ($body !== null) $h[] = "Content-Type: application/json";
        if ($token) $h[] = "Authorization: Bearer " . $token;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $h,
            CURLOPT_TIMEOUT        => self::$timeout,
            CURLOPT_HEADER         => true,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            return ["code" => 0, "raw" => "", "json" => null, "headers" => "", "error" => $err];
        }
        $hsize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);
        $headers = substr($raw, 0, $hsize);
        $bodyRaw = substr($raw, $hsize);
        return ["code" => $code, "raw" => $bodyRaw, "json" => json_decode($bodyRaw, true),
                "headers" => $headers, "ctype" => $ctype];
    }

    // Gửi nhiều request CÙNG LÚC (test đua tranh / khóa dòng)
    public static function parallel(array $specs)
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($specs as $i => $s) {
            $ch = curl_init(self::$base . $s["path"]);
            $h = ["Accept: application/json"];
            if (isset($s["body"])) $h[] = "Content-Type: application/json";
            if (!empty($s["token"])) $h[] = "Authorization: Bearer " . $s["token"];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $s["method"] ?? "GET",
                CURLOPT_HTTPHEADER     => $h,
                CURLOPT_TIMEOUT        => 30,
            ]);
            if (isset($s["body"])) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($s["body"], JSON_UNESCAPED_UNICODE));
            }
            curl_multi_add_handle($mh, $ch);
            $handles[$i] = $ch;
        }
        $running = null;
        do {
            curl_multi_exec($mh, $running);
            curl_multi_select($mh, 0.1);
        } while ($running > 0);

        $out = [];
        foreach ($handles as $i => $ch) {
            $raw = curl_multi_getcontent($ch);
            $out[$i] = ["code" => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
                        "raw" => $raw, "json" => json_decode((string)$raw, true)];
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        return $out;
    }

    public static function login($user = "admin", $pass = "admin123")
    {
        $r = self::req("POST", "/api/login.php", ["username" => $user, "password" => $pass]);
        return $r["json"]["token"] ?? null;
    }

    // Token của một KHÁCH HÀNG đã đăng ký. Khách chưa có trong bảng customers thì được tạo luôn
    // (mật khẩu "matkhau123"), nên gọi được ngay sau T::seed().
    public static function customer($email = "kiem.thu@example.com")
    {
        static $hash = null;
        $hash = $hash ?? password_hash("matkhau123", PASSWORD_BCRYPT);
        $row = self::row("SELECT id, password_hash FROM customers WHERE email = ?", [$email]);
        $id = $row["id"] ?? null;
        if (!$row) {
            self::exec("INSERT INTO customers (name, email, phone, joined_at, password_hash)
                        VALUES ('Nguyễn Văn Kiểm', ?, '0987654321', CURDATE(), ?)", [$email, $hash]);
            $id = self::$pdo->lastInsertId();
            $row = ["password_hash" => $hash];
        }
        // Tự ký giống make_token() ở api/_helpers.php; đăng nhập qua HTTP có nhóm test riêng (08-customer.php)
        $b64 = fn($s) => rtrim(strtr(base64_encode($s), "+/", "-_"), "=");
        $body = $b64(json_encode(["id" => (int)$id, "email" => $email, "role" => "customer",
            "pwd" => substr(hash("sha256", (string)$row["password_hash"]), 0, 16), "exp" => time() + 3600]));
        return $body . "." . $b64(hash_hmac("sha256", $body, str_repeat("test-secret-", 4), true));
    }

    // Dời một đơn mẫu về khoảng ngày đang thuê (hôm nay -> 2 ngày nữa) để bàn giao xe được
    public static function current($bookingId)
    {
        self::exec("UPDATE bookings SET start_date = ?, end_date = ? WHERE id = ?",
            [date("Y-m-d"), date("Y-m-d", strtotime("+2 days")), $bookingId]);
    }

    // ---------------- Truy vấn DB để kiểm chứng ----------------

    public static function val($sql, $params = [])
    {
        $st = self::$pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchColumn();
    }

    // Kết nối thứ hai tới database test — dùng để giữ khóa dòng và kiểm tra FOR UPDATE
    public static function conn()
    {
        $c = self::$cfg;
        $dsn = "mysql:host={$c["host"]};port={$c["port"]};dbname={$c["name"]};charset=utf8mb4";
        return new PDO($dsn, $c["user"], $c["pass"], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public static function exec($sql, $params = [])
    {
        $st = self::$pdo->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function rows($sql, $params = [])
    {
        $st = self::$pdo->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function row($sql, $params = [])
    {
        $st = self::$pdo->prepare($sql);
        $st->execute($params);
        $r = $st->fetch();
        return $r === false ? null : $r;
    }

    // "Vân tay" toàn bộ dữ liệu, để khẳng định một request lỗi KHÔNG ghi gì
    public static function fingerprint()
    {
        $parts = [];
        foreach (["admins", "cars", "customers", "bookings", "payments", "maintenance"] as $t) {
            $rows = self::$pdo->query("SELECT * FROM $t ORDER BY id")->fetchAll();
            $parts[$t] = $rows;
        }
        return md5(json_encode($parts));
    }

    // ---------------- Khai báo test ----------------

    public static function group($name)
    {
        self::$group = $name;
        self::line("");
        self::line("── $name " . str_repeat("─", max(2, 64 - mb_strlen($name))));
    }

    public static function test($name, callable $fn)
    {
        if (self::$filter !== "" &&
            strpos(mb_strtolower(self::$group . " " . $name, "UTF-8"), self::$filter) === false) {
            self::$skipped[] = $name;
            return;
        }
        self::$current = ["name" => $name, "errors" => []];
        try {
            $fn();
        } catch (Throwable $e) {
            self::$current["errors"][] = "NGOẠI LỆ: " . get_class($e) . ": " . $e->getMessage();
        }
        $errs = self::$current["errors"];
        self::$current = null;
        if ($errs) {
            self::$failures[] = [self::$group, $name, $errs];
            self::line("  ✗ $name");
            foreach ($errs as $e) self::line("      $e");
        } else {
            self::$pass++;
            self::line("  ✓ $name");
        }
    }

    private static function bad($msg)
    {
        if (self::$current === null) { self::line("  (assert ngoài test) $msg"); return; }
        self::$current["errors"][] = $msg;
    }

    public static function eq($actual, $expected, $what = "")
    {
        if ($actual !== $expected) {
            self::bad(($what ? "$what: " : "") . "mong " . self::fmt($expected) . ", nhận " . self::fmt($actual));
            return false;
        }
        return true;
    }

    public static function same($actual, $expected, $what = "")   // so sánh lỏng (số/chuỗi)
    {
        if ($actual != $expected) {
            self::bad(($what ? "$what: " : "") . "mong " . self::fmt($expected) . ", nhận " . self::fmt($actual));
            return false;
        }
        return true;
    }

    public static function truthy($cond, $what)
    {
        if (!$cond) { self::bad($what); return false; }
        return true;
    }

    // Kiểm tra mã HTTP (chấp nhận nhiều mã) và trả về response
    public static function code($res, $expected, $what = "")
    {
        $ok = is_array($expected) ? in_array($res["code"], $expected, true) : $res["code"] === $expected;
        if (!$ok) {
            self::bad(($what ? "$what: " : "") . "HTTP mong " . self::fmt($expected) . ", nhận " . $res["code"]
                      . " body=" . mb_substr((string)$res["raw"], 0, 160));
        }
        return $res;
    }

    // Phải là lỗi 4xx kèm thông điệp (nếu truyền $msgContains)
    public static function err($res, $expectedCode, $msgContains = null, $what = "")
    {
        self::code($res, $expectedCode, $what);
        $msg = $res["json"]["error"] ?? null;
        if ($msg === null) {
            self::bad(($what ? "$what: " : "") . "thiếu trường error, body=" . mb_substr((string)$res["raw"], 0, 160));
        } elseif ($msgContains !== null && mb_stripos($msg, $msgContains) === false) {
            self::bad(($what ? "$what: " : "") . "thông điệp \"$msg\" không chứa \"$msgContains\"");
        }
        return $res;
    }

    private static function fmt($v)
    {
        if (is_bool($v)) return $v ? "true" : "false";
        if (is_null($v)) return "null";
        if (is_array($v)) return json_encode($v, JSON_UNESCAPED_UNICODE);
        return is_string($v) ? "\"$v\"" : (string)$v;
    }

    // ---------------- Kết quả ----------------

    public static function summary()
    {
        $fail = count(self::$failures);
        self::line("");
        self::line(str_repeat("═", 66));
        self::line(sprintf("KẾT QUẢ: %d đạt, %d KHÔNG đạt%s", self::$pass, $fail,
                   self::$skipped ? ", " . count(self::$skipped) . " bỏ qua (--filter)" : ""));
        if ($fail) {
            self::line("");
            self::line("Các test không đạt:");
            foreach (self::$failures as [$g, $n, $errs]) {
                self::line("  [$g] $n");
                foreach ($errs as $e) self::line("      - $e");
            }
        }
        $log = self::serverLog();
        if (preg_match_all('/(PHP )?(Warning|Fatal error|Parse error|Notice|Deprecated):.*/i', $log, $m)) {
            self::line("");
            self::line("CẢNH BÁO PHP từ server (" . count($m[0]) . "):");
            foreach (array_slice(array_unique($m[0]), 0, 12) as $w) self::line("  " . trim($w));
            $fail++;
        }
        self::line(str_repeat("═", 66));
        return $fail === 0 ? 0 : 1;
    }

    public static function line($s = "") { fwrite(STDOUT, $s . PHP_EOL); }

    public static function bail($msg)
    {
        fwrite(STDERR, "LỖI: $msg" . PHP_EOL);
        exit(2);
    }
}
