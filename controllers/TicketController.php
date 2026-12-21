<?php
/*
 * Vai trò chính:
 * File TicketController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/**
 * Quản lý vé, check-in và các quy tắc liên quan tới chuyến bay/hành khách.
 */
class TicketController
{
    private Database $database;
    private ?PDO $connection = null;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(Database $database)
    {
        // Nhận kết nối từ API để mọi truy vấn trong request dùng cùng cấu hình.
        $this->database = $database;
    }

    /** Xử lý truy vấn danh sách hoặc thao tác vé theo action của request. */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        // OPTIONS là yêu cầu kiểm tra trước của trình duyệt, không xử lý nghiệp vụ vé.
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        $db = null;
        try {
            $db = $this->database->getConnection();
            $this->connection = $db;
            $repository = new TicketRepository($db);

            if ($method === "GET") {
                if (isset($_GET["seat_map"])) {
                    $flightCode = $_GET["seat_map"];
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if (!is_string($flightCode) || trim($flightCode) === "" || mb_strlen(trim($flightCode), "UTF-8") > 50) {
                        $this->respond("error", "Mã chuyến bay không hợp lệ.", null, 400);
                    }
                    $this->respond("success", "", $repository->findSeats(trim($flightCode)));
                }

                $this->respond("success", "", $repository->findAll());
            }

            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
            }

