<?php
/**
 * MyOpenMuWeb example
 * SPDX-License-Identifier: GPL-3.0-only
 */
declare(strict_types=1);
namespace MyOpenMuWeb\Example;
use App\Core\Database\Database;
use App\Core\Module\ModuleDatabaseOwnership;
final readonly class NoticeService implements NoticeInterface
{
    public function __construct(private Database $db, private string $table) {}
    public static function fromDatabase(Database $db): self
    { return new self($db, ModuleDatabaseOwnership::tableName('ExampleNotice', 'Item')); }
    public function count(): int
    { return (int) ($this->db->fetchOne("SELECT COUNT(*) AS count FROM {$this->table}")['count'] ?? 0); }
    public function latest(int $limit): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->fetchAll("SELECT \"Id\" AS id, \"Body\" AS body FROM {$this->table} ORDER BY \"CreatedAt\" DESC, \"Id\" DESC LIMIT {$limit}");
    }
    public function create(string $body): void
    { $this->db->execute("INSERT INTO {$this->table} (\"Id\", \"Body\") VALUES (:id, :body)", ['id'=>bin2hex(random_bytes(16)), 'body'=>self::validateBody($body)]); }
    public function update(string $id, string $body): void
    { self::validateId($id); $this->db->execute("UPDATE {$this->table} SET \"Body\" = :body WHERE \"Id\" = :id", ['id'=>$id,'body'=>self::validateBody($body)]); }
    public function delete(string $id): void
    { self::validateId($id); $this->db->execute("DELETE FROM {$this->table} WHERE \"Id\" = :id", ['id'=>$id]); }
    private static function validateBody(string $body): string
    { $body=trim($body); if ($body==='' || strlen($body)>2000) throw new \InvalidArgumentException('Invalid notice text'); return $body; }
    private static function validateId(string $id): void
    { if (preg_match('/^[a-f0-9]{32}$/D', $id)!==1) throw new \InvalidArgumentException('Invalid notice id'); }
}
