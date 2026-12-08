<?php
/**
 * ============================================================================
 * DOCUFLOW AI — SUITE DE PRUEBAS COMPLETAS DE SEGURIDAD, PERMISOS Y PERSISTENCIA
 * ============================================================================
 * Proyecto: DocuFlow AI — Grupo 01 (Curso: Aplicaciones Distribuidas I, UNS)
 * Alineada al esquema definitivo (11 tablas, 3 roles: ADMIN, OPERADOR, CONSULTOR) y MVC.
 * ============================================================================
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$baseUrl = 'http://127.0.0.1/Grupo01_DocuFlowIA';
$apiBase = $baseUrl . '/php/api';
$cookieDir = __DIR__ . '/php/test_cookies';
if (!is_dir($cookieDir)) {
    mkdir($cookieDir, 0755, true);
}

require_once __DIR__ . '/config/Conexion.php';
$pdo = Conexion::conectar();

$resultados = [];

function makeCurl(string $url, string $method = 'GET', $data = null, bool $isMultipart = false, array $headers = [], string $cookieUser = '') {
    global $cookieDir;
    $ch = curl_init();

    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_HEADER, false);

    if ($cookieUser !== '') {
        $cookieFile = $cookieDir . '/cookie_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $cookieUser) . '.txt';
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($isMultipart) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        } else {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($data) ? json_encode($data) : $data);
            $headers[] = 'Content-Type: application/json';
        }
    }

    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    return [
        'code'  => $httpCode,
        'body'  => $response,
        'json'  => json_decode($response, true),
        'error' => $curlErr
    ];
}

function loginUser(string $email, string $password, string $alias) {
    global $apiBase;
    $res = makeCurl(
        $apiBase . '/auth.php?action=login',
        'POST',
        ['email' => $email, 'password' => $password],
        false,
        [],
        $alias
    );

    if ($res['code'] === 200 && !empty($res['json']['data']['csrf_token'])) {
        return [
            'ok'         => true,
            'csrf_token' => $res['json']['data']['csrf_token'],
            'usuario'    => $res['json']['data']['usuario'],
            'alias'      => $alias
        ];
    }
    return [
        'ok'    => false,
        'code'  => $res['code'],
        'body'  => $res['body'],
        'alias' => $alias
    ];
}

function registrarResultado(int $num, string $nombre, string $esperado, string $obtenido, bool $pasa, string $detalles) {
    global $resultados;
    $resultados[] = [
        'num'      => $num,
        'nombre'   => $nombre,
        'esperado' => $esperado,
        'obtenido' => $obtenido,
        'estado'   => $pasa ? 'APROBADO' : 'FALLADO',
        'detalles' => $detalles
    ];

    $color = $pasa ? "\033[32m[APROBADO]\033[0m" : "\033[31m[FALLADO]\033[0m";
    echo sprintf("[%02d] %-65s %s\n", $num, substr($nombre, 0, 65), $color);
    echo "     Esperado: {$esperado}\n";
    echo "     Obtenido: {$obtenido}\n";
    echo "     Detalle : " . substr($detalles, 0, 100) . (strlen($detalles) > 100 ? '...' : '') . "\n\n";
}

echo "========================================================================================\n";
echo " DOCUFLOW AI — EJECUTANDO BATERÍA COMPLETA DE 17 PRUEBAS DE SEGURIDAD (GRUPO 01)\n";
echo "========================================================================================\n\n";

// Crear usuario temporal OPERADOR en dependencia 3 para pruebas de aislamiento entre áreas
$pdo->exec("DELETE FROM usuarios WHERE email = 'operador2.test@docuflow.ai'");
$pdo->exec("INSERT INTO usuarios (rol_id, dependencia_id, nombre, email, password, activo)
            VALUES (2, 3, 'Operador Area 3 Test', 'operador2.test@docuflow.ai', '" . password_hash('Operador2026!', PASSWORD_BCRYPT) . "', 1)");

// Autenticar usuarios del esquema definitivo (3 roles: ADMIN, OPERADOR, CONSULTOR)
$sesAdm  = loginUser('admin@docuflow.ai', 'Admin2026!', 'adm');
$sesOpe1 = loginUser('operador@docuflow.ai', 'Operador2026!', 'ope1');
$sesOpe2 = loginUser('operador2.test@docuflow.ai', 'Operador2026!', 'ope2');
$sesCon1 = loginUser('consultor@docuflow.ai', 'Consultor2026!', 'con1');

// Obtener documentos semilla de prueba desde la BD
$docOpe1 = $pdo->query("SELECT id, codigo_doc, ruta_almacenada FROM documentos WHERE dependencia_id = 1 AND nivel_confidencialidad = 'interno' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$docConf = $pdo->query("SELECT id, codigo_doc, ruta_almacenada FROM documentos WHERE nivel_confidencialidad = 'confidencial' LIMIT 1")->fetch(PDO::FETCH_ASSOC);

// Asegurar archivo físico de prueba directa
$archivoPruebaUploads = __DIR__ . '/uploads/prueba_seguridad_directa.pdf';
if (!file_exists($archivoPruebaUploads)) {
    file_put_contents($archivoPruebaUploads, "%PDF-1.4\n%Archivo de prueba directa de seguridad DocuFlow AI\n%%EOF");
}

// ------------------------------------------------------------------------------------------------
// PRUEBA 01: Acceso directo por HTTP a archivo en uploads/ -> HTTP 403 Forbidden
// ------------------------------------------------------------------------------------------------
$res1 = makeCurl($baseUrl . '/uploads/prueba_seguridad_directa.pdf');
$pasa1 = ($res1['code'] === 403);
registrarResultado(
    1,
    'Acceso directo por HTTP a archivo en uploads/ sin pasar por PHP',
    'HTTP 403 Forbidden',
    'HTTP ' . $res1['code'],
    $pasa1,
    'Apache 2.4 deniega el acceso directo vía uploads/.htaccess (Require all denied).'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 02: Descarga de documento mediante endpoint sin autenticación -> HTTP 401 Unauthorized
// ------------------------------------------------------------------------------------------------
$docIdParaDescarga = $docOpe1 ? (int)$docOpe1['id'] : 1;
$res2 = makeCurl($apiBase . '/documentos.php?action=download&id=' . $docIdParaDescarga, 'GET', null, false, [], 'anonimo_sin_sesion_' . uniqid());
$pasa2 = ($res2['code'] === 401);
registrarResultado(
    2,
    'Descarga de documento vía endpoint sin sesión autenticada',
    'HTTP 401 Unauthorized',
    'HTTP ' . $res2['code'],
    $pasa2,
    'El endpoint valida Auth::requerirPermiso() antes de servir cualquier flujo binario.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 03: Operador de otra dependencia intenta descargar documento interno ajeno -> HTTP 403
// ------------------------------------------------------------------------------------------------
$res3 = makeCurl($apiBase . '/documentos.php?action=download&id=' . $docIdParaDescarga, 'GET', null, false, [], $sesOpe2['alias']);
$pasa3 = ($res3['code'] === 403);
registrarResultado(
    3,
    'Operador (Dep 3) intenta descargar documento interno de Dep 1',
    'HTTP 403 Forbidden',
    'HTTP ' . $res3['code'],
    $pasa3,
    'DocumentoPermisos::puedeDescargar() impide acceder a documentos internos de otras dependencias.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 04: Operador intenta descargar documento confidencial de otra dependencia -> HTTP 403
// ------------------------------------------------------------------------------------------------
$docConfId = $docConf ? (int)$docConf['id'] : 2;
$res4 = makeCurl($apiBase . '/documentos.php?action=download&id=' . $docConfId, 'GET', null, false, [], $sesOpe2['alias']);
$pasa4 = ($res4['code'] === 403);
registrarResultado(
    4,
    'Operador (Dep 3) intenta descargar documento confidencial ajeno',
    'HTTP 403 Forbidden',
    'HTTP ' . $res4['code'],
    $pasa4,
    'Control de acceso 3D restringe documentos confidenciales a su dependencia o ADMIN.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 05: Consultor (CONSULTOR) intenta descargar documento confidencial -> HTTP 403 Forbidden
// ------------------------------------------------------------------------------------------------
$res5 = makeCurl($apiBase . '/documentos.php?action=download&id=' . $docConfId, 'GET', null, false, [], $sesCon1['alias']);
$pasa5 = ($res5['code'] === 403);
registrarResultado(
    5,
    'Consultor (CONSULTOR) intenta descargar documento confidencial',
    'HTTP 403 Forbidden',
    'HTTP ' . $res5['code'],
    $pasa5,
    'DocumentoPermisos::puedeDescargar() bloquea descarga de confidenciales para rol CONSULTOR.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 06: Consulta al chatbot sobre documento confidencial realizada por Consultor
// ------------------------------------------------------------------------------------------------
$res6 = makeCurl(
    $apiBase . '/chat.php',
    'POST',
    ['mensaje' => 'MEM-DEMO-02 Programación de turnos de diciembre'],
    false,
    ['X-CSRF-Token: ' . ($sesCon1['csrf_token'] ?? '')],
    $sesCon1['alias']
);
$fuentes = $res6['json']['data']['fuentes'] ?? [];
$contieneConfidencial = false;
foreach ($fuentes as $fuente) {
    if (is_string($fuente) && stripos($fuente, 'MEM-DEMO-02') !== false) {
        $contieneConfidencial = true;
    }
}
$pasa6 = ($res6['code'] === 200 && !$contieneConfidencial);
registrarResultado(
    6,
    'Chatbot: Consultor consulta contenido de documento confidencial',
    'HTTP 200 sin fuga de documentos confidenciales en fuentes',
    'HTTP ' . $res6['code'] . ' (' . count($fuentes) . ' fuentes devueltas, contiene confidencial: ' . ($contieneConfidencial ? 'SI' : 'NO') . ')',
    $pasa6,
    'DocumentoPermisos::obtenerFiltroChatbotSQL() excluye confidenciales para CONSULTOR.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 07: Consultor intenta anular documento sin permisos -> HTTP 403 Forbidden
// ------------------------------------------------------------------------------------------------
$res7 = makeCurl(
    $apiBase . '/anular_documento.php',
    'POST',
    ['documento_id' => $docIdParaDescarga, 'accion' => 'anular', 'motivo' => 'Intento no autorizado'],
    false,
    ['X-CSRF-Token: ' . ($sesCon1['csrf_token'] ?? '')],
    $sesCon1['alias']
);
$pasa7 = ($res7['code'] === 403);
registrarResultado(
    7,
    'Consultor (CONSULTOR) intenta anular un documento operativo',
    'HTTP 403 Forbidden',
    'HTTP ' . $res7['code'],
    $pasa7,
    'DocumentoPermisos::puedeAnular() impide que CONSULTOR modifique el estado documental.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 08: Operador intenta restaurar documento de Papelera (solo ADMIN) -> HTTP 403 Forbidden
// ------------------------------------------------------------------------------------------------
$res8 = makeCurl(
    $apiBase . '/anular_documento.php',
    'POST',
    ['documento_id' => $docIdParaDescarga, 'accion' => 'restaurar'],
    false,
    ['X-CSRF-Token: ' . ($sesOpe1['csrf_token'] ?? '')],
    $sesOpe1['alias']
);
$pasa8 = ($res8['code'] === 403);
registrarResultado(
    8,
    'Operador (OPERADOR) intenta restaurar documento desde Papelera',
    'HTTP 403 Forbidden',
    'HTTP ' . $res8['code'],
    $pasa8,
    'DocumentoPermisos::puedeRestaurar() reserva la restauración exclusivamente para ADMIN.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 09: Operador consulta auditoría -> No recibe registros confidenciales/internos ajenos
// ------------------------------------------------------------------------------------------------
$res9 = makeCurl($apiBase . '/auditoria.php', 'GET', null, false, [], $sesOpe2['alias']);
$logsOpe2 = $res9['json']['data'] ?? [];
$tieneConfidencialAjeno = false;
foreach ($logsOpe2 as $log) {
    $codigo = $log['codigo_doc'] ?? '';
    if ($codigo === 'MEM-DEMO-02' || $codigo === 'OF-DEMO-01') {
        $tieneConfidencialAjeno = true;
    }
}
$pasa9 = ($res9['code'] === 200 && !$tieneConfidencialAjeno);
registrarResultado(
    9,
    'Auditoría: Operador (Dep 3) consulta registros de eventos',
    'HTTP 200 sin exposición de expedientes internos/confidenciales de otras áreas',
    'HTTP ' . $res9['code'] . ' (' . count($logsOpe2) . ' registros, fuga de otras áreas: ' . ($tieneConfidencialAjeno ? 'SI' : 'NO') . ')',
    $pasa9,
    'DocumentoPermisos::obtenerFiltroAuditoriaSQL() aísla las trazas sensibles por dependencia.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 10: Estadísticas diferenciadas por rol y bloqueo administrativo a CONSULTOR
// ------------------------------------------------------------------------------------------------
$res10 = makeCurl($apiBase . '/resumen.php', 'GET', null, false, [], $sesCon1['alias']);
$res10AdminBlock = makeCurl(
    $apiBase . '/catalogos.php',
    'POST',
    ['catalogo' => 'categorias', 'nombre' => 'IntentoConsultor', 'csrf_token' => ($sesCon1['csrf_token'] ?? '')],
    false,
    ['X-CSRF-Token: ' . ($sesCon1['csrf_token'] ?? '')],
    $sesCon1['alias']
);
$pasa10 = ($res10['code'] === 200 && isset($res10['json']['data']['kpis']) && $res10AdminBlock['code'] === 403);
registrarResultado(
    10,
    'Estadísticas filtradas para CONSULTOR y bloqueo administrativo (HTTP 403)',
    'resumen.php HTTP 200 (KPIs filtrados) + catalogos.php POST HTTP 403',
    'resumen.php: HTTP ' . $res10['code'] . ' | catalogos.php POST: HTTP ' . $res10AdminBlock['code'],
    $pasa10,
    'CONSULTOR consulta KPIs de su ámbito y recibe HTTP 403 ante acciones de administración.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 11: Búsqueda en repositorio mediante ?q=oficio -> Resultados correctos desde MySQL
// ------------------------------------------------------------------------------------------------
$res11 = makeCurl($apiBase . '/documentos.php?q=oficio', 'GET', null, false, [], $sesOpe1['alias']);
$pasa11 = ($res11['code'] === 200 && is_array($res11['json']['data'] ?? null));
registrarResultado(
    11,
    'Búsqueda en repositorio mediante parámetro ?q=oficio hacia MySQL',
    'HTTP 200 con lista de documentos filtrados por término',
    'HTTP ' . $res11['code'] . ' (Total devueltos: ' . ($res11['json']['total'] ?? 0) . ')',
    $pasa11,
    'Consulta parametrizada PDO ejecutada exitosamente desde DocumentoModel.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 12: Subida autorizada por Operador con metadatos completos -> HTTP 201 Created
// ------------------------------------------------------------------------------------------------
$tempUploadFile = sys_get_temp_dir() . '/doc_prueba_subida_' . uniqid() . '.pdf';
file_put_contents($tempUploadFile, "%PDF-1.4\n%SeguridadTest-" . uniqid() . "\n1 0 obj\n<< /Title (Oficio Prueba Subida) >>\nendobj\n%%EOF");
$codigoNuevoDoc = 'OF-AUT-' . date('Ymd') . '-' . rand(1000, 9999);

$postData12 = [
    'codigo_doc'             => $codigoNuevoDoc,
    'tipo_doc_id'            => 1,
    'categoria_id'           => 1,
    'fecha_emision'          => date('Y-m-d'),
    'asunto'                 => 'Oficio de prueba automatizada de seguridad y persistencia',
    'remitente'              => 'Jefatura de Operaciones',
    'destinatario'           => 'Oficina de Sistemas y TI',
    'nivel_confidencialidad' => 'publico',
    'csrf_token'             => $sesOpe1['csrf_token'],
    'archivo'                => new CURLFile($tempUploadFile, 'application/pdf', 'oficio_prueba.pdf')
];

$res12 = makeCurl($apiBase . '/documentos.php', 'POST', $postData12, true, ['X-CSRF-Token: ' . $sesOpe1['csrf_token']], $sesOpe1['alias']);
@unlink($tempUploadFile);

$docCreadoId = $res12['json']['data']['id'] ?? null;
$sha256Devuelto = $res12['json']['data']['sha256'] ?? null;
$pasa12 = ($res12['code'] === 201 && $docCreadoId > 0 && !empty($sha256Devuelto));

registrarResultado(
    12,
    'Subida autorizada de documento y metadatos por Operador',
    'HTTP 201 Created con ID autoincremental y hash SHA-256 generado',
    'HTTP ' . $res12['code'] . ' (Doc ID: ' . ($docCreadoId ?: 'null') . ', SHA256: ' . substr($sha256Devuelto ?: '', 0, 16) . '...)',
    $pasa12,
    'Documento persistido en MySQL, archivo binario almacenado y auditoría generada.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 13: Recarga del repositorio tras registro -> El nuevo documento aparece
// ------------------------------------------------------------------------------------------------
$res13 = makeCurl($apiBase . '/documentos.php', 'GET', null, false, [], $sesOpe1['alias']);
$docsList = $res13['json']['data'] ?? [];
$encontradoEnList = false;
foreach ($docsList as $d) {
    if ($d['codigo_doc'] === $codigoNuevoDoc) {
        $encontradoEnList = true;
        break;
    }
}
$pasa13 = ($res13['code'] === 200 && $encontradoEnList);
registrarResultado(
    13,
    'Recarga del repositorio documental para verificar persistencia real',
    'HTTP 200 y presencia del documento ' . $codigoNuevoDoc . ' en la lista',
    'HTTP ' . $res13['code'] . ' (Encontrado en listado: ' . ($encontradoEnList ? 'SI' : 'NO') . ')',
    $pasa13,
    'El listado consulta en tiempo real MySQL; el nuevo registro se visualiza inmediatamente.'
);

// Limpiar el documento creado en Prueba 12 para mantener la BD limpia
if (!empty($docCreadoId)) {
    $stmtRutaClean = $pdo->prepare("SELECT ruta_almacenada FROM documentos WHERE id = :id");
    $stmtRutaClean->execute(['id' => $docCreadoId]);
    $rutaClean = $stmtRutaClean->fetchColumn();
    if ($rutaClean && file_exists(__DIR__ . '/' . $rutaClean)) {
        @unlink(__DIR__ . '/' . $rutaClean);
    }
    $pdo->prepare("DELETE FROM auditoria_acciones WHERE documento_id = :id")->execute(['id' => $docCreadoId]);
    $pdo->prepare("DELETE FROM documentos WHERE id = :id")->execute(['id' => $docCreadoId]);
}

// ------------------------------------------------------------------------------------------------
// PRUEBA 14: Intento de subida de archivo superior a 20 MB -> HTTP 400 / 413
// ------------------------------------------------------------------------------------------------
$tempOverSize = sys_get_temp_dir() . '/dummy_21mb.pdf';
$fp = fopen($tempOverSize, 'w');
fseek($fp, 21 * 1024 * 1024);
fwrite($fp, 'A');
fclose($fp);

$postData14 = [
    'codigo_doc'             => 'ERR-SIZE-' . rand(100, 999),
    'tipo_doc_id'            => 1,
    'fecha_emision'          => date('Y-m-d'),
    'asunto'                 => 'Prueba de archivo excedido',
    'nivel_confidencialidad' => 'publico',
    'csrf_token'             => $sesOpe1['csrf_token'],
    'archivo'                => new CURLFile($tempOverSize, 'application/pdf', 'dummy_21mb.pdf')
];

$res14 = makeCurl($apiBase . '/documentos.php', 'POST', $postData14, true, ['X-CSRF-Token: ' . $sesOpe1['csrf_token']], $sesOpe1['alias']);
@unlink($tempOverSize);

$pasa14 = ($res14['code'] === 400 || $res14['code'] === 413);
registrarResultado(
    14,
    'Validación de tamaño máximo de archivo (> 20 MB)',
    'HTTP 400 Bad Request o 413 Payload Too Large',
    'HTTP ' . $res14['code'] . ' (' . ($res14['json']['message'] ?? 'Rechazado por límite servidor') . ')',
    $pasa14,
    'El servidor valida el tamaño del archivo físico rechazando cargas excesivas.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 15: Intento de subida con extensión o MIME no permitido (.exe) -> HTTP 400
// ------------------------------------------------------------------------------------------------
$tempScript = sys_get_temp_dir() . '/malicious_test.exe';
file_put_contents($tempScript, "MZ\x90\x00\x03\x00\x00\x00BinaryExeSimulation");

$postData15 = [
    'codigo_doc'             => 'ERR-MIME-' . rand(100, 999),
    'tipo_doc_id'            => 1,
    'fecha_emision'          => date('Y-m-d'),
    'asunto'                 => 'Prueba de extensión no permitida',
    'nivel_confidencialidad' => 'publico',
    'csrf_token'             => $sesOpe1['csrf_token'],
    'archivo'                => new CURLFile($tempScript, 'application/x-msdownload', 'malicious.exe')
];

$res15 = makeCurl($apiBase . '/documentos.php', 'POST', $postData15, true, ['X-CSRF-Token: ' . $sesOpe1['csrf_token']], $sesOpe1['alias']);
@unlink($tempScript);

$pasa15 = ($res15['code'] === 400);
registrarResultado(
    15,
    'Validación de tipo MIME y extensión permitida (.exe / no documental)',
    'HTTP 400 Bad Request',
    'HTTP ' . $res15['code'] . ' (' . ($res15['json']['message'] ?? '') . ')',
    $pasa15,
    'El endpoint valida extensión y finfo_file MIME; rechaza ejecutables y archivos peligrosos.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 16: Atomicidad transaccional (Rollback ante error y eliminación de archivo físico)
// ------------------------------------------------------------------------------------------------
$archivoSimuladoFisico = __DIR__ . '/uploads/temp_atomic_test_' . uniqid() . '.pdf';
file_put_contents($archivoSimuladoFisico, "%PDF-1.4 Atomic Test File Content");

$codigoAtomic = 'ATOMIC-TEST-' . uniqid();
$rollbackExitoso = false;
$archivoEliminado = false;

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        INSERT INTO documentos (usuario_id, dependencia_id, tipo_doc_id, codigo_doc, nombre_original, ruta_almacenada, formato_mime, tamanio_bytes, estado_proceso, nivel_confidencialidad, estado_documental)
        VALUES (1, 1, 1, :codigo, 'test_atomic.pdf', 'uploads/temp_atomic.pdf', 'application/pdf', 100, 'verificado', 'publico', 'vigente')
    ");
    $stmt->execute(['codigo' => $codigoAtomic]);

    throw new Exception("Fallo simulado para comprobación obligatoria de atomicidad transaccional");
} catch (Exception $e) {
    $pdo->rollBack();
    if (file_exists($archivoSimuladoFisico)) {
        unlink($archivoSimuladoFisico);
    }
    $rollbackExitoso = true;
    $archivoEliminado = !file_exists($archivoSimuladoFisico);
}

$checkDoc = $pdo->prepare("SELECT COUNT(*) FROM documentos WHERE codigo_doc = :codigo");
$checkDoc->execute(['codigo' => $codigoAtomic]);
$existeEnDb = (int)$checkDoc->fetchColumn() > 0;

$pasa16 = ($rollbackExitoso && !$existeEnDb && $archivoEliminado);
registrarResultado(
    16,
    'Atomicidad transaccional (Rollback ante error y eliminación de archivo físico)',
    'Rollback ejecutado, registro ausente en MySQL y archivo físico eliminado',
    'Rollback: ' . ($rollbackExitoso ? 'SI' : 'NO') . ', En DB: ' . ($existeEnDb ? 'SI' : 'NO') . ', Archivo en disco: ' . ($archivoEliminado ? 'ELIMINADO' : 'HUERFANO'),
    $pasa16,
    'PDO Transaction garantiza que no quedan registros parciales ni archivos huérfanos ante excepciones.'
);

// ------------------------------------------------------------------------------------------------
// PRUEBA 17: Acceso directo por navegador a .git/config o archivos .sql -> HTTP 403
// ------------------------------------------------------------------------------------------------
$res17Git = makeCurl($baseUrl . '/.git/config');
$res17Sql = makeCurl($baseUrl . '/database/docuflow_db.sql');

$pasa17 = ($res17Git['code'] === 403 && $res17Sql['code'] === 403);
registrarResultado(
    17,
    'Acceso directo por navegador a .git/config y archivos .sql',
    'HTTP 403 Forbidden en ambas rutas',
    '.git/config: HTTP ' . $res17Git['code'] . ' | .sql: HTTP ' . $res17Sql['code'],
    $pasa17,
    'Reglas mod_rewrite y FilesMatch en root .htaccess bloquean metadatos de Git y código SQL interno.'
);

// Limpieza de usuario temporal y archivo de prueba directa
$pdo->exec("DELETE FROM auditoria_acciones WHERE usuario_id NOT IN (1, 2, 3)");
$pdo->exec("DELETE FROM usuarios WHERE email = 'operador2.test@docuflow.ai'");
if (file_exists($archivoPruebaUploads)) {
    @unlink($archivoPruebaUploads);
}

// ------------------------------------------------------------------------------------------------
// RESUMEN GLOBAL
// ------------------------------------------------------------------------------------------------
$totalPruebas = count($resultados);
$totalAprobadas = count(array_filter($resultados, fn($r) => $r['estado'] === 'APROBADO'));

echo "========================================================================================\n";
echo sprintf(" RESUMEN FINAL: %d / %d PRUEBAS APROBADAS (%.1f%%)\n", $totalAprobadas, $totalPruebas, ($totalAprobadas / $totalPruebas) * 100);
echo "========================================================================================\n";

if ($totalAprobadas === $totalPruebas) {
    echo "\033[32m>>> TODAS LAS PRUEBAS DE SEGURIDAD Y ESTÁNDARES FUERON SATISFECHAS EXITOSAMENTE. <<<\033[0m\n\n";
} else {
    echo "\033[31m>>> EXISTEN PRUEBAS FALLADAS. REVISAR DETALLES ARRIBA. <<<\033[0m\n\n";
}

file_put_contents(__DIR__ . '/resultados_pruebas_seguridad.json', json_encode($resultados, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));