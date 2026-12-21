<?php
/*
 * Vai trò chính:
 * File AuthController thuộc phần controllers của hệ thống quản lý sân bay.
 * Điều phối luồng xử lý nghiệp vụ theo từng yêu cầu.
 * Kiểm tra dữ liệu đầu vào và gọi lớp truy cập dữ liệu.
 */

declare(strict_types=1);

/** Điều phối đăng nhập, cấp bearer token cho phiên PHP và đăng xuất tài khoản. */
final class AuthController
{
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function __construct(private Database $database)
    {
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public function handle(string $method, string $action): never
    {
        try {
            if ($method === "GET" && $action === "me") {
                $this->currentUser();
            }
            // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
            if ($method === "POST" && $action === "login") {
                $this->login();
            }
            if ($method === "POST" && $action === "logout") {
                $this->logout();
            }

            header("Allow: GET, POST, OPTIONS");
            ApiAccess::respond("Phương thức hoặc thao tác không được hỗ trợ.", 405);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            $this->respond(["status" => "error", "message" => "Không thể xử lý yêu cầu xác thực."], 500);
        }
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function currentUser(): never
    {
        $identity = ApiAccess::requireUser();
        $userId = (int) $identity["id"];

        $repository = new AccountRepository($this->database->getConnection());
        $user = $repository->findById($userId);
        if ($user === null || !$user->active) {
            ApiAccess::respond("Tài khoản đã bị khóa hoặc không còn tồn tại. Vui lòng đăng nhập lại.", 401);
        }
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (ApiAccess::canonicalRole($user->role) === "Nhân viên" && !$repository->hasActiveStaffRecord($userId)) {
            ApiAccess::respond("Hồ sơ nhân sự đã ngừng hoạt động. Vui lòng liên hệ quản trị viên.", 401);
        }

        $role = ApiAccess::canonicalRole($user->role);
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if ($role === null) {
            ApiAccess::respond("Tài khoản chưa được cấp vai trò hợp lệ.", 403);
        }
        $_SESSION["role"] = $role;
        $_SESSION["username"] = $user->username;
        $_SESSION["full_name"] = $user->fullName;
        $this->respond($this->userResponse($user, $role));
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    private function login(): never
    {
        $data = json_decode((string) file_get_contents("php://input"), true);
        if (!is_array($data)) {
            ApiAccess::respond("Dữ liệu đăng nhập không hợp lệ.", 400);
        }
        $username = trim((string) ($data["username"] ?? ""));
        $password = (string) ($data["password"] ?? "");
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if ($username === "" || $password === "") {
            ApiAccess::respond("Vui lòng nhập tài khoản và mật khẩu.", 422);
        }

        $repository = new AccountRepository($this->database->getConnection());
        $user = $repository->findForLogin($username);
        $storedPassword = is_array($user) ? (string) $user["password"] : "";
        $passwordValid = $user && (
            password_verify($password, $storedPassword)
            || hash_equals($storedPassword, $password)
        );
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if (!$passwordValid) {
            ApiAccess::respond("Tài khoản hoặc mật khẩu không chính xác.", 401);
        }
        if ((int) $user["is_active"] !== 1) {
            ApiAccess::respond("Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.", 401);
        }
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (ApiAccess::canonicalRole((string) $user["role"]) === "Nhân viên"
            && !$repository->hasActiveStaffRecord((int) $user["id"])) {
            ApiAccess::respond("Hồ sơ nhân sự đã ngừng hoạt động. Vui lòng liên hệ quản trị viên.", 401);
        }

        $role = ApiAccess::canonicalRole((string) $user["role"]);
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if ($role === null) {
            ApiAccess::respond("Tài khoản chưa được cấp vai trò hợp lệ.", 403);
        }
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if (!password_get_info($storedPassword)["algo"]) {
            $repository->updatePassword((int) $user["id"], password_hash($password, PASSWORD_DEFAULT));
        }

        $account = new Account(
            (int) $user["id"],
            (string) $user["username"],
            (string) $user["fullname"],
            $user["email"] === null ? null : (string) $user["email"],
            (string) $user["role"],
            true
        );
        if (!session_regenerate_id(true)) {
            ApiAccess::respond("Không thể tạo phiên đăng nhập an toàn.", 500);
        }
        $_SESSION["user_id"] = (int) $user["id"];
        $_SESSION["username"] = $account->username;
        $_SESSION["full_name"] = $account->fullName;
        $_SESSION["role"] = $role;
        $_SESSION["auth_expires_at"] = time() + ApiAccess::TOKEN_LIFETIME_SECONDS;
        $this->respond($this->userResponse($account, $role, session_id()));
    }

    // Ghi chú nghiệp vụ: Xử lý nghiệp vụ đăng nhập, xác thực tài khoản hoặc đăng xuất.
    private function logout(): never
    {
        $_SESSION = [];
        session_destroy();
        $this->respond(["status" => "success", "message" => "Đã đăng xuất."]);
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function userResponse(Account $user, string $role, ?string $accessToken = null): array
    {
        $response = [
            "status" => "success",
            "user" => [
                "id" => $user->id,
                "username" => $user->username,
                "full_name" => $user->fullName,
                "email" => $user->email ?? "",
                "role" => $role,
            ],
        ];
        if ($accessToken !== null) {
            $response["access_token"] = $accessToken;
        }
        return $response;
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private function respond(array $payload, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
