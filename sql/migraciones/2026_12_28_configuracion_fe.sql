-- ============================================================
-- SIG - Configuracion de Facturacion Electronica (DIAN)
-- Fecha: 2026-12-28
--
-- Copia la configuracion electronica de la base vieja
-- (tbl_datos_fact_electronica) a la tabla vb_configuraciones
-- (grupo 'fe'), que es donde la lee FacturacionElectronicaService.
--
-- Inserta o actualiza cada clave (idempotente: se puede ejecutar
-- varias veces sin error). No borra otras configuraciones.
-- ============================================================

-- Datos de la configuracion electronica (copiados de tbl_datos_fact_electronica).
-- Si la clave ya existe en el grupo 'fe' se ACTUALIZA; si no existe se INSERTA.
-- (vb_configuraciones tiene UNIQUE KEY idx_config_grupo_clave (grupo, clave).)
INSERT INTO `vb_configuraciones` (`grupo`, `clave`, `valor`, `tipo`, `comentario`) VALUES
  ('fe', 'resolucion', 'Resolucion No. 18764099888125', 'TEXTO', 'Numero de resolucion DIAN'),
  ('fe', 'rango_inicio', '501', 'NUMERO', 'Inicio del rango de facturacion electronica'),
  ('fe', 'rango_fin', '7000', 'NUMERO', 'Fin del rango de facturacion electronica'),
  ('fe', 'llave_envio', 'EDVOAZXWJZMKBXMVVIBZCLXC73148319TQRIAQAAFJGRSGYGJRMJLSMWGAFROSWLYL', 'TEXTO', 'Llave de envio a la DIAN'),
  ('fe', 'usuario_api', '92548106', 'TEXTO', 'Usuario de la API de facturacion'),
  ('fe', 'llave_api', 'SUPERVISORJADER', 'TEXTO', 'Llave de la API de facturacion'),
  ('fe', 'prefijo', 'FEBC', 'TEXTO', 'Prefijo de factura electronica'),
  ('fe', 'nit', '73148319', 'TEXTO', 'NIT de la empresa para facturacion electronica'),
  ('fe', 'software_id', '233b2627-adae-430e-9f8c-7f11f7582f95', 'TEXTO', 'Software ID registrado en DIAN'),
  ('fe', 'clave_certificado', 'uKDVTgTHlGMxgkDG', 'TEXTO', 'Clave del certificado digital'),
  ('fe', 'url_api', 'https://www.factin.app:8443/Movimientoapi', 'TEXTO', 'URL de la API de facturacion electronica'),
  ('fe', 'url_api_articulos', 'http://159.65.32.58:5041/Inarticulosapi', 'TEXTO', 'URL de la API de articulos')
ON DUPLICATE KEY UPDATE
  `valor` = VALUES(`valor`),
  `tipo` = VALUES(`tipo`),
  `comentario` = VALUES(`comentario`),
  `updated_at` = CURRENT_TIMESTAMP;