<?php
/*
 * Vai trò chính:
 * File BaggageController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

final class BaggageController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method): void
    {
        if ($method === "OPTIONS") {
            http_response_code(204);
            return;
        }

        $db = null;
        try {
            $db = $this->database->getConnection();
            $repository = new BaggageRepository($db);

            if ($method === "GET") {
                $this->respond("success", "", $repository->findAll());
            }

            if ($method !== "POST") {
                header("Allow: GET, POST, OPTIONS");
                $this->respond("error", "Phương thức không được hỗ trợ.", null, 405);
            }

            $raw = file_get_contents("php://input");
            $data = $raw === false ? null : json_decode($raw);
            if (!is_object($data)) {
                $this->respond("error", "Dữ liệu gửi lên không hợp lệ.", null, 400);
            }

            $action = $data->action ?? "";
            if (!in_array($action, ["create", "update", "delete"], true)) {
                $this->respond("error", "Thao tác hành lý không hợp lệ.", null, 400);
            }

            $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
            if ($action !== "create" && (!$id || $id < 1)) {
                $this->respond("error", "Mã bản ghi hành lý không hợp lệ.", null, 400);
            }

            if ($action === "delete") {
                if (!$repository->deleteUnreceived($id)) {
                    $this->respond("error", "Chỉ có thể xóa hành lý chưa tiếp nhận. Các trạng thái đã xử lý cần được giữ để tra cứu.", null, 409);
                }
                $this->respond("success", "Đã xóa bản ghi hành lý.");
            }

            if ($action === "create") {
                $ticketId = filter_var($data->ve_maybay_id ?? null, FILTER_VALIDATE_INT);
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if (!$ticketId || $ticketId < 1) {
                    $this->respond("error", "Vui lòng chọn vé của hành khách.", null, 400);
                }
                $type = $this->requiredEnum($data, "loai", ["Ky gui", "Xach tay"], "loại hành lý");
                $weight = $this->weight($data->trong_luong ?? null);
                $note = $this->optionalNote($data->ghi_chu ?? null);

                $db->beginTransaction();
                $ticket = $repository->findTicketForUpdate($ticketId);
                // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
                if (!$ticket || $ticket["trang_thai"] === "Da huy") {
                    $db->rollBack();
                    $this->respond("error", "Không thể gắn hành lý với vé không tồn tại hoặc đã hủy.", null, 409);
                }
                if ($type === "Ky gui") {
                    $allowance = $this->checkedBaggageAllowance($ticket);
                    if ($allowance === null) {
                        $db->rollBack();
                        $this->respond("error", "Không xác định được hạn mức hành lý theo hạng vé.", null, 409);
                    }
                    $checkedWeight = $repository->checkedBaggageWeight($ticketId);
                    if ($checkedWeight + $weight > $allowance + 0.000001) {
                        $db->rollBack();
                        $this->respond("error", $this->baggageLimitMessage($checkedWeight + $weight, $allowance), null, 409);
                    }
                }
                $baggage = new Baggage($ticketId, $type, $weight, "Chua tiep nhan", $note);
                $created = $repository->create($baggage);
                $db->commit();
                $this->respond("success", "Đã ghi nhận hành lý.", $created, 201);
            }

            $ticketId = $repository->findBaggageTicketId($id);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if ($ticketId === null) {
                $this->respond("error", "Không tìm thấy hành lý cần cập nhật.", null, 404);
            }
            $type = $this->requiredEnum($data, "loai", ["Ky gui", "Xach tay"], "loại hành lý");
            $status = $this->requiredEnum(
                $data,
                "trang_thai",
                ["Chua tiep nhan", "Da tiep nhan", "Da len may bay", "Da hoan thanh chuyen bay", "That lac"],
                "trạng thái"
            );
            $weight = $this->weight($data->trong_luong ?? null);
            $note = $this->optionalNote($data->ghi_chu ?? null);

            $db->beginTransaction();
            $ticket = $repository->findTicketForUpdate($ticketId);
            $currentBaggage = $repository->findBaggageForUpdate($id);
            // Xử lý điều kiện nghiệp vụ liên quan đến vé máy bay.
            if (!$ticket || !$currentBaggage || $currentBaggage["ve_maybay_id"] !== $ticketId) {
                $db->rollBack();
                $this->respond("error", "Không tìm thấy hành lý hoặc vé liên kết hợp lệ.", null, 404);
            }
            $currentStatus = (string) $currentBaggage["trang_thai"];
            if (
                $status === "Da len may bay"
                && $status !== $currentStatus
                && $ticket["trang_thai"] !== "Da check-in"
            ) {
                $db->rollBack();
                $this->respond("error", "Chỉ được đưa hành lý lên máy bay khi vé tương ứng đã check-in.", null, 409);
            }
            if (
                $status === "That lac"
                && $status !== $currentStatus
                && !in_array($currentStatus, ["Da len may bay", "Da hoan thanh chuyen bay"], true)
            ) {
                $db->rollBack();
                $this->respond("error", "Chỉ có thể báo thất lạc hành lý đã lên máy bay hoặc đã hoàn thành chuyến bay.", null, 409);
            }
            if (!$this->isAllowedStatusTransition($currentStatus, $status)) {
                $db->rollBack();
                $this->respond("error", "Trạng thái hành lý không thể chuyển theo bước này.", null, 409);
            }
            if ($currentStatus === "That lac" && $status === "Da hoan thanh chuyen bay") {
                $note = $note ?? $currentBaggage["ghi_chu"];
                $foundAt = (new DateTimeImmutable("now", new DateTimeZone("Asia/Ho_Chi_Minh")))
                    ->format("Y-m-d H:i:s");
                $note = trim(($note === null ? "" : $note . "\n") . "Đã tìm thấy lúc " . $foundAt);
                if (mb_strlen($note, "UTF-8") > 500) {
                    $db->rollBack();
                    $this->respond("error", "Không thể ghi thời điểm tìm thấy vì ghi chú đã đạt giới hạn 500 ký tự.", null, 409);
                }
            }
            if ($type === "Ky gui") {
                $allowance = $this->checkedBaggageAllowance($ticket);
                if ($allowance === null) {
                    $db->rollBack();
                    $this->respond("error", "Không xác định được hạn mức hành lý theo hạng vé.", null, 409);
                }
                $checkedWeight = $repository->checkedBaggageWeight($ticketId, $id);
                if ($checkedWeight + $weight > $allowance + 0.000001) {
                    $db->rollBack();
                    $this->respond("error", $this->baggageLimitMessage($checkedWeight + $weight, $allowance), null, 409);
                }
            }
            $baggage = new Baggage(null, $type, $weight, $status, $note);
            if (!$repository->update($id, $currentStatus, $baggage)) {
                $db->rollBack();
                $this->respond("error", "Trạng thái hành lý vừa được cập nhật bởi người khác. Hãy tải lại và thử lại.", null, 409);
            }
            $db->commit();
            $this->respond("success", "Đã cập nhật thông tin hành lý.");
        } catch (PDOException $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Không thể lưu hành lý do dữ liệu liên kết không hợp lệ.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý hành lý.", null, 500);
        } catch (Throwable $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý hành lý.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function isAllowedStatusTransition(string $currentStatus, string $nextStatus): bool
    {
        if ($currentStatus === $nextStatus) {
            return true;
        }

        $allowedNextStatuses = [
            "Chua tiep nhan" => ["Da tiep nhan"],
            "Da tiep nhan" => ["Da len may bay"],
            "Da len may bay" => ["Da hoan thanh chuyen bay", "That lac"],
            "That lac" => ["Da hoan thanh chuyen bay"],
            "Da hoan thanh chuyen bay" => ["That lac"],
        ];

        return in_array($nextStatus, $allowedNextStatuses[$currentStatus] ?? [], true);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requiredEnum(object $data, string $field, array $allowed, string $label): string
    {
        $value = $data->$field ?? null;
        if (!is_string($value) || !in_array($value, $allowed, true)) {
            $this->respond("error", "Vui lòng chọn " . $label . " hợp lệ.", null, 400);
        }
        return $value;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function weight(mixed $value): float
    {
        if (!is_numeric($value)) {
            $this->respond("error", "Trọng lượng hành lý phải là số.", null, 400);
        }
        $weight = (float) $value;
        if ($weight <= 0 || $weight > 500) {
            $this->respond("error", "Trọng lượng phải lớn hơn 0 và không vượt quá 500 kg.", null, 400);
        }
        return $weight;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function optionalNote(mixed $value): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === "")) {
            return null;
        }
        if (!is_string($value) || mb_strlen(trim($value), "UTF-8") > 500) {
            $this->respond("error", "Ghi chú không hợp lệ hoặc vượt quá 500 ký tự.", null, 400);
        }
        return trim($value);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function checkedBaggageAllowance(array $ticket): ?int
    {
        $allowances = [
            "Pho thong" => 10,
            "Pho thong dac biet" => 20,
            "Thuong gia" => 30,
        ];
        $ticketClass = $ticket["hang_ve"] ?? null;
        return is_string($ticketClass) ? ($allowances[$ticketClass] ?? null) : null;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function baggageLimitMessage(float $totalWeight, int $allowance): string
    {
        $formattedWeight = rtrim(rtrim(number_format($totalWeight, 2, ".", ""), "0"), ".");
        return "Tổng hành lý ký gửi {$formattedWeight} kg vượt hạn mức {$allowance} kg của hạng vé. Vui lòng báo khách giảm trọng lượng hoặc hủy vé theo chính sách.";
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(string $status, string $message, ?array $data = null, int $httpStatus = 200): never
    {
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
