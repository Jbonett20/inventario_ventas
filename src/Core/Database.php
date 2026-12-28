<?php
namespace SIG\Core;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Clase Database - Conexión PDO con prepared statements
 * 
 * Singleton para manejar la conexión a la base de datos
 * con soporte para consultas preparadas (seguridad contra SQL Injection).
 */
class Database
{
    private static ?Database $instance = null;
    private static ?self $testInstance = null;
    private ?PDO $pdo = null;
    /** @var array<string, mixed> */
    private array $config;

    private function __construct()
    {
        $this->config = require __DIR__ . '/../config/database.php';
        $this->connect();
    }

    /**
     * Obtener la instancia única (Singleton)
     */
    public static function getInstance(): self
    {
        if (self::$testInstance !== null) {
            return self::$testInstance;
        }
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /** Inyecta una conexión aislada para pruebas; null restaura la conexión configurada. */
    public static function useConnection(?PDO $pdo): void
    {
        if ($pdo === null) {
            self::$testInstance = null;
            return;
        }
        $instance = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $instance->pdo = $pdo;
        self::$testInstance = $instance;
    }

    /**
     * Establecer la conexión PDO
     */
    private function connect(): void
    {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $this->config['host'],
                $this->config['port'],
                $this->config['db_name'],
                $this->config['charset']
            );

            $this->pdo = new PDO(
                $dsn,
                $this->config['username'],
                $this->config['password'],
                $this->config['options']
            );

            // Configurar zona horaria y charset
            $this->pdo->exec("SET time_zone = '-05:00'");
            $this->pdo->exec("SET NAMES 'utf8mb4' COLLATE 'utf8mb4_unicode_ci'");

            // Fechas escritas en formato año-día-mes (0207-10-01) se interpretaban
            // como año-mes-día y se guardaban corridas. En modo estricto MySQL las
            // rechaza en vez de adivinar.
            $this->pdo->exec("SET SESSION sql_mode = CONCAT_WS(',', @@SESSION.sql_mode, 'STRICT_TRANS_TABLES', 'NO_ZERO_IN_DATE', 'NO_ZERO_DATE')");
        } catch (PDOException $e) {
            ErrorLogger::logThrowable($e, 'BD_CONEXION');
            throw new RuntimeException('Error de conexión a la base de datos: ' . $e->getMessage());
        }
    }

    /**
     * Obtener la conexión PDO
     */
    public function getConnection(): PDO
    {
        if ($this->pdo === null) {
            $this->connect();
        }
        return $this->pdo;
    }

    /**
     * Ejecutar una consulta SELECT con prepared statements
     * 
     * @param string $sql  Consulta SQL con placeholders (:nombre o ?)
     * @param array<string, mixed> $params Parámetros para la consulta
     * @return list<array<string, mixed>> Array de resultados
     */
    public function select(string $sql, array $params = []): array
    {
        $stmt = $this->execute($sql, $params);
        return $stmt->fetchAll();
    }

    /**
     * Obtener una sola fila
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = $this->execute($sql, $params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Ejecutar una consulta INSERT y devolver el ID insertado
     *
     * @param array<string, mixed> $params
     */
    public function insert(string $sql, array $params = []): int
    {
        $this->execute($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Ejecutar una consulta UPDATE/DELETE y devolver filas afectadas
     *
     * @param array<string, mixed> $params
     */
    public function executeAffected(string $sql, array $params = []): int
    {
        $stmt = $this->execute($sql, $params);
        return $stmt->rowCount();
    }

    /**
     * Ejecutar cualquier consulta preparada
     * 
     * @param string $sql  Consulta SQL con placeholders
     * @param array<string, mixed> $params Parámetros seguros
     * @return \PDOStatement
     */
    public function execute(string $sql, array $params = []): \PDOStatement
    {
        try {
            $pdo = $this->getConnection();
            $stmt = $pdo->prepare($sql);
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                // PDO SQLite toma los parámetros como texto si se pasan todos en execute().
                // Enlazar por tipo mantiene las comparaciones numéricas de los filtros.
                foreach ($params as $key => $value) {
                    $name = is_int($key) ? $key + 1 : ':' . ltrim((string)$key, ':');
                    $stmt->bindValue($name, $value, match (true) {
                        is_int($value) => PDO::PARAM_INT,
                        is_bool($value) => PDO::PARAM_BOOL,
                        $value === null => PDO::PARAM_NULL,
                        default => PDO::PARAM_STR,
                    });
                }
                $stmt->execute();
            } else {
                $stmt->execute($params);
            }
            return $stmt;
        } catch (PDOException $e) {
            ErrorLogger::logThrowable($e, 'BD_SQL', [
                'sql'    => $sql,
                'params' => $params,
            ]);
            throw $e;
        }
    }

    /**
     * Iniciar una transacción
     */
    public function beginTransaction(): bool
    {
        return $this->pdo->beginTransaction();
    }

    /**
     * Confirmar una transacción
     */
    public function commit(): bool
    {
        return $this->pdo->commit();
    }

    /**
     * Revertir una transacción
     */
    public function rollback(): bool
    {
        return $this->pdo->rollBack();
    }

    /**
     * Obtener el último ID insertado
     */
    public function lastInsertId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Prevenir clonación (Singleton)
     */
    private function __clone() {}
    public function __wakeup() {
        throw new RuntimeException('Cannot unserialize singleton');
    }
}
