<?php
namespace SIG\Models;

use SIG\Core\Database;

/**
 * Parámetros generales del sistema guardados en vb_configuracion.
 */
class Configuracion
{
    /** Meses de aviso permitidos para caducidad */
    public const MESES_AVISO = [1, 2, 3];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function obtener(string $clave, ?string $default = null): ?string
    {
        $row = $this->db->fetchOne(
            "SELECT valor FROM vb_configuracion WHERE clave = :clave",
            ['clave' => $clave]
        );

        return $row['valor'] ?? $default;
    }

    public function guardar(string $clave, string $valor, ?string $descripcion = null): void
    {
        $this->db->executeAffected(
            "INSERT INTO vb_configuracion (clave, valor, descripcion)
             VALUES (:clave, :valor, :desc)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor), descripcion = COALESCE(VALUES(descripcion), descripcion)",
            ['clave' => $clave, 'valor' => $valor, 'desc' => $descripcion]
        );
    }

    /**
     * Meses de aviso generales. Si el valor guardado no es válido se usa 1 mes,
     * que es el valor por defecto del sistema.
     */
    public function mesesAvisoCaducidad(): int
    {
        $valor = (int)($this->obtener('caducidad_meses_aviso', '1') ?? 1);

        return in_array($valor, self::MESES_AVISO, true) ? $valor : 1;
    }

    public function guardarMesesAvisoCaducidad(int $meses): int
    {
        if (!in_array($meses, self::MESES_AVISO, true)) {
            throw new \InvalidArgumentException('El aviso de caducidad solo puede ser de 1, 2 o 3 meses.');
        }

        $this->guardar(
            'caducidad_meses_aviso',
            (string)$meses,
            'Meses de aviso por defecto para productos próximos a caducar (1, 2 o 3)'
        );

        return $meses;
    }
}
