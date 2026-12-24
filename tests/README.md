# Bộ test tự động của GoDrive

Kiểm thử đầu-cuối (end-to-end) toàn bộ API: gọi HTTP thật tới một web server thật, rồi soi
thẳng vào database để kiểm chứng kết quả. Không cần cài thêm gì ngoài PHP và MySQL/MariaDB.

## Chạy

```bash
# Cần MySQL đang chạy (XAMPP) và PHP 8 trên PATH
php tests/run.php                      # chạy tất cả
php tests/run.php --filter="đặt xe"    # chỉ chạy test có tên/nhóm chứa chuỗi này
php tests/run.php --port=8222          # đổi cổng web server của test
php tests/run.php --db=godrive_kt      # đổi tên database test
php tests/run.php --keep-db            # giữ lại database sau khi chạy để soi dữ liệu
```

Mã thoát: `0` = tất cả đạt, `1` = có test không đạt, `2` = lỗi khi khởi động.

## Cách hoạt động

Mỗi lần chạy, `tests/lib.php` tự làm những việc sau rồi tự dọn dẹp:

1. **Tạo lại database test** (mặc định `godrive_test`) từ chính `database/schema.sql` —
   nên lược đồ trong test luôn là lược đồ thật. Khung test **từ chối chạy** nếu bị trỏ vào
   database `godrive` (dữ liệu thật).
2. **Nạp dữ liệu mẫu cố định**: 1 admin, 6 xe, 2 khách, 6 đơn, 5 giao dịch, 1 lịch bảo dưỡng.
   Các đơn mẫu đều ở ngày quá khứ nên không chặn test đặt xe cho ngày tương lai.
   Hàm `T::seed()` gọi lại được giữa chừng để đưa dữ liệu về trạng thái gốc.
3. **Bật web server riêng** `php -S 127.0.0.1:8111 router.php` với biến môi trường
   `GODRIVE_DB_*` trỏ vào database test và `GODRIVE_JWT_SECRET` cố định — nên không đụng tới
   `data/.jwt_secret` của máy bạn.
4. Chạy lần lượt các file trong `tests/cases/`, rồi **xóa database test** và tắt server.
5. Sau cùng, đọc log của server: nếu có bất kỳ *Warning / Notice / Fatal / Deprecated* nào
   của PHP thì cả lượt chạy bị coi là KHÔNG đạt, kể cả khi mọi assertion đều đúng.

Dữ liệu thật trong database `godrive` không bị đụng tới ở bất kỳ bước nào.

## Công cụ trong `T`

| Gọi | Việc |
|---|---|
| `T::req($method, $path, $body, $token)` | gửi 1 request, trả `code / raw / json / headers / ctype` |
| `T::parallel([...])` | gửi nhiều request **cùng lúc** (test đua tranh) |
| `T::login($user, $pass)` | lấy token admin, mặc định `admin` / `admin123` |
| `T::customer($email)` | token của một khách hàng, tự tạo khách nếu chưa có |
| `T::val / T::row / T::rows / T::exec` | truy vấn thẳng database test |
| `T::conn()` | mở thêm một kết nối (dùng để giữ khóa dòng, test `FOR UPDATE`) |
| `T::fingerprint()` | "vân tay" toàn bộ dữ liệu — khẳng định request lỗi không ghi gì |
| `T::eq / same / truthy / code / err` | các phép so sánh; `err` kiểm cả mã HTTP lẫn nội dung lỗi |
| `T::group / T::test` | khai báo nhóm và ca kiểm thử |

## Những gì được kiểm (175 ca)

