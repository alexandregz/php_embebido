<?php
// Cargar o JSON (cambia 'datos.json' polo teu arquivo local ou URL)
$jsonString = file_get_contents('hashes.json');
$data = json_decode($jsonString, true);

// Converter a data do JSON ("2026-10-11T13:00:03Z") ao formato DD/MM/YYYY ("11/10/2026")
$fechaOriginal = $data['generated'] ?? date('c');
$fechaFormateada = date('d/m/Y', strtotime($fechaOriginal));

// Extraer a lista de enlaces
$hashes = $data['hashes'] ?? [];
?>
<!DOCTYPE html>
<html lang="gl">
<head>
  <meta charset="utf-8">
  <title>Links por data</title>
  <style>
    table { border-collapse: collapse; width: 100%; }
    th { background: #eee; text-align: left; padding: 6px; font-size: 1.05em; }
    td { padding: 6px; border-top: 1px solid #ccc; }
    .status { margin-bottom: 15px; font-weight: bold; }
  </style>
</head>
<body>
  <div class="status">⚠️ Modo de acceso libre activado (SKIP_AUTH).</div>

  <table>
    <tr>
      <th colspan="2"><?= htmlspecialchars($fechaFormateada) ?></th>
    </tr>
    <?php foreach ($hashes as $item): ?>
      <?php 
        $title = $item['title'] ?? '';
        $hash = $item['hash'] ?? '';
        $acestreamUrl = "acestream://" . $hash;
      ?>
      <tr>
        <td><?= htmlspecialchars($title) ?></td>
        <td>
          <a href="<?= htmlspecialchars($acestreamUrl) ?>">
            <?= htmlspecialchars($acestreamUrl) ?>
          </a>
        </td>
      </tr>
    <?php endforeach; ?>
  </table>
</body>
</html>
