-- =====================================================================
-- Nâng cấp database ĐANG CÓ DỮ LIỆU: thêm bảng đếm số lần nhập sai mật khẩu.
-- KHÔNG đụng tới dữ liệu đang có. Chạy lại nhiều lần cũng không sao.
-- Thiếu bảng này web vẫn chạy bình thường, chỉ là chưa chặn dò mật khẩu.
-- Cách chạy: chọn đúng database trong phpMyAdmin > Import file này.
-- =====================================================================
CREATE TABLE IF NOT EXISTS login_attempts (
  id      CHAR(64) PRIMARY KEY,
  fails   INT UNSIGNED NOT NULL DEFAULT 0,
  last_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB;
