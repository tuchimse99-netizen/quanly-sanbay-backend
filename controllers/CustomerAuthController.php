<?php
/*
 * Vai trò chính:
 * File CustomerAuthController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

final class CustomerAuthController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method, string $action): never
    {
        try {
            if ($method === "POST" && $action === "register") {
                $this->register();
            }
            if ($method === "GET" && $action === "admin_list") {
                $this->adminList();
            }
            if ($method === "GET" && $action === "admin_count") {
                $this->adminCount();
            }
            if ($method === "GET" && $action === "admin_detail") {
                $this->adminDetail();
            }
            if ($method === "POST" && $action === "admin_status") {
                $this->adminUpdateStatus();
            }
            // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
            if ($method === "POST" && $action === "login") {
                $this->login();
            }
            if ($method === "GET" && $action === "me") {
                $this->currentCustomer();
            }
            if ($method === "POST" && $action === "logout") {
                $_SESSION = [];
                session_destroy();
                $this->respond(["status" => "success", "message" => "Đã đăng xuất."]);
            }
            if ($action === "profiles" && $method === "GET") {
                $customer = $this->requireCustomer();
                $repository = new CustomerAccountRepository($this->database->getConnection());
                $this->respond([
                    "status" => "success",
                    "data" => ["profiles" => $repository->findPassengerProfiles((int) $customer["id"])],
                ]);
            }
            if ($action === "profiles" && $method === "POST") {
                $customer = $this->requireCustomer();
                $data = $this->readPayload();
                $profile = $this->validateProfile($data);
                $repository = new CustomerAccountRepository($this->database->getConnection());
                if (property_exists($data, "id")) {
                    $profileId = filter_var($data->id, FILTER_VALIDATE_INT);
                    if ($profileId === false || $profileId < 1) {
                        ApiAccess::respond("ID hồ sơ hành khách không hợp lệ.", 422);
                    }
                    if (!$repository->updatePassengerProfile((int) $customer["id"], $profileId, $profile)) {
                        $this->respond([
                            "status" => "error",
                            "message" => "Không tìm thấy hồ sơ hành khách.",
                        ], 404);
                    }
                } else {
                    $repository->savePassengerProfile((int) $customer["id"], $profile);
                }
                $this->respond([
                    "status" => "success",
                    "data" => ["profiles" => $repository->findPassengerProfiles((int) $customer["id"])],
                ]);
            }

            header("Allow: GET, POST, OPTIONS");
            ApiAccess::respond("Phương thức hoặc thao tác tài khoản khách không được hỗ trợ.", 405);
        } catch (PDOException $exception) {
            if ($exception->getCode() === "23000") {
                ApiAccess::respond("Email hoặc số điện thoại này đã được đăng ký, hoặc hồ sơ hành khách bị trùng.", 409);
            }
            error_log((string) $exception);
            ApiAccess::respond("Không thể lưu tài khoản khách vào cơ sở dữ liệu.", 500);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            ApiAccess::respond("Không thể xử lý yêu cầu tài khoản khách.", 500);
        }
    }

    // Ghi chú nghiệp vụ: Lấy dữ liệu theo điều kiện phục vụ các chức năng quản lý sân bay.
    private function adminList(): never
    {
        $admin = ApiAccess::requireRole("Administrator");
        $repository = new CustomerAccountRepository($this->database->getConnection());
        $search = trim((string) ($_GET["search"] ?? ""));
        $accounts = $repository->findAdminSummaries($search);
        $hasMore = count($accounts) > 100;
        if ($hasMore) {
            array_pop($accounts);
        }
        $repository->logAdminAccess((int) $admin["id"], null, "list");
        $this->respond([
            "status" => "success",
            "data" => [
                "accounts" => $accounts,
                "has_more" => $hasMore,
            ],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function adminCount(): never
    {
        ApiAccess::requireRole("Administrator");
        $repository = new CustomerAccountRepository($this->database->getConnection());
        $this->respond([
            "status" => "success",
            "data" => ["count" => $repository->countAdminAccounts()],
        ]);
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    private function adminDetail(): never
    {
        $admin = ApiAccess::requireRole("Administrator");
        $accountId = filter_var($_GET["id"] ?? null, FILTER_VALIDATE_INT);
        if (!$accountId || $accountId < 1) {
            ApiAccess::respond("ID tài khoản khách không hợp lệ.", 422);
        }

        $repository = new CustomerAccountRepository($this->database->getConnection());
        $account = $repository->findAdminDetailsById((int) $accountId);
        if ($account === null) {
            ApiAccess::respond("Không tìm thấy tài khoản khách.", 404);
        }
        $profiles = $repository->findPassengerProfiles((int) $accountId);
        $repository->logAdminAccess((int) $admin["id"], (int) $accountId, "view");
        $accessLogs = $repository->findRecentAdminAccessLogs((int) $accountId);
        $this->respond([
            "status" => "success",
            "data" => [
                "account" => $account,
                "profiles" => $profiles,
                "nhat_ky" => $accessLogs,
            ],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện thay đổi dữ liệu theo nghiệp vụ của hệ thống quản lý sân bay.
    private function adminUpdateStatus(): never
    {
        $admin = ApiAccess::requireRole("Administrator");
        $data = $this->readPayload();
        $accountId = filter_var($data->id ?? null, FILTER_VALIDATE_INT);
        if (!$accountId || $accountId < 1 || !property_exists($data, "is_active") || !is_bool($data->is_active)) {
            ApiAccess::respond("Dữ liệu trạng thái tài khoản không hợp lệ.", 422);
        }

        $databaseConnection = $this->database->getConnection();
        $repository = new CustomerAccountRepository($databaseConnection);
        $account = $repository->findById((int) $accountId);
        if ($account === null) {
            ApiAccess::respond("Không tìm thấy tài khoản khách.", 404);
        }

        $oldStatus = (bool) $account["is_active"];
        $newStatus = $data->is_active;
        $changed = $oldStatus !== $newStatus;
        $databaseConnection->beginTransaction();
        try {
            if ($changed) {
                $repository->setActiveStatus((int) $accountId, $newStatus);
            }
            $repository->logAdminAccess(
                (int) $admin["id"],
                (int) $accountId,
                $changed ? "status_change" : "status_unchanged",
                $oldStatus,
                $newStatus
            );
            $databaseConnection->commit();
        } catch (Throwable $exception) {
            if ($databaseConnection->inTransaction()) {
                $databaseConnection->rollBack();
            }
            throw $exception;
        }

        $this->respond([
            "status" => "success",
            "data" => ["is_active" => $newStatus, "changed" => $changed],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function register(): never
    {
        $data = $this->readPayload();
        $email = mb_strtolower(trim((string) ($data->email ?? "")), "UTF-8");
        $fullName = trim((string) ($data->full_name ?? ""));
        $phone = trim((string) ($data->phone ?? ""));
        $password = (string) ($data->password ?? "");
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, "UTF-8") > 100) {
            ApiAccess::respond("Địa chỉ email không hợp lệ.", 422);
        }
        if ($fullName === "" || mb_strlen($fullName, "UTF-8") > 100) {
            ApiAccess::respond("Vui lòng nhập họ tên hợp lệ.", 422);
        }
        if (!preg_match("/^[0-9]{10}$/D", $phone)) {
            ApiAccess::respond("Số điện thoại phải gồm đúng 10 chữ số.", 422);
        }
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if (mb_strlen($password, "UTF-8") < 8 || mb_strlen($password, "UTF-8") > 200) {
            ApiAccess::respond("Mật khẩu phải có từ 8 đến 200 ký tự.", 422);
        }
        $db = $this->database->getConnection();
        $db->beginTransaction();
        try {
            $repository = new CustomerAccountRepository($db);
            $accountId = $repository->createAccount(
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $fullName,
                $phone
            );
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        $accessToken = $this->startCustomerSession($accountId);
        $this->respond([
            "status" => "success",
            "data" => [
                "customer" => [
                    "id" => $accountId,
                    "full_name" => $fullName,
                    "email" => $email,
                    "phone" => $phone,
                ],
                "profiles" => $repository->findPassengerProfiles($accountId),
                "access_token" => $accessToken,
            ],
        ], 201);
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    private function login(): never
    {
        $data = $this->readPayload();
        $identifier = mb_strtolower(trim((string) ($data->identifier ?? $data->email ?? "")), "UTF-8");
        $password = (string) ($data->password ?? "");
        $repository = new CustomerAccountRepository($this->database->getConnection());
        $account = $repository->findByIdentifier($identifier);
        if (
            $account === null
            || (int) $account["is_active"] !== 1
            || !password_verify($password, (string) $account["password_hash"])
        ) {
            ApiAccess::respond("Số điện thoại/email hoặc mật khẩu không chính xác.", 401);
        }

        $accessToken = $this->startCustomerSession((int) $account["id"]);
        $this->respond([
            "status" => "success",
            "data" => [
                "customer" => [
                    "id" => (int) $account["id"],
                    "full_name" => (string) $account["full_name"],
                    "email" => (string) $account["email"],
                    "phone" => (string) $account["phone"],
                ],
                "profiles" => $repository->findPassengerProfiles((int) $account["id"]),
                "access_token" => $accessToken,
            ],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function currentCustomer(): never
    {
        $customer = $this->requireCustomer();
        $repository = new CustomerAccountRepository($this->database->getConnection());
        $this->respond([
            "status" => "success",
            "data" => [
                "customer" => [
                    "id" => (int) $customer["id"],
                    "full_name" => (string) $customer["full_name"],
                    "email" => (string) $customer["email"],
                    "phone" => (string) $customer["phone"],
                ],
                "profiles" => $repository->findPassengerProfiles((int) $customer["id"]),
            ],
        ]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function requireCustomer(): array
    {
        $expiresAt = filter_var($_SESSION["auth_expires_at"] ?? null, FILTER_VALIDATE_INT);
        $customerId = filter_var($_SESSION["customer_id"] ?? null, FILTER_VALIDATE_INT);
        if (!$expiresAt || $expiresAt <= time() || !$customerId) {
            ApiAccess::respond("Phiên khách hàng đã hết hạn. Vui lòng đăng nhập lại.", 401);
        }

        $repository = new CustomerAccountRepository($this->database->getConnection());
        $customer = $repository->findById((int) $customerId);
        if ($customer === null || (int) $customer["is_active"] !== 1) {
            $_SESSION = [];
            session_destroy();
            ApiAccess::respond("Tài khoản khách đã bị khóa hoặc không còn hoạt động.", 401);
        }

        return $customer;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function startCustomerSession(int $customerId): string
    {
        if (!session_regenerate_id(true)) {
            ApiAccess::respond("Không thể tạo phiên đăng nhập an toàn.", 500);
        }
        $_SESSION = [
            "customer_id" => $customerId,
            "auth_expires_at" => time() + ApiAccess::TOKEN_LIFETIME_SECONDS,
        ];

        return session_id();
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function validateProfile(object $data): array
    {
        $name = trim((string) ($data->ho_ten ?? ""));
        $identity = trim((string) ($data->cccd_passport ?? ""));
        $nationality = trim((string) ($data->quoc_tich ?? ""));
        $dateOfBirth = trim((string) ($data->ngay_sinh ?? ""));
        $gender = $data->gioi_tinh ?? null;
        $documentType = $data->loai_giay_to ?? null;
        $birthDate = DateTimeImmutable::createFromFormat("!Y-m-d", $dateOfBirth);
        $dateErrors = DateTimeImmutable::getLastErrors();

        if ($name === "" || mb_strlen($name, "UTF-8") > 100) {
            ApiAccess::respond("Vui lòng nhập họ tên hành khách hợp lệ.", 422);
        }
        if ($identity === "" || mb_strlen($identity, "UTF-8") > 30) {
            ApiAccess::respond("Vui lòng nhập số giấy tờ hợp lệ.", 422);
        }
        if ($nationality === "" || mb_strlen($nationality, "UTF-8") > 80) {
            ApiAccess::respond("Vui lòng nhập quốc tịch hợp lệ.", 422);
        }
        if (
            !$birthDate
            || ($dateErrors !== false && ($dateErrors["warning_count"] > 0 || $dateErrors["error_count"] > 0))
            || $birthDate->format("Y-m-d") !== $dateOfBirth
            || $birthDate > new DateTimeImmutable("today")
        ) {
            ApiAccess::respond("Ngày sinh không hợp lệ.", 422);
        }
        if (!is_string($gender) || !in_array($gender, ["Nam", "Nu", "Khac"], true)) {
            ApiAccess::respond("Giới tính không hợp lệ.", 422);
        }
        if (!is_string($documentType) || !in_array($documentType, ["CCCD", "Passport"], true)) {
            ApiAccess::respond("Loại giấy tờ không hợp lệ.", 422);
        }

        return [
            "ho_ten" => $name,
            "cccd_passport" => $identity,
            "quoc_tich" => $nationality,
            "ngay_sinh" => $dateOfBirth,
            "gioi_tinh" => $gender,
            "loai_giay_to" => $documentType,
        ];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function readPayload(): object
    {
        $data = json_decode((string) file_get_contents("php://input"));
        if (!is_object($data)) {
            ApiAccess::respond("Dữ liệu gửi lên không hợp lệ.", 400);
        }

        return $data;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
