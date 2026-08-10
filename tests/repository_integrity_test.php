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
check(($library['version'] ?? null) === '0.3.1', 'Bibliotheksversion muss 0.3.1 sein');

$modules = [
    'LCNLight' => ['prefix' => 'LCL', 'id' => '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}'],
    'LCNLightGroup' => ['prefix' => 'LCLG', 'id' => '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}'],
    'LCNCommand' => ['prefix' => 'LCLC', 'id' => '{2A715971-485C-48A6-B081-1F56F64F54EE}']
];

foreach ($modules as $folder => $expected) {
    $data = json_decode((string) file_get_contents($root . '/' . $folder . '/module.json'), true);
    check(is_array($data), $folder . '/module.json ungültig');
    check(($data['id'] ?? null) === $expected['id'], $folder . ': GUID verändert');
    check(($data['prefix'] ?? null) === $expected['prefix'], $folder . ': Prefix verändert');
}

$light = (string) file_get_contents($root . '/LCNLight/module.php');
check(str_contains($light, 'SetVisualizationType(0)'), 'LCNLight muss native Symcon-Visualisierung verwenden');
check(!str_contains($light, 'SetVisualizationType(1)'), 'LCNLight darf keine eigene HTML-Kachel mehr aktivieren');
check(!preg_match('/(?<![A-Za-z0-9_])LCN_SetIntensity\s*\(/', preg_replace('/\/\/.*$/m', '', $light)), 'LCNLight darf LCN_SetIntensity nicht verwenden');
check(!str_contains($light, 'RequestAction($intensityVariable'), 'LCNLight darf nicht über die native INTENSITY-Aktion dimmen');
check(str_contains($light, "LCN_SendCommand(\$sendModule, \$function, \$data)"), 'Direkter PCK-Dimmpfad fehlt');
check(str_contains($light, "sprintf('DI%03d000'"), 'PCK 0..100% ohne Modul-Rampenparameter fehlt');
check(str_contains($light, "LCN_SendCommand(\$sendModule, 'SM', 'A' . \$output)"), 'Manuelle SMA-Ausgangsabfrage fehlt');
check(!str_contains($light, 'LCN_RequestStatus('), 'Breite LCN_RequestStatus-Abfrage darf im Lichtmodul nicht verwendet werden');
check(!str_contains($light, 'RegisterTimer('), 'LCNLight darf keine Timer für Befehlsnachführung verwenden');
check(str_contains($light, "MaintainVariable('DimmerVisible'"), 'Native Dimmen-Einblendung fehlt');
check(str_contains($light, 'IPS_SetHidden'), 'Native Helligkeitsvariable muss ein-/ausblendbar sein');
check(str_contains($light, 'ResolveStatusVariable'), 'Native STATUS-Rückmeldung muss ausgewertet werden');
check(str_contains($light, '$on = $statusKnown ? $statusOn : ($level > 0);'), 'STATUS muss für EIN/AUS Vorrang vor INTENSITY haben');

$group = (string) file_get_contents($root . '/LCNLightGroup/module.php');
check(!str_contains($group, 'LCN_SetIntensity'), 'Lichtgruppe darf keine 100%-/Helligkeitsbefehle senden');
check(str_contains($group, 'COMMAND_DELAY_US = 50000'), '50-ms-Gruppenentzerrung fehlt');

if ($errors !== []) {
    foreach ($errors as $error) {
        fwrite(STDERR, "FAIL: {$error}\n");
    }
    exit(1);
}

echo "Repository integrity tests OK\n";
