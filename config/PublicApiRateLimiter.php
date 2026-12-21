<?php
/*
 * Vai trò chính:
 * File PublicApiRateLimiter thuộc phần config của hệ thống quản lý sân bay.
 * Cung cấp cấu hình dùng chung cho hệ thống.
 * Quản lý kết nối, quyền truy cập hoặc tham số vận hành.
 */

declare(strict_types=1);

require_once __DIR__ . "/ApiAccess.php";

final class PublicApiRateLimiter
{
    private const MAX_ACTIVE_IPS = 5000;
    private const MAX_FILE_BYTES = 1048576;

    // Ghi chú nghiệp vụ: Thực hiện một phần xử lý nghiệp vụ của hệ thống quản lý sân bay.
    public static function enforce(
        string $fileName,
        int $requestsPerMinute,
        ?int $requestsPerHour,
        string $limitMessage,
        string $context
    ): void {
        $clientIp = trim((string) ($_SERVER["REMOTE_ADDR"] ?? ""));
        if (filter_var($clientIp, FILTER_VALIDATE_IP) === false) {
            error_log("Public " . $context . " request has no valid remote IP.");
            ApiAccess::respond("Máy chủ chưa thể xác định kết nối của bạn.", 503);
        }

        $path = rtrim(sys_get_temp_dir(), "\\/") . DIRECTORY_SEPARATOR . $fileName;
        $file = @fopen($path, "c+");
        if (!is_resource($file)) {
            self::fail($file, $context);
        }
        if (!flock($file, LOCK_EX)) {
            self::fail($file, $context);
        }

        $metadata = fstat($file);
        if (!is_array($metadata) || ($metadata["size"] ?? 0) > self::MAX_FILE_BYTES || !rewind($file)) {
            self::fail($file, $context);
        }
        $contents = stream_get_contents($file);
        if (!is_string($contents)) {
            self::fail($file, $context);
        }
        $rateLimits = $contents === "" ? [] : json_decode($contents, true);
        if (!is_array($rateLimits) || ($contents !== "" && json_last_error() !== JSON_ERROR_NONE)) {
            self::fail($file, $context);
        }

        $now = time();
        $minuteBucket = intdiv($now, 60);
        $hourBucket = intdiv($now, 3600);
        $activeLimits = [];
        foreach ($rateLimits as $ipHash => $entry) {
            if (
                !is_string($ipHash)
                || preg_match('/^[a-f0-9]{64}$/', $ipHash) !== 1
                || !is_array($entry)
                || !isset($entry["minuteBucket"], $entry["minuteCount"], $entry["hourBucket"], $entry["hourCount"])
                || !is_int($entry["minuteBucket"])
                || !is_int($entry["minuteCount"])
                || !is_int($entry["hourBucket"])
                || !is_int($entry["hourCount"])
            ) {
                self::fail($file, $context);
            }
            if ($entry["hourBucket"] === $hourBucket) {
                $activeLimits[$ipHash] = $entry;
            }
        }

        $ipHash = hash("sha256", $clientIp);
        $entry = $activeLimits[$ipHash] ?? [
            "minuteBucket" => $minuteBucket,
            "minuteCount" => 0,
            "hourBucket" => $hourBucket,
            "hourCount" => 0,
        ];
        if ($entry["minuteBucket"] !== $minuteBucket) {
            $entry["minuteBucket"] = $minuteBucket;
            $entry["minuteCount"] = 0;
        }
        if ($entry["hourBucket"] !== $hourBucket) {
            $entry["hourBucket"] = $hourBucket;
            $entry["hourCount"] = 0;
        }

        if (
            $entry["minuteCount"] >= $requestsPerMinute
            || ($requestsPerHour !== null && $entry["hourCount"] >= $requestsPerHour)
        ) {
            flock($file, LOCK_UN);
            fclose($file);
            ApiAccess::respond($limitMessage, 429);
        }
        if (!isset($activeLimits[$ipHash]) && count($activeLimits) >= self::MAX_ACTIVE_IPS) {
            self::fail($file, $context);
        }

        $entry["minuteCount"]++;
        $entry["hourCount"]++;
        $activeLimits[$ipHash] = $entry;
        $encodedLimits = json_encode($activeLimits);
        if (
            !is_string($encodedLimits)
            || strlen($encodedLimits) > self::MAX_FILE_BYTES
            || !ftruncate($file, 0)
            || !rewind($file)
        ) {
            self::fail($file, $context);
        }
        $written = 0;
        $encodedLength = strlen($encodedLimits);
        while ($written < $encodedLength) {
            $bytesWritten = fwrite($file, substr($encodedLimits, $written));
            if (!is_int($bytesWritten) || $bytesWritten < 1) {
                self::fail($file, $context);
            }
            $written += $bytesWritten;
        }
        if (!fflush($file)) {
            self::fail($file, $context);
        }

        flock($file, LOCK_UN);
        fclose($file);
    }

    // Ghi chú nghiệp vụ: Xử lý trao đổi với Chatbot AI và trả thông tin hỗ trợ quản lý sân bay.
    private static function fail(mixed $file, string $context): never
    {
        if (is_resource($file)) {
            flock($file, LOCK_UN);
            fclose($file);
        }
        error_log("Could not read or update public rate limits for " . $context . ".");
        ApiAccess::respond("Máy chủ chưa thể kiểm tra giới hạn truy cập. Vui lòng thử lại sau.", 503);
    }
}
