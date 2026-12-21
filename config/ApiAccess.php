<?php
/*
 * Vai trò chính:
 * File ApiAccess thuộc phần config của hệ thống quản lý sân bay.
 * Cung cấp cấu hình dùng chung cho hệ thống.
 * Quản lý kết nối, quyền truy cập hoặc tham số vận hành.
 */

declare(strict_types=1);

/**
 * Các tiện ích dùng chung để mở phiên bearer, xác thực người dùng và trả lỗi.
 * API là điểm giao tiếp để giao diện gửi yêu cầu tới máy chủ; HTTP là quy tắc trao đổi
 * yêu cầu/phản hồi trên web; JSON là định dạng dữ liệu được gửi qua lại.
 * Session (phiên) giúp máy chủ nhớ tài khoản đã đăng nhập giữa nhiều yêu cầu.
 */
final class ApiAccess
{
    public const TOKEN_LIFETIME_SECONDS = 8 * 60 * 60;

    /**
     * Cấu hình JSON/CORS, mở phiên bằng bearer token và kết thúc sớm request preflight.
     */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function bootstrap(): void
    {
        date_default_timezone_set("Asia/Ho_Chi_Minh");
        $origin = (string) ($_SERVER["HTTP_ORIGIN"] ?? "");
        $configuredOrigins = getenv("AIRPORT_ALLOWED_ORIGINS");
        $productionOrigins = ["https://ntt876x1.vercel.app"];
        $allowedOrigins = is_string($configuredOrigins) && trim($configuredOrigins) !== ""
            ? array_merge($productionOrigins, array_filter(array_map("trim", explode(",", $configuredOrigins))))
            : array_merge($productionOrigins, ["http://localhost:5173", "http://127.0.0.1:5173"]);
        if ($origin !== "" && in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: " . $origin);
        }
        header("Vary: Origin");
        header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization");
        header("Content-Type: application/json; charset=UTF-8");

        if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
            http_response_code(204);
            exit;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name("AIRPORTSESSID");
            if (
                ini_set("session.use_cookies", "0") === false
                || ini_set("session.use_only_cookies", "0") === false
                || ini_set("session.use_strict_mode", "1") === false
                || ini_set("session.gc_maxlifetime", (string) self::TOKEN_LIFETIME_SECONDS) === false
            ) {
                self::respond("Máy chủ chưa bật được phiên đăng nhập an toàn.", 503);
            }
            $token = self::bearerToken();
            if ($token !== null) {
                session_id($token);
            }
            if (!session_start()) {
                self::respond("Không thể khởi tạo phiên đăng nhập.", 503);
            }
            if ($token !== null && !hash_equals($token, session_id())) {
                $_SESSION = [];
                session_destroy();
                self::respond("Phiên đăng nhập không hợp lệ hoặc đã hết hạn.", 401);
            }
        }
    }

    /**
     * Đọc danh tính từ phiên PHP và chuẩn hóa vai trò trước khi cho phép truy cập.
     */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function requireUser(): array
    {
        $expiresAt = filter_var($_SESSION["auth_expires_at"] ?? null, FILTER_VALIDATE_INT);
        if (!$expiresAt || $expiresAt <= time()) {
            $_SESSION = [];
            session_destroy();
            self::respond("Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.", 401);
        }

        // ID và vai trò được lấy từ phiên do máy chủ quản lý, không lấy từ dữ liệu trình duyệt gửi.
        $id = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
        if (!$id) {
            self::respond("Vui lòng đăng nhập để tiếp tục.", 401);
        }

        try {
            require_once __DIR__ . "/Database.php";
            $db = (new Database())->getConnection();
            $statement = $db->prepare(
                "SELECT a.username, a.fullname, a.role
                 FROM taikhoan a
                 LEFT JOIN nhan_su s ON s.taikhoan_id = a.id
                 WHERE a.id = :id
                   AND a.is_active = 1
                   AND (
                       LOWER(REPLACE(REPLACE(TRIM(a.role), '_', ' '), '-', ' '))
                           NOT IN ('staff', 'employee', 'nhan vien', 'nhân viên')
                       OR (s.id IS NOT NULL AND s.trang_thai = 'Active')
                   )
                 LIMIT 1"
            );
            $statement->execute([":id" => $id]);
            $account = $statement->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            self::respond("Không thể xác minh phiên đăng nhập. Vui lòng thử lại.", 503);
        }

        if (!$account) {
            $_SESSION = [];
            session_destroy();
            self::respond("Tài khoản đã bị khóa hoặc không còn hoạt động. Vui lòng đăng nhập lại.", 401);
        }

        $role = self::canonicalRole((string) $account["role"]);
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if ($role === null) {
            self::respond("Tài khoản chưa được cấp vai trò hợp lệ.", 403);
        }
        $_SESSION["role"] = $role;
        $_SESSION["username"] = (string) $account["username"];
        $_SESSION["full_name"] = (string) $account["fullname"];

        return [
            "id" => $id,
            "username" => (string) $account["username"],
            "full_name" => (string) $account["fullname"],
            "role" => $role,
        ];
    }

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    private static function bearerToken(): ?string
    {
        $authorization = (string) (
            $_SERVER["HTTP_AUTHORIZATION"]
            ?? $_SERVER["REDIRECT_HTTP_AUTHORIZATION"]
            ?? ""
        );
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if ($authorization === "" && function_exists("getallheaders")) {
            $headers = getallheaders();
            $authorization = (string) ($headers["Authorization"] ?? $headers["authorization"] ?? "");
        }
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if ($authorization === "") {
            return null;
        }
        // Kiểm tra thông tin đăng nhập và trạng thái xác thực của tài khoản.
        if (!preg_match('/\ABearer ([A-Za-z0-9,-]{16,256})\z/i', trim($authorization), $matches)) {
            self::respond("Token đăng nhập không hợp lệ.", 401);
        }
        return $matches[1];
    }

    /**
     * Chặn người dùng đã đăng nhập nhưng không có vai trò yêu cầu.
     */
    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    public static function requireRole(string $requiredRole): array
    {
        // Trước tiên xác nhận đã đăng nhập, sau đó so sánh đúng vai trò cần thiết.
        $user = self::requireUser();
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if ($user["role"] !== $requiredRole) {
            self::respond("Bạn không có quyền thực hiện thao tác này.", 403);
        }
        return $user;
    }

    /**
     * Quy đổi các cách viết vai trò trong SQL thành hai vai trò thống nhất của hệ thống.
     */
    // Ghi chú nghiệp vụ: Kiểm tra quyền truy cập và vai trò người dùng trước khi thực hiện nghiệp vụ.
    public static function canonicalRole(string $role): ?string
    {
        // Chuẩn hóa chữ hoa/thường và khoảng trắng để nhận các cách ghi role tương đương.
        $normalized = mb_strtolower(trim($role), "UTF-8");
        $normalized = preg_replace('/[_-]+/u', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
        if (in_array($normalized, ["admin", "administrator", "owner", "chủ", "chu", "chủ sân bay", "chu san bay"], true)) {
            return "Administrator";
        }
        // Kiểm tra quyền truy cập theo vai trò Chủ sân bay hoặc Nhân viên.
        if (in_array($normalized, ["staff", "employee", "nhân viên", "nhan vien"], true)) {
            return "Nhân viên";
        }
        return null;
    }

    /**
     * Trả lỗi JSON cùng mã HTTP và dừng xử lý request hiện tại.
     */
    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function respond(string $message, int $statusCode): never
    {
        // Mã 401 là chưa đăng nhập, 403 là đã đăng nhập nhưng không đủ quyền.
        http_response_code($statusCode);
        echo json_encode(["status" => "error", "message" => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
