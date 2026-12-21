<?php
/*
 * Vai trò chính:
 * File Flight thuộc phần models của hệ thống quản lý sân bay.
 * Mô tả dữ liệu nghiệp vụ được quản lý trong hệ thống.
 * Giữ cấu trúc đối tượng dùng giữa các lớp xử lý.
 */

/**
 * Mô hình dữ liệu và các thao tác SQL cơ bản cho bảng chuyenbay.
 */
class Flight {
    // Kết nối PDO thực hiện các câu lệnh SQL; tên bảng được khai báo một lần để tái sử dụng.
    private $conn;
    private $table_name = "chuyenbay";

    // Các thuộc tính bên dưới lưu dữ liệu của một chuyến bay trong lúc xử lý request.
    public $id;
    public $ma_chuyenbay;
    public $ma_hang;
    public $hang_hang_khong;
    public $may_bay_id;
    public $diem_di;
    public $diem_den;
    public $gio_khoihanh;
    public $gio_hacanh;
    public $ma_cong;
    public $ma_duong_bang;
    public $trang_thai;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct($db) {
        // Nhận kết nối PDO từ controller để model không tự quản lý cấu hình database.
        $this->conn = $db;
    }

    // Lấy toàn bộ danh sách chuyến bay
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function readAll() {
        // Prepared statement là câu SQL được chuẩn bị riêng để tách câu lệnh khỏi dữ liệu.
        // Controller lấy các dòng trả về và chuyển chúng thành JSON cho giao diện.
        $query = "SELECT f.*, airline.ten_hang AS ten_hang_lien_ket,
                         a.ma_dang_ky, a.dong_may_bay, a.so_ghe AS so_ghe_may_bay
                  FROM " . $this->table_name . " f
                  LEFT JOIN may_bay a ON a.id = f.may_bay_id
                  LEFT JOIN hang_hang_khong airline ON airline.ma_hang = f.ma_hang
                  ORDER BY f.id DESC";
        $stmt = $this->conn->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    // Thêm chuyến bay mới
    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function create() {
        // Các giá trị được bind riêng; cổng/đường băng có thể để NULL nếu chưa phân công.
        $query = "INSERT INTO " . $this->table_name . " (ma_chuyenbay, ma_hang, hang_hang_khong, may_bay_id, diem_di, diem_den, gio_khoihanh, gio_hacanh, ma_cong, ma_duong_bang, trang_thai)
                  VALUES (:ma_chuyenbay, :ma_hang, :hang_hang_khong, :may_bay_id, :diem_di, :diem_den, :gio_khoihanh, :gio_hacanh, :ma_cong, :ma_duong_bang, :trang_thai)";
        $stmt = $this->conn->prepare($query);

        // Gắn từng giá trị vào dấu :ten trong câu SQL thay vì nối chuỗi trực tiếp.
        $stmt->bindParam(":ma_chuyenbay", $this->ma_chuyenbay);
        $stmt->bindParam(":ma_hang", $this->ma_hang);
        $stmt->bindParam(":hang_hang_khong", $this->hang_hang_khong);
        $stmt->bindValue(":may_bay_id", $this->may_bay_id, $this->may_bay_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindParam(":diem_di", $this->diem_di);
        $stmt->bindParam(":diem_den", $this->diem_den);
        $stmt->bindParam(":gio_khoihanh", $this->gio_khoihanh);
        $stmt->bindParam(":gio_hacanh", $this->gio_hacanh);
        // Nếu chưa phân công cổng/đường băng thì gửi NULL thật xuống MySQL.
        $stmt->bindValue(":ma_cong", $this->ma_cong, $this->ma_cong === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":ma_duong_bang", $this->ma_duong_bang, $this->ma_duong_bang === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindParam(":trang_thai", $this->trang_thai);

        return $stmt->execute();
    }

    // Cập nhật thông tin chuyến bay
    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function update() {
        // Cập nhật theo ID, đồng thời giữ liên kết hạ tầng của chuyến bay.
        $query = "UPDATE " . $this->table_name . " SET ma_chuyenbay = :ma_chuyenbay, ma_hang = :ma_hang, hang_hang_khong = :hang_hang_khong, may_bay_id = :may_bay_id, diem_di = :diem_di, diem_den = :diem_den, gio_khoihanh = :gio_khoihanh, gio_hacanh = :gio_hacanh, ma_cong = :ma_cong, ma_duong_bang = :ma_duong_bang, trang_thai = :trang_thai WHERE id = :id";
        $stmt = $this->conn->prepare($query);

        // ID xác định chính xác dòng chuyến bay cần cập nhật.
        $stmt->bindParam(":id", $this->id);
        $stmt->bindParam(":ma_chuyenbay", $this->ma_chuyenbay);
        $stmt->bindParam(":ma_hang", $this->ma_hang);
        $stmt->bindParam(":hang_hang_khong", $this->hang_hang_khong);
        $stmt->bindValue(":may_bay_id", $this->may_bay_id, $this->may_bay_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindParam(":diem_di", $this->diem_di);
        $stmt->bindParam(":diem_den", $this->diem_den);
        $stmt->bindParam(":gio_khoihanh", $this->gio_khoihanh);
        $stmt->bindParam(":gio_hacanh", $this->gio_hacanh);
        $stmt->bindValue(":ma_cong", $this->ma_cong, $this->ma_cong === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(":ma_duong_bang", $this->ma_duong_bang, $this->ma_duong_bang === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindParam(":trang_thai", $this->trang_thai);

        return $stmt->execute();
    }

    // Xóa chuyến bay
    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    public function delete() {
        // Xóa theo ID; rowCount kiểm tra có dòng nào thật sự bị xóa hay không.
        $query = "DELETE FROM " . $this->table_name . " WHERE id = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(":id", $this->id);
        return $stmt->execute() && $stmt->rowCount() > 0;
    }
}
?>