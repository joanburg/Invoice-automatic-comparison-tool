<?php
//Lógica de implementación: cada factura debería tener una estructura específica cuando se formatea su pdf a texto,
//y no debería cambiar. Por lo tanto podemos buscar un texto identificativo de cada factura y clasificarlas.
//Si la estructura no coincide con ninguna tenida en cuenta por el sistema diseñado, puede ser porque no esté implementada,
//o bien porque el proveedor ha cambiado de formato. Si no se puede clasificar, se descartará el pdf y se informará como fallo.
//Una vez identificada, para cada factura debemos aislar el precio y los datos relevantes del envío correspondiente,
//y comprobar si el precio de la factura coincide (con cierto margen de error) con el precalculado. Si no
//coincide, compararemos los otros datos para ver si podemos identificar las diferencias y ver los parámetros que son diferentes.
//
//Al subir una factura, el sistema extrae automáticamente TODOS los números de seguimiento presentes en la factura (mediante un
//extractor específico por proveedor) y construye una comparación para cada uno, rellenando la tabla de comparaciones de golpe. La
//búsqueda manual sigue disponible como apoyo.

//SUSTITUTO DE LA FUNCIÓN STR_CONTAINS EN PHP 7
if (!function_exists('str_contains')) {
    /**
     * Check if substring is contained in string
     *
     * @param $haystack
     * @param $needle
     *
     * @return bool
     */
    function str_contains($haystack, $needle)
    {
        return (strpos($haystack, $needle) !== false);
    }
}

//FUNCIÓN PARA NORMALIZAR TEXTO DE PDFS (SIN ACENTOS, ETC)
function normalize($text)
{
    $text = mb_strtoupper($text, 'UTF-8');

    $text = strtr($text, [
        'Á'=>'A',
        'É'=>'E',
        'Í'=>'I',
        'Ó'=>'O',
        'Ú'=>'U',
        'Ü'=>'U',
        'Ñ'=>'N'
    ]);

    return $text;
}

// ============================================
// CÁLCULO DE PESO VOLUMÉTRICO (ComparadorTarifas)
// ============================================
// Reutilizamos la clase ComparadorTarifas del comparador de agencias para
// calcular el peso volumétrico de un envío (aplica los factores de conversión
// por agencia guardados en BD).
function comparadorTarifas() {
    static $comparador = null;
    static $intentado = false;

    if (!$intentado) {
        $intentado = true;
        $ruta = __DIR__ . '/../../../comparador_agencias/includes/ComparadorTarifas.php';
        if (file_exists($ruta)) {
            require_once($ruta);
            if (class_exists('ComparadorTarifas')) {
                try {
                    $comparador = new ComparadorTarifas();
                } catch (\Throwable $e) {
                    error_log('No se pudo instanciar ComparadorTarifas: ' . $e->getMessage());
                    $comparador = null;
                }
            }
        } else {
            error_log('ComparadorTarifas no encontrado en: ' . $ruta);
        }
    }

    return $comparador;
}

// ============================================
// AGREGACIÓN DE BULTOS (datos enviados a la API)
// ============================================
// A partir de la lista de bultos normalizados de info_peticion_api, calcula los totales del envío
function agregarBultosApi(array $bultos, $comparador, $codigoAgencia): array {
    $pesoTotal = 0.0;
    $volTotal = 0.0;
    $medidasAlto = [];
    $medidasAncho = [];
    $medidasHondo = [];
    $medidasPeso = [];
    $medidasPesoVol =  [];
    $pesoVolTotal = null;

    foreach ($bultos as $b) {
        $alto  = (float) ($b['alto']  ?? 0);
        $ancho = (float) ($b['ancho'] ?? 0);
        $largo = (float) ($b['largo'] ?? 0);
        $pesoActual = (float) ($b['peso'] ?? 0);

        array_push($medidasAlto, $alto);
        array_push($medidasAncho, $ancho);
        array_push($medidasHondo, $largo);
        array_push($medidasPeso, $pesoActual);

        $pesoTotal += $pesoActual;
        $volTotal  += ($alto * $ancho * $largo) / 1000000;

        if ($comparador !== null) {
            if ($pesoVolTotal === null) {
                $pesoVolTotal = 0.0;
            }
            $pesoVolActual = (float) $comparador->calcularPesoVolumetrico($ancho, $alto, $largo, $codigoAgencia);
            $pesoVolTotal += $pesoVolActual;
            array_push($medidasPesoVol,$pesoVolActual);
        }
    }

    return [
        'numBultos' => count($bultos),
        'peso'      => $pesoTotal,
        'volumen'   => $volTotal,
        'pesoVol'   => $pesoVolTotal,
        'medidasAlto'       => $medidasAlto,
        'medidasAncho'      => $medidasAncho,
        'medidasHondo'      => $medidasHondo,
        'pesoVolPorBultos' => $medidasPesoVol,
        'pesoPorBultos'    => $medidasPeso
    ];
}

// ============================================
// INICIALIZACIÓN DE VARIABLES
// ============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$text = null;
$filename = null;
$pdfUrl = null;
$metodoUsado = null;
$numSeg = null;
$totalPrecalculado = null;
$empresaTransporte = "";
$correcto = false;
$comparacionesAuto = [];   // comparaciones generadas automáticamente al subir la factura

// ============================================
// MANEJO DE PETICIONES AJAX (número de seguimiento manual)
// ============================================
if (isset($_POST['numSeguimiento'])) {
    respuesta_init();
    $numSeg = trim($_POST['numSeguimiento']);
    $respuesta = [];

    if ($numSeg === '') {
        $respuesta['error']   = true;
        $respuesta['mensaje'] = 'Introduce un número de seguimiento.';
        respuesta_devolver($respuesta);
        exit();
    }

    // Comprobamos que haya una factura subida antes de buscar
    if (!isset($_SESSION['facturaText'])) {
        $respuesta['error']   = true;
        $respuesta['mensaje'] = 'Primero sube una factura en PDF antes de comparar un envío.';
        respuesta_devolver($respuesta);
        exit();
    }

    $text              = $_SESSION['facturaText'];
    $empresaTransporte = $_SESSION['empresaTransporte'];

    if ($empresaTransporte === 'desconocido') {
        $respuesta['error']   = true;
        $respuesta['mensaje'] = 'No se reconoce la empresa de transporte de la factura subida.';
        respuesta_devolver($respuesta);
        exit();
    }

    $resultado = procesarNumeroSeguimiento($numSeg, $text, $empresaTransporte);

    if ($resultado['estado'] !== 'ok') {
        $respuesta['error']   = true;
        $respuesta['mensaje'] = $resultado['mensaje'];
        respuesta_devolver($respuesta);
        exit();
    }

    $respuesta['error']            = false;
    $respuesta['numSeguimiento']   = $resultado['numSeguimiento'];
    $respuesta['datos']            = $resultado['datos'];
    $respuesta['empresa']          = $resultado['empresa'];
    $respuesta['correcto']         = $resultado['correcto'];
    $respuesta['comparacion']      = $resultado['comparacion'];
    $respuesta['mensajeResultado'] = $resultado['mensajeResultado'];

    respuesta_devolver($respuesta);
    exit();
}

// ============================================
// MANEJO DE PETICIONES AJAX (ANOTACIONES / INFORMES)
// ============================================
// Sección de anotaciones compartidas entre TODOS los usuarios de la herramienta:
// sirve para dejar por escrito patrones detectados, si ya se ha reclamado un
// envío a la agencia, etc. Endpoints AJAX vía POST 'accionAnotacion':
//   - listar          -> devuelve todas las anotaciones (más recientes primero)
//   - crear           -> inserta una nueva (título, autor, fecha, contenido)
//   - borrar          -> elimina por id (cualquiera puede; app solo para empleados)
//   - toggleObsoleta  -> marca/desmarca si sigue siendo relevante
//
// Todas las consultas usan Db::getInstance() (que escribe/lee en el master):
// en producción la conexión de lectura es una réplica de SOLO LECTURA, así que
// ni el CREATE TABLE ni los INSERT/UPDATE/DELETE pueden ir por ahí, y además
// leyendo del master evitamos el lag de replicación (crear y no verla al listar).

//LA SECCION DE ANOTACIONES HA SIDO DESCARTADA, ASÍ QUE DE MOMENTO COMENTAMOS TODO LO RELACIONADO CON ELLA

// if (isset($_POST['accionAnotacion'])) {
//     respuesta_init();

//     anotacionesCrearTablaSiNoExiste();

//     switch ($_POST['accionAnotacion']) {
//         case 'listar':
//             anotacionesListar();
//             break;
//         case 'crear':
//             anotacionesCrear();
//             break;
//         case 'borrar':
//             anotacionesBorrar();
//             break;
//         case 'toggleObsoleta':
//             anotacionesToggleObsoleta();
//             break;
//         default:
//             respuesta_devolver(['error' => true, 'mensaje' => 'Acción de anotación no reconocida.']);
//     }
//     exit();
// }


// ============================================
// MANEJO DE PETICIONES AJAX (RECLAMACIONES A LAS AGENCIAS)
// ============================================
// Cuando alguien detecta en la tabla de comparaciones un envío que nos perjudica
// (peso que no cuadra, sobrecoste sin justificar...) puede reclamarlo a la agencia
// desde aquí. La reclamación NO se redacta sola: el usuario escribe el correo a
// mano, porque cada caso tiene matices que un texto automático no cubriría.
//
// Endpoints AJAX vía POST 'accionReclamacion':
//   - config  -> agencias reclamables, su correo por defecto y el remitente
//   - enviar  -> valida, envía el correo con adjuntos y guarda el registro
//
// El envío va por SMTP con PHPMailer. OJO: se usa el PHPMailer de Composer que ya
// carga core.php (vendor de v2, 6.12.0) y NO la función global enviar_email(). Esa
// hace un `require` pelado de otra copia de PHPMailer (la 6.9.1 de /includes/data),
// así que llamarla desde v2 puede reventar con "Cannot declare class PHPMailer".

