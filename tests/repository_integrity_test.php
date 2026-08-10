<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$errors = [];

function check(bool $condition, string $message): void
{
    global $errors;
    if (!$condition) {
        $errors[] = $message;
    }
}

$library = json_decode((string) file_get_contents($root . '/library.json'), true);
check(is_array($library), 'library.json ist ungültig');
check(($library['compatibility']['version'] ?? null) === '9.0', 'compatibility.version muss String 9.0 sein');
check(($library['version'] ?? null) === '0.2.1', 'Bibliotheksversion muss 0.2.1 sein');

$modules = [
    'LCNLight' => ['prefix' => 'LCL', 'id' => '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}'],
    'LCNLightGroup' => ['prefix' => 'LCLG', 'id' => '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}'],
    'LCNCommand' => ['prefix' => 'LCLC', 'id' => '{2A715971-485C-48A6-B081-1F56F64F54EE}']
];

foreach ($modules as $folder => $expected) {
    $path = $root . '/' . $folder . '/module.json';
    $data = json_decode((string) file_get_contents($path), true);
    check(is_array($data), $folder . '/module.json ungültig');
    check(($data['id'] ?? null) === $expected['id'], $folder . ': GUID verändert');
    check(($data['prefix'] ?? null) === $expected['prefix'], $folder . ': Prefix verändert');
}

$all = '';
foreach (['LCNLight', 'LCNLightGroup', 'LCNCommand'] as $folder) {
    $all .= (string) file_get_contents($root . '/' . $folder . '/module.php');
}
check(!str_contains($all, 'INSTANCE_VISUALIZATION_TYPE_HTML'), 'Nicht portable Visualisierungs-Konstante wieder enthalten');
check(str_contains($all, 'SetVisualizationType(1)'), 'HTML-SDK Typ 1 fehlt');
check(!preg_match('/(?<!->)SetValue\s*\(/', $all), 'IPSModuleStrict darf eigene Variablen nicht per globalem SetValue schreiben');
check(!str_contains((string) file_get_contents($root . '/LCNLight/module.php'), 'RegisterTimer('), 'LCNLight darf für das 0.1.x-Update keine neuen Timer voraussetzen');
check(!str_contains((string) file_get_contents($root . '/LCNLightGroup/module.php'), 'RegisterTimer('), 'LCNLightGroup darf für das 0.1.x-Update keine neuen Timer voraussetzen');
check(!str_contains((string) file_get_contents($root . '/LCNLightGroup/module.php'), 'LCN_SetIntensity'), 'Lichtgruppe darf keine Helligkeits-/100%-Befehle senden');
check(!preg_match('/(?<![A-Za-z0-9_])LCN_SetIntensity\s*\(/', preg_replace('/\/\/.*$/m', '', (string) file_get_contents($root . '/LCNLight/module.php'))), 'LCNLight darf LCN_SetIntensity nicht mehr direkt aufrufen');
check(str_contains((string) file_get_contents($root . '/LCNLight/module.php'), 'RequestAction($intensityVariable, $level)'), 'LCNLight muss die native Intensity-Standardaktion nutzen');
$lightHtml = (string) file_get_contents($root . '/LCNLight/module.html');
check(!str_contains($lightHtml, 'lastToggleAt'), 'Lichtkachel darf schnelle echte Klicks nicht per Debounce verwerfen');
check(!str_contains($lightHtml, 'busy ='), 'Lichtkachel darf während Befehlen nicht künstlich gesperrt/ausgegraut werden');

if ($errors !== []) {
    foreach ($errors as $error) {
        fwrite(STDERR, "FAIL: {$error}\n");
    }
    exit(1);
}

echo "Repository integrity tests OK\n";
