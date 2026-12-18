<?php
namespace SIG\Controllers;

use SIG\Core\Request;
use SIG\Core\Response;
use SIG\Core\View;
use SIG\Core\Session;
use SIG\Models\Egreso;
use SIG\Middleware\RoleMiddleware;
use DomainException;
use InvalidArgumentException;

class EgresoController
{
    private Egreso $model;
    private Session $session;
    public function __construct() { $this->model = new Egreso(); $this->session = Session::getInstance(); }

    public function index(Request $r): string
    {
        if (!RoleMiddleware::hasPermission('egresos.gestion')) {
            Response::error('No tienes permiso para acceder a egresos.', 403);
            return '';
        }
        return (new View())->render('egresos/index', [
            'title' => 'Egresos',
            'tipos' => $this->model->tipos(),
            'tiposTodos' => $this->model->tiposTodos(),
            'metodosPago' => Egreso::METODOS_PAGO,
            'meses' => $this->model->meses(RoleMiddleware::scopeUserId()),
            'username'   => $this->session->get('username'),
            'userTipo'   => $this->session->getUserType(),
            'userImagen' => $this->session->get('user_imagen'),
        ]);
    }

    public function listar(Request $r): void
    {
        Response::success($this->model->listar(
            (int)$r->get('page', 1),
            25,
            (string)$r->get('mes', ''),
            (string)$r->get('desde', ''),
            (string)$r->get('hasta', ''),
            RoleMiddleware::scopeUserId()
        ));
    }

    public function pdf(Request $r): void
    {
        $id = (int)$r->param('id');
        $egreso = $this->model->obtener($id);
        $userId = $this->session->getUserId();
        if ($egreso === null || ($userId === null || (!RoleMiddleware::isAdmin() && (int)($egreso['id_usuario'] ?? 0) !== $userId))) {
            Response::error('Egreso no encontrado', 404);
            return;
        }
        $e = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        $dinero = static fn(mixed $v): string => '$' . number_format((float)$v, 2, ',', '.');
        $html = '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><style>
            @page{size:80mm 297mm;margin:0}
            body{font-family:"Courier New",monospace;font-size:9px;color:#000;margin:0;width:72mm}
            .center{text-align:center}
            .header{border-bottom:1px dashed #000;padding-bottom:6px;margin-bottom:6px}
            .header h1{font-size:12px;margin:0;text-transform:uppercase}
            .header p{margin:1px 0;font-size:8px}
            .divider{border-bottom:1px dashed #000;margin:5px 0}
            .row{width:100%;border-collapse:collapse;margin:3px 0}
            .row td{padding:1px 0;vertical-align:top;font-size:9px}
            .row .label{font-weight:bold;width:29mm}
            .amount{font-size:12px;font-weight:bold}
            .footer{text-align:center;font-size:7px;margin-top:8px;padding-top:4px;border-top:1px dashed #000}
            .signature{margin-top:12mm;text-align:center;font-size:8px}
        </style></head><body>';
        $html .= '<div class="header center"><h1>Comprobante de egreso</h1>';
        $html .= '<p><strong>EGRESO No. ' . (int)$egreso['id_egreso'] . '</strong></p>';
        $html .= '<p>' . $e($egreso['fecha']) . '</p></div>';
        $html .= '<table class="row">';
        foreach ([
            'Tipo' => $egreso['tipo_egreso_nombre'],
            'Pagado a' => $egreso['pagado_a'] ?: '—',
            'Método' => $egreso['metodo_pago'],
            'Observación' => $egreso['observacion'] ?: '—',
            'Registrado por' => $egreso['nombre_usuario'] ?: '—',
        ] as $label => $value) {
            $html .= '<tr><td class="label">' . $e($label) . ':</td><td>' . $e($value) . '</td></tr>';
        }
        $html .= '</table><div class="divider"></div>';
        $html .= '<table class="row"><tr><td class="label">VALOR:</td><td class="amount">' . $dinero($egreso['valor']) . '</td></tr></table>';
        $html .= '<div class="divider"></div><div class="signature">Recibí conforme<br><br>________________________</div>';
        $html .= '<div class="footer">Comprobante de egreso · No es factura<br>Impreso el ' . date('d/m/Y H:i') . '</div></body></html>';
        $mpdf = new \Mpdf\Mpdf(['mode' => 'utf-8', 'format' => [80, 297], 'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 2, 'margin_bottom' => 2, 'tempDir' => sys_get_temp_dir() . '/mpdf']);
        $mpdf->SetTitle('Egreso #' . $id);
        $mpdf->WriteHTML($html);
        try {
            $pdf = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
            if (!defined('SIG_TESTING')) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="Egreso_' . $id . '.pdf"');
                header('Content-Length: ' . strlen($pdf));
                header('Cache-Control: private, no-store');
            }
            echo $pdf;
        } catch (\Mpdf\MpdfException $e) {
            error_log('No se pudo generar el comprobante del egreso ' . $id . ': ' . $e->getMessage());
            Response::error('Error al generar el comprobante del egreso.', 500);
            return;
        }
        exit;
    }

    public function store(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        if (empty($data['id_tipo_egreso']) || empty($data['valor'])) {
            Response::error('Tipo de egreso y valor requeridos', 422);
        }
        if ((float)$data['valor'] <= 0) {
            Response::error('El valor debe ser mayor que cero', 422);
        }

        $metodoPago = strtoupper(trim((string)($data['metodo_pago'] ?? 'EFECTIVO')));
        if (!in_array($metodoPago, Egreso::METODOS_PAGO, true)) {
            Response::error('El método de pago del egreso no es válido', 422);
        }
        $data['metodo_pago'] = $metodoPago;

        $userId = $this->session->getUserId();
        if ($userId === null) {
            Response::error('La sesión no tiene un usuario válido.', 401);
            return;
        }

        try {
            $id = $this->model->crear($data, $userId);
            Response::success(['id_egreso' => $id], 'Egreso registrado');
        } catch (DomainException $e) {
            Response::error($e->getMessage(), 409);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * POST /egresos/eliminar
     */
    public function delete(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $id   = (int)($data['id_egreso'] ?? 0);

        if ($id <= 0) {
            Response::error('Egreso no válido', 422);
        }

        try {
            $this->model->eliminar($id, RoleMiddleware::scopeUserId());
            Response::success(null, 'Egreso eliminado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * GET /egresos/tipos
     */
    public function tiposListar(Request $r): void
    {
        Response::success(RoleMiddleware::hasPermission('egresos.tipos') ? $this->model->tiposTodos() : $this->model->tipos());
    }

    /**
     * POST /egresos/tipos/guardar
     */
    public function tiposGuardar(Request $r): void
    {
        $data = $r->json() ?: $r->all();

        try {
            $id = $this->model->guardarTipo($data);
            Response::success(['id_tipo_egreso' => $id], 'Tipo de egreso guardado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }

    /**
     * POST /egresos/tipos/eliminar
     */
    public function tiposEliminar(Request $r): void
    {
        $data = $r->json() ?: $r->all();
        $id   = (int)($data['id_tipo_egreso'] ?? 0);

        if ($id <= 0) {
            Response::error('Tipo de egreso no válido', 422);
        }

        try {
            $this->model->eliminarTipo($id);
            Response::success(null, 'Tipo de egreso eliminado correctamente');
        } catch (\Exception $e) {
            Response::error($e->getMessage(), 422);
        }
    }
}
