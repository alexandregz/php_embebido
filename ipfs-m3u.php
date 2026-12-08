<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);


// Establecer o tempo límite de execución a 3 minutos (180 segundos)
set_time_limit(180);

// URL por defecto
$defaultUrl = "https://tokyo.elcano-ipfs.workers.dev/k51qzi5uqu5dh5qej4b9wlcr5i6vhc7rcfkekhrxqek5c9lk6gdaiik820fecs/hashes_acestream.m3u";
$inputUrl = $_POST['url'] ?? $defaultUrl;

$message = "";
$channels = [];
$debugLogs = [];

/**
 * Función para engadir entradas ao rexistro de debug
 */
function logDebug($msg) {
    global $debugLogs;
    $debugLogs[] = "[" . date('H:i:s') . "] " . $msg;
}

/**
 * Callback nativo de PHP para capturar eventos da conexión HTTP
 */
function stream_notification_callback($notification_code, $severity, $message, $message_code, $bytes_transferred, $bytes_max) {
    switch($notification_code) {
        case STREAM_NOTIFY_RESOLVE:
            logDebug("Resolvendo enderezo DNS...");
            break;
        case STREAM_NOTIFY_CONNECT:
            logDebug("Conexión IPFS/HTTP establecida co servidor remoto.");
            break;
        case STREAM_NOTIFY_MIME_TYPE_IS:
            logDebug("Tipo MIME recibido: " . htmlspecialchars($message));
            break;
        case STREAM_NOTIFY_FILE_SIZE_IS:
            logDebug("Tamaño do ficheiro remoto: " . number_format($bytes_max) . " bytes.");
            break;
        case STREAM_NOTIFY_PROGRESS:
            if ($bytes_transferred > 0) {
                logDebug("Progresando descarga: " . number_format($bytes_transferred) . " bytes recibidos...");
            }
            break;
        case STREAM_NOTIFY_FAILURE:
            logDebug("ERRO no fluxo da conexión: " . htmlspecialchars($message));
            break;
    }
}

/**
 * Xera o nome do ficheiro local transformando a URL
 */