| Nhóm | Nội dung |
|---|---|
| A. Định tuyến & trang tĩnh | `/`, `/admin`, `/disclaimer.html`, `version.json`, tài nguyên tĩnh, 404 |
| B. Chặn tệp nhạy cảm | `data/`, `database/`, dotfile, `router.php`, đường vòng `../` và URL mã hóa, `/api/_*.php` không lộ mã nguồn |
| C. Giao thức HTTP | CORS, `Content-Type`, preflight `OPTIONS` 204, 405, thân JSON hỏng |
| D. Đăng nhập | đúng/sai mật khẩu, tài khoản lạ, username phân biệt hoa thường còn email thì không, thiếu thông tin |
| E. Token | thiếu/sai/hỏng/hết hạn/sai khóa ký/giả mạo payload, dạng header `Bearer` |
| F–G. Đội xe | đọc, lọc, thêm/sửa, biên của giá – số chỗ – điểm đánh giá, cắt chuỗi, chặn ảnh không phải http(s), enum loại/màu, xóa (404) và `ON DELETE SET NULL` |
| H–I. Đặt xe | 12 đường xác thực đầu vào, giới hạn 90 ngày, xe không khả dụng, và **ma trận 9 quan hệ thời gian** để kiểm tra chống trùng lịch |
| J. Đơn của tôi | chỉ xem được đơn của chính mình, tình trạng thanh toán, hạng thành viên, không lộ dữ liệu nội bộ |
| K. Vòng đời đơn | ma trận 3×3 chuyển trạng thái, bàn giao xe, hủy đơn trả xe về khả dụng |
| L. Tiền | duyệt đơn tạo giao dịch & cộng tiền, duyệt lại không cộng hai lần, hủy đơn hoàn tác đủ (xóa / hoàn tiền / trừ tiền / trả xe), kẹp `GREATEST(0, …)` chống âm |
| M. Khách hàng | 10 mốc ngưỡng hạng, hạng không lưu trong DB, thứ hạng và cách phá hòa |
| N. Giao dịch | ma trận hiển thị, sửa hình thức/trạng thái/mốc thời gian/số tiền, cờ `amountEdited`, `syncAmount`, biên số tiền |
| O. Bảo dưỡng | CRUD, tác động hai chiều tới trạng thái xe, không cướp xe đang thuê, cắt ghi chú |
| P–Q. Quản trị | không lộ hash, 8 đường xác thực khi tạo tài khoản, giữ lại ít nhất 1 admin, không tự xóa mình, đổi mật khẩu |
| R. SQL injection | 6 chuỗi tấn công trên mọi tham số lọc + đăng nhập + tra cứu, kèm so vân tay dữ liệu |
| S. Unicode | tiếng Việt và emoji đi trọn vòng (utf8mb4), cắt chuỗi theo ký tự chứ không theo byte |
| T. Khóa dòng | `FOR UPDATE` thật sự chặn kết nối thứ hai; API đặt xe thật sự chờ khóa; gửi song song đơn/duyệt/xóa admin |
| U. Đồng bộ hằng số | `api/_helpers.php` ↔ ENUM trong `schema.sql` ↔ `js/admin.js` ↔ `js/app.js`; quy tắc chặn tệp; số phiên bản trong `version.json` / `meta` / `?v=` |
| V. Tài khoản khách hàng | đăng ký, đăng nhập, tách quyền khách / admin, cấp mật khẩu tạm, mã QR minh họa |
| X. Vòng đời xe | giao xe / nhận lại xe, hủy đơn không cướp xe của khách khác, bảo dưỡng không làm sai trạng thái xe |
| Y–Z. Đơn hủy & mật khẩu khách | giao dịch của đơn hủy chỉ là đã hoàn tiền và không bị mất, khách tự đổi mật khẩu |
| ZA. Kiểm tra dữ liệu nhập | email, họ tên, số điện thoại, mật khẩu, ngày, xe, bảo dưỡng; quy tắc JS khớp PHP |
| ZB. Lịch xe & tìm theo ngày | kết quả tìm kiếm luôn khớp với việc đặt được hay không; xe đang thuê, trả sớm, bảo dưỡng |
| ZC. Đơn và xe | hủy / mở lại đơn, xóa / chuyển xe, hoàn tiền, giới hạn 3 đơn chờ, khách tự hủy |
| ZD. Phiên & dò mật khẩu | thu hồi phiên khi xóa tài khoản / đổi mật khẩu, khóa 15 phút sau 5 lần sai |
| W. Địa chỉ giao xe | chỉ 3 thành phố, từng cấp thuộc đúng cấp trên, xe ở đâu giao ở đó, lưu vào tài khoản khi đặt thành công, khách tự đổi / xóa, đơn cũ giữ địa chỉ riêng |

## Ca kiểm thử ghi "HIỆN TRẠNG"

Vài ca cố tình khẳng định hành vi **hiện tại** chứ không phải hành vi lý tưởng, để nếu sau này
ai sửa thì biết là mình đang đổi hành vi:

- đăng ký **không** xác nhận email: ai đăng ký bằng email của khách cũ chưa có mật khẩu thì xem được đơn cũ của email đó;
- khi chưa bàn giao xe, mọi cặp chuyển trạng thái `pending / confirmed / cancelled` đều được chấp nhận (miễn còn chỗ và chưa quá ngày).

## Lưu ý khi đọc kết quả test đua tranh

`php -S` xử lý **tuần tự** (trên Windows không bật được nhiều worker), nên các ca "gửi song song"
chỉ chứng minh kết quả cuối cùng đúng, **không** chứng minh được khóa dòng. Phần đó do hai ca
`SELECT … FOR UPDATE thực sự khóa dòng xe` và `API đặt xe thực sự chờ khóa dòng của chiếc xe đó`
đảm nhiệm — hai ca này mở thêm kết nối riêng, giữ khóa và quan sát bên kia bị chặn.
