<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\Database;

class ExportController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Exportar a CSV y descargar
     */
    public function csv(Request $r): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('reportes.exportar')) {
            Response::error('No tienes permiso para exportar reportes.', 403);
            return;
        }
        $tabla  = $r->get('tabla', '');
        $sql    = $r->get('sql', '');
        $nombre = $r->get('nombre', 'export');

        if (empty($sql)) {
            Response::error('Consulta no válida');
        }

        $data = $this->db->select($sql);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $nombre . '_' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-cache');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8

        // Cabeceras
        if (!empty($data)) {
            fputcsv($output, array_keys($data[0]), ';', '"', '');
        }

        // Datos
        foreach ($data as $row) {
            fputcsv($output, $row, ';', '"', '');
        }

        fclose($output);
        exit;
    }

    /**
     * Exportar a PDF vía mpdf
     */
    public function pdf(Request $r): void
    {
        if (!\SIG\Middleware\RoleMiddleware::hasPermission('reportes.exportar')) {
            Response::error('No tienes permiso para exportar reportes.', 403);
            return;
        }
        $tabla  = $r->get('tabla', '');
        $sql    = trim((string)$r->get('sql', ''));
        $nombre = $r->get('nombre', 'export');
        $titulo = $r->get('titulo', 'Reporte');

        if (empty($sql)) {
            Response::error('Consulta no válida', 422);
        }

        $decoded = base64_decode($sql, true);
        if ($decoded !== false && mb_check_encoding($decoded, 'UTF-8')) {
            $sql = trim($decoded);
        }

        if (!preg_match('/^\\s*SELECT\\b/i', $sql)
            || str_contains(strtolower($sql), ';')) {
            Response::error('Solo se permiten consultas SELECT únicas', 422);
        }

        if (!mb_check_encoding($sql, 'UTF-8')
            || preg_match('/\b(INSERT|UPDATE|DELETE|DROP|ALTER|TRUNCATE|CREATE|CALL|EXEC|INTO\s+OUTFILE)\b/i', $sql)) {
            Response::error('Consulta de exportación no segura', 422);
        }

        try {
            $data = $this->db->select($sql);
        } catch (\Throwable $e) {
            Response::error('No fue posible generar el PDF: ' . $e->getMessage(), 422);
        }

        // Generar HTML de la tabla
        $cabecera = '<h2 style="text-align:center;color:#333;font-family:sans-serif">' . htmlspecialchars($titulo) . '</h2>'
            . '<p style="text-align:center;color:#999;font-size:12px">Generado: ' . date('d/m/Y H:i') . '</p>'
            . '<hr>'
            . '<table border="1" cellpadding="6" cellspacing="0" style="width:100%;border-collapse:collapse;font-family:sans-serif;font-size:12px">';

        // Generar PDF con mpdf. Se escribe en bloques para no superar el
        // límite de PCRE (pcre.backtrack_limit) con consultas grandes.
        // mPDF consume mucha memoria con miles de filas: se amplía el límite
        // y se libera la memoria del proceso al terminar.
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
        try {
            $mpdf = new \Mpdf\Mpdf([
                'mode'          => 'utf-8',
                'margin_left'   => 10,
                'margin_right'  => 10,
                'margin_top'    => 15,
                'margin_bottom' => 15,
                'format'        => 'A4-L', // Landscape
            ]);
            $mpdf->SetTitle($titulo);
            $mpdf->WriteHTML($cabecera);

            if (!empty($data)) {
                $thead = '<thead><tr style="background:#764ba2;color:#fff">';
                foreach (array_keys($data[0]) as $col) {
                    $thead .= '<th>' . htmlspecialchars($col) . '</th>';
                }
                $thead .= '</tr></thead><tbody>';
                $mpdf->WriteHTML($thead);

                $lote = '';
                $filas = 0;
                foreach ($data as $row) {
                    $lote .= '<tr>';
                    foreach ($row as $val) {
                        $lote .= '<td>' . htmlspecialchars((string)$val) . '</td>';
                    }
                    $lote .= '</tr>';
                    $filas++;
                    if ($filas >= 200) {
                        $mpdf->WriteHTML($lote);
                        $lote = '';
                        $filas = 0;
                    }
                }
                if ($lote !== '') {
                    $mpdf->WriteHTML($lote);
                }
                $mpdf->WriteHTML('</tbody>');
            } else {
                $mpdf->WriteHTML('<tr><td style="text-align:center;padding:30px;color:#999">No hay datos</td></tr>');
            }

            $mpdf->WriteHTML('</table>');
            $mpdf->Output($nombre . '_' . date('Y-m-d') . '.pdf', 'D');
        } catch (\Throwable $e) {
            Response::error('Error al generar el PDF: ' . $e->getMessage(), 500);
        }
        exit;
    }

    /**
     * Helper: Botón de exportación para vistas
     * Devuelve HTML con los botones
     */
    public static function botones(string $sql, string $nombre, string $titulo): string
    {
        $sql64 = base64_encode($sql);
        $basePath = defined('BASE_PATH') ? BASE_PATH : '';

        return '<div class="btn-group btn-group-sm">
            <a href="' . $basePath . '/exportar/csv?sql=' . urlencode($sql64) . '&nombre=' . urlencode($nombre) . '&tabla=' . urlencode($nombre) . '"
               class="btn btn-outline-success rounded-start" title="Exportar Excel">
                <i class="fas fa-file-excel me-1"></i>Excel
            </a>
            <a href="' . $basePath . '/exportar/pdf?sql=' . urlencode($sql64) . '&nombre=' . urlencode($nombre) . '&titulo=' . urlencode($titulo) . '&tabla=' . urlencode($nombre) . '"
               class="btn btn-outline-danger rounded-end" title="Exportar PDF">
                <i class="fas fa-file-pdf me-1"></i>PDF
            </a>
        </div>';
    }
}
