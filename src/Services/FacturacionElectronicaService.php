<?php
namespace SIG\Services;

use SIG\Core\Database;

/**
 * Servicio de FacturaciÃ³n ElectrÃ³nica (DIAN)
 * 
 * IntegraciÃ³n con API 
 * Lee configuraciones desde vb_configuraciones (grupo 'fe')
 * PermitE configurar todo desde la UI de administraciÃ³n
 */
class FacturacionElectronicaService
{
    private Database $db;
    /** @var array<string, mixed> */
    private array $config;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->config = $this->cargarConfiguracion();
    }

    /**
     * Cargar configuraciÃ³n de FE desde la BD
     */
    /** @return array<string, mixed> */
    private function cargarConfiguracion(): array
    {
        $rows = $this->db->select(
            "SELECT clave, valor FROM vb_configuraciones WHERE grupo = 'fe'"
        );

        $config = [];
        foreach ($rows as $row) {
            $config[$row['clave']] = $row['valor'];
        }

        // Valores por defecto
        $defaults = [
            'nit'               => '',
            'software_id'       => '',
            'clave_certificado' => '',
            'llave_envio'       => '',
            'usuario_api'       => '',
            'llave_api'         => '',
            'url_api'           => 'https://www.factin.app:8443/Movimientoapi',
            'url_api_articulos' => 'http://159.65.32.58:5041/Inarticulosapi',
            'prefijo'           => 'SD30',
            'resolucion'        => '',
            'rango_inicio'      => '1',
            'rango_fin'         => '2000',
        ];

        return array_merge($defaults, $config);
    }

    /**
     * Probar conexiÃ³n con la API
     */
    /** @return array<string, mixed> */
    public function testConexion(): array
    {
        $url = $this->config['url_api'];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['success' => false, 'message' => "Error de conexiÃ³n: {$error}", 'code' => 0];
        }

        return [
            'success' => $httpCode < 500,
            'message' => "API respondiÃ³ con cÃ³digo {$httpCode}",
            'code'    => $httpCode,
        ];
    }

    /**
     * Sincronizar un producto con Factin
     */
    /** @return array<string, mixed> */
    public function sincronizarProducto(int $idProducto): array
    {
        $producto = $this->db->fetchOne(
            "SELECT p.*, i.iva FROM vb_productos p
             LEFT JOIN vb_ivas i ON p.id_iva = i.id_iva
             WHERE p.id_producto = :id",
            ['id' => $idProducto]
        );

        if (!$producto) {
            return ['success' => false, 'message' => 'Producto no encontrado'];
        }

        $url = $this->config['url_api_articulos'] . '?llave=' . $this->config['llave_api'];

        $payload = [
            'codigo' => $producto['codigo'],
            'nombre' => $producto['descripcion'] . ' ' . ($producto['presentacion'] ?? ''),
            'inarticulosbodega' => [
                ['bodega' => '1', 'costo' => (float)$producto['valor_compra'], 'precio' => (float)$producto['valor_venta']]
            ],
            'inarticuloslistaprecio' => [
                ['lista' => '1', 'precio' => (float)$producto['valor_venta']]
            ],
            'inarticuloscompuesto' => [],
            'inarticulosstock' => [],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [
            'success'    => $httpCode < 400,
            'http_code'  => $httpCode,
            'response'   => json_decode($response, true) ?? $response,
            'producto'   => $producto['codigo'],
        ];
    }

    /**
     * Enviar factura electrÃ³nica a la DIAN vÃ­a Factin
     */
    /** @return array<string, mixed> */
    public function enviarFactura(int $idFactura): array
    {
        $factura = $this->db->fetchOne(
            "SELECT f.*, c.nombre AS cliente_nombre, c.documento AS cliente_documento,
                    c.direccion AS cliente_direccion, c.tipo_documento,
                    u.nombre_usuario AS vendedor_nombre
             FROM vb_facturas f
             LEFT JOIN vb_clientes c ON f.id_cliente = c.id_cliente
             LEFT JOIN vb_usuarios u ON f.id_vendedor = u.id_usuario
             WHERE f.id_factura = :id AND f.estado = 'ACTIVA'",
            ['id' => $idFactura]
        );

        if (!$factura) {
            return ['success' => false, 'message' => 'Factura no encontrada o no activa'];
        }

        // Validar cliente (no genÃ©rico)
        $doc = trim($factura['cliente_documento'] ?? '');
        $nombre = trim($factura['cliente_nombre'] ?? '');
        if (empty($doc) || strlen(preg_replace('/\D+/', '', $doc)) < 5 || $doc === '12345' ||
            preg_match('/cliente\s+estandar|cliente\s+general|consumidor\s+final/i', $nombre)) {
            return ['success' => false, 'message' => 'Cliente no válido para facturación electrónica. Seleccione un cliente real.'];
        }

        // Validar rango FE
        $codigo = (int)$factura['codigo'];
        if ($codigo < (int)$this->config['rango_inicio'] || $codigo > (int)$this->config['rango_fin']) {
            return ['success' => false, 'message' => "Factura #{$codigo} fuera de rango FE ({$this->config['rango_inicio']}-{$this->config['rango_fin']})"];
        }

        // Obtener detalles
        $detalles = $this->db->select(
            "SELECT d.*, p.codigo AS codigo_producto, p.descripcion, p.presentacion, p.tipo_venta, p.fraccion, p.valor_unidad, p.valor_intermedio, i.iva
             FROM vb_detalle_facturas d
             LEFT JOIN vb_productos p ON d.id_producto = p.id_producto
             LEFT JOIN vb_ivas i ON p.id_iva = i.id_iva
             WHERE d.id_factura = :id",
            ['id' => $idFactura]
        );

        // Construir payload para Factin
        $items = [];
        $totalIva = 0;
        $totalBruto = 0;
        $totalDescuento = 0;

        foreach ($detalles as $idx => $det) {
            $descuentoLinea = round((float)($det['descuento'] ?? 0), 2, PHP_ROUND_HALF_UP);
            $cantUnd = max(0, (int)($det['cantidad_unidad'] ?? 0));
            $cantFrac = max(0, (int)($det['cantidad_fraccion'] ?? 0));
            $cantInter = max(0, (int)($det['cantidad_intermedia'] ?? 0));
            $cantDec = (float)($det['cantidad_decimal'] ?? 0);
            $valorInter = (float)($det['valor_intermedio'] ?? 0);
            $subtotalNeto = round((float)$det['subtotal'], 2, PHP_ROUND_HALF_UP);

            if (($det['tipo_venta'] ?? '') === 'FRACCION_DECIMAL' || ($cantUnd + $cantFrac + $cantInter <= 0 && $cantDec > 0)) {
                $cantidad = $cantDec;
                $valor = (float)$det['precio_unitario'];
            } elseif ($cantUnd > 0) {
                $cantidad = $cantUnd;
                $valor = (float)$det['precio_unitario'];
            } elseif ($cantInter > 0 && $valorInter > 0) {
                $cantidad = $cantInter;
                $valor = $valorInter;
            } elseif ($cantFrac > 0) {
                $cantidad = $cantFrac;
                $valor = (float)$det['precio_unitario'];
            } else {
                $cantidad = 1;
                $valor = (float)$det['precio_unitario'];
            }

            // La línea debe cuadrar: cantidad * valor - descuento = base neta.
            $brutoLinea = round($cantidad * $valor, 2, PHP_ROUND_HALF_UP);
            if (abs($brutoLinea - ($subtotalNeto + $descuentoLinea)) > 0.01 && $cantidad > 0) {
                $valor = round(($subtotalNeto + $descuentoLinea) / $cantidad, 2, PHP_ROUND_HALF_UP);
            }
            $items[] = [
                'codigo'     => $det['codigo_producto'] ?? ('PROD' . $det['id_producto']),
                'nombre'     => $det['descripcion'] . ' ' . ($det['presentacion'] ?? ''),
                'cantidad'   => round($cantidad, 4, PHP_ROUND_HALF_UP),
                'valor'      => round($valor, 2, PHP_ROUND_HALF_UP),
                'subtotal'   => $subtotalNeto,
                'descuento'  => round($descuentoLinea, 2, PHP_ROUND_HALF_UP),
                'iva'        => (float)$det['iva'],
                'iva_valor'  => round((float)$det['iva_valor'], 2, PHP_ROUND_HALF_UP),
            ];
            $totalIva += (float)$det['iva_valor'];
            $totalBruto += $subtotalNeto + $descuentoLinea;
            $totalDescuento += $descuentoLinea;
        }

        $url = $this->config['url_api']
             . '?llave=' . urlencode($this->config['llave_api'])
             . '&nuevo=false&bodegg=-&usuario=' . urlencode($this->config['usuario_api'])
             . '&tipocosto=promedio&llaveusuario=' . urlencode($this->config['llave_api']);

        $payload = [
            'consecutivo'        => $codigo,
            'prefijo'            => $this->config['prefijo'],
            'idtercero'          => $doc,
            'tercero'            => $nombre,
            'nit'                => $this->config['nit'],
            'software_id'        => $this->config['software_id'],
            'clave_certificado'  => $this->config['clave_certificado'],
            'llave_envio'        => $this->config['llave_envio'],
            'bruto'              => round($totalBruto, 2, PHP_ROUND_HALF_UP),
            'iva'                => round($totalIva, 2, PHP_ROUND_HALF_UP),
            'subtotal'           => round($totalBruto - $totalDescuento, 2, PHP_ROUND_HALF_UP),
            'descuento'          => round($totalDescuento, 2, PHP_ROUND_HALF_UP),
            'total'              => round((float)$factura['total'], 2, PHP_ROUND_HALF_UP),
            'compa'              => '1',
            'fecha'              => $factura['fecha'],
            'tipodoc'            => $factura['tipo_documento'] ?? 'CC',
            'documento'          => $doc,
            'direccion'          => $factura['cliente_direccion'] ?? '',
            'detallesFactura'    => $items,
        ];

        // Log para debug
        $logFile = __DIR__ . '/../../var/logs/fe_' . date('Y-m-d') . '.log';
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) mkdir($logDir, 0755, true);
        file_put_contents($logFile, date('H:i:s') . " Enviando factura #{$codigo} a DIAN\n", FILE_APPEND);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        file_put_contents($logFile, date('H:i:s') . " HTTP {$httpCode}: " . substr($response, 0, 500) . "\n", FILE_APPEND);

        if ($error) {
            return ['success' => false, 'message' => "Error de conexión con Factin: {$error}"];
        }

        $data = json_decode($response, true);

        // Procesar respuesta
        $cufe = null;
        $qr   = null;

        if ($data) {
            if (isset($data['movimiento']['faencmovi']['cufe'])) {
                $cufe = $data['movimiento']['faencmovi']['cufe'];
                $qr   = $data['movimiento']['faencmovi']['qr'] ?? null;
            } elseif (isset($data['data']['movimiento']['faencmovi']['cufe'])) {
                $cufe = $data['data']['movimiento']['faencmovi']['cufe'];
                $qr   = $data['data']['movimiento']['faencmovi']['qr'] ?? null;
            } elseif (isset($data['cufe'])) {
                $cufe = $data['cufe'];
                $qr   = $data['qr'] ?? null;
            }
        }

        // Guardar CUFE en la factura
        if ($cufe) {
            $this->db->executeAffected(
                "UPDATE vb_facturas SET cufe = :cufe, qr = :qr WHERE id_factura = :id AND cufe IS NULL",
                ['cufe' => $cufe, 'qr' => $qr, 'id' => $idFactura]
            );
        }

        $exito = $httpCode === 200 && ($data['codigo'] ?? '') === '200' || ($data['success'] ?? false);

        return [
            'success'    => $exito || !empty($cufe),
            'http_code'  => $httpCode,
            'cufe'       => $cufe,
            'qr'         => $qr,
            'message'    => $exito ? 'Factura electrÃ³nica emitida exitosamente' : ($data['message'] ?? 'Error al emitir factura electrÃ³nica'),
            'raw'        => $data,
        ];
    }

    /**
     * Guardar/actualizar configuraciÃ³n de FE
     */
    /** @param array<string, mixed> $data */
    public function guardarConfiguracion(array $data): void
    {
        foreach ($data as $clave => $valor) {
            // Verificar si existe
            $existe = $this->db->fetchOne(
                "SELECT id_config FROM vb_configuraciones WHERE grupo = 'fe' AND clave = :clave",
                ['clave' => $clave]
            );

            if ($existe) {
                $this->db->executeAffected(
                    "UPDATE vb_configuraciones SET valor = :valor, updated_at = NOW() WHERE grupo = 'fe' AND clave = :clave",
                    ['valor' => (string)$valor, 'clave' => $clave]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO vb_configuraciones (grupo, clave, valor, tipo) VALUES ('fe', :clave, :valor, 'TEXTO')",
                    ['clave' => $clave, 'valor' => (string)$valor]
                );
            }
        }

        // Recargar configuraciÃ³n
        $this->config = $this->cargarConfiguracion();
    }

    /**
     * Obtener configuraciÃ³n actual
     */
    /** @return array<string, mixed> */
    public function getConfiguracion(): array
    {
        return $this->config;
    }
}
