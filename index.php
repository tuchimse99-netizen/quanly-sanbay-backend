<!--
    Giao diện HTML thử nghiệm cũ cho lịch chuyến bay, độc lập với frontend React/Vite.
    Các chức năng chính hiện được cung cấp qua thư mục api/ cho React sử dụng.
-->
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hệ Thống Quản Lý Sân Bay</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container my-5">
        <!-- Phần tiêu đề và nút mở hộp thoại thêm chuyến bay. -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold text-primary">✈ Quản Lý Chuyến Bay</h2>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#flightModal" onclick="resetForm()">+ Thêm Chuyến Bay</button>
        </div>

        <!-- Bảng hiển thị dữ liệu chuyến bay; JavaScript sẽ điền các dòng vào tbody. -->
        <div class="card shadow-sm">
            <div class="card-body">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Mã Chuyến Bay</th>
                            <th>Hãng Hàng Không</th>
                            <th>Hành Trình</th>
                            <th>Khởi Hành</th>
                            <th>Cổng</th>
                            <th>Trạng Thái</th>
                            <th class="text-center">Thao Tác</th>
                        </tr>
                    </thead>
                    <tbody id="flightTableBody">
                        <!-- Dữ liệu sẽ được load tự động bằng JavaScript -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Hộp thoại (modal) dùng chung cho thêm mới và sửa chuyến bay. -->
    <div class="modal fade" id="flightModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form id="flightForm">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="modalTitle">Thêm Chuyến Bay Mới</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" id="flightId">
                        <div class="mb-3">
                            <label class="form-label">Mã chuyến bay</label>
                            <input type="text" class="form-control" id="ma_chuyenbay" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Hãng hàng không</label>
                            <input type="text" class="form-control" id="hang_hang_khong" required>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Điểm đi</label>
                                <input type="text" class="form-control" id="diem_di" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Điểm đến</label>
                                <input type="text" class="form-control" id="diem_den" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Giờ khởi hành</label>
                                <input type="datetime-local" class="form-control" id="gio_khoihanh" required>
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Giờ hạ cánh</label>
                                <input type="datetime-local" class="form-control" id="gio_hacanh" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-6 mb-3">
                                <label class="form-label">Mã cổng (Gate)</label>
                                <input type="text" class="form-control" id="ma_cong">
                            </div>
                            <div class="col-6 mb-3">
                                <label class="form-label">Trạng thái</label>
                                <select class="form-select" id="trang_thai">
                                    <option value="Dung gio">Đúng giờ</option>
                                    <option value="Hoan">Hoãn</option>
                                    <option value="Huy">Hủy</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Đóng</button>
                        <button type="submit" class="btn btn-primary">Lưu Dữ Liệu</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Bootstrap cung cấp modal; đoạn JavaScript phía dưới gọi PHP và cập nhật giao diện. -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const apiUrl = 'api/flight_api.php';
        let flightModal;

        document.addEventListener('DOMContentLoaded', () => {
            // Chỉ chạy sau khi HTML đã tải xong; khởi tạo hộp thoại và tải lịch bay ban đầu.
            flightModal = new bootstrap.Modal(document.getElementById('flightModal'));
            loadFlights();

            document.getElementById('flightForm').addEventListener('submit', function(e) {
                e.preventDefault();
                saveFlight();
            });
        });

        // Gọi API PHP để lấy dữ liệu, sau đó dựng lại các dòng trong bảng.
        function loadFlights() {
            fetch(apiUrl)
                .then(res => res.json())
                .then(res => {
                    // Xóa các dòng cũ trước khi hiển thị kết quả mới nhất.
                    const tbody = document.getElementById('flightTableBody');
                    tbody.innerHTML = '';
                    if (res.status === 'success' && res.data.length > 0) {
                        // Mỗi đối tượng trong res.data tương ứng một chuyến bay trong database.
                        res.data.forEach(item => {
                            tbody.innerHTML += `
                                <tr>
                                    <td>${item.id}</td>
                                    <td><span class="badge bg-secondary">${item.ma_chuyenbay}</span></td>
                                    <td class="fw-semibold">${item.hang_hang_khong}</td>
                                    <td>${item.diem_di} → ${item.diem_den}</td>
                                    <td>${item.gio_khoihanh}</td>
                                    <td>${item.ma_cong || 'N/A'}</td>
                                    <td><span class="badge bg-${item.trang_thai === 'Dung gio' ? 'success' : (item.trang_thai === 'Hoan' ? 'warning' : 'danger')}">${item.trang_thai}</span></td>
                                    <td class="text-center">
                                        <button class="btn btn-warning btn-sm me-1" onclick='editFlight(${JSON.stringify(item)})'>Sửa</button>
                                        <button class="btn btn-danger btn-sm" onclick="deleteFlight(${item.id})">Xóa</button>
                                    </td>
                                </tr>
                            `;
                        });
                    } else {
                        tbody.innerHTML = `<tr><td colspan="8" class="text-center text-muted py-3">Chưa có dữ liệu chuyến bay nào.</td></tr>`;
                    }
                });
        }

        // Xóa dữ liệu cũ trong form và chuyển hộp thoại về chế độ thêm mới.
        function resetForm() {
            document.getElementById('flightForm').reset();
            document.getElementById('flightId').value = '';
            document.getElementById('modalTitle').innerText = 'Thêm Chuyến Bay Mới';
        }

        // Đọc dữ liệu trên form; nếu có ID thì sửa, nếu chưa có ID thì thêm chuyến.
        // Gửi yêu cầu nền (AJAX) tới PHP nên trang không phải tải lại hoàn toàn.
        function saveFlight() {
            const id = document.getElementById('flightId').value;
            // Tên các trường phải khớp với dữ liệu mà FlightController đọc.
            const data = {
                action: id ? 'update' : 'create',
                id: id ? parseInt(id) : null,
                ma_chuyenbay: document.getElementById('ma_chuyenbay').value,
                hang_hang_khong: document.getElementById('hang_hang_khong').value,
                diem_di: document.getElementById('diem_di').value,
                diem_den: document.getElementById('diem_den').value,
                gio_khoihanh: document.getElementById('gio_khoihanh').value,
                gio_hacanh: document.getElementById('gio_hacanh').value,
                ma_cong: document.getElementById('ma_cong').value,
                trang_thai: document.getElementById('trang_thai').value
            };

            // Gửi đối tượng JSON tới API; sau khi lưu thành công đóng modal và tải lại bảng.
            fetch(apiUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(data)
            })
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success') {
                    flightModal.hide();
                    loadFlights(); // Tự động load lại bảng dữ liệu trên giao diện chính mà không nhảy trang
                } else {
                    alert(res.message);
                }
            });
        }

        // Đưa dữ liệu của dòng được chọn trở lại các ô form để người dùng chỉnh sửa.
        function editFlight(item) {
            document.getElementById('flightId').value = item.id;
            document.getElementById('ma_chuyenbay').value = item.ma_chuyenbay;
            document.getElementById('hang_hang_khong').value = item.hang_hang_khong;
            document.getElementById('diem_di').value = item.diem_di;
            document.getElementById('diem_den').value = item.diem_den;
            document.getElementById('gio_khoihanh').value = item.gio_khoihanh.replace(' ', 'T');
            document.getElementById('gio_hacanh').value = item.gio_hacanh.replace(' ', 'T');
            document.getElementById('ma_cong').value = item.ma_cong;
            document.getElementById('trang_thai').value = item.trang_thai;
            document.getElementById('modalTitle').innerText = 'Sửa Thông Tin Chuyến Bay';
            flightModal.show();
        }

        // Hỏi xác nhận trước, sau đó yêu cầu PHP xóa chuyến và làm mới bảng nếu thành công.
        function deleteFlight(id) {
            if (confirm('Bạn có chắc chắn muốn xóa chuyến bay này?')) {
                fetch(apiUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', id: id })
                })
                .then(res => res.json())
                .then(res => {
                    if (res.status === 'success') {
                        loadFlights(); // Cập nhật lại giao diện ngay lập tức
                    } else {
                        alert(res.message);
                    }
                });
            }
        }
    </script>
</body>
</html>