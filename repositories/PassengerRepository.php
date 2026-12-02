<?php
declare(strict_types=1);

/** Đọc và lưu hồ sơ hành khách, giữ nguyên liên kết với vé. */
final class PassengerRepository
{
    public function __construct(private PDO $connection)
    {
    }

    public function findAll(): array
    {
        $statement = $this->connection->query(
            "SELECT p.id, p.ma_hk, p.ho_ten, p.anh_chan_dung, p.cccd_passport, p.quoc_tich,
                    p.so_dien_thoai, p.email, p.trang_thai, COUNT(t.id) AS ticket_count
             FROM hanhkhach p
             LEFT JOIN ve_maybay t ON t.ma_hk = p.ma_hk
             GROUP BY p.id, p.ma_hk, p.ho_ten, p.anh_chan_dung, p.cccd_passport, p.quoc_tich,
                      p.so_dien_thoai, p.email, p.trang_thai
             ORDER BY p.id DESC"
        );
        $passengers = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($passengers as &$passenger) {
            $passenger["id"] = (int) $passenger["id"];
            $passenger["ticket_count"] = (int) $passenger["ticket_count"];
        }
        unset($passenger);

        return $passengers;
    }

    public function findCodeById(int $id): ?string
    {
        $statement = $this->connection->prepare(
            "SELECT ma_hk FROM hanhkhach WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
        $code = $statement->fetchColumn();

        return $code === false ? null : (string) $code;
    }

    public function hasTickets(string $passengerCode): bool
    {
        $statement = $this->connection->prepare(
            "SELECT COUNT(*) FROM ve_maybay WHERE ma_hk = :ma_hk"
        );
        $statement->execute([":ma_hk" => $passengerCode]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function deleteById(int $id): void
    {
        $statement = $this->connection->prepare(
            "DELETE FROM hanhkhach WHERE id = :id"
        );
        $statement->execute([":id" => $id]);
    }

    public function create(Passenger $passenger): void {
        $this->connection->beginTransaction();
        try {
            $temporaryCode = "NEW-" . bin2hex(random_bytes(8));
            $statement = $this->connection->prepare(
                "INSERT INTO hanhkhach (ma_hk, ho_ten, cccd_passport, quoc_tich, so_dien_thoai, email, trang_thai)
                 VALUES (:ma_hk, :ho_ten, :cccd_passport, :quoc_tich, :so_dien_thoai, :email, :trang_thai)"
            );
            $statement->execute([
                ":ma_hk" => $temporaryCode,
                ":ho_ten" => $passenger->name,
                ":cccd_passport" => $passenger->identity,
                ":quoc_tich" => $passenger->nationality,
                ":so_dien_thoai" => $passenger->phone,
                ":email" => $passenger->email,
                ":trang_thai" => $passenger->status,
            ]);

            $id = (int) $this->connection->lastInsertId();
            $passengerCode = "HK" . str_pad((string) $id, 2, "0", STR_PAD_LEFT);
            $updateCode = $this->connection->prepare(
                "UPDATE hanhkhach SET ma_hk = :ma_hk WHERE id = :id"
            );
            $updateCode->execute([":ma_hk" => $passengerCode, ":id" => $id]);
            $this->connection->commit();
        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }
            throw $exception;
        }
    }

    public function update(int $id, Passenger $passenger): bool {
        $statement = $this->connection->prepare(
            "UPDATE hanhkhach
             SET ho_ten = :ho_ten, cccd_passport = :cccd_passport, quoc_tich = :quoc_tich,
                 so_dien_thoai = :so_dien_thoai, email = :email, trang_thai = :trang_thai
             WHERE id = :id"
        );
        $statement->execute([
            ":ho_ten" => $passenger->name,
            ":cccd_passport" => $passenger->identity,
            ":quoc_tich" => $passenger->nationality,
            ":so_dien_thoai" => $passenger->phone,
            ":email" => $passenger->email,
            ":trang_thai" => $passenger->status,
            ":id" => $id,
        ]);

        return $statement->rowCount() > 0 || $this->exists($id);
    }

    private function exists(int $id): bool
    {
        $statement = $this->connection->prepare(
            "SELECT id FROM hanhkhach WHERE id = :id"
        );
        $statement->execute([":id" => $id]);

        return (bool) $statement->fetchColumn();
    }
}