if (isset($_POST['accionReclamacion'])) {
    respuesta_init();

    // Puerta propia y no la de redirect.php: aquella se salta entera cuando hay $_POST
    // (redirect.php: `&& empty($_POST)`), justo como llegan estas peticiones. Sin esto,
    // cualquiera que alcance la URL podría mandar correos con adjuntos desde la cuenta
    // de facturación de la empresa al destinatario que quisiera.
    if (!reclamacionesAccesoPermitido()) {
        respuesta_devolver(['error' => true, 'mensaje' => 'Necesitas estar identificado para reclamar.']);
    }

    switch ($_POST['accionReclamacion']) {
        case 'config':
            reclamacionesConfig();
            break;
        case 'enviar':
            reclamacionesEnviar();
            break;
        case 'listar':
            reclamacionesListar();
            break;
        case 'borrar':
            reclamacionesBorrar();
            break;
        default:
            respuesta_devolver(['error' => true, 'mensaje' => 'Acción de reclamación no reconocida.']);
    }
    exit();
}

// Mismo criterio que usa redirect.php para dejar ver las páginas del ERP: IP de la
// empresa dada de alta, o sesión de panel iniciada. Se acepta además la sesión de
// empleado por si en el futuro se exige login nominal en esta página.
function reclamacionesAccesoPermitido() {
    if (!empty($_SESSION['panel'])) return true;
    if (function_exists('sesion_empleado_actual') && !empty(sesion_empleado_actual())) return true;
    if (function_exists('ip_check_ip_permitida_en_web_v2')
        && ip_check_ip_permitida_en_web_v2()) return true;

    return false;
}

// Agencias a las que se puede reclamar, con el correo de atención al cliente que
// se precarga en el formulario.
function reclamacionesAgencias() {
    return [
        'seur'       => ['nombre' => 'SEUR',       'email' => 'atencionalcliente@seur.com'],
        'tdn'        => ['nombre' => 'TDN',        'email' => 'atc_salidas_valencia@tdn.es'],
        'mrw'        => ['nombre' => 'MRW',        'email' => 'CÓDIGO@grupomrw.com'],
        'chronopost' => ['nombre' => 'CHRONOPOST', 'email' => 'service.client@chronopost.fr'],
        'dhl'        => ['nombre' => 'DHL',        'email' => 'dhl.parcel.iberia@dhl.com'],
    ];
}

// Cuenta desde la que salen las reclamaciones. Las credenciales viven en
// config_reclamaciones.php (fichero aparte para poder excluirlo del repo).
function reclamacionesRemitente() {
    require_once __DIR__.'/config_reclamaciones.php';

    return [
        'email'    => RECLAMACION_REMITENTE_EMAIL,
        'nombre'   => RECLAMACION_REMITENTE_NOMBRE,
        // defined() y no una constante a secas: config_reclamaciones.php de una
        // instalación anterior puede no tenerla todavía.
        'copia'    => defined('RECLAMACION_COPIA_EMAIL') ? RECLAMACION_COPIA_EMAIL : '',
        'host'     => RECLAMACION_SMTP_HOST,
        'puerto'   => RECLAMACION_SMTP_PUERTO,
        'usuario'  => RECLAMACION_SMTP_USUARIO,
        'password' => RECLAMACION_SMTP_PASSWORD,
    ];
}

// Límites de los adjuntos.
function reclamacionesLimites() {
    return [
        'maxAdjuntos' => 5,
        'maxBytes'    => 15 * 1024 * 1024,
    ];
}

function reclamacionesConfig() {
    $empleado  = function_exists('sesion_empleado_nombre_completo') ? sesion_empleado_nombre_completo() : '';
    $remitente = reclamacionesRemitente();
    $limites   = reclamacionesLimites();

    // Solo la dirección y el nombre: el resto de reclamacionesRemitente() son las
    // credenciales SMTP y esto viaja al navegador.
    respuesta_devolver([
        'error'       => false,
        'agencias'    => reclamacionesAgencias(),
        'remitente'   => $remitente['email'],
        'copia'       => $remitente['copia'],
        'configurado' => !empty($remitente['password']),
        'empleado'    => $empleado,
        'maxAdjuntos' => $limites['maxAdjuntos'],
        'maxMb'       => round($limites['maxBytes'] / 1024 / 1024),
    ]);
}

function reclamacionesCrearTablaSiNoExiste() {
    $sql = "CREATE TABLE IF NOT EXISTS `comparar_facturas_reclamaciones` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `agencia` VARCHAR(50) NOT NULL,
        `destinatario` VARCHAR(255) NOT NULL,
        `remitente` VARCHAR(255) NOT NULL,
        `asunto` VARCHAR(255) NOT NULL,
        `cuerpo` MEDIUMTEXT NOT NULL,
        `adjuntos` TEXT NULL,
        `empleado` VARCHAR(255) NOT NULL,
        `id_empleado` INT NOT NULL DEFAULT 0,
        `enviado` TINYINT(1) NOT NULL DEFAULT 0,
        `respuesta_envio` TEXT NULL,
        `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_agencia` (`agencia`),
        KEY `idx_fecha` (`fecha_creacion`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    Db::getInstance()->execute($sql);
}

// Historial de lo ya reclamado. Sirve sobre todo para no reclamar dos veces el
// mismo envío: la tabla de comparaciones no sabe qué se ha reclamado ya.
function reclamacionesListar() {
    reclamacionesCrearTablaSiNoExiste();

    // Sin caché (tercer parámetro a false) para que una reclamación recién enviada
    // aparezca al abrir el panel, igual que en las anotaciones.
    $filas = Db::getInstance()->executeS(
        "SELECT `id`,`agencia`,`destinatario`,`remitente`,`asunto`,`cuerpo`,`adjuntos`,
                `empleado`,`enviado`,`respuesta_envio`,`fecha_creacion`
         FROM `comparar_facturas_reclamaciones`
         ORDER BY `fecha_creacion` DESC, `id` DESC",
        true,
        false
    );
    if (!is_array($filas)) $filas = [];

    $agencias = reclamacionesAgencias();

    $reclamaciones = array_map(function ($f) use ($agencias) {
        $clave    = (string) $f['agencia'];
        $adjuntos = json_decode((string) $f['adjuntos'], true);
        if (!is_array($adjuntos)) $adjuntos = [];

        return [
            'id'            => (int) $f['id'],
            'agencia'       => $clave,
            'agenciaNombre' => $agencias[$clave]['nombre'] ?? strtoupper($clave),
            'destinatario'  => (string) $f['destinatario'],
            'remitente'     => (string) $f['remitente'],
            'asunto'        => (string) $f['asunto'],
            'cuerpo'        => (string) $f['cuerpo'],
            'adjuntos'      => $adjuntos,
            'empleado'      => (string) $f['empleado'],
            'enviado'       => ((int) $f['enviado']) === 1,
            'respuestaEnvio'=> (string) $f['respuesta_envio'],
            'fecha'         => (string) $f['fecha_creacion'],
        ];
    }, $filas);

    respuesta_devolver(['error' => false, 'reclamaciones' => $reclamaciones]);
}

// Borra SOLO el registro interno.
function reclamacionesBorrar() {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        respuesta_devolver(['error' => true, 'mensaje' => 'Reclamación no válida.']);
    }

    reclamacionesCrearTablaSiNoExiste();
    Db::getInstance()->execute("DELETE FROM `comparar_facturas_reclamaciones` WHERE `id` = ".$id);

    respuesta_devolver(['error' => false, 'id' => $id]);
}

// Valida los datos del formulario, envía el correo y deja registro del intento.
// El registro se guarda SIEMPRE, haya salido el correo o no: si el SMTP falla
// queremos saber que alguien intentó reclamar y con qué texto, para no perderlo.
function reclamacionesEnviar() {
    $agencias = reclamacionesAgencias();

    $agencia      = trim((string) ($_POST['agencia'] ?? ''));
    $destinatario = trim((string) ($_POST['destinatario'] ?? ''));
    $asunto       = trim((string) ($_POST['asunto'] ?? ''));
    $cuerpo       = trim((string) ($_POST['cuerpo'] ?? ''));

    if (!isset($agencias[$agencia])) {
        respuesta_devolver(['error' => true, 'mensaje' => 'La agencia indicada no es reclamable desde aquí.']);
    }
    if ($destinatario === '' || $asunto === '' || $cuerpo === '') {
        respuesta_devolver(['error' => true, 'mensaje' => 'Rellena destinatario, asunto y contenido del correo.']);
    }
    if (!filter_var($destinatario, FILTER_VALIDATE_EMAIL)) {
        respuesta_devolver(['error' => true, 'mensaje' => 'El correo del destinatario no es válido.']);
    }

    $adjuntos = reclamacionesRecogerAdjuntos();
    if (isset($adjuntos['error'])) {
        respuesta_devolver(['error' => true, 'mensaje' => $adjuntos['error']]);
    }

    $empleadoNombre = function_exists('sesion_empleado_nombre_completo') ? sesion_empleado_nombre_completo() : '';
    $empleadoDatos  = function_exists('sesion_empleado_actual') ? sesion_empleado_actual() : [];
    $idEmpleado     = (int) ($empleadoDatos['id'] ?? 0);
    if ($empleadoNombre === '') $empleadoNombre = 'Por empleado no registrado';

    $envio = reclamacionesEnviarCorreo($destinatario, $asunto, $cuerpo, $adjuntos, $empleadoNombre);

    $remitente = reclamacionesRemitente();
    $nombresAdjuntos = array_map(function ($a) { return $a['nombre']; }, $adjuntos);

    $db = Db::getInstance();
    $sql = "INSERT INTO `comparar_facturas_reclamaciones`
                (`agencia`,`destinatario`,`remitente`,`asunto`,`cuerpo`,`adjuntos`,`empleado`,`id_empleado`,`enviado`,`respuesta_envio`)
            VALUES
                ('".$db->escape($agencia)."',
                 '".$db->escape($destinatario)."',
                 '".$db->escape($remitente['email'])."',
                 '".$db->escape($asunto)."',
                 '".$db->escape($cuerpo)."',
                 '".$db->escape(json_encode($nombresAdjuntos, JSON_UNESCAPED_UNICODE))."',
                 '".$db->escape($empleadoNombre)."',
                 ".$idEmpleado.",
                 ".($envio['exito'] ? 1 : 0).",
                 '".$db->escape($envio['respuesta'])."')";

    reclamacionesCrearTablaSiNoExiste();
    $db->execute($sql);

    if (!$envio['exito']) {
        respuesta_devolver([
            'error'   => true,
            'mensaje' => 'No se ha podido enviar la reclamación: '.$envio['respuesta'].' (ha quedado registrada, se puede reintentar).',
        ]);
    }

    respuesta_devolver([
        'error'    => false,
        'mensaje'  => 'Reclamación enviada a '.$agencias[$agencia]['nombre'].' ('.$destinatario.').',
        'adjuntos' => count($adjuntos),
    ]);
}

