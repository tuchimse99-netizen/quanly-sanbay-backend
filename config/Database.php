<?php
/*
 * Vai trò chính:
 * File Database thuộc phần config của hệ thống quản lý sân bay.
 * Cung cấp cấu hình dùng chung cho hệ thống.
 * Quản lý kết nối, quyền truy cập hoặc tham số vận hành.
 */

/**
 * Tạo kết nối PDO dùng chung tới MySQL của hệ thống quản lý sân bay.
 */
class Database {
    public $conn;

    /**
     * Lấy cấu hình môi trường; các giá trị mặc định giữ kết nối XAMPP hiện tại.
     */
    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    private function getConfigValue($name, $default) {
        $value = getenv($name);
        return $value === false ? $default : $value;
    }

    /**
     * Mở kết nối UTF-8; bật exception để lỗi SQL được xử lý ở tầng gọi.
     */
    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    public function getConnection() {
        // Xóa kết nối cũ trong đối tượng trước khi thử mở kết nối mới.
        $this->conn = null;
        try {
            $host = $this->getConfigValue("AIRPORT_DB_HOST", "localhost");
            $port = $this->getConfigValue("AIRPORT_DB_PORT", "");
            $db_name = $this->getConfigValue("AIRPORT_DB_NAME", "quanly_sanbay");
            $username = $this->getConfigValue("AIRPORT_DB_USER", "root");
            $password = $this->getConfigValue("AIRPORT_DB_PASSWORD", "");
            $sslCa = $this->getConfigValue("AIRPORT_DB_SSL_CA", "");
            $dsn = "mysql:host=" . $host . ";";
            if ($port !== "") {
                $dsn .= "port=" . $port . ";";
            }
            $dsn .= "dbname=" . $db_name . ";charset=utf8mb4";
            $options = [PDO::ATTR_PERSISTENT => true];
            if ($sslCa !== "") {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $sslCa;
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
            }
            // PDO là thư viện PHP kết nối cơ sở dữ liệu; utf8mb4 hỗ trợ đầy đủ tiếng Việt.
            $this->conn = new PDO($dsn, $username, $password, $options);
            // Không bắt buộc hàm nhóm phải liệt kê mọi cột ở MySQL/TiDB; thống kê vẫn hoạt động trên các máy chủ có ONLY_FULL_GROUP_BY.
            $this->conn->exec("SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'ONLY_FULL_GROUP_BY', '')");
            // Khi câu lệnh SQL lỗi, PDO ném lỗi để lớp gọi xử lý rõ ràng.
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // Mỗi dòng kết quả truy vấn được trả về dưới dạng mảng có tên cột.
            $this->conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            // Kết nối persistent giữ trạng thái giữa request, nên dọn transaction bị bỏ dở trước khi dùng lại.
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            $this->conn->exec("SET time_zone = '+07:00'");
            $connection = $this->conn;
            register_shutdown_function(static function () use ($connection) {
                try {
                    if ($connection->inTransaction()) {
                        $connection->rollBack();
                    }
                } catch (Throwable $exception) {
                    error_log("Không thể rollback transaction trên kết nối PDO persistent: " . $exception->getMessage());
                }
            });
        } catch(PDOException $exception) {
            // Giữ lỗi gốc làm nguyên nhân để lập trình viên tra log, nhưng báo lỗi thân thiện ra ngoài.
            throw new RuntimeException("Không thể kết nối cơ sở dữ liệu.", 0, $exception);
        }
        // Trả kết nối để các lớp xử lý nghiệp vụ và đọc dữ liệu dùng trong yêu cầu hiện tại.
        return $this->conn;
    }
}
?>