-- =====================================================================
-- Nâng cấp database ĐANG CÓ DỮ LIỆU: thêm địa chỉ giao xe cho khách hàng và đơn đặt xe.
-- KHÔNG xóa dữ liệu. Chỉ chạy 1 lần, TRƯỚC KHI upload code mới (thiếu cột thì đặt xe sẽ báo lỗi).
-- Database tạo mới từ schema.sql thì không cần file này.
-- Cách chạy: chọn đúng database trong phpMyAdmin > Import file này.
-- Báo "Duplicate column name" nghĩa là đã chạy rồi, không cần làm gì thêm.
-- =====================================================================
SET NAMES utf8mb4;

ALTER TABLE customers
  ADD COLUMN address VARCHAR(255) NULL AFTER phone;

ALTER TABLE bookings
  ADD COLUMN delivery_address VARCHAR(255) NULL AFTER location;