// Normaliza $_FILES['adjuntos'] (input múltiple) a una lista plana y aplica los
// límites. Devuelve ['error' => mensaje] si algo no cuadra, para cortar antes de
// tocar el SMTP.
function reclamacionesRecogerAdjuntos() {
    if (empty($_FILES['adjuntos']) || !isset($_FILES['adjuntos']['name'])) return [];

    $f = $_FILES['adjuntos'];
    // Un input con `multiple` llega como arrays paralelos; uno simple, como escalares.
    $nombres = is_array($f['name']) ? $f['name'] : [$f['name']];
    $tmps    = is_array($f['tmp_name']) ? $f['tmp_name'] : [$f['tmp_name']];
    $errores = is_array($f['error']) ? $f['error'] : [$f['error']];
    $tamanos = is_array($f['size']) ? $f['size'] : [$f['size']];

    $adjuntos = [];
    $total    = 0;

    foreach ($nombres as $i => $nombre) {
        if (($errores[$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;

        if ($errores[$i] !== UPLOAD_ERR_OK) {
            return ['error' => 'Ha fallado la subida del archivo "'.$nombre.'".'];
        }
        // Sin esto, un POST manipulado podría hacer que se adjuntara cualquier
        // fichero del servidor pasando su ruta en tmp_name.
        if (!is_uploaded_file($tmps[$i])) {
            return ['error' => 'El archivo "'.$nombre.'" no es una subida válida.'];
        }

        $total += (int) $tamanos[$i];
        $adjuntos[] = ['ruta' => $tmps[$i], 'nombre' => basename($nombre)];
    }

    $limites = reclamacionesLimites();
    if (count($adjuntos) > $limites['maxAdjuntos']) {
        return ['error' => 'Como máximo puedes adjuntar '.$limites['maxAdjuntos'].' archivos.'];
    }
    if ($total > $limites['maxBytes']) {
        return ['error' => 'Los adjuntos suman más de '.round($limites['maxBytes'] / 1024 / 1024).' MB en total.'];
    }

    return $adjuntos;
}

function reclamacionesEnviarCorreo($destinatario, $asunto, $cuerpo, $adjuntos, $empleadoNombre) {
    $remitente = reclamacionesRemitente();

    if (empty($remitente['password'])) {
        return [
            'exito'     => false,
            'respuesta' => 'Falta configurar la contraseña SMTP de '.$remitente['email'].' (constante RECLAMACION_SMTP_PASSWORD).',
        ];
    }

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->CharSet = 'UTF-8';

        $mail->isSMTP();
        $mail->Host       = $remitente['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $remitente['usuario'];
        $mail->Password   = $remitente['password'];
        $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = $remitente['puerto'];

        $mail->setFrom($remitente['email'], $remitente['nombre']);
        $mail->addReplyTo($remitente['email'], $remitente['nombre']);
        $mail->addAddress($destinatario);

        // Segundo Reply-To y NO un CC: así esta dirección entra en juego solo cuando
        // la agencia responde, no en el correo que sale. Con addCC() recibiría copia
        // de todas las reclamaciones aunque nadie contestara nunca.
        // Se valida antes porque una dirección mal escrita en el fichero de config
        // haría fallar el envío entero.
        if (!empty($remitente['copia']) && filter_var($remitente['copia'], FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($remitente['copia']);
        }

        foreach ($adjuntos as $a) {
            $mail->addAttachment($a['ruta'], $a['nombre']);
        }

        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body    = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;line-height:1.6">'
                       . nl2br(htmlspecialchars($cuerpo, ENT_QUOTES, 'UTF-8'))
                       . '</div>';
        $mail->AltBody = $cuerpo;

        $mail->send();

        return ['exito' => true, 'respuesta' => 'OK - '.$mail->getLastMessageID()];
    } catch (\Throwable $e) {
        error_log('Reclamación no enviada: '.$e->getMessage());
        return ['exito' => false, 'respuesta' => $e->getMessage()];
    }
}

//FUNCIONES DE ANOTACIONES COMENTADAS POR DESCARTE DE LA FEATURE

// Crea la tabla de anotaciones si aún no existe. Idempotente (IF NOT EXISTS).
// Se ejecuta contra el master vía Db::getInstance().
// function anotacionesCrearTablaSiNoExiste() {
//     $sql = "CREATE TABLE IF NOT EXISTS `comparar_facturas_anotaciones` (
//         `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
//         `titulo` VARCHAR(255) NOT NULL,
//         `autor` VARCHAR(255) NOT NULL,
//         `fecha` DATE NOT NULL,
//         `contenido` MEDIUMTEXT NOT NULL,
//         `obsoleta` TINYINT(1) NOT NULL DEFAULT 0,
//         `fecha_creacion` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
//         PRIMARY KEY (`id`),
//         KEY `idx_fecha` (`fecha`)
//     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
//     Db::getInstance()->execute($sql);
// }

// // Normaliza una fila de BD al formato que consume el frontend.
// function anotacionesFormatearFila($fila) {
//     return [
//         'id'        => (int) $fila['id'],
//         'titulo'    => (string) $fila['titulo'],
//         'autor'     => (string) $fila['autor'],
//         'fecha'     => (string) $fila['fecha'],
//         'contenido' => (string) $fila['contenido'],
//         'obsoleta'  => ((int) $fila['obsoleta']) === 1,
//     ];
// }

// // Devuelve una anotación por id (ya formateada) o null si no existe.
// function anotacionesGetUna($id) {
//     $id = (int) $id;
//     // use_cache = false
//     $fila = Db::getInstance()->getRow(
//         "SELECT `id`,`titulo`,`autor`,`fecha`,`contenido`,`obsoleta`
//          FROM `comparar_facturas_anotaciones` WHERE `id` = ".$id,
//         false
//     );
//     if (empty($fila)) return null;
//     return anotacionesFormatearFila($fila);
// }

// function anotacionesListar() {
//     // executeS($sql, $array = true, $use_cache = false): sin caché para reflejar las altas/bajas recientes.
//     $filas = Db::getInstance()->executeS(
//         "SELECT `id`,`titulo`,`autor`,`fecha`,`contenido`,`obsoleta`
//          FROM `comparar_facturas_anotaciones`
//          ORDER BY `fecha` DESC, `id` DESC",
//         true,
//         false
//     );
//     if (!is_array($filas)) $filas = [];
//     respuesta_devolver([
//         'error'       => false,
//         'anotaciones' => array_map('anotacionesFormatearFila', $filas),
//     ]);
// }

// function anotacionesCrear() {
//     $titulo    = trim((string) ($_POST['titulo'] ?? ''));
//     $autor     = trim((string) ($_POST['autor'] ?? ''));
//     $fecha     = trim((string) ($_POST['fecha'] ?? ''));
//     $contenido = trim((string) ($_POST['contenido'] ?? ''));

//     if ($titulo === '' || $autor === '' || $fecha === '' || $contenido === '') {
//         respuesta_devolver(['error' => true, 'mensaje' => 'Rellena título, nombre, fecha y contenido.']);
//     }

//     // La fecha viene de un <input type="date"> (formato YYYY-MM-DD). Validamos.
//     $d = DateTime::createFromFormat('Y-m-d', $fecha);
//     if (!$d || $d->format('Y-m-d') !== $fecha) {
//         respuesta_devolver(['error' => true, 'mensaje' => 'La fecha no es válida.']);
//     }

//     $sql = "INSERT INTO `comparar_facturas_anotaciones`
//                 (`titulo`,`autor`,`fecha`,`contenido`,`obsoleta`)
//             VALUES
//                 ('".$titulo."','".$autor."','".$fecha."','".$contenido."', 0)";

//     if (!Db::getInstance()->execute($sql)) {
//         respuesta_devolver(['error' => true, 'mensaje' => 'No se pudo guardar la anotación.']);
//     }

//     $id = (int) Db::getInstance()->Insert_ID();
//     respuesta_devolver(['error' => false, 'anotacion' => anotacionesGetUna($id)]);
// }

// function anotacionesBorrar() {
//     $id = (int) ($_POST['id'] ?? 0);
//     if ($id <= 0) {
//         respuesta_devolver(['error' => true, 'mensaje' => 'Anotación no válida.']);
//     }
//     Db::getInstance()->execute("DELETE FROM `comparar_facturas_anotaciones` WHERE `id` = ".$id);
//     respuesta_devolver(['error' => false, 'id' => $id]);
// }

// function anotacionesToggleObsoleta() {
//     $id       = (int) ($_POST['id'] ?? 0);
//     $obsoleta = ((int) ($_POST['obsoleta'] ?? 0)) === 1 ? 1 : 0;
//     if ($id <= 0) {
//         respuesta_devolver(['error' => true, 'mensaje' => 'Anotación no válida.']);
//     }
//     Db::getInstance()->execute(
//         "UPDATE `comparar_facturas_anotaciones` SET `obsoleta` = ".$obsoleta." WHERE `id` = ".$id
//     );
//     respuesta_devolver(['error' => false, 'id' => $id, 'obsoleta' => ($obsoleta === 1)]);
// }

// ============================================
// FUNCIONES DE EXTRACCIÓN DE PDF
// ============================================

function desencriptarSiHaceFalta(string $path): string {
    $salida = $path . '.decrypted.pdf';
    $cmd = sprintf('qpdf --decrypt %s %s 2>&1', escapeshellarg($path), escapeshellarg($salida));
    exec($cmd, $output, $returnCode);

    if ($returnCode === 0 && file_exists($salida)) {
        return $salida;
    }
    return $path;
}

//¿el texto extraído parece ruido de encoding?
function textoParecesLegible(?string $texto): bool {
    if ($texto === null || trim($texto) === '') return false;
    $longitud = mb_strlen($texto);
    if ($longitud < 5) return false;
    $legibles = preg_match_all('/[a-zA-Z0-9áéíóúÁÉÍÓÚñÑ .,€:\/\-\n]/u', $texto);
    return ($legibles / $longitud) > 0.7;
}

// -----------------------------------------------------------------------------
// SMALOT DESACTIVADO. Ha probado dar mas errores que ayudar. También se ha borrado la librería el entorno.
// -----------------------------------------------------------------------------
// function extraerConSmalot(string $path): ?string {
//     try {
//         $parser = new \Smalot\PdfParser\Parser();
//         $pdf = $parser->parseFile($path);
//         return $pdf->getText();
//     } catch (\Throwable $e) {
//         error_log("Smalot falló: " . $e->getMessage());
//         return null;
//     }
// }

// Poppler 
function extraerConPdftotext(string $path): ?string {
    $cmd = sprintf('pdftotext -layout %s - 2>&1', escapeshellarg($path));
    exec($cmd, $output, $returnCode);
    if ($returnCode === 0 && !empty($output)) {
        return implode("\n", $output);
    }
    error_log("pdftotext falló o no devolvió nada. Código: $returnCode");
    return null;
}

// Extrae el texto del PDF con pdftotext -layout. Si pdftotext no está disponible
// o el texto no es legible, se falla de forma explícita
function extraerTextoPdf(string $path): array {
    $resultado = extraerConPdftotext($path);
    $lenPoppler = $resultado !== null ? mb_strlen($resultado) : 0;
    $legiblePoppler = textoParecesLegible($resultado);
    if ($legiblePoppler) {
        return ['texto' => $resultado, 'metodo' => 'pdftotext'];
    }

    error_log("pdftotext falló o dio texto ilegible (¿está instalado pdftotext en el PATH del usuario de PHP?)");
    return ['texto' => null, 'metodo' => 'ninguno'];
}

// ============================================
// EXTRACCIÓN DE NÚMEROS DE SEGUIMIENTO POR TRANSPORTISTA
// ============================================
// A partir del texto normalizado de la factura, cada extractor devuelve la
// lista (sin duplicados) de todos los números de seguimiento presentes en ella.
// Así, al subir una factura, se pueden comparar todos los envíos de golpe sin
// tener que introducirlos a mano. Para añadir un proveedor nuevo, basta con
// crear su extractor y registrarlo en el switch de extraerNumerosSeguimiento().

function extraerNumerosSeguimiento($empresa, $text) {
    switch ($empresa) {
        case "TDN":
            return extraerNumerosTDN($text);
        case "MRW":
            return extraerNumerosMRW($text);
        case "SEUR":
            return extraerNumerosSEUR($text);
        case "SEUR_EXCEL":
            return extraerNumerosSEURExcel($text);
        case "DHL":
            return extraerNumerosDHL($text);
        case "CHRONOPOST":
            return extraerNumerosChronopost($text);
        default:
            return [];
    }
}

function extraerNumerosTDN($text) {
    // En TDN, cada línea del resumen detallado empieza por la FECHA de
    // EXPEDICIÓN (dd/mm/aa) seguida del número de EXPEDICIÓN, que es el número
    // de seguimiento (12 dígitos). Anclamos a la fecha para no capturar por
    // error otros números largos (IBAN, CIF, etc.).
    preg_match_all('/\b\d{2}\/\d{2}\/\d{2}\s+(\d{12})\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

function extraerNumerosMRW($text) {
    // En MRW, cada línea de envío empieza por "ALBARAN <numero>", y ese número
    // de albarán es el número de seguimiento. Tiene un formato fijo de 5 dígitos
    // + 1 letra + 6 dígitos (p. ej. 04309F242212). Anclamos a "ALBARAN" para no
    // capturar por error las referencias (REF: ...) ni otros códigos.
    preg_match_all('/ALBARAN\s+(\d{5}[A-Z]\d{6})\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

function extraerNumerosSEUR($text) {
    // En SEUR el número de seguimiento es el "Nº EXP.", de longitud variable
    // (5-7 dígitos), por lo que no se puede reconocer solo por su forma. Lo
    // localizamos por la estructura de columnas: cada línea de envío empieza por
    // la FECHA (dd-mm-aaaa) seguida de ORIG, DEST, SRV y PRD (4 tokens) y, a
    // continuación, el Nº EXP (entero). Anclar a esos 4 tokens evita capturar
    // los demás números de la línea (kilos, unidades, importes) y descarta la
    // "FECHA FACTURA:" de la cabecera (a la que no le siguen esas 4 columnas).
    //
    // La factura termina el listado de envíos con la sección "OTROS CONCEPTOS
    // FACTURADOS" Recortamos ese texto para no parsear esas líneas.
    $corte = stripos($text, 'OTROS CONCEPTOS FACTURADOS');
    if ($corte !== false) {
        $text = substr($text, 0, $corte);
    }

    preg_match_all('/\b\d{2}-\d{2}-\d{4}\s+\S+\s+\S+\s+\S+\s+\S+\s+(\d+)\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

function extraerNumerosSEURExcel($text) {
    // La factura detallada de SEUR (exportada de Excel a PDF) no contiene la
    // palabra "SEUR" ni fechas por línea; es una tabla con columnas fijas:
    //   NUMERO EXPEDICION | IMPORTE (sin impuestos) | BULTOS | PESO | VOLUMEN
    // Cada fila tiene la forma:  <expedicion> <importe> <bultos> <peso> <volumen>
    // El Nº de EXPEDICIÓN es el número de seguimiento (entero, longitud variable).
    // Lo anclamos a la estructura de la fila —importe con 2 decimales y peso con
    // 3 decimales, ambos con punto— para no capturar por error el resto de
    // enteros de la línea (bultos, volumen) ni números sueltos de cabecera.
    preg_match_all('/\b(\d+)\s+\d+\.\d{2}\s+\d+\s+\d+\.\d{3}\s+\d+\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

function extraerNumerosDHL($text) {
    // En DHL el número de seguimiento es el de la columna EXPEDICION: un número
    // de 10 dígitos que va seguido de la fecha del envío (dd-mm). Anclar a esa
    // fecha corta evita confundirlo con otros números (código de cliente,
    // nº de factura, importes, etc.).
    preg_match_all('/\b(\d{10})\s+\d{1,2}-\d{2}\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

function extraerNumerosChronopost($text) {
    // En Chronopost el número de seguimiento es el "N° OBJET": 2 letras + 9
    // dígitos + "FR" (p. ej. XN257938736FR). Lo anclamos a los dos códigos
    // postales de 5 dígitos que le siguen (DEPART y ARRIVEE) para asegurarnos de
    // que es una línea de envío real y no otro código suelto.
    preg_match_all('/\b([A-Z]{2}\d{9}FR)\s+\d{5}\s+\d{5}\b/', $text, $matches);
    $numeros = $matches[1] ?? [];

    return array_values(array_unique($numeros));
}

// ============================================
// FUNCIONES DE COMPARACIÓN POR TRANSPORTISTA
// ============================================

function comprobarMRW($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');

    //patrón identificado
    $pattern = '/ALBAR[AÁ]N\s+' . $numeroEscapado . '\b.*?(\d+)\s+(\d+)\s+(\d+(?:[.,]\d+)?)\s*€/siu';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $bultos = (int) $matches[1];
    $kilos  = (int) $matches[2];

    $precioTexto   = str_replace(',', '.', $matches[3]);
    $precioFactura = (float) $precioTexto;

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);

    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'bultos' => $bultos,
            'kilos'  => $kilos,
            'precio' => $precioFactura,
        ],
    ];
}

function comprobarTDN($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');

    // Capturamos: bultos, kgs, volumen, y el total justo antes del "21,00" (IVA fijo)
    $pattern = '/' . $numeroEscapado . '\b.*?[DP]\s+\d{2}\s+(\d+)\s+(\d+)\s+([\d,]+)\s+(?:[\d,]+\s+)*?([\d,]+)\s+21,00/su';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $bultos  = (int) $matches[1];
    $kilos   = (float) str_replace(',', '.', $matches[2]);
    $volumen = (float) str_replace(',', '.', $matches[3]);

    $precioTexto   = str_replace(',', '.', $matches[4]);
    $precioFactura = (float) $precioTexto;

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);

    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'bultos'   => $bultos,
            'kilos'    => $kilos,
            'volumen'  => $volumen,
            'precio'   => $precioFactura,
        ],
    ];
}

function comprobarSEUR($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');

    // Tras el Nº EXP, avanzamos hasta encontrar: unidades, kilos, IMPTO (S/E), precio
    $pattern = '/' . $numeroEscapado . '\b.*?(\d+)\s+([\d,]+)\s+[SE]\s+([\d,]+)€/su';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $unidades = (int) $matches[1];
    $kilos    = (float) str_replace(',', '.', $matches[2]);

    $precioTexto   = str_replace(',', '.', $matches[3]);
    $precioFactura = (float) $precioTexto;

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);

    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'unidades' => $unidades,
            'kilos'    => $kilos,
            'precio'   => $precioFactura,
        ],
    ];
}

function comprobarSEURExcel($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');

    //patrón identificado
    $pattern = '/\b' . $numeroEscapado . '\s+(\d+\.\d{2})\s+(\d+)\s+(\d+\.\d{3})\s+(\d+)\b/';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $precioFactura = (float) $matches[1];
    $bultos        = (int)   $matches[2];
    $peso          = (float) $matches[3];

    $volumen = ((float) $matches[4]) / 1000000;

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);

    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'bultos'  => $bultos,
            'peso'    => $peso,
            'volumen' => $volumen,
            'precio'  => $precioFactura,
        ],
    ];
}

function comprobarChronopost($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');

    //patrón identificado
    $pattern = '/' . $numeroEscapado . '\s+\d{5}\s+\d{5}\s+(?:P\s+)?([\d,]+)\s+([\d,]+)\s+S(?:\s+\S+)?\s+Z/su';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $peso = (float) str_replace(',', '.', $matches[1]);

    $precioTexto   = str_replace(',', '.', $matches[2]);
    $precioFactura = (float) $precioTexto;

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);

    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'peso'   => $peso,
            'precio' => $precioFactura,
        ],
    ];
}