function urlToFilename($url) {
    $parsed = parse_url($url);
    $host = $parsed['host'] ?? '';
    $path = $parsed['path'] ?? '';
    
    $combined = $host . $path;
    $filename = str_replace(['/', ':', '\\'], '-', $combined);
    $filename = trim(preg_replace('/-+/', '-', $filename), '-');

    if (!preg_match('/\.m3u$/i', $filename)) {
        $filename .= '.m3u';
    }
    
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['url'])) {
    $inputUrl = trim($_POST['url']);
    logDebug("Iniciando proceso de solicitude POST.");
    logDebug("Entrada recibida: " . $inputUrl);

    $isRemote = preg_match('/^https?:\/\//i', $inputUrl);
    $fileToParse = null;

    if ($isRemote) {
        // --- CASO 1: URL REMOTA (http:// ou https://) ---
        logDebug("A entrada é unha URL remota HTTP/HTTPS.");

        if (filter_var($inputUrl, FILTER_VALIDATE_URL)) {
            $localFilename = urlToFilename($inputUrl);
            $fileExists = file_exists($localFilename);

            logDebug("Nome do ficheiro local destino: " . $localFilename);
            if ($fileExists) {
                logDebug("O ficheiro local XA existía no disco. Procederase a sobrescribilo.");
            } else {
                logDebug("O ficheiro local NON existe aínda. Crearáse novo.");
            }

            // Configurar contexto HTTP con callback de depuración e timeout
            $contextOptions = [
                "http" => [
                    "method" => "GET",
                    "header" => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n",
                    "timeout" => 180,
                    "follow_location" => 1
                ],
                "ssl" => [
                    "verify_peer" => false,
                    "verify_peer_name" => false
                ]
            ];

            $context = stream_context_create($contextOptions, ['notification' => 'stream_notification_callback']);
            logDebug("Enviando petición HTTP GET (Timeout límite: 180s)...");

            $startTime = microtime(true);
            $fileContent = @file_get_contents($inputUrl, false, $context);
            $endTime = microtime(true);

            if ($fileContent !== false) {
                $duration = round($endTime - $startTime, 2);
                $size = strlen($fileContent);
                logDebug("Descarga completada con éxito en {$duration} segundos. Descargados " . number_format($size) . " bytes.");

                file_put_contents($localFilename, $fileContent);
                logDebug("Contido gardado correctamente no ficheiro local: {$localFilename}");

                if ($fileExists) {
                    $message = "<div class='alert warning'><strong>Atención:</strong> O ficheiro <code>$localFilename</code> xa existía localmente e foi <strong>sobrescrito</strong>.</div>";
                } else {
                    $message = "<div class='alert success'>Ficheiro descargado con éxito e gardado como <code>$localFilename</code>.</div>";
                }

                $fileToParse = $localFilename;
            } else {
                logDebug("ERRO: Non se puido descargar o contido da URL especificada.");
                $message = "<div class='alert error'>Non se puido descargar o ficheiro. Comproba que a URL sexa accesible sen superar os 3 minutos de tempo límite.</div>";
            }
        } else {
            logDebug("ERRO: A URL introducida non ten un formato válido.");
            $message = "<div class='alert error'>A URL fornecida non é válida.</div>";
        }

    } else {
        // --- CASO 2: FICHEIRO LOCAL ---
        logDebug("A entrada non inclúe protocolo http[s]://. Buscando como ficheiro local...");

        // Previr ataques de traversal de directorios simple mantendo a busca no directorio local
        $localPath = basename($inputUrl);

        if (file_exists($localPath) && is_file($localPath)) {
            logDebug("Ficheiro local '{$localPath}' atopado con éxito no directorio actual.");
            $message = "<div class='alert success'>Cargando e parseando o ficheiro local <code>" . htmlspecialchars($localPath) . "</code>.</div>";
            $fileToParse = $localPath;
        } else {
            logDebug("ERRO: O ficheiro local '{$localPath}' NON existe no directorio do script.");
            $message = "<div class='alert error'>Non se atopou o ficheiro local <code>" . htmlspecialchars($localPath) . "</code> no mesmo directorio do script.</div>";
        }
    }

    // --- PROCESO DE PARSEO M3U ---
    if ($fileToParse && file_exists($fileToParse)) {
        logDebug("Iniciando parseo do ficheiro M3U: {$fileToParse}");
        $handle = fopen($fileToParse, "r");
        if ($handle) {
            $currentTitle = "Canle sen nome";
            $channelCount = 0;
            
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if (empty($line)) continue;

                if (strpos($line, '#EXTINF:') === 0) {
                    $commaPos = strrpos($line, ',');
                    if ($commaPos !== false) {
                        $currentTitle = trim(substr($line, $commaPos + 1));
                    }
                } elseif (strpos($line, '#') !== 0) {
                    $channels[] = [
                        'title' => $currentTitle,
                        'url'   => $line
                    ];
                    $channelCount++;
                    $currentTitle = "Canle sen nome";
                }
            }
            fclose($handle);
            logDebug("Parseo finalizado. Atopáronse {$channelCount} canles válidas na lista.");
        }
    }
}
?>
<!DOCTYPE html>
<html lang="gl">
<head>
    <meta charset="UTF-8">
    <title>Descargador e Parser M3U</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; margin: 20px; background: #f9f9f9; color: #333; }
        .form-container { background: #fff; padding: 20px; border-radius: 6px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); margin-bottom: 20px; }
        input[type="text"] { width: 80%; padding: 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        button { padding: 10px 20px; background: #0066cc; color: #fff; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; }
        button:hover { background: #0055aa; }
        .alert { padding: 12px; margin-bottom: 20px; border-radius: 4px; }
        .alert.warning { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        
        /* CSS para o panel de debug */
        details.debug-container { background: #1e1e1e; color: #4ec9b0; border-radius: 6px; padding: 12px; margin-bottom: 20px; font-family: monospace; }
        details.debug-container summary { color: #fff; font-weight: bold; cursor: pointer; outline: none; margin-bottom: 8px; }
        .debug-logs { background: #121212; color: #dcdcdc; padding: 10px; border-radius: 4px; max-height: 250px; overflow-y: auto; font-size: 13px; line-height: 1.4; }
        .debug-logs div { border-bottom: 1px solid #2a2a2a; padding: 2px 0; }

        table { border-collapse: collapse; width: 100%; background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        th, td { border: 1px solid #ddd; padding: 10px; text-align: left; }
        th { background-color: #f2f2f2; text-align: center; font-size: 1.1em; }
        a { color: #0066cc; text-decoration: none; word-break: break-all; }
        a:hover { text-decoration: underline; }
    </style>
</head>
<body>

    <div class="form-container">
        <h2>Descargar e procesar lista M3U</h2>
        <form method="POST" action="">
            <label for="url">URL ou nome do ficheiro .m3u local:</label><br><br>
            <input type="text" id="url" name="url" value="<?php echo htmlspecialchars($inputUrl); ?>" required>
            <button type="submit">Procesar</button>
        </form>
    </div>

    <?php if (!empty($debugLogs)): ?>
        <!-- PANEL DE DEBUG VISUAL -->
        <details open class="debug-container">
            <summary>Depuración do proceso (Debug)</summary>
            <div class="debug-logs">
                <?php foreach ($debugLogs as $log): ?>
                    <div><?php echo htmlspecialchars($log); ?></div>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endif; ?>

    <?php if (!empty($message)): ?>
        <?php echo $message; ?>
    <?php endif; ?>

    <?php if (!empty($channels)): ?>
        <!-- SECCIÓN 2: Formato en Táboa HTML -->
        <h2>Lista en Táboa</h2>
        <table>
            <tr>
                <th colspan="2"><?php echo date('d/m/Y'); ?></th>
            </tr>
            <?php foreach ($channels as $channel): ?>
                <tr>
                    <td><?php echo htmlspecialchars($channel['title']); ?></td>
                    <td>
                        <a href="<?php echo htmlspecialchars($channel['url']); ?>">
                            <?php echo htmlspecialchars($channel['url']); ?>
                        </a>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

</body>
</html>