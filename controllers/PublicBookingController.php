<?php
/*
 * Vai trò chính:
 * File PublicBookingController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

final class PublicBookingController
{
    private ?PDO $connection = null;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method, bool $manage = false): void
    {
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }
        if ($method === "POST" && !$manage) {
            PublicApiRateLimiter::enforce(
                "airport_public_booking_rate_limits.json",
                5,
                null,
                "Bạn đã gửi quá nhiều yêu cầu đặt vé. Vui lòng thử lại sau.",
                "booking"
            );
        }

        $db = null;
        try {
            $db = $this->database->getConnection();
            $this->connection = $db;
            $repository = new PublicBookingRepository($db);

            if ($method === "GET") {
                if ($manage) {
                    $this->respond("success", "", $repository->findRequests());
                }

                if (isset($_GET["seat_map"])) {
                    $flightCode = $_GET["seat_map"];
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if (!is_string($flightCode) || trim($flightCode) === "" || mb_strlen(trim($flightCode), "UTF-8") > 50) {
                        $this->respond("error", "Mã chuyến bay không hợp lệ.", null, 400);
                    }
                    $flight = $repository->findFlightForSeatMap(trim($flightCode));
                    // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
                    if (!$flight || !SeatPricing::isBookingOpen(
                        (string) $flight["trang_thai"],
                        (string) $flight["gio_khoihanh"]
                    )) {
                        $this->respond("error", "Chuyến bay không còn nhận đặt chỗ.", null, 404);
                    }
                    $capacity = SeatPricing::effectiveCapacity($flight["so_ghe"]);
                    $this->respond("success", "", [
                        "capacity" => $capacity,
                        "reservations" => $repository->findReservations(trim($flightCode)),
                    ]);
                }

                $this->respond("success", "", $repository->findAvailableFlights());
            }

            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
            }

            if (!$manage) {
                $this->createRequest($db, $repository);
            }
            $this->reviewRequest($db, $repository);
        } catch (PDOException $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Dữ liệu đã được xử lý hoặc bị trùng. Tải lại rồi thử lại.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý yêu cầu đặt vé.", null, 500);
        } catch (Throwable $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý yêu cầu đặt vé.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    private function createRequest(PDO $db, PublicBookingRepository $repository): never
    {
        $data = $this->readPayload();
        if (isset($data->website) && is_string($data->website) && trim($data->website) !== "") {
            $this->respond("error", "Không thể gửi yêu cầu này.", null, 400);
        }

        $flightCode = $this->requiredText($data, "ma_chuyenbay", "chuyến bay", 50);
        $phone = $this->optionalText($data, "so_dien_thoai", "số điện thoại", 20);
        $email = $this->optionalText($data, "email", "email", 100);
        if ($phone === null && $email === null) {
            $this->respond("error", "Vui lòng cung cấp số điện thoại hoặc email để nhân viên liên hệ.", null, 400);
        }
        if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->respond("error", "Địa chỉ email không hợp lệ.", null, 400);
        }

        $paymentMethod = $data->phuong_thuc_thanh_toan ?? "Chuyen khoan QR";
        if (!is_string($paymentMethod) || $paymentMethod !== "Chuyen khoan QR") {
            $this->respond("error", "Đặt vé trực tuyến chỉ hỗ trợ chuyển khoản QR.", null, 400);
        }
        $paymentMemo = null;
        $reportedPaymentAmount = null;
        if ($paymentMethod === "Chuyen khoan QR") {
            if (!is_numeric($data->so_tien_chuyen_khoan ?? null) || (float) $data->so_tien_chuyen_khoan <= 0) {
                $this->respond("error", "Số tiền chuyển khoản không hợp lệ.", null, 400);
            }
            $reportedPaymentAmount = (float) $data->so_tien_chuyen_khoan;
        }

        $rawPassengers = $data->passengers ?? null;
        if ($rawPassengers === null) {
            $rawPassengers = [$data];
        }
        if (!is_array($rawPassengers) || count($rawPassengers) < 1 || count($rawPassengers) > 9) {
            $this->respond("error", "Mỗi yêu cầu cần có từ 1 đến 9 hành khách.", null, 400);
        }

        $customerAccountId = $this->activeCustomerAccountId($db);
        $savePassengerProfiles = ($data->save_passenger_profiles ?? false) === true;
        if ($savePassengerProfiles && $customerAccountId === null) {
            $this->respond("error", "Vui lòng đăng nhập để lưu hồ sơ hành khách.", null, 401);
        }

        $passengers = [];
        $identities = [];
        $requestedSeats = [];
        foreach ($rawPassengers as $index => $rawPassenger) {
            if (!is_object($rawPassenger)) {
                $this->respond("error", "Thông tin hành khách thứ " . ($index + 1) . " không hợp lệ.", null, 400);
            }
            $name = $this->requiredText($rawPassenger, "ho_ten", "họ và tên hành khách", 100);
            $identity = $this->requiredText($rawPassenger, "cccd_passport", "CCCD/hộ chiếu", 30);
            $nationality = $this->optionalText($rawPassenger, "quoc_tich", "quốc tịch", 80) ?? "Việt Nam";
            $dateOfBirth = $this->optionalText($rawPassenger, "ngay_sinh", "ngày sinh", 10);
            if ($dateOfBirth !== null) {
                $birthDate = DateTimeImmutable::createFromFormat("!Y-m-d", $dateOfBirth);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (
                    !$birthDate
                    || ($dateErrors !== false && ($dateErrors["warning_count"] > 0 || $dateErrors["error_count"] > 0))
                    || $birthDate->format("Y-m-d") !== $dateOfBirth
                    || $birthDate > new DateTimeImmutable("today")
                ) {
                    $this->respond("error", "Ngày sinh của hành khách thứ " . ($index + 1) . " không hợp lệ.", null, 400);
                }
            }
            $gender = $this->optionalText($rawPassenger, "gioi_tinh", "giới tính", 10);
            if ($gender !== null && !in_array($gender, ["Nam", "Nu", "Khac"], true)) {
                $this->respond("error", "Giới tính của hành khách thứ " . ($index + 1) . " không hợp lệ.", null, 400);
            }
            $requestedDocumentType = $this->optionalText($rawPassenger, "loai_giay_to", "loại giấy tờ", 20);
            if ($requestedDocumentType !== null && $requestedDocumentType !== "CCCD") {
                $this->respond("error", "Chỉ hỗ trợ giấy tờ CCCD cho các chuyến bay nội địa.", null, 400);
            }
            $documentType = "CCCD";
            if ($savePassengerProfiles && ($dateOfBirth === null || $gender === null || $documentType === null)) {
                $this->respond("error", "Cần nhập đủ ngày sinh, giới tính và giấy tờ để lưu hồ sơ hành khách.", null, 400);
            }

            $preferredSeat = strtoupper($this->requiredText($rawPassenger, "ghe_uu_tien", "ghế", 10));
            if (!preg_match('/^0*([1-9][0-9]{0,2})([A-J])$/', $preferredSeat, $parts)) {
                $this->respond("error", "Số ghế phải theo dạng như 12A.", null, 400);
            }
            $preferredSeat = (string) ((int) $parts[1]) . $parts[2];
            $requestedTicketClass = $rawPassenger->hang_ve ?? null;
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($requestedTicketClass !== null && (!is_string($requestedTicketClass) || SeatPricing::priceForClass($requestedTicketClass) === null)) {
                $this->respond("error", "Hạng vé không hợp lệ.", null, 400);
            }

            $normalizedIdentity = mb_strtoupper($identity, "UTF-8");
            $normalizedSeat = $this->normalizeSeatCode($preferredSeat);
            if (isset($identities[$normalizedIdentity])) {
                $this->respond("error", "Mỗi hành khách trong yêu cầu cần có giấy tờ riêng biệt.", null, 400);
            }
            if (isset($requestedSeats[$normalizedSeat])) {
                $this->respond("error", "Mỗi hành khách cần chọn một ghế khác nhau.", null, 400);
            }
            $identities[$normalizedIdentity] = true;
            $requestedSeats[$normalizedSeat] = true;
            $passengers[] = [
                "name" => $name,
                "identity" => $identity,
                "nationality" => $nationality,
                "date_of_birth" => $dateOfBirth,
                "gender" => $gender,
                "document_type" => $documentType,
                "requested_ticket_class" => $requestedTicketClass,
                "seat" => $preferredSeat,
            ];
        }

        $db->beginTransaction();
        $flight = $this->lockBookableFlight($repository, $flightCode, true);
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if ($repository->countActiveTickets($flightCode) + count($passengers) > $flight["suc_chua"]) {
            $this->respond("error", "Chuyến bay không còn đủ chỗ cho toàn bộ hành khách trong yêu cầu.", null, 409);
        }
        $expectedPaymentAmount = 0;
        foreach ($passengers as &$passenger) {
            $seatIndex = SeatPricing::indexForSeat($passenger["seat"], $flight["suc_chua"]);
            if ($seatIndex === null) {
                $this->respond("error", "Một trong các ghế vượt quá sức chứa của máy bay được phân công.", null, 400);
            }
            $ticketClass = SeatPricing::classForSeat($passenger["seat"], $flight["suc_chua"]);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($ticketClass === null || (
                $passenger["requested_ticket_class"] !== null
                && $passenger["requested_ticket_class"] !== $ticketClass
            )) {
                $this->respond("error", "Hạng vé phải khớp với khu vực ghế đã chọn.", null, 400);
            }
            $passenger["ticket_class"] = $ticketClass;
            $passenger["fare"] = SeatPricing::priceForFlightClass($flight, $ticketClass);
            $expectedPaymentAmount += $passenger["fare"];
        }
        unset($passenger);
        if ($paymentMethod === "Chuyen khoan QR" && abs($reportedPaymentAmount - $expectedPaymentAmount) > 0.001) {
            $this->respond("error", "Số tiền chuyển khoản không khớp với tổng giá vé.", null, 400);
        }
        foreach ($repository->findOccupiedSeatsForUpdate($flightCode) as $reservedSeat) {
            if (isset($requestedSeats[$this->normalizeSeatCode((string) $reservedSeat)])) {
                $this->respond("error", "Ghế này vừa được đặt. Hãy tải lại sơ đồ và chọn ghế khác.", null, 409);
            }
        }
        $groupCode = $this->newRequestGroupCode($repository);
        if ($paymentMethod === "Chuyen khoan QR") {
            $paymentMemo = "Chuyen khoan dat ve may bay truc tuyen";
        }
        foreach ($passengers as $passenger) {
            $request = new PublicBookingRequest(
                $flightCode,
                $passenger["name"],
                $passenger["identity"],
                $passenger["nationality"],
                $phone,
                $email,
                $passenger["ticket_class"],
                $passenger["seat"],
                $passenger["date_of_birth"],
                $passenger["gender"],
                $passenger["document_type"]
            );
            $repository->createRequest(
                $request,
                $groupCode,
                $paymentMethod,
                $paymentMethod === "Chuyen khoan QR" ? "Cho xac nhan" : "Chua thanh toan",
                $paymentMemo,
                null,
                $passenger["fare"],
                $customerAccountId
            );
            if ($savePassengerProfiles && $customerAccountId !== null && $index === 0) {
                $repository->saveCustomerPassengerProfile($customerAccountId, $passenger);
            }
        }
        $db->commit();

        $message = $paymentMethod === "Chuyen khoan QR"
            ? "Đã nhận yêu cầu. Nhân viên sẽ đối chiếu khoản chuyển trước khi ghi nhận thanh toán."
            : "Đã nhận yêu cầu. Nhân viên sẽ xác nhận chỗ trước khi xuất vé.";
        $responseData = [
            "ma_yeu_cau" => $groupCode,
            "so_hanh_khach" => count($passengers),
        ];
        if ($savePassengerProfiles && $customerAccountId !== null) {
            $responseData["saved_profiles"] = $repository->findCustomerPassengerProfiles($customerAccountId);
        }
        $this->respond("success", $message, $responseData, 201);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function reviewRequest(PDO $db, PublicBookingRepository $repository): never
    {
        $data = $this->readPayload();
        $groupCode = $data->group_code ?? null;
        if (is_string($groupCode) && trim($groupCode) !== "") {
            $this->reviewGroup($db, $repository, $data, trim($groupCode));
        }
        $action = $data->action ?? null;
        if (!in_array($action, ["approve", "reject"], true)) {
            $this->respond("error", "Thao tác yêu cầu đặt vé không hợp lệ.", null, 400);
        }
        $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            $this->respond("error", "ID yêu cầu không hợp lệ.", null, 400);
        }

        $db->beginTransaction();
        $request = $repository->findRequestForUpdate($id);
        if (!$request) {
            $this->respond("error", "Không tìm thấy yêu cầu đặt vé.", null, 404);
        }
        if ($request["trang_thai"] !== "Cho xac nhan") {
            $this->respond("error", "Yêu cầu này đã được xử lý.", null, 409);
        }

        if ($action === "reject") {
            $repository->rejectRequest($id);
            $db->commit();
            $this->respond("success", "Đã từ chối yêu cầu đặt vé.");
        }

        $seat = strtoupper($this->requiredText($data, "so_ghe", "số ghế", 10));
        if (!preg_match('/^0*([1-9][0-9]{0,2})([A-J])$/', $seat, $seatParts)) {
            $this->respond("error", "Số ghế phải theo dạng như 12A.", null, 400);
        }
        $seat = (string) ((int) $seatParts[1]) . $seatParts[2];
        $flight = $this->lockBookableFlight($repository, (string) $request["ma_chuyenbay"], true);
        $capacity = $flight["suc_chua"];
        if (SeatPricing::indexForSeat($seat, $capacity) === null) {
            $this->respond("error", "Số ghế vượt quá sức chứa của máy bay được phân công.", null, 400);
        }
        $ticketClass = SeatPricing::classForSeat($seat, $capacity);
        // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
        if ($ticketClass === null || $ticketClass !== $request["hang_ve"]) {
            $this->respond("error", "Hạng vé không hợp lệ với ghế đã chọn.", null, 400);
        }
        $price = number_format((float) $request["gia_ve"], 2, ".", "");

        $this->ensureCapacity($repository, (string) $request["ma_chuyenbay"], $capacity);

        foreach ($repository->findOccupiedSeatsForUpdate((string) $request["ma_chuyenbay"]) as $reservedSeat) {
            if ($this->normalizeSeatCode((string) $reservedSeat) === $this->normalizeSeatCode($seat)) {
                $this->respond("error", "Ghế này vừa được đặt. Hãy chọn ghế khác.", null, 409);
            }
        }

        $passenger = $repository->findPassengerByIdentityForUpdate((string) $request["cccd_passport"]);
        if ($passenger && $passenger["trang_thai"] !== "Active") {
            $this->respond("error", "Hồ sơ hành khách đã ngừng hoạt động, không thể tạo vé.", null, 409);
        }
        $passengerCode = $passenger
            ? (string) $passenger["ma_hk"]
            : $this->createPassenger($repository, $request);

        $bookingCode = $this->bookingCode($repository);
        $paymentConfirmed = (string) $request["trang_thai_thanh_toan"] === "Da thanh toan";
        $paymentPending = (string) $request["trang_thai_thanh_toan"] === "Cho xac nhan";
        if ($paymentPending && (string) $request["phuong_thuc_thanh_toan"] !== "Chuyen khoan QR") {
            $this->respond("error", "Phương thức chuyển khoản đang chờ xác nhận không hợp lệ.", null, 409);
        }
        $paymentSource = (string) ($request["nguon_xac_nhan_thanh_toan"] ?? "Nhan vien");
        $ticket = new Ticket(
            (string) $request["ma_chuyenbay"],
            $passengerCode,
            $ticketClass,
            $seat,
            $price,
            $bookingCode
        );
        $createdTicket = $repository->createTicket($ticket);
        if ($paymentConfirmed) {
            $repository->recordPayment(
                (int) $createdTicket["id"],
                (string) $request["phuong_thuc_thanh_toan"],
                $price,
                $paymentSource
            );
        } elseif ($paymentPending) {
            $repository->recordPendingPayment(
                (int) $createdTicket["id"],
                (string) $request["phuong_thuc_thanh_toan"],
                $price
            );
        }
        // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
        if (!$repository->confirmRequest($id, $createdTicket["id"], $paymentConfirmed, $paymentPending)) {
            $this->respond("error", "Yêu cầu đã được xử lý ở nơi khác. Hãy tải lại danh sách.", null, 409);
        }

        $db->commit();
        $this->respond("success", $paymentConfirmed
            ? ($paymentSource === "Mo phong"
                ? "Đã tạo vé với trạng thái thanh toán thử nghiệm; giao dịch ngân hàng thật chưa được xác minh."
                : "Đã xác nhận yêu cầu và tạo vé đã thanh toán.")
            : ($paymentPending
                ? "Đã xác nhận yêu cầu và tạo vé chờ nhân viên đối chiếu chuyển khoản."
                : "Đã xác nhận yêu cầu và tạo vé chờ thanh toán tại sân bay."), [
            "ma_ve" => $createdTicket["ma_ve"],
            "ma_dat_cho" => $bookingCode,
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function reviewGroup(PDO $db, PublicBookingRepository $repository, object $data, string $groupCode): never
    {
        if (mb_strlen($groupCode, "UTF-8") > 20) {
            $this->respond("error", "Mã nhóm yêu cầu không hợp lệ.", null, 400);
        }
        $action = $data->action ?? null;
        if (!in_array($action, ["approve", "reject"], true)) {
            $this->respond("error", "Thao tác yêu cầu đặt vé không hợp lệ.", null, 400);
        }

        $db->beginTransaction();
        $requests = $repository->findGroupRequestsForUpdate($groupCode);
        if (count($requests) < 1 || count($requests) > 9) {
            $this->respond("error", "Không tìm thấy nhóm yêu cầu hợp lệ.", null, 404);
        }
        foreach ($requests as $request) {
            if ($request["trang_thai"] !== "Cho xac nhan") {
                $this->respond("error", "Nhóm yêu cầu đã được xử lý hoặc chỉ còn một phần đang chờ.", null, 409);
            }
        }

        if ($action === "reject") {
            $repository->rejectGroup($groupCode);
            $db->commit();
            $this->respond("success", "Đã từ chối yêu cầu đặt chỗ của cả nhóm.");
        }

        $paymentMethod = (string) $requests[0]["phuong_thuc_thanh_toan"];
        $paymentStatus = (string) $requests[0]["trang_thai_thanh_toan"];
        $paymentSource = $requests[0]["nguon_xac_nhan_thanh_toan"] === null
            ? "Nhan vien"
            : (string) $requests[0]["nguon_xac_nhan_thanh_toan"];
        foreach ($requests as $request) {
            if (
                (string) $request["phuong_thuc_thanh_toan"] !== $paymentMethod
                || (string) $request["trang_thai_thanh_toan"] !== $paymentStatus
                || (($request["nguon_xac_nhan_thanh_toan"] ?? null) === null
                    ? "Nhan vien"
                    : (string) $request["nguon_xac_nhan_thanh_toan"]) !== $paymentSource
            ) {
                $this->respond("error", "Trạng thái và phương thức thanh toán của nhóm không đồng nhất.", null, 409);
            }
        }
        $paymentConfirmed = $paymentStatus === "Da thanh toan";
        $paymentPending = $paymentStatus === "Cho xac nhan";
        if ($paymentPending && $paymentMethod !== "Chuyen khoan QR") {
            $this->respond("error", "Phương thức chuyển khoản đang chờ xác nhận không hợp lệ.", null, 409);
        }

        $rawSeats = $data->seats ?? null;
        if (!is_array($rawSeats) || count($rawSeats) !== count($requests)) {
            $this->respond("error", "Cần xác nhận ghế riêng cho từng hành khách.", null, 400);
        }
        $seatByRequestId = [];
        foreach ($rawSeats as $seatAssignment) {
            if (!is_object($seatAssignment)) {
                $this->respond("error", "Thông tin ghế xác nhận không hợp lệ.", null, 400);
            }
            $requestId = filter_var($seatAssignment->id ?? null, FILTER_VALIDATE_INT);
            if (!$requestId || $requestId < 1 || isset($seatByRequestId[$requestId])) {
                $this->respond("error", "Mã hành khách trong xác nhận ghế không hợp lệ.", null, 400);
            }
            $seat = strtoupper($this->requiredText($seatAssignment, "so_ghe", "ghế xác nhận", 10));
            if (!preg_match('/^0*([1-9][0-9]{0,2})([A-J])$/', $seat, $parts)) {
                $this->respond("error", "Số ghế phải theo dạng như 12A.", null, 400);
            }
            $seat = (string) ((int) $parts[1]) . $parts[2];
            $seatByRequestId[$requestId] = ["seat" => $seat];
        }

        $flightCode = (string) $requests[0]["ma_chuyenbay"];
        foreach ($requests as $request) {
            if (
                (string) $request["ma_chuyenbay"] !== $flightCode
                || !isset($seatByRequestId[(int) $request["id"]])
            ) {
                $this->respond("error", "Các hành khách phải thuộc cùng chuyến bay và đều có ghế xác nhận.", null, 400);
            }
            $seatByRequestId[(int) $request["id"]]["requested_class"] = (string) $request["hang_ve"];
        }

        $flight = $this->lockBookableFlight($repository, $flightCode, true);
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if ($repository->countActiveTickets($flightCode) + count($requests) > $flight["suc_chua"]) {
            $this->respond("error", "Chuyến bay không còn đủ chỗ cho cả nhóm.", null, 409);
        }

        $requestedSeats = [];
        foreach ($seatByRequestId as &$assignment) {
            $seatIndex = SeatPricing::indexForSeat($assignment["seat"], $flight["suc_chua"]);
            if ($seatIndex === null) {
                $this->respond("error", "Một trong các ghế vượt quá sức chứa của máy bay.", null, 400);
            }
            $ticketClass = SeatPricing::classForSeat($assignment["seat"], $flight["suc_chua"]);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($ticketClass === null || $ticketClass !== $assignment["requested_class"]) {
                $this->respond("error", "Ghế xác nhận phải thuộc hạng vé đã chọn cho từng hành khách.", null, 400);
            }
            $assignment["class"] = $ticketClass;
            $normalizedSeat = $this->normalizeSeatCode($assignment["seat"]);
            if (isset($requestedSeats[$normalizedSeat])) {
                $this->respond("error", "Mỗi hành khách trong nhóm cần một ghế khác nhau.", null, 400);
            }
            $requestedSeats[$normalizedSeat] = true;
        }
        unset($assignment);
        foreach ($repository->findOccupiedSeatsForUpdate($flightCode) as $reservedSeat) {
            if (isset($requestedSeats[$this->normalizeSeatCode((string) $reservedSeat)])) {
                $this->respond("error", "Một trong các ghế vừa được đặt. Hãy tải lại sơ đồ và chọn ghế khác.", null, 409);
            }
        }

        $bookingCode = $this->bookingCode($repository);
        $createdTickets = [];
        foreach ($requests as $request) {
            $assignment = $seatByRequestId[(int) $request["id"]];
            $passengerProfile = new Passenger(
                (string) $request["ho_ten"],
                (string) $request["cccd_passport"],
                (string) $request["quoc_tich"],
                $request["so_dien_thoai"] === null ? null : (string) $request["so_dien_thoai"],
                $request["email"] === null ? null : (string) $request["email"],
                "Active",
                $request["ngay_sinh"] === null ? null : (string) $request["ngay_sinh"],
                $request["gioi_tinh"] === null ? null : (string) $request["gioi_tinh"],
                $request["loai_giay_to"] === null ? null : (string) $request["loai_giay_to"]
            );
            $existingPassenger = $repository->findPassengerByIdentityForUpdate($passengerProfile->identity);
            if ($existingPassenger && $existingPassenger["trang_thai"] !== "Active") {
                $this->respond("error", "Hồ sơ hành khách " . $request["ho_ten"] . " đã ngừng hoạt động.", null, 409);
            }
            if ($existingPassenger) {
                $passengerCode = (string) $existingPassenger["ma_hk"];
                $repository->updatePassengerFromBooking($passengerProfile);
            } else {
                $passengerCode = $repository->createPassengerFromRequest($passengerProfile);
            }

            $price = number_format((float) $request["gia_ve"], 2, ".", "");
            $ticket = new Ticket(
                $flightCode,
                $passengerCode,
                $assignment["class"],
                $assignment["seat"],
                $price,
                $bookingCode
            );
            $createdTicket = $repository->createTicket($ticket);
            if ($paymentConfirmed) {
                $repository->recordPayment((int) $createdTicket["id"], $paymentMethod, $price, $paymentSource);
            } elseif ($paymentPending) {
                $repository->recordPendingPayment((int) $createdTicket["id"], $paymentMethod, $price);
            }
            if (!$repository->confirmRequest(
                (int) $request["id"],
                (int) $createdTicket["id"],
                $paymentConfirmed,
                $paymentPending
            )) {
                $this->respond("error", "Một phần của nhóm đã được xử lý ở nơi khác. Hãy tải lại danh sách.", null, 409);
            }
            $createdTickets[] = $createdTicket["ma_ve"];
        }

        $db->commit();
        $message = $paymentConfirmed
            ? ($paymentSource === "Mo phong"
                ? "Đã tạo vé với trạng thái thanh toán thử nghiệm; giao dịch ngân hàng thật chưa được xác minh."
                : "Đã xác nhận thanh toán và tạo vé cho cả nhóm.")
            : ($paymentPending
                ? "Đã xác nhận cả nhóm và tạo vé chờ nhân viên đối chiếu chuyển khoản."
                : "Đã xác nhận cả nhóm và tạo vé; thanh toán tại sân bay khi check-in.");
        $this->respond("success", $message, [
            "ma_dat_cho" => $bookingCode,
            "so_ve" => count($createdTickets),
            "ma_ve" => $createdTickets,
        ]);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ quản lý và vận hành chuyến bay.
    private function lockBookableFlight(PublicBookingRepository $repository, string $flightCode, bool $lock): array
    {
        $flight = $repository->findFlightForBooking($flightCode, $lock);
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if (!$flight) {
            $this->respond("error", "Không tìm thấy chuyến bay được chọn.", null, 404);
        }
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if (!SeatPricing::isBookingOpen((string) $flight["trang_thai"], (string) $flight["gio_khoihanh"])) {
            $this->respond("error", "Chuyến bay đã hủy hoặc chỉ còn 30 phút trở xuống; không thể đặt vé.", null, 409);
        }
        $flight["suc_chua"] = SeatPricing::effectiveCapacity($flight["suc_chua"]);
        return $flight;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function ensureCapacity(PublicBookingRepository $repository, string $flightCode, int $capacity): void
    {
        // Xử lý điều kiện nghiệp vụ liên quan đến chuyến bay.
        if ($repository->countActiveTickets($flightCode) >= $capacity) {
            $this->respond("error", "Chuyến bay đã hết chỗ.", null, 409);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    private function createPassenger(PublicBookingRepository $repository, array $request): string
    {
        $passenger = new Passenger(
            (string) $request["ho_ten"],
            (string) $request["cccd_passport"],
            (string) $request["quoc_tich"],
            $request["so_dien_thoai"] === null ? null : (string) $request["so_dien_thoai"],
            $request["email"] === null ? null : (string) $request["email"]
        );
        return $repository->createPassengerFromRequest($passenger);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đặt vé và yêu cầu của khách hàng.
    private function bookingCode(PublicBookingRepository $repository): string
    {
        $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        do {
            $suffix = "";
            for ($index = 0; $index < 7; $index++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = "PNR" . $suffix;
        } while ($repository->ticketCodeExists($code));
        return $code;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function newRequestGroupCode(PublicBookingRepository $repository): string
    {
        $alphabet = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789";
        do {
            $suffix = "";
            for ($index = 0; $index < 7; $index++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $code = "REQ" . $suffix;
        } while ($repository->requestGroupCodeExists($code));

        return $code;
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ vé máy bay và thông tin hành khách liên quan.
    private function activeCustomerAccountId(PDO $db): ?int
    {
        $customerId = filter_var($_SESSION["customer_id"] ?? null, FILTER_VALIDATE_INT);
        $expiresAt = filter_var($_SESSION["auth_expires_at"] ?? null, FILTER_VALIDATE_INT);
        if (!$customerId || !$expiresAt || $expiresAt <= time()) {
            return null;
        }

        $statement = $db->prepare(
            "SELECT id FROM tai_khoan_khach_hang WHERE id = :id AND trang_thai = 1 LIMIT 1"
        );
        $statement->execute([":id" => $customerId]);
        $activeId = $statement->fetchColumn();

        return $activeId === false ? null : (int) $activeId;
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
    private function readPayload(): object
    {
        $raw = file_get_contents("php://input");
        if ($raw === false || strlen($raw) > 16384) {
            $this->respond("error", "Dữ liệu gửi lên quá lớn hoặc không hợp lệ.", null, 413);
        }
        $data = json_decode($raw);
        if (!is_object($data)) {
            $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
        }
        return $data;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredText(object $data, string $field, string $label, int $maxLength): string
    {
        if (!isset($data->$field) || !is_string($data->$field)) {
            $this->respond("error", "Vui lòng nhập " . $label . ".", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "" || mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " không hợp lệ hoặc vượt quá giới hạn.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function optionalText(object $data, string $field, string $label, int $maxLength): ?string
    {
        if (!property_exists($data, $field) || $data->$field === null || $data->$field === "") {
            return null;
        }
        if (!is_string($data->$field)) {
            $this->respond("error", $label . " không hợp lệ.", null, 400);
        }
        $value = trim($data->$field);
        if ($value === "") {
            return null;
        }
        if (mb_strlen($value, "UTF-8") > $maxLength) {
            $this->respond("error", $label . " vượt quá giới hạn.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): never
    {
        if ($this->connection instanceof PDO && $this->connection->inTransaction()) {
            $this->connection->rollBack();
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