            $data = json_decode(file_get_contents("php://input"));
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
            }

            $action = $data->action ?? "";
            // Kiểm tra tên thao tác trước khi chạy nhánh xử lý để loại yêu cầu lạ.
            if (!in_array($action, ["create", "update", "check_in", "cancel", "delete"], true)) {
                $this->respond("error", "Thao tác không hợp lệ.", null, 400);
            }

            $id = null;
            $currentTicket = null;
            if ($action !== "create") {
                // Với thao tác trên vé cũ, đọc trạng thái vé và chuyến bay để xác thực quy tắc.
                $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    $this->respond("error", "ID vé không hợp lệ.", null, 400);
                }
                $currentTicket = $repository->findForAction($id);
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if (!$currentTicket) {
                    $this->respond("error", "Không tìm thấy vé cần xử lý.", null, 404);
                }
            }

            if ($action === "check_in") {
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($currentTicket["trang_thai"] !== "Da dat") {
                    $this->respond("error", "Chỉ vé đã đặt mới được làm thủ tục check-in.", null, 409);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($currentTicket["flight_status"] === "Huy" || strtotime($currentTicket["gio_khoihanh"]) <= time()) {
                    $this->respond("error", "Không thể check-in cho chuyến bay đã hủy hoặc đã khởi hành.", null, 409);
                }

                $db->beginTransaction();
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($currentTicket["payment_status"] !== "Da thanh toan") {
                    $paymentMethod = $data->payment_method ?? null;
                    if (!is_string($paymentMethod) || !in_array($paymentMethod, ["Tien mat", "Chuyen khoan QR"], true)) {
                        $this->respond("error", "Chọn phương thức thanh toán tại quầy check-in.", null, 400);
                    }
                    if (($data->payment_confirmed ?? false) !== true) {
                        $this->respond("error", "Nhân viên cần xác nhận đã nhận đủ tiền trước khi check-in.", null, 409);
                    }

                    // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                    if ($currentTicket["payment_id"] !== null) {
                        if (
                            $currentTicket["payment_status"] !== "Cho xac nhan"
                            || $currentTicket["payment_method"] !== $paymentMethod
                            || number_format((float) $currentTicket["payment_amount"], 2, ".", "")
                                !== number_format((float) $currentTicket["gia_ve"], 2, ".", "")
                        ) {
                            $this->respond("error", "Khoản thanh toán chờ xác nhận không khớp vé hoặc phương thức đã chọn.", null, 409);
                        }
                        if (!$repository->confirmPayment($id, "Nhan vien")) {
                            $this->respond("error", "Trạng thái thanh toán đã thay đổi. Hãy tải lại danh sách.", null, 409);
                        }
                    } else {
                        $repository->recordPayment(
                            $id,
                            $paymentMethod,
                            number_format((float) $currentTicket["gia_ve"], 2, ".", ""),
                            "Nhan vien"
                        );
                    }
                }
                if (!$repository->checkIn($id)) {
                    $this->respond("error", "Trạng thái vé đã thay đổi. Hãy tải lại danh sách.", null, 409);
                }
                $db->commit();
                $this->respond("success", "Đã ghi nhận thanh toán và hoàn tất check-in.");
            }

            if ($action === "cancel") {
                // Chỉ vé chưa check-in mới được hủy; cập nhật trạng thái thay vì xóa lịch sử.
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($currentTicket["trang_thai"] !== "Da dat") {
                    $this->respond("error", "Chỉ vé đã đặt mới có thể hủy.", null, 409);
                }
                if (!$repository->cancel($id)) {
                    $this->respond("error", "Trạng thái vé đã thay đổi. Hãy tải lại danh sách.", null, 409);
                }
                $this->respond("success", "Đã hủy vé.");
            }

            if ($action === "delete") {
                // Chỉ cho xóa vé đang đặt; vé đã check-in/hủy cần được giữ lại làm lịch sử.
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($currentTicket["trang_thai"] !== "Da dat") {
                    $this->respond("error", "Chỉ vé đang ở trạng thái đã đặt mới có thể xóa. Vé đã check-in hoặc đã hủy được giữ để bảo toàn lịch sử.", null, 409);
                }
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if ($currentTicket["payment_id"] !== null) {
                    $this->respond("error", "Vé có lịch sử thanh toán không thể xóa. Hãy hủy vé để giữ lại lịch sử giao dịch.", null, 409);
                }
                if (!$repository->deleteBooked($id)) {
                    $this->respond("error", "Trạng thái vé đã thay đổi. Hãy tải lại danh sách.", null, 409);
                }
                $this->respond("success", "Xóa vé thành công.");
            }

            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($action === "update" && $currentTicket["trang_thai"] !== "Da dat") {
                $this->respond("error", "Chỉ vé đã đặt mới có thể chỉnh sửa.", null, 409);
            }

            // Kiểm tra thông tin bắt buộc và giá vé trước khi tra cứu các bản ghi liên quan.
            $flightCode = $this->requiredText($data, "ma_chuyenbay", "mã chuyến bay", 50);
            $requestedTicketClass = $data->hang_ve ?? ($action === "update" ? $currentTicket["hang_ve"] : "Pho thong");
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if (!is_string($requestedTicketClass) || SeatPricing::priceForClass($requestedTicketClass) === null) {
                $this->respond("error", "Vui lòng chọn hạng vé hợp lệ.", null, 400);
            }
            $newPassenger = $action === "create" && isset($data->new_passenger) && is_object($data->new_passenger)
                ? $data->new_passenger
                : null;
            $passengerCode = $newPassenger === null
                ? $this->requiredText($data, "ma_hk", "hành khách", 20)
                : null;
            $seat = strtoupper($this->requiredText($data, "so_ghe", "số ghế", 10));
            if (!preg_match('/^0*([1-9][0-9]{0,2})([A-J])$/', $seat, $requestedSeatParts)) {
                $this->respond("error", "Số ghế phải theo dạng như 12A.", null, 400);
            }
            $seat = (string) ((int) $requestedSeatParts[1]) . $requestedSeatParts[2];

            $paymentMethod = null;
            if ($action === "create") {
                $paymentMethod = $data->payment_method ?? null;
                if (!is_string($paymentMethod) || !in_array($paymentMethod, ["Tien mat", "Chuyen khoan QR"], true)) {
                    $this->respond("error", "Vui lòng chọn phương thức thanh toán hợp lệ.", null, 400);
                }
                if (($data->payment_confirmed ?? false) !== true) {
                    $this->respond("error", "Cần xác nhận đã nhận tiền thực tế trước khi tạo vé.", null, 409);
                }
                if ($newPassenger !== null) {
                    $this->requiredText($newPassenger, "ho_ten", "họ và tên hành khách", 100);
                    $this->requiredText($newPassenger, "cccd_passport", "CCCD/hộ chiếu", 30);
                    $this->optionalPassengerText($newPassenger, "quoc_tich", 80);
                    $this->optionalPassengerText($newPassenger, "so_dien_thoai", 20);
                    $email = $this->optionalPassengerText($newPassenger, "email", 100);
                    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $this->respond("error", "Địa chỉ email hành khách không hợp lệ.", null, 400);
                    }
                }
            }

            $flight = $repository->findFlight($flightCode);
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if (!$flight) {
                $this->respond("error", "Không tìm thấy chuyến bay được chọn.", null, 400);
            }
            $keepingCurrentFlight = $action === "update" && $currentTicket["ma_chuyenbay"] === $flightCode;
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if (!$keepingCurrentFlight && !SeatPricing::isBookingOpen(
                (string) $flight["trang_thai"],
                (string) $flight["gio_khoihanh"]
            )) {
                $this->respond("error", "Chỉ có thể bán vé khi chuyến bay còn hơn 30 phút và chưa bị hủy.", null, 409);
            }

            $db->beginTransaction();
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if (!$repository->lockFlight($flightCode)) {
                $this->respond("error", "Chuyến bay không còn tồn tại.", null, 409);
            }
            $flight = $repository->findFlight($flightCode);
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if (!$flight) {
                $this->respond("error", "Chuyến bay không còn tồn tại.", null, 409);
            }
            // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
            if (!$keepingCurrentFlight && !SeatPricing::isBookingOpen(
                (string) $flight["trang_thai"],
                (string) $flight["gio_khoihanh"]
            )) {
                $this->respond("error", "Chỉ có thể bán vé khi chuyến bay còn hơn 30 phút và chưa bị hủy.", null, 409);
            }

            $capacity = SeatPricing::effectiveCapacity($repository->findCapacity($flightCode));
            if (SeatPricing::indexForSeat($seat, $capacity) === null) {
                $this->respond("error", "Số ghế vượt quá sức chứa của máy bay được phân công.", null, 400);
            }
            $ticketClass = SeatPricing::classForSeat($seat, $capacity);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($ticketClass === null) {
                $this->respond("error", "Hạng vé không hợp lệ với ghế đã chọn.", null, 400);
            }
            $isPaidEdit = $action === "update" && $currentTicket["payment_id"] !== null;
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if (!$isPaidEdit && $requestedTicketClass !== $ticketClass) {
                $this->respond("error", "Hạng vé phải khớp với khu vực ghế đã chọn.", null, 400);
            }
            if ($isPaidEdit) {
                $sameSeat = $this->normalizeSeatCode($seat) === $this->normalizeSeatCode((string) $currentTicket["so_ghe"]);
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if (!$sameSeat && $ticketClass !== $currentTicket["hang_ve"]) {
                    $this->respond("error", "Không thể đổi hạng ghế của vé có lịch sử thanh toán. Hãy chọn ghế cùng hạng.", null, 409);
                }
                $ticketClass = (string) $currentTicket["hang_ve"];
                $price = number_format((float) $currentTicket["gia_ve"], 2, ".", "");
            } else {
                $fare = $action === "create"
                    ? SeatPricing::priceForFlightClass($flight, $ticketClass)
                    : SeatPricing::priceForClass($ticketClass);
                $price = number_format((float) $fare, 2, ".", "");
            }

            if ($passengerCode !== null) {
                $passengerStatus = $repository->findPassengerStatus($passengerCode);
                if ($passengerStatus === null) {
                    $this->respond("error", "Không tìm thấy hành khách được chọn.", null, 400);
                }
                $keepingCurrentPassenger = $action === "update" && $currentTicket["ma_hk"] === $passengerCode;
                if ($passengerStatus !== "Active" && !$keepingCurrentPassenger) {
                    $this->respond("error", "Không thể cấp vé cho hồ sơ hành khách đã ngừng hoạt động.", null, 409);
                }
            }

            // Cùng một ghế có thể dùng ở chuyến khác, nhưng không được trùng trong một chuyến.
            // Vé đã hủy không chiếm chỗ; khi sửa thì bỏ qua chính vé đang được cập nhật.
            $requestedSeat = $this->normalizeSeatCode($seat);
            foreach ($repository->findReservedSeats($flightCode, $action === "create" ? 0 : $id) as $reservedSeat) {
                if ($this->normalizeSeatCode((string) $reservedSeat) === $requestedSeat) {
                    $this->respond("error", "Ghế này đã được đặt trên chuyến bay đã chọn.", null, 409);
                }
            }

            if ($action === "create") {
                // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                if ($repository->countActiveTickets($flightCode) >= $capacity) {
                    $this->respond("error", "Chuyến bay đã hết sức chứa ghế.", null, 409);
                }

                // Giao dịch database bảo đảm hành khách, vé và khoản thanh toán cùng thành công hoặc cùng bị hủy.
                if ($newPassenger !== null) {
                    $passengerCode = $this->createPassenger($repository, $newPassenger);
                }
                $bookingCode = $this->bookingCode();
                $ticket = new Ticket($flightCode, $passengerCode, $ticketClass, $seat, $price, $bookingCode);
                $created = $repository->createTicket($ticket);
                $repository->recordPayment($created["id"], $paymentMethod, $price, "Nhan vien");
                if (!$repository->checkIn($created["id"])) {
                    $this->respond("error", "Không thể ghi nhận check-in cho vé vừa tạo.", null, 409);
                }
                $db->commit();
                $this->respond("success", "Đã ghi nhận thanh toán và hoàn tất check-in.", [
                    "id" => $created["id"],
                    "ma_ve" => $created["ma_ve"],
                    "ma_dat_cho" => $created["ma_dat_cho"],
                    "ma_hk" => $passengerCode,
                ]);
            }

            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($currentTicket["payment_id"] !== null
                && number_format((float) $currentTicket["payment_amount"], 2, ".", "") !== $price) {
                $this->respond("error", "Không thể thay đổi giá vé khi vé đã có lịch sử thanh toán.", null, 409);
            }

            // Chỉ sửa vé còn ở trạng thái đã đặt; vé đã check-in/hủy được giữ làm lịch sử.
            $ticket = new Ticket($flightCode, $passengerCode, $ticketClass, $seat, $price);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($repository->updateBooked($id, $ticket) === 0) {
                $this->respond("error", "Không có thay đổi hoặc trạng thái vé đã đổi. Hãy tải lại danh sách.", null, 409);
            }
            $db->commit();
            $this->respond("success", "Cập nhật vé thành công.");
        } catch (PDOException $exception) {
            // Hoàn tác giao dịch khi lỗi SQL và chuyển lỗi ràng buộc thành thông báo phù hợp.
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Mã vé, mã đặt chỗ hoặc thông tin liên kết bị trùng hoặc không hợp lệ.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý vé.", null, 500);
        } catch (Throwable $exception) {
            // Hoàn tác nếu giao dịch tạo vé còn mở, rồi ghi lỗi kỹ thuật vào log máy chủ.
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý vé.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, string $label, int $maxLength): string
    {
        // Xác thực trường chuỗi bắt buộc trước khi dùng trong câu lệnh SQL.
        if (!isset($data->$field) || !is_string($data->$field)) {
            $this->respond("error", "Vui lòng nhập " . $label . ".", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "" || mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " không hợp lệ hoặc vượt quá giới hạn.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đặt vé và yêu cầu của khách hàng.
    private function bookingCode(): string
    {
        // PNR là mã đặt chỗ; bỏ ký tự dễ nhầm (O/0, I/1) khi đọc bằng mắt.
        $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        $suffix = "";
        for ($index = 0; $index < 7; $index++) {
            $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return "PNR" . $suffix;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function normalizeSeatCode(string $seat): string
    {
        $seat = strtoupper(trim($seat));
        if (preg_match('/^0*([1-9][0-9]*)([A-J])$/', $seat, $parts)) {
            return (string) ((int) $parts[1]) . $parts[2];
        }
        return $seat;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function optionalPassengerText(object $data, string $field, int $maxLength): ?string
    {
        $value = $data->{$field} ?? null;
        if ($value === null || (is_string($value) && trim($value) === "")) {
            return null;
        }
        if (!is_string($value) || mb_strlen(trim($value), "UTF-8") > $maxLength) {
            $this->respond("error", "Dữ liệu hành khách trường " . $field . " không hợp lệ.", null, 400);
        }
        return trim($value);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    private function createPassenger(TicketRepository $repository, object $passenger): string
    {
        $name = $this->requiredText($passenger, "ho_ten", "họ và tên hành khách", 100);
        $identity = $this->requiredText($passenger, "cccd_passport", "CCCD/hộ chiếu", 30);
        $nationality = $this->optionalPassengerText($passenger, "quoc_tich", 80) ?? "Việt Nam";
        $phone = $this->optionalPassengerText($passenger, "so_dien_thoai", 20);
        $email = $this->optionalPassengerText($passenger, "email", 100);
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond("error", "Địa chỉ email hành khách không hợp lệ.", null, 400);
        }

        $newPassenger = new Passenger($name, $identity, $nationality, $phone, $email);
        return $repository->createPassenger($newPassenger);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): void
    {
        // Chuẩn hóa response JSON cho mọi nhánh của API vé.
        if ($this->connection instanceof PDO && $this->connection->inTransaction()) {
            try {
                $this->connection->rollBack();
            } catch (Throwable $exception) {
                error_log((string) $exception);
            }
        }
        http_response_code($httpStatus);
        $response = ["status" => $status];
        if ($message !== "") {
            $response["message"] = $message;
        }
        if ($data !== null) {
            $response["data"] = $data;
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
