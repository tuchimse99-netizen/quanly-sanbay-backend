# Backend API - Hệ Thống Quản Lý Sân Bay & Đặt Vé Trực Tuyến (5AE Sân Bay)

Hệ thống RESTful API viết bằng PHP phục vụ xử lý nghiệp vụ điều hành sân bay, quản lý chuyến bay, đặt vé trực tuyến, hành lý, phân quyền bảo mật và Trợ lý AI tích hợp (triển khai trên Railway, kết nối cơ sở dữ liệu TiDB Cloud).

- **Trang web hoạt động thực tế:** https://vercel.app
- **Mã nguồn giao diện (Frontend):** https://github.com

## Cấu trúc thư mục chính

- `api/`: Các điểm cuối (endpoints) giao tiếp dữ liệu với giao diện người dùng.
- `config/`: Cấu hình kết nối cơ sở dữ liệu và biến môi trường.
- `controllers/`: Xử lý luồng nghiệp vụ, kiểm tra phân quyền vai trò và tích hợp Trợ lý AI.
- `models/` & `repositories/`: Truy vấn dữ liệu an toàn (PDO Prepared Statements) và lưu vết nhật ký kiểm toán.
