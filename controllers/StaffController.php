<?php
/*
 * Vai trò chính:
 * File StaffController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

final class StaffController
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
            $repository = new StaffRepository($db);

            if ($method === "GET") {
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
            if (!in_array($action, ["create", "update", "set_status"], true)) {
                $this->respond("error", "Thao tác nhân sự không hợp lệ.", null, 400);
            }

            $id = null;
            if ($action !== "create") {
                $id = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
                if (!$id || $id < 1) {
                    $this->respond("error", "ID nhân sự không hợp lệ.", null, 400);
                }
            }

            if ($action === "set_status") {
                $status = $this->readStatus($data);
                $db->beginTransaction();
                $current = $repository->findLinkedAccountForUpdate($id);
                if ($current === null) {
                    $db->rollBack();
                    $this->respond("error", "Không tìm thấy hồ sơ nhân sự.", null, 404);
                }

                $accountId = $current["taikhoan_id"];
                $repository->updateStatus($id, $status);
                if ($accountId !== null) {
                    $repository->setAccountActive((int) $accountId, $status === "Active");
                }
                $db->commit();
                $this->respond(
                    "success",
                    $status === "Inactive"
                        ? "Đã ngừng hoạt động nhân sự và khóa tài khoản liên kết."
                        : "Đã kích hoạt nhân sự và tài khoản liên kết."
                );
            }

            $createAccount = $data->tao_tai_khoan ?? false;
            if (!is_bool($createAccount)) {
                $this->respond("error", "Lựa chọn tạo tài khoản không hợp lệ.", null, 400);
            }
            if ($action !== "create" && $createAccount) {
                $this->respond("error", "Chỉ có thể tạo tài khoản mới cùng hồ sơ nhân sự mới.", null, 400);
            }

            $accountId = $this->readAccountId($data);
            $username = null;
            $password = null;
            if ($createAccount) {
                if ($accountId !== null) {
                    $this->respond("error", "Hãy chọn tạo tài khoản mới hoặc liên kết tài khoản có sẵn.", null, 400);
                }
                $username = $this->requiredText($data, "ten_dang_nhap", "tên đăng nhập", 50);
                $password = $data->mat_khau ?? null;
                $passwordLength = is_string($password)
                    ? (function_exists("mb_strlen") ? mb_strlen($password, "UTF-8") : strlen($password))
                    : 0;
                // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
                if (!is_string($password) || $passwordLength < 10 || strlen($password) > 72) {
                    $this->respond("error", "Mật khẩu phải có ít nhất 10 ký tự và tối đa 72 byte.", null, 422);
                }
            }
            $this->validateStaffAccount($repository, $accountId, $id);
            $name = $this->requiredText($data, "ho_ten", "họ và tên", 100);
            $position = $this->requiredText($data, "chuc_vu", "chức vụ", 50);
            $shift = $this->requiredText($data, "ca_truc", "ca trực", 50);
            $phone = $this->optionalText($data, "sdt", "số điện thoại", 20);
            $photoProvided = property_exists($data, "anh_the");
            $photo = $photoProvided ? $this->optionalImage($data, "anh_the", "ảnh thẻ") : null;
            $status = $this->readStatus($data);
            $staff = new StaffMember($name, $position, $shift, $phone, $status, $accountId, $photo);

            $db->beginTransaction();
            $oldAccountId = null;
            if ($action === "update") {
                $currentStaff = $repository->findForUpdate($id);
                // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
                if ($currentStaff === null) {
                    $db->rollBack();
                    $this->respond("error", "Không tìm thấy hồ sơ nhân sự.", null, 404);
                }
                $oldAccountId = $currentStaff["taikhoan_id"];
                if (!$photoProvided) {
                    $photo = $currentStaff["anh_the"];
                }

                $repository->updateStaff($id, $staff);
            } else {
                if ($createAccount) {
                    $accountId = $repository->createAccount($username, $password, $name, $status);
                }

                $staff = new StaffMember($name, $position, $shift, $phone, $status, $accountId, $photo);
                $id = $repository->createStaff($staff);
                $repository->updateEmployeeCode($id, $this->nextEmployeeCode($repository, $id));
            }

            if ($oldAccountId !== null && (int) $oldAccountId !== $accountId) {
                $repository->setAccountActive((int) $oldAccountId, $status === "Active");
            }
            if ($accountId !== null) {
                $repository->setAccountActive($accountId, $status === "Active");
            }

            $db->commit();
            $this->respond(
                "success",
                $action === "create"
                    ? ($createAccount
                        ? "Đã tạo tài khoản đăng nhập và hồ sơ nhân sự."
                        : "Đã thêm hồ sơ nhân sự.")
                    : "Đã cập nhật hồ sơ nhân sự."
            );
        } catch (PDOException $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            if ($exception->getCode() === "23000") {
                $this->respond("error", "Tên đăng nhập đã tồn tại, mã nhân viên bị trùng hoặc tài khoản đã liên kết với hồ sơ khác.", null, 409);
            }
            $this->respond("error", "Lỗi cơ sở dữ liệu khi xử lý nhân sự.", null, 500);
        } catch (Throwable $exception) {
            if ($db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            error_log((string) $exception);
            $this->respond("error", "Lỗi máy chủ khi xử lý nhân sự.", null, 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function validateStaffAccount(StaffRepository $repository, ?int $accountId, ?int $staffId): void
    {
        if ($accountId === null) {
            return;
        }

        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (!$repository->accountHasStaffRole($accountId)) {
            $this->respond("error", "Chỉ có thể liên kết tài khoản Nhân viên đang tồn tại.", null, 400);
        }

        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if ($repository->accountLinkedToOtherStaff($accountId, $staffId)) {
            $this->respond("error", "Tài khoản này đã được liên kết với hồ sơ nhân sự khác.", null, 409);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function readAccountId(object $data): ?int
    {
        if (!property_exists($data, "taikhoan_id") || $data->taikhoan_id === null || $data->taikhoan_id === "") {
            return null;
        }
        $id = filter_var($data->taikhoan_id, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) {
            $this->respond("error", "Tài khoản đăng nhập không hợp lệ.", null, 400);
        }
        return $id;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function nextEmployeeCode(StaffRepository $repository, int $start): string
    {
        for ($candidate = $start; ; $candidate++) {
            $code = "NV" . str_pad((string) $candidate, 2, "0", STR_PAD_LEFT);
            if (!$repository->employeeCodeExists($code)) {
                return $code;
            }
        }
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
    private function optionalImage(object $data, string $field, string $label): ?string
    {
        if (!property_exists($data, $field) || $data->$field === null || $data->$field === "") {
            return null;
        }
        if (!is_string($data->$field)) {
            $this->respond("error", $label . " không hợp lệ.", null, 400);
        }
        $image = trim($data->$field);
        if ($image === "") {
            return null;
        }
        if (
            strlen($image) > 3.5 * 1024 * 1024
            || !preg_match(
                "/\\Adata:image\\/(?:webp|png|jpe?g|gif);base64,([A-Za-z0-9+\\/]*={0,2})\\z/i",
                $image,
                $matches
            )
            || base64_decode($matches[1], true) === false
        ) {
            $this->respond("error", $label . " phải là ảnh hợp lệ và không vượt quá 3,5 MB.", null, 400);
        }
        return $image;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function readStatus(object $data): string
    {
        $status = $data->trang_thai ?? null;
        if (!is_string($status) || !in_array($status, ["Active", "Inactive"], true)) {
            $this->respond("error", "Trạng thái nhân sự không hợp lệ.", null, 400);
        }
        return $status;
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
