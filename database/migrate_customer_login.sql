-- =====================================================================
-- Nâng cấp database ĐANG CÓ DỮ LIỆU: thêm mật khẩu đăng nhập cho khách hàng.
-- KHÔNG xóa dữ liệu. Chỉ chạy 1 lần, và chỉ khi bảng customers chưa có cột password_hash.
-- Database tạo mới từ schema.sql thì không cần file này.
-- Cách chạy: chọn đúng database trong phpMyAdmin > Import file này.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE customers
  ADD COLUMN password_hash VARCHAR(255) NULL AFTER total_spent;

-- Mỗi email chỉ một tài khoản. Nếu lệnh này báo trùng (Duplicate entry) thì gộp
-- các khách trùng email trước rồi chạy lại riêng lệnh dưới.
ALTER TABLE customers
  DROP KEY idx_customers_email,
  ADD UNIQUE KEY uq_customers_email (email);