function comprobarDHL($numero, $textParam, $totalPrecalculado) {
    if (!str_contains($textParam, $numero)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $numeroEscapado = preg_quote($numero, '/');


    //patrón identificado
    $pattern = '/' . $numeroEscapado . '\s+\d{1,2}-\d{2}\s+.*?\b(\d+)\s+(\d+)\s+((?:\d+(?:,\d+)?\s*)+?)(?=\s*(?:\d{10}\b|DE\d{8}\b|TOTAL\s+(?:SALIDAS|LLEGADAS)|$))/su';

    if (!preg_match($pattern, $textParam, $matches)) {
        return ['encontrado' => false, 'correcto' => false];
    }

    $bultos = (int) $matches[1];
    $kilos  = (int) $matches[2];

    $numerosStr = trim($matches[3]);
    $numeros = preg_split('/\s+/', $numerosStr);
    $numeros = array_map(function ($n) {
        return (float) str_replace(',', '.', $n);
    }, $numeros);

    $precioFactura = end($numeros);              // el último valor siempre es el TOTAL
    $cargos        = array_slice($numeros, 0, -1); // portes + resto de cargos

    $totalPrecalculado = (float) str_replace(',', '.', (string) $totalPrecalculado);
    $coincide = abs($precioFactura - $totalPrecalculado) < ($precioFactura * 0.06); //margen error 6% respecto a factura

    return [
        'encontrado' => true,
        'correcto'   => $coincide,
        'detalles'   => [
            'bultos' => $bultos,
            'kilos'  => $kilos,
            'cargos' => $cargos,  //[7.87, 1.81] -> portes=7.87, otros=1.81
            'precio' => $precioFactura,
        ],
    ];
}

function comprobarViaxpress($numero, $textParam, $totalPrecalculado) {
    // No implementado: la factura no detalla envíos individuales
    return ['encontrado' => false, 'correcto' => false, 'implementado' => false];
}

function comprobarCTT($numero, $textParam, $totalPrecalculado) {
    // No implementado: la factura no detalla envíos individuales
    return ['encontrado' => false, 'correcto' => false, 'implementado' => false];
}

function comprobarGeodis($numero, $textParam, $totalPrecalculado) {
    // No implementado: el número de seguimiento en BD no coincide con el de la factura
    return ['encontrado' => false, 'correcto' => false, 'implementado' => false];
}


// ============================================
// BÚSQUEDA MASIVA DE ENVÍOS EN LA BASE DE DATOS
// ============================================
// Dada una lista de números de seguimiento, devuelve un mapa
// [ numero_de_seguimiento => fila_del_envio ]
// optimización para reducir número de consultas a la BD, búsqueda por lotes, menos recorridos
function buscarEnviosPorSeguimiento(array $numeros, $empresaTrans): array {
    $mapa = [];
    if (empty($numeros)) {
        return $mapa;
    }

    // Cada empresa de factura puede corresponder a varios valores de
    // info_envios.agencia. En concreto, una factura de DHL incluye envíos
    // guardados como 'dhl' y como 'dhl_express'; filtrar solo por 'dhl' dejaba
    // fuera los express y esos números no se encontraban en la BD.
    $mapaAgencia = [
        'MRW'         => ['mrw'],
        'SEUR'        => ['seur'],
        'SEUR_EXCEL'  => ['seur'],
        'TDN'         => ['tdn'],
        'DHL'         => ['dhl', 'dhl_express'],
        'CHRONOPOST'  => ['chronopost'],
    ];

    $filtroAgencia = '';
    if (isset($mapaAgencia[$empresaTrans])) {
        $valoresAgencia = array_map(function ($a) {
            return "'" . db_mysql_esc($a) . "'";
        }, $mapaAgencia[$empresaTrans]);
        $filtroAgencia = "agencia IN (" . implode(', ', $valoresAgencia) . ") AND ";
    }

    // troceamos en lotes, cada lote = un único escaneo de la tabla.
    $lotes = array_chunk(array_values(array_unique($numeros)), 500);

    foreach ($lotes as $lote) {
           $condiciones = [];
               foreach ($lote as $ns) {
                   $condiciones[] = "num_seguimiento LIKE '%" . db_mysql_esc($ns) . "%'";
               }
               $sql = "SELECT * FROM `info_envios` WHERE " . $filtroAgencia . "(" . implode(' OR ', $condiciones) . ")";
               $filas = db_mysql_query_return_fetch_assoc($sql);
               if (empty($filas)) {
                   continue;
               }
        // Índice para coincidencia exacta -> resolución O(1) instantánea en el caso normal
        // Ante duplicados del mismo número, preferimos el que tenga precio válido:
        // solo sobrescribimos si el que ya teníamos guardado no tiene precio (>0).
        $porExacto = [];
        foreach ($filas as $fila) {
            $ns = $fila['num_seguimiento'];
            if (!isset($porExacto[$ns]) || (float) $porExacto[$ns]['precio_envio'] <= 0) {
                $porExacto[$ns] = $fila;
            }
        }

        foreach ($lote as $ns) {
            if (isset($mapa[$ns])) {
                continue;
            }
            if (isset($porExacto[$ns])) {
                $mapa[$ns] = $porExacto[$ns];
                continue;
            }
            // coincidencia por subcadena
            // Preferimos también aquí una coincidencia con precio válido.
            $reserva = null;
            foreach ($filas as $fila) {
                if (strpos($fila['num_seguimiento'], $ns) === false) {
                    continue;
                }
                if ((float) $fila['precio_envio'] > 0) {
                    $reserva = $fila;
                    break;
                }
                if ($reserva === null) {
                    $reserva = $fila;
                }
            }
            if ($reserva !== null) {
                $mapa[$ns] = $reserva;
            }
        }
    }

    return $mapa;
}

// Dada una lista de id_order_detail (los que trae cada fila de info_envios),
// resuelve el id_order de cada uno consultando ps_order_detail. Devuelve el mapa
//   [ id_order_detail => id_order ]
// que luego se usa para construir el enlace "Ver productos" de cada envío
// Misma lógica de optimización que para buscar envíos por seguimiento
// Aquí la unión es por id_order_detail, que es una clave numérica exacta
// (no un LIKE), así que la consulta aprovecha el índice de la columna.
function buscarIDOrdersPorIDOrderDetail(array $idOrderDetails): array {
    $mapa = [];
    if (empty($idOrderDetails)) {
        return $mapa;
    }

    // Normalizamos a enteros y descartamos vacíos/duplicados: son ids numéricos
    $ids = array_values(array_unique(array_filter(array_map('intval', $idOrderDetails))));
    if (empty($ids)) {
        return $mapa;
    }

    // Troceamos en lotes, cada lote = una consulta.
    $lotes = array_chunk($ids, 500);

    foreach ($lotes as $lote) {
        $sql = "SELECT id_order_detail, id_order FROM `ps_order_detail` WHERE id_order_detail IN (" . implode(',', $lote) . ")";
        $filas = db_mysql_query_return_fetch_assoc($sql);
        if (empty($filas)) {
            continue;
        }
        foreach ($filas as $fila) {
            $mapa[(int) $fila['id_order_detail']] = (int) $fila['id_order'];
        }
    }

    return $mapa;
}

// ============================================
// CÓDIGO CANÓNICO DE AGENCIA
// ============================================
// A partir de una fila de info_envios devuelve el código de agencia en el
// formato canónico con el que se guardan en el resto de la base de datos:
//   TDN, SEUR, SEUR24, SEUR1330, SEUR10, MRW, GEODIS, CHRONOPOST, VIAXPRESS,
//   METEOR, CTT, DHL, DHL_EXPRESS, DIRECTO, MANUAL
function codigoAgenciaCanonico($agenciaRaw, $servicioRaw = '') {
    $agencia  = strtolower(trim((string) $agenciaRaw));
    $servicio = trim((string) $servicioRaw);

    // SEUR se subdivide según el servicio contratado (info_envios.servicio_agencia).
    if ($agencia === 'seur') {
        switch ($servicio) {
            case '24':    return 'SEUR24';
            case '13:30': return 'SEUR1330';
            case '10':    return 'SEUR10';
            default:      return 'SEUR'; // vacío = servicio estándar
        }
    }

    // Resto de agencias: mapeo directo del valor de info_envios.agencia al
    // código canónico. dhl y dhl_express se mantienen como agencias distintas.
    $mapa = [
        'tdn'         => 'TDN',
        'mrw'         => 'MRW',
        'geodis'      => 'GEODIS',
        'chronopost'  => 'CHRONOPOST',
        'viaxpress'   => 'VIAXPRESS',
        'meteor'      => 'METEOR',
        'ctt'         => 'CTT',
        'ctt_express' => 'CTT',
        'cttexpress'  => 'CTT',
        'dhl'         => 'DHL',
        'dhl_express' => 'DHL_EXPRESS',
        'directo'     => 'DIRECTO',
    ];
    if (isset($mapa[$agencia])) {
        return $mapa[$agencia];
    }

    // Envíos manuales: el valor guardado puede ser
    if (strpos($agencia, 'manual') !== false) {
        return 'MANUAL';
    }

    // Fallback: valor en mayúsculas para no perder información ante un código nuevo.
    return strtoupper($agencia);
}

// ============================================
// FORMATO HTML DEL DESGLOSE DETALLADO
// ============================================
// Construcción del desglose HTML para que sea legible: un bloque por concepto (precio, peso, ...) y, dentro,
// una línea por cada fuente (FACTURA / API / BASE DE DATOS). Cuando una fuente no tiene el dato, se explica el motivo.
function desgloseValor($valor, string $motivo): string {
    if ($valor === null || $valor === '') {
        return '<span class="dato-nd">No disponible'
             . ($motivo !== '' ? ' — ' . htmlspecialchars($motivo) : '')
             . '</span>';
    }
    return '<span class="dato-val">' . htmlspecialchars((string) $valor) . '</span>';
}

// Devuelve el HTML de un concepto con sus fuentes. $fuentes es un mapa
function desgloseBloque(string $titulo, array $fuentes): string {
    $html = '<div class="desglose-bloque"><h4>' . htmlspecialchars($titulo) . '</h4>';
    foreach ($fuentes as $nombre => $contenido) {
        $html .= '<div class="desglose-fuente">'
               . '<span class="fuente-label">' . htmlspecialchars($nombre) . '</span>'
               . '<span class="fuente-valor">' . $contenido . '</span>'
               . '</div>';
    }
    return $html . '</div>';
}

// ============================================
// PROCESAMIENTO DE UN NÚMERO DE SEGUIMIENTO
// ============================================
// Encapsula toda la lógica de un envío: lo busca en la BD, normaliza los datos
// enviados a la API, extrae los datos reales de la factura (según transportista),
// y construye tanto la fila para la tabla de comparaciones como el mensaje de
// resultado detallado.
//
// Devuelve un array con clave 'estado'
//
// $filaPre: fila del envío ya obtenida de la BD. La búsqueda manual (AJAX) la
// deja en null y aquí se consulta la BD para ese único número. El rellenado
// automático, en cambio, obtiene todos los envíos de una sola consulta por lotes
// (buscarEnviosPorSeguimiento) y pasa aquí la fila ya resuelta para no repetir
// una consulta por cada número.

function procesarNumeroSeguimiento($numSeg, $text, $empresaTransporte, $filaPre = null, $idOrder = null) {
    $nd = 'N/D';

    if ($filaPre !== null) {
        // Fila ya obtenida por el llamador (rellenado automático por lotes)
        $fila = $filaPre;
    } else {
        // Búsqueda individual (una consulta para este número)
        $sql = "SELECT * FROM `info_envios` WHERE num_seguimiento LIKE '%" . db_mysql_esc($numSeg) . "%'";
        $filas = db_mysql_query_return_fetch_assoc($sql); // trae TODAS las coincidencias

        if (empty($filas)) {
            return [
                'estado'  => 'no_bd',
                'mensaje' => "No se ha encontrado el envío '$numSeg' en nuestra base de datos.",
            ];
        }
        
        // Puede haber varias coincidencias (duplicados con el mismo número en la BD). Recorremos hasta encontrar la primera con precio válido.
        $fila = null;
        foreach ($filas as $candidata) {
            if ((float) $candidata['precio_envio'] > 0) {
                $fila = $candidata;
                break;
            }
        }
        // Si ninguna tiene precio válido, cogemos la primera de todas formas (el precio quedará a 0; es un fallo de datos en la BD, no del programa).
        if ($fila === null) {
            $fila = $filas[0];
        }

    }

    $totalPrecalculado = $fila['precio_envio'];

    // Resolvemos el id_order (para el enlace "Ver productos"). En el rellenado
    // automático el llamador ya lo pasa resuelto por lotes; en la búsqueda manual
    // llega null y lo resolvemos aquí para este único envío a partir de su
    // id_order_detail. Reutilizamos la misma función por lotes con un solo id.
    if ($idOrder === null && !empty($fila['id_order_detail'])) {
        $mapaIdOrder = buscarIDOrdersPorIDOrderDetail([$fila['id_order_detail']]);
        $idOrder = $mapaIdOrder[(int) $fila['id_order_detail']] ?? null;
    }

    // Normalizamos la info de la API para obtener peso/dimensiones reales del envío
    $infoApi      = $fila['info_peticion_api'];
    $infoApiArray = is_string($infoApi) ? json_decode($infoApi, true) : $infoApi;

    // Traducimos nuestros nombres internos de empresa a las claves que espera la función preimplementada info_peticion_api_normalizar()
    $mapaAgenciaApi = [
        'MRW'         => 'mrw',
        'TDN'         => 'tdn',
        'GEODIS'      => 'geodis',
        'SEUR'        => 'seur',
        'SEUR_EXCEL'  => 'seur',
        'CHRONOPOST'  => 'chronopost',
        'VIAXPRESS'   => 'viaxpress',
        'CTT_EXPRESS' => 'ctt',
        'DHL'         => 'dhl',
    ];
    $agenciaApiKey = $mapaAgenciaApi[$empresaTransporte] ?? null;

    $detalle_envio = ($agenciaApiKey !== null)
        ? info_peticion_api_normalizar($agenciaApiKey, $infoApiArray)
        : null;

    $correctoResultado = ['encontrado' => false, 'correcto' => false, 'implementado' => true];

    switch ($empresaTransporte) {
        case "MRW":
            $correctoResultado = comprobarMRW($numSeg, $text, $totalPrecalculado);
            break;
        case "TDN":
            $correctoResultado = comprobarTDN($numSeg, $text, $totalPrecalculado);
            break;
        case "GEODIS":
            $correctoResultado = comprobarGeodis($numSeg, $text, $totalPrecalculado);
            break;
        case "SEUR":
            $correctoResultado = comprobarSEUR($numSeg, $text, $totalPrecalculado);
            break;
        case "SEUR_EXCEL":
            $correctoResultado = comprobarSEURExcel($numSeg, $text, $totalPrecalculado);
            break;
        case "CHRONOPOST":
            $correctoResultado = comprobarChronopost($numSeg, $text, $totalPrecalculado);
            break;
        case "VIAXPRESS":
            $correctoResultado = comprobarViaxpress($numSeg, $text, $totalPrecalculado);
            break;
        case "CTT_EXPRESS":
            $correctoResultado = comprobarCTT($numSeg, $text, $totalPrecalculado);
            break;
        case "DHL":
            $correctoResultado = comprobarDHL($numSeg, $text, $totalPrecalculado);
            break;
    }

    // transportista aún no está implementado
    if (!($correctoResultado['implementado'] ?? true)) {
        return [
            'estado'  => 'no_implementado',
            'mensaje' => "El análisis automático de facturas de $empresaTransporte no está implementado por limitaciones externas.",
        ];
    }

    // Si el número de seguimiento no aparece en la factura, es un error propio
    if (!$correctoResultado['encontrado']) {
        return [
            'estado'  => 'no_factura',
            'mensaje' => "El número de seguimiento '$numSeg' no se ha encontrado en la factura subida, o no has subido factura aún.",
        ];
    }

    $correcto = $correctoResultado['correcto'];

    // ============================================
    // FILA PARA LA TABLA DE COMPARACIONES
    // ============================================
    // Las columnas "en BD" se rellenan con los datos enviados a la API (info_peticion_api),
    // EXCEPTO el precio, que se toma de la fila real de la base de datos (precio_envio).
    // Las columnas "en factura" se toman de lo extraído del PDF; si un dato no existe, N/D.
    // Código canónico de la agencia de ESTE envío (no el de la factura):
    // distingue el servicio de SEUR y separa DHL de DHL_EXPRESS. Se usa tanto para
    // la columna "servicio agencia" como para calcular el peso volumétrico.
    $codigoAgencia = codigoAgenciaCanonico($fila['agencia'] ?? '', $fila['servicio_agencia'] ?? '');

    // Peso volumétrico según nuestros factores por agencia y, a partir de él, por
    // qué peso se cobra el envío SEGÚN NOSOTROS: la agencia factura por el mayor
    // entre el peso real (el enviado a la API) y el volumétrico.
    //   'volumetrico' -> el volumétrico es mayor, se cobra por volumen
    //   'real'        -> el peso real es mayor (o igual), se cobra por peso real
    //   null          -> sin datos de API, no se puede calcular
    $pesoVolT   = null;
    $cobradoPor = null;

    // Totales del envío sumando TODOS los bultos
    $bultosApiTabla = $detalle_envio['bultos'] ?? [];
    $aggApi = agregarBultosApi($bultosApiTabla, comparadorTarifas(), $codigoAgencia);

    $pesoApiT      = $aggApi['peso'];
    $pesoPorBultosT      = $aggApi['pesoPorBultos'];
    $numBultosApiT = $aggApi['numBultos'];
    $totalVolApiT  = $aggApi['volumen'];
    $anchoApiPorBultosT = $aggApi['medidasAncho'];
    $altoApiPorBultosT = $aggApi['medidasAlto'];
    $hondoApiPorBultosT= $aggApi['medidasHondo'];
    $pesoVolT      = $aggApi['pesoVol'];
    $pesoVolPorBultosT = $aggApi['pesoVolPorBultos'];

    if (!empty($bultosApiTabla) && $pesoVolT !== null) {
        // La agencia factura por el mayor entre el peso real y el volumétrico (totales).
        $cobradoPor = ($pesoVolT > $pesoApiT) ? 'volumetrico' : 'real';
    }

    // ============================================
    // % DE COMBUSTIBLE CON EL QUE SE CALCULÓ ESTE ENVÍO
    // ============================================
    // No se recalcula nada: se lee el que se GUARDÓ al crear el envío. El JSON completo
    // que devolvió calcularPrecioAgencia() se persiste en info_envios.datos_tarifa_json
    // (lo manda envio_pedido.php en un campo oculto y lo inserta crear_etiqueta_envio3.php),
    // e incluye precios.combustible con el porcentaje y su 'origen':
    //   'exacto'   -> había un periodo vigente en tarifas_combustible para esa fecha
    //   'anterior' -> el periodo más reciente ya había caducado y se arrastró
    //   'default'  -> no había dato del transportista y se cayó al % por defecto
    $COMBUSTIBLE_CONSTANTE = 15.5;   // valor histórico de la config, previo al enganche
    $combustiblePctNum = null;
    $combustibleOrigen = null;

    $tarifaJson = $fila['datos_tarifa_json'] ?? null;
    if (is_string($tarifaJson) && $tarifaJson !== '') {
        $tarifaArray = json_decode($tarifaJson, true);
        if (is_array($tarifaArray) && isset($tarifaArray['precios']['combustible']['porcentaje'])) {
            $combustiblePctNum = (float) $tarifaArray['precios']['combustible']['porcentaje'];
            $origenGuardado    = $tarifaArray['precios']['combustible']['origen'] ?? '';
            // Sin 'origen' -> envío anterior al enganche: el % es la constante de config.
            $combustibleOrigen = ($origenGuardado !== '') ? $origenGuardado : 'constante';
        }
    }
    if ($combustiblePctNum === null) {
        $combustiblePctNum = $COMBUSTIBLE_CONSTANTE;
        $combustibleOrigen = 'constante';
    }

    // Datos normalizados de la FACTURA (nombres varían según agencia)
    $detallesTabla   = $correctoResultado['detalles'] ?? [];
    $facturaPrecio   = $detallesTabla['precio']   ?? null;
    // Las facturas de las agencias vienen SIN IVA, pero nuestro precio precalculado
    // (precio_envio) sí lo incluye. Añadimos el 21% al precio de factura para comparar
    // en las mismas condiciones. Este valor con IVA es el que se muestra en columna
    if ($facturaPrecio !== null) {
        $facturaPrecio = (float) $facturaPrecio * 1.21;
    }
    $facturaPeso     =
    $detallesTabla['kilos']    ?? $detallesTabla['peso']     ?? null;
    $facturaBultos   = $detallesTabla['bultos']   ?? $detallesTabla['unidades'] ?? null;
    $facturaVolumen  = $detallesTabla['volumen']  ?? null;
    
    $correcto = ($facturaPrecio !== null)
        && abs($facturaPrecio - $fila['precio_envio']) < ($facturaPrecio * 0.06);

    $diferencia = $fila['precio_envio'] - $facturaPrecio; //diferencia para ordenar

    $comparacion = [
        'seguimiento'    => $numSeg,
        'agencia'        => $empresaTransporte,
        'codigoAgencia'  => $codigoAgencia,
        // id_order del pedido, para el enlace "Ver productos"
        'idOrder'        => $idOrder !== null ? (int) $idOrder : null,
        'precioBD'       => number_format((float) $fila['precio_envio'], 2, ',', '.') . ' €',
        'precioFactura'  => $facturaPrecio !== null ? number_format((float) $facturaPrecio, 2, ',', '.') . ' €' : $nd,
        'coincide'       => $correcto,
        'altoBD'         => $altoApiPorBultosT,
        'anchoBD'        => $anchoApiPorBultosT,
        'hondoBD'        => $hondoApiPorBultosT,
        'volumenBD'      => !empty($bultosApiTabla) ? number_format($totalVolApiT, 3, ',', '.') . ' M³' : $nd,
        'volumenFactura' => $facturaVolumen !== null ? number_format((float) $facturaVolumen, 3, ',', '.') . ' M³' : $nd,
        'pesoBD'         => !empty($bultosApiTabla) ? number_format($pesoApiT, 2, ',', '.') . ' kg' : $nd,
        'pesoFactura'    => $facturaPeso !== null ? $facturaPeso . ' kg' : $nd,
        'bultosBD'       => !empty($bultosApiTabla) ? $numBultosApiT : $nd,
        'bultosFactura'  => $facturaBultos !== null ? $facturaBultos : $nd,
        'diferencia'     => $diferencia,
        // Valores numéricos crudos (sin formatear) para los filtros del frontend.
        'precioBDNum'      => (float) $fila['precio_envio'],
        'precioFacturaNum' => $facturaPrecio !== null ? (float) $facturaPrecio : null,
        'pesoBDNum'        => !empty($bultosApiTabla) ? (float) $pesoApiT : null,
        'pesoBDPorBultos'  => $pesoPorBultosT,
        'pesoFacturaNum'   => $facturaPeso !== null ? (float) $facturaPeso : null,
        'volumenFacturaNum'=> $facturaVolumen !== null ? (float) $facturaVolumen : null,
        'volumenBDNum'     => !empty($bultosApiTabla) ? (float) $totalVolApiT : null,
        'bultosBDNum'      => !empty($bultosApiTabla) ? (int) $numBultosApiT : null,
        'bultosFacturaNum' => $facturaBultos !== null ? (int) $facturaBultos : null,
        // Peso volumétrico calculado y por qué peso se cobra (según nosotros).
        'pesoVolNum'       => $pesoVolT !== null ? (float) $pesoVolT : null,
        'pesoVolPorBultos'   => $pesoVolPorBultosT,
        'cobradoPor'       => $cobradoPor,   // 'volumetrico' | 'real' | null
        // % de combustible con el que se calculó el precio de BD, y de dónde salió
        // ('exacto' | 'anterior' | 'default' | 'constante'). Nunca null.
        'combustiblePct'    => $combustiblePctNum,
        'combustibleOrigen' => $combustibleOrigen
    ];

    // ============================================
    // MENSAJE DE RESULTADO DETALLADO
    // ============================================
    // Construimos el desglose por conceptos SIEMPRE (coincida o no el precio):
    // aunque el precio cuadre, ver el detalle de peso/volumen/bultos y el peso
    // volumétrico es útil para el análisis. Solo cambia el mensaje de cabecera.

    // FUENTE 1: datos de la FACTURA (extraídos del PDF)
    $detalles = $correctoResultado['detalles'] ?? [];

    // FUENTE 2: datos enviados a la API en el JSON (info_peticion_api)
    // Mismos totales agregados que en la tabla (suma de todos los bultos).
    $bultosApi = $detalle_envio['bultos'] ?? [];
    $hayApi    = !empty($bultosApi);

    $pesoApi      = $aggApi['peso'];
    $numBultosApi = $aggApi['numBultos'];
    $totalVolApi  = $aggApi['volumen'];

    // FUENTE 3: datos almacenados en las columnas de la base de datos
    $pesoCol   = (float) $fila['medida_peso'];
    $anchoCol  = (float) $fila['medida_ancho'];
    $altoCol   = (float) $fila['medida_alto'];
    $hondoCol  = (float) $fila['medida_hondo'];
    $bultosCol = (int)   $fila['bultos'];
    $precioCol = (float) $fila['precio_envio'];

    $totalVolCol = ($altoCol * $anchoCol * $hondoCol) / 1000000;

    // Si la API no aportó datos para este envío.
    $motivoSinApi = 'la API del transportista no devolvió estos datos para el envío';

    // Textos formateados
    $volApiTexto = $hayApi
        ? number_format($totalVolApi, 4, ',', '.') . ' M³'
          . ($numBultosApi > 1 ? ' (suma de ' . $numBultosApi . ' bultos)' : '')
        : null;
    $volColTexto = 'Alto ' . $altoCol . ' cm · Ancho ' . $anchoCol . ' cm · Hondo ' . $hondoCol
                 . ' cm (total ' . number_format($totalVolCol, 4, ',', '.') . ' M³)';
    $volFacturaTexto = isset($detalles['volumen']) ? $detalles['volumen'] . ' M³' : null;

    // Valores de FACTURA por concepto (el nombre del campo varía por agencia)
    $bultosFactura = $detalles['bultos'] ?? $detalles['unidades'] ?? null;
    $pesoFactura   = $detalles['kilos']  ?? $detalles['peso']     ?? null;

    // Construcción del desglose
    $bloques = '';

    // PRECIO: la API (JSON) no incluye importe, solo factura y BD
    $bloques .= desgloseBloque('Precio', [
        'Factura'       => desgloseValor(number_format((float) $detalles['precio'], 2, ',', '.') . ' €', ''),
        'API'           => desgloseValor(null, 'la API no registra el importe facturado'),
        'Base de datos' => desgloseValor(number_format($precioCol, 2, ',', '.') . ' €', ''),
    ]);

    // BULTOS / UNIDADES
    $tituloBultos = ($empresaTransporte === 'SEUR') ? 'Unidades / bultos' : 'Bultos';
    $bloques .= desgloseBloque($tituloBultos, [
        'Factura'       => desgloseValor($bultosFactura, 'la factura de ' . $empresaTransporte . ' no detalla el número de bultos'),
        'API'           => desgloseValor($hayApi ? $numBultosApi : null, $motivoSinApi),
        'Base de datos' => desgloseValor($bultosCol, ''),
    ]);

    // PESO
    $bloques .= desgloseBloque('Pesos', [
        'Factura'            => desgloseValor($pesoFactura !== null ? $pesoFactura . ' kg' : null, 'la factura no detalla el peso'),
        'API (peso real)'    => desgloseValor($hayApi ? number_format($pesoApi, 2, ',', '.') . ' kg' : null, $motivoSinApi),
        'Base de datos (peso real)'      => desgloseValor(number_format($pesoCol, 2, ',', '.') . ' kg', ''),
        'Peso volumétrico (calculado por nosotros)'   => desgloseValor(
                                    $pesoVolT !== null ? number_format($pesoVolT, 2, ',', '.') . ' kg (calculado con las medidas de la API)' : null,
                                    'no hay medidas de la API para calcular el peso volumétrico'
                                )
    ]);

    // VOLUMEN
    $bloques .= desgloseBloque('Volumen', [
        'Factura'       => desgloseValor($volFacturaTexto, 'la factura de ' . $empresaTransporte . ' no detalla el volumen'),
        'API'           => desgloseValor($volApiTexto, $motivoSinApi),
        'Base de datos' => desgloseValor($volColTexto, ''),
    ]);

    // CARGOS ADICIONALES (solo DHL)
    if ($empresaTransporte === 'DHL') {
        $cargosStr = !empty($detalles['cargos'])
            ? implode(' · ', array_map(function ($c) {
                return number_format($c, 2, ',', '.') . ' €';
              }, $detalles['cargos']))
            : null;
        $bloques .= desgloseBloque('Cargos adicionales en factura (portes / otros)', [
            'Factura' => desgloseValor($cargosStr, 'la factura no desglosa cargos adicionales'),
        ]);
    }

    // La cabecera cambia según coincida o no el precio; el desglose es el mismo.
    if ($correcto === true) {
        $claseDesglose = 'desglose-ok';
        $textoCabecera = 'La factura <strong>coincide</strong> con lo esperado, dentro del margen del 6&nbsp;% sobre el precio real. '
                       . 'Aun así, este es el desglose completo de los datos:';
    } else {
        $claseDesglose = 'desglose-nok';
        $textoCabecera = 'La factura <strong>no coincide</strong> con lo esperado. '
                       . 'Comparación entre lo facturado, los datos enviados a la API (JSON) y las columnas de la base de datos:';
    }

    $mensajeResultado =
        '<div class="desglose ' . $claseDesglose . '">'
        . '<p class="desglose-cabecera"><strong>Envío de ' . htmlspecialchars($empresaTransporte) . '.</strong> '
        . $textoCabecera . '</p>'
        . $bloques
        . '</div>';

    return [
        'estado'           => 'ok',
        'numSeguimiento'   => $numSeg,
        'datos'            => $fila,
        'empresa'          => $empresaTransporte,
        'correcto'         => $correcto,
        'comparacion'      => $comparacion,
        'mensajeResultado' => $mensajeResultado,
    ];
}

// ============================================
// PROCESAMIENTO DE SUBIDA DE PDF
// ============================================
if (isset($_FILES['pdf']) && $_FILES['pdf']['error'] === UPLOAD_ERR_OK) {

    $uploadDir = __DIR__ . '/uploads/';

    //borrado cíclico de pdfs con más de media hora subidos (gestión de espacio)
    if (is_dir($uploadDir)) {
        foreach (glob($uploadDir . 'factura_*.pdf') as $file) {
            if (filemtime($file) < time() - 1800) {
                @unlink($file);
            }
        }
    }

    $tmpPath = $_FILES['pdf']['tmp_name'];
    $filename = $_FILES['pdf']['name'];

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $safeName = uniqid('factura_', true) . '.pdf';
    $destPath = $uploadDir . $safeName;

    if (move_uploaded_file($tmpPath, $destPath)) {
        $pdfUrl = ROOT_PANEL_NEW . '/paginas/comparar_facturas/uploads/' . $safeName;
    }

    $pdfPath = desencriptarSiHaceFalta($destPath);

    $resultadoExtraccion = extraerTextoPdf($pdfPath);

    // Si se generó un descifrado, lo borramos
    if ($pdfPath !== $destPath) {
      @unlink($pdfPath);
    }

    $text = $resultadoExtraccion['texto'];
    $metodoUsado = $resultadoExtraccion['metodo'];

    error_log("Factura '$filename' extraída con método: $metodoUsado");

    // Identificamos la empresa ya en este punto, sin esperar al numSeg
    if ($text !== null) {
        $textNorm = normalize($text);
        $textNorm = preg_replace('/\s+/u', ' ', $textNorm);
        $textUpper = strtoupper($textNorm);

        if (str_contains($textUpper, "MRW")) {
            $empresaTransporte = "MRW";
        } elseif (str_contains($textUpper, "TDN")) {
            $empresaTransporte = "TDN";
        } elseif (str_contains($textUpper, "GEODIS")) {
            $empresaTransporte = "GEODIS";
        } //caso especial: factura de seur en formato excel 
        elseif (preg_match('/\b\d+\s+\d+\.\d{2}\s+\d+\s+\d+\.\d{3}\s+\d+\b/', $textUpper)) {
            $empresaTransporte = "SEUR_EXCEL";
        } elseif (str_contains($textUpper, "SEUR")) {
            $empresaTransporte = "SEUR";
        } elseif (str_contains($textUpper, "CHRONOPOST")) {
            $empresaTransporte = "CHRONOPOST";
        } elseif (str_contains($textUpper, "VIAXPRESS")) {
            $empresaTransporte = "VIAXPRESS";
        } elseif (str_contains($textUpper, "CTT EXPRESS")) {
            $empresaTransporte = "CTT_EXPRESS";
        } elseif (str_contains($textUpper, "DHL") || str_contains($textUpper, "CODIGO DE CLIENTE: XXXXXXXXXX")) {
            $empresaTransporte = "DHL";
        } else {
            $empresaTransporte = "desconocido";
        }

        // Guardamos en sesión para usarlo luego en la búsqueda manual del numSeg
        $_SESSION['facturaText']       = $textUpper;
        $_SESSION['empresaTransporte'] = $empresaTransporte;
        $_SESSION['pdfUrl']            = $pdfUrl;
        $_SESSION['filename']          = $filename;

        // ============================================
        // RELLENADO AUTOMÁTICO DE LA TABLA
        // ============================================
        // Extraemos TODOS los números de seguimiento de la factura y construimos
        // una comparación para cada uno. La tabla se rellena de golpe en el frontend.
        if ($empresaTransporte !== 'desconocido') {
            $numerosSeg = extraerNumerosSeguimiento($empresaTransporte, $textUpper);

            $mapaEnvios = buscarEnviosPorSeguimiento($numerosSeg, $empresaTransporte);

            $idOrderDetails = [];
            foreach ($mapaEnvios as $filaEnvio) {
                if (!empty($filaEnvio['id_order_detail'])) {
                    $idOrderDetails[] = $filaEnvio['id_order_detail'];
                }
            }
            $mapaIdOrders = buscarIDOrdersPorIDOrderDetail($idOrderDetails);

            foreach ($numerosSeg as $ns) {
                // Si el envío no está en nuestra base de datos, lo omitimos.
                if (!isset($mapaEnvios[$ns])) {
                    continue;
                }
                // id_order ya resuelto por lotes (o null si no se encontró).
                $idOrderDetailNs = $mapaEnvios[$ns]['id_order_detail'] ?? null;
                $idOrderNs = ($idOrderDetailNs !== null)
                    ? ($mapaIdOrders[(int) $idOrderDetailNs] ?? null)
                    : null;
                // Pasamos la fila y el id_order ya resueltos para no reconsultar la BD.
                $resultadoNs = procesarNumeroSeguimiento($ns, $textUpper, $empresaTransporte, $mapaEnvios[$ns], $idOrderNs);
                if ($resultadoNs['estado'] === 'ok') {
                    $comparacionesAuto[] = $resultadoNs['comparacion'];
                }
            }

            error_log(sprintf(
                "Factura '%s' (%s): %d números detectados, %d encontrados en BD, %d comparados.",
                $filename, $empresaTransporte, count($numerosSeg), count($mapaEnvios), count($comparacionesAuto)
            ));
        }
    } else {
        // Si no se pudo extraer texto, limpiamos cualquier sesión anterior
        unset($_SESSION['facturaText'], $_SESSION['empresaTransporte'], $_SESSION['pdfUrl'], $_SESSION['filename']);
    }
}

// CONFIGURACIÓN DE PÁGINA
global_set_title('Comparar Facturas de Envíos');
?>