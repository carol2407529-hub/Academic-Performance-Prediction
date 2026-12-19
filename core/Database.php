<?php
declare(strict_types=1);

/**
 * Singleton: one Database instance and at most one PDO connection
 * per PHP request (or CLI process).
 */
final class Database
{
    private static ?self $instance = null;
    private ?PDO $connection = null;

    private function __construct()
    {
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            $c = cfg('db');
            $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}";
            $this->connection = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        }

        return $this->connection;
    }

    // Check transaction state without opening a connection if one failed.
    public function inTransaction(): bool
    {
        return $this->connection !== null && $this->connection->inTransaction();
    }

    private function __clone()
    {
    }

    public function __serialize(): array
    {
        throw new LogicException('The database singleton cannot be serialized.');
    }

    public function __unserialize(array $data): void
    {
        throw new LogicException('The database singleton cannot be unserialized.');
    }
}
