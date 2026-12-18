<?php

declare(strict_types=1);

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $config = Config::get('database');
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['database']
        );

        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);
        // UTC makes CURRENT_TIMESTAMP and UTC_TIMESTAMP() agree. Strict mode is set explicitly
        // because hosted MySQL servers do not all share the same default sql_mode.
        $pdo->exec(
            "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,"
            . "ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION'"
        );

        return self::$connection = $pdo;
    }

    /**
     * Run $callback inside a transaction and return its result.
     * Do not call redirect() inside the callback: exiting skips the commit.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        $pdo = self::connection();
        $pdo->beginTransaction();
        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** Fetch one row or null. */
    public static function fetchOne(string $sql, array $parameters = []): ?array
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($parameters);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string, mixed>> */
    public static function fetchAll(string $sql, array $parameters = []): array
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchAll();
    }

    public static function fetchValue(string $sql, array $parameters = []): mixed
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($parameters);
        return $statement->fetchColumn();
    }

    /** Run a write statement and return the number of affected rows. */
    public static function execute(string $sql, array $parameters = []): int
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($parameters);
        return $statement->rowCount();
    }

    /** Run an INSERT and return the new id. */
    public static function insert(string $sql, array $parameters = []): int
    {
        self::execute($sql, $parameters);
        return (int) self::connection()->lastInsertId();
    }
}
