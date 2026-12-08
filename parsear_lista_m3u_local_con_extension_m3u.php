#!/usr/bin/env php
<?php

function parseM3U($content) {
    $lines = explode("\n", $content);
    $groupedChannels = [];
    $currentTitle = '';
    $currentGroup = '';

    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line)) {
            continue;
        }

        if (strpos($line, '#EXTINF:') === 0) {
            // 1. Tentar detectar unha data no EXTINF (ex. DD/MM/YYYY)
            if (preg_match('/\b\d{1,2}\/\d{1,2}\/\d{4}\b/', $line, $matches)) {
                $currentGroup = $matches[0];
            } 
            // 2. Se non hai data, buscar o campo group-title="..."
            elseif (preg_match('/group-title="([^"]+)"/', $line, $groupMatches)) {
                $currentGroup = $groupMatches[1];
            } 
            // 3. Valor por defecto se non hai data nin grupo
            else {
                $currentGroup = date('j/n/Y');
            }

            // Extraer o nome da canle (despois da coma)
            $commaPos = strrpos($line, ',');
            if ($commaPos !== false) {
                $currentTitle = trim(substr($line, $commaPos + 1));
            }
        } elseif (strpos($line, '#') !== 0) {
            $groupKey = $currentGroup ?: date('j/n/Y');
            $groupedChannels[$groupKey][] = [
                'title' => $currentTitle ?: $line,
                'url'   => $line
            ];
            $currentTitle = '';
        }
    }

    return $groupedChannels;
}

// Ler dende o argumento CLI ou dende STDIN (pipe)
$m3uContent = '';

if (isset($argv[1]) && file_exists($argv[1])) {
    $m3uContent = file_get_contents($argv[1]);
} else {
    $m3uContent = stream_get_contents(STDIN);
}

$buscar_sport = false;
if(isset($argv[2])) $buscar_sport = true;

if (empty(trim($m3uContent))) {
    fwrite(STDERR, "Erro: Debes indicar un ficheiro .m3u válido ou enviar datos por pipe.\n");
    fwrite(STDERR, "Uso: php " . basename(__FILE__) . " lista.m3u [buscar_sport=true]\n");
    fwrite(STDERR, "Ou:  cat lista.m3u | php " . basename(__FILE__) . " > táboa.html\n");
    exit(1);
}

$groupedChannels = parseM3U($m3uContent);

// Xerar a táboa HTML
echo "<table>\n";

foreach ($groupedChannels as $groupHeader => $channels) {
    $safeHeader = htmlspecialchars($groupHeader, ENT_QUOTES, 'UTF-8');
    echo "  <tr>\n";
    echo "    <th colspan=\"2\">{$safeHeader}</th>\n";
    echo "  </tr>\n";

    foreach ($channels as $channel) {
        $title = htmlspecialchars($channel['title'], ENT_QUOTES, 'UTF-8');
        $url   = htmlspecialchars($channel['url'], ENT_QUOTES, 'UTF-8');

	// se pasamos buscar sport, ten que ter "(sport)" e filtramos so canles de deportes
	if ($buscar_sport && !str_contains($title, '(sport)')) {
    		continue;
	}

        echo "  <tr>\n";
        echo "    <td>{$title}</td>\n";
        echo "    <td>\n";
        echo "      <a href=\"{$url}\">\n";
        echo "        {$url}\n";
        echo "      </a>\n";
        echo "    </td>\n";
        echo "  </tr>\n";
    }
}

echo "</table>\n";
