-- =====================================================================
-- Nâng cấp database ĐANG CÓ DỮ LIỆU: ghi nhận xe đang được giao cho đơn nào.
-- KHÔNG xóa dữ liệu. Chỉ chạy 1 lần, TRƯỚC KHI upload code mới (thiếu cột thì không bàn giao xe được).
-- Database tạo mới từ schema.sql thì không cần file này.
-- Cách chạy: chọn đúng database trong phpMyAdmin > Import file này.
-- Báo "Duplicate column name" nghĩa là đã chạy rồi, không cần làm gì thêm.
-- =====================================================================
SET NAMES utf8mb4;
SET time_zone = '+07:00';

ALTER TABLE bookings
  ADD COLUMN handed_over_at DATETIME NULL AFTER approved_at,
  ADD COLUMN returned_at    DATETIME NULL AFTER handed_over_at;

-- Xe đang ở trạng thái "đang thuê" thì coi như đã giao cho đơn đã duyệt có ngày thuê trùng hôm nay
UPDATE bookings b
  JOIN cars c ON c.id = b.car_id
   SET b.handed_over_at = NOW()
 WHERE c.status = 'rented' AND b.status = 'confirmed'
   AND b.start_date <= CURDATE() AND b.end_date > CURDATE();
