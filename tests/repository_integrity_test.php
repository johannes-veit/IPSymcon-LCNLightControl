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
check(($library['version'] ?? null) === '0.6.6', 'Bibliotheksversion muss 0.6.6 sein');

$modules = [
    'LCNLight' => ['prefix' => 'LCL', 'id' => '{331B7F25-09CF-4611-9300-EADA0BB9AFF3}'],
    'LCNLightGroup' => ['prefix' => 'LCLG', 'id' => '{496D7C2B-32AD-42B8-B1BF-51CD220F8665}'],
    'LCNCommand' => ['prefix' => 'LCLC', 'id' => '{2A715971-485C-48A6-B081-1F56F64F54EE}'],
    'LCNSyncLight' => ['prefix' => 'LCS', 'id' => '{2B4EE716-9D8F-40E2-A821-BB8809F9F9E8}']
];

// Symcon scans each top-level directory unless it is an SDK exception.
// Fail the release if any auxiliary directory could be treated as a module.
$ignored = ['libs', 'docs', 'imgs', 'tests', 'actions'];
foreach (scandir($root) as $folder) {
    $path = $root . '/' . $folder;
    if (!is_dir($path) || str_starts_with($folder, '.') || in_array($folder, $ignored, true)) {
        continue;
    }
    check(array_key_exists($folder, $modules), 'Unerwarteter Modulordner: ' . $folder);
    check(is_file($path . '/module.json'), $folder . ': module.json fehlt (Symcon Module Control)');
    check(is_file($path . '/module.php'), $folder . ': module.php fehlt');
}
check(!is_dir($root . '/setup'), 'Einrichtungsskript darf keinen eigenen Modulordner setup erzeugen');
check(is_file($root . '/docs/EG_Garderobe_Einrichtung.php'), 'Einrichtungsskript im erlaubten docs-Ordner fehlt');

foreach ($modules as $folder => $expected) {
    $data = json_decode((string) file_get_contents($root . '/' . $folder . '/module.json'), true);
    check(is_array($data), $folder . '/module.json ungültig');
    check(($data['id'] ?? null) === $expected['id'], $folder . ': GUID verändert');
    check(($data['prefix'] ?? null) === $expected['prefix'], $folder . ': Prefix verändert');
}

$light = (string) file_get_contents($root . '/LCNLight/module.php');
$form = (string) file_get_contents($root . '/LCNLight/form.json');
check(str_contains($light, 'SetVisualizationType(1)'), 'LCNLight muss HTML-SDK in Kachel und Vollbild verwenden');
check(!str_contains($light, 'SetVisualizationType(0)'), 'LCNLight darf die eigene Visualisierung nicht deaktivieren');
check(!preg_match('/(?<![A-Za-z0-9_])LCN_SetIntensity\s*\(/', preg_replace('/\/\/.*$/m', '', $light)), 'LCNLight darf LCN_SetIntensity nicht verwenden');
check(!str_contains($light, 'RequestAction($intensityVariable'), 'LCNLight darf nicht über native Intensity-RequestAction dimmen');
check(str_contains($light, "LCN_SendCommand(\$sendModule, \$function, \$data)"), 'Direkter PCK-Dimmpfad fehlt');
check(str_contains($light, "sprintf('DI%03d000'"), 'PCK 0..100% ohne Modul-Rampenparameter fehlt');
check(str_contains($light, 'LCN_RequestStatus($statusModule)'), 'Manuelle LCN_RequestStatus-Abfrage über tatsächliches Aktormodul fehlt');
check(str_contains($light, "RegisterTimer('ExternalStatusPoll'"), 'LCNLight muss zentralen Fallback-Timer für externe LCN-Statusabfragen registrieren');
check(str_contains($light, 'EXTERNAL_STATUS_POLL_MS = 3000'), 'Externe Statusabsicherung muss auf 3000 ms eingestellt sein');
check(str_contains($light, 'IsPollingMaster'), 'Polling muss genau einen dynamischen Master verwenden');
check(str_contains($light, 'array_keys($statusModules)'), 'Polling muss tatsächliche LCN-Status-/Aktormodule deduplizieren');
check(str_contains($light, 'IPS_GetInstanceListByModuleID(self::MODULE_ID)'), 'Polling-Master muss vorhandene LCNLight-Instanzen zentral ermitteln');
check(!str_contains($light, 'FindNativeLCNOutputInstance'), 'Automatische globale Rückmeldesuche darf nicht wieder eingeführt werden');
check(str_contains($light, 'ResolveNativeStatusVariable'), 'Native Status-Rückmeldung derselben Ausgangsinstanz muss automatisch gekoppelt werden');
check(str_contains($light, "case 'Status':\n                \$this->SetPowerFromVisualization"), 'Statusaktion muss stabil lokal gespiegelt werden');
check(str_contains($light, '$this->ApplyLocalDimmingState($visualLevel, $lcnLevel);'), 'Dimmer muss erfolgreichen visuellen Zielwert lokal spiegeln');
check(!str_contains(preg_replace('/\/\/.*$/m', '', $light), '$Data[1]'), 'LCNLight darf undokumentierte VM_UPDATE-Data-Felder nicht auswerten');
check(str_contains($light, 'GetValue($intensityID)'), 'VM_UPDATE muss den realen nativen Intensity-Wert direkt lesen');
check(str_contains($light, 'GetValue($statusID)'), 'VM_UPDATE muss den nativen Status desselben Ausgangs direkt lesen');
check(str_contains($light, 'RegisterMessage($statusVariable, self::MSG_VARIABLE_UPDATE)'), 'Native Status-Variable muss auf VM_UPDATE überwacht werden');
check(str_contains($light, "LastNativeIntensity"), 'LCNLight muss echte Rohwertänderungen unabhängig von VM_UPDATE-Data verfolgen');
check(str_contains($light, 'IsValidNativeIntensityVariable'), 'Manuelle Feedbackvariable muss streng validiert werden');
check(str_contains($form, "native Status-Variable derselben Ausgangsinstanz"), 'Formular muss kombinierte Status-/Intensity-Rückmeldung erklären');
check(!str_contains($form, 'Native LCN-Ausgangsinstanz für Rückmeldung'), 'Alte automatische/OutputInstance-Auswahl darf nicht mehr sichtbar sein');
check(str_contains($light, "RegisterPropertyInteger('LightType'"), 'Leuchtmittel-/Dimmart-Auswahl fehlt');
check(str_contains($light, 'LED_SPOT_MIN_OUTPUT = 30'), '30%-Mindestwert für 230-V-LED-Spots fehlt');
check(str_contains($light, 'MapVisualToLCNLevel'), 'Visu-zu-LCN-Dimmkennlinie fehlt');
check(str_contains($light, 'MapLCNToVisualLevel'), 'LCN-zu-Visu-Rückrechnung fehlt');
check(str_contains($form, '230 V LED-Spot direkt am LCN-Ausgang'), 'Formularoption für 230-V-LED-Spot fehlt');
check(str_contains($form, 'LED-Panel / Controller über LCN-AO1R'), 'Formularoption für AO1R fehlt');

// 0.6.1: optionaler Relaismodus; Sendemodul und Aktormodul dürfen verschieden sein.
check(str_contains($light, "RegisterPropertyInteger('ControlType', self::CONTROL_TYPE_OUTPUT)"), 'ControlType muss mit Ausgang als sicherem Standard registriert sein');
check(str_contains($light, "RegisterPropertyInteger('RelayFeedbackVariable', 0)"), 'Relais-Rückmeldeproperty fehlt');
check(str_contains($light, 'CONTROL_TYPE_RELAY'), 'Relais-Aktortyp fehlt');
check(str_contains($light, 'IsValidNativeRelayStatusVariable'), 'Relais-Rückmeldung muss technisch validiert werden');
check(str_contains($light, 'LCN_MODULE_MODULE_ID') && str_contains($light, 'GetRelayActorModuleID'), 'Relais-Rückmeldung muss ihr tatsächliches LCN-Aktormodul technisch validieren');
check(str_contains($light, 'RegisterMessage($relayVariable, self::MSG_VARIABLE_UPDATE)'), 'Relaisstatus muss VM_UPDATE überwachen');
check(str_contains($light, 'LastNativeRelayState'), 'Relaismodus braucht Schutz gegen unveränderte stale Rückmeldungen');
check(str_contains($form, 'LCN-Relais – SR6 / R6H / R2H, nur EIN/AUS'), 'Relaismodus muss im Formular auswählbar sein');
check(str_contains($form, 'RelayFeedbackVariable'), 'Relaisstatus-Auswahl fehlt im Formular');
check(str_contains($form, 'LCL_UpdateControlTypeForm($id, $ControlType);'), 'Dynamische Formularumschaltung für Aktortyp fehlt');

$html = (string) file_get_contents($root . '/LCNLight/module.html');
check($html !== '', 'LCNLight/module.html fehlt');
check(str_contains($html, 'id="full100"'), '100%-Button fehlt in der Lichtvisualisierung');
check(str_contains($html, "requestAction('Brightness', 100)"), '100%-Button muss exakt den vorhandenen Brightness-Aktionspfad mit 100 verwenden');
check(str_contains($html, 'main-row'), 'Gemeinsames Layout für Rundregler und 100%-Button fehlt');
check(str_contains($html, 'dial-svg'), 'Runder Dimmregler fehlt');
check(str_contains($html, 'class="power"'), 'Mittiger EIN/AUS-Button fehlt');
check(str_contains($light, "'USAGE_TYPE'   => 5"), 'Helligkeitsvariable darf native Licht-Sammeldarstellung nicht mehr erzwingen');
check(str_contains($light, 'GetVisualizationTile'), 'HTML-SDK GetVisualizationTile fehlt');
check(str_contains($light, 'PublishVisualizationState'), 'Laufzeit-Aktualisierung der HTML-Kachel fehlt');
check(!str_contains($light, "MaintainVariable('FullBrightness'"), '100%-Button darf keine zusätzliche Symcon-Variable verbrauchen');

$group = (string) file_get_contents($root . '/LCNLightGroup/module.php');
check(!str_contains($group, 'LCN_SetIntensity'), 'Lichtgruppe darf keine 100%-/Helligkeitsbefehle senden');
check(str_contains($group, 'COMMAND_DELAY_US = 100000'), '100-ms-Gruppenentzerrung fehlt');
check(str_contains($group, "RegisterAttributeBoolean('NextCommandOn', true)"), 'Feste Gruppen-Schaltfolge muss mit EIN starten');
check(str_contains($group, 'public function ToggleGroup()'), 'Einzelner Gruppen-Toggle fehlt');
check(str_contains($group, "'members' => \$members"), 'Gruppenkachel muss Mitgliederinformationen liefern');
$groupHtml = (string) file_get_contents($root . '/LCNLightGroup/module.html');
check(str_contains($groupHtml, 'class="power"'), 'Gruppenkachel braucht großen runden Powerbutton');
check(str_contains($groupHtml, "sendAction('ToggleGroup', true)"), 'Gruppen-Powerbutton muss ToggleGroup auslösen');
check(str_contains($groupHtml, 'id="members"'), 'Mitgliederliste fehlt in der Gruppenkachel');
check(str_contains($groupHtml, 'left: 50%'), 'Gruppen-Powerbutton muss wie Einzellicht horizontal mittig stehen');
check(str_contains($groupHtml, 'top: 51%'), 'Gruppen-Powerbutton muss wie Einzellicht vertikal gleich positioniert sein');
check(!str_contains($groupHtml, '100 %'), 'Lichtgruppe darf keinen 100%-Button enthalten');
check(str_contains($group, "'isPanic' => stripos(IPS_GetName(\$this->InstanceID), 'panik') !== false"), 'Panik-Erkennung über Instanzname fehlt');
check(str_contains($groupHtml, '.root.panic .power { background: #c45b63; }'), 'Gedämpft rote Panik-Buttonfarbe fehlt');
check(str_contains($groupHtml, "classList.toggle('panic', isPanic)"), 'Panik-Klasse muss zur Laufzeit aktualisiert werden');

check(!str_contains($groupHtml, 'overflow-y: auto'), 'Mitgliederliste darf kein internes vertikales Scrollfenster mehr haben');
check(str_contains($groupHtml, 'max-height: none'), 'Mitgliederliste muss ohne Höhenbegrenzung dargestellt werden');
check(str_contains($groupHtml, 'height: auto'), 'Gruppenkachel muss in der Höhe mit der Mitgliederliste wachsen können');
check(str_contains($html, "glow = dimmable ? (0.24 + 0.72 * (level / 100)) : 0.96;"), 'Nicht dimmbares EIN muss vollen 100%-Lichtkranz verwenden');

// 0.5.12: LCN Befehl bleibt zustandsloser Rundtaster, erhält aber eine
// optionale Statusliste und ein temporäres visuelles Sende-Feedback.
$command = (string) file_get_contents($root . '/LCNCommand/module.php');
$commandHtml = (string) file_get_contents($root . '/LCNCommand/module.html');
$commandForm = (string) file_get_contents($root . '/LCNCommand/form.json');
check($commandHtml !== '', 'LCNCommand module.html muss lesbar sein');
check(str_contains($commandHtml, 'background: #00c7b0'), 'LCNCommand muss den grünen Symcon-Rundbutton verwenden');
check(str_contains($commandHtml, 'width: 116px'), 'LCNCommand Rundbutton muss Desktop-Geometrie des Einzellichts verwenden');
check(str_contains($commandHtml, "requestAction('Trigger', true)"), 'LCNCommand muss bei jedem Druck Trigger senden');
check(!str_contains($commandHtml, 'class="halo"'), 'LCNCommand darf keinen Lichtkranz besitzen');
check(!str_contains($commandHtml, 'aria-pressed'), 'LCNCommand darf keinen persistenten EIN/AUS-Zustand darstellen');
check(str_contains($command, "RegisterPropertyString('Members', '[]')"), 'LCNCommand muss optionale Lichtliste konfigurieren können');
check(str_contains($command, "LCL_GetStatusVariableID"), 'LCNCommand muss Statusvariablen der ausgewählten Lichter beobachten');
check(str_contains($command, "'members' => \$this->GetMemberInfo()"), 'LCNCommand muss Mitgliederstatus an die Visualisierung liefern');
check(str_contains($commandHtml, 'id="members"'), 'LCNCommand Visualisierung muss Statusliste enthalten');
check(str_contains($commandHtml, "status.textContent = current === 1 ? 'AN' : (current === 0 ? 'AUS' : '?')"), 'LCNCommand Statusliste muss AN/AUS anzeigen');
check(str_contains($commandHtml, 'Befehl gesendet'), 'LCNCommand Sende-Feedback fehlt');
check(str_contains($commandHtml, '}, 3000);'), 'LCNCommand Sende-Feedback muss nach 3 Sekunden ausblenden');
check(str_contains($command, "RegisterAttributeInteger('FeedbackSerial', 0)"), 'LCNCommand Feedback-Seriennummer fehlt');
check(str_contains($command, 'IPS_GetInstanceListByModuleID(self::LIGHT_MODULE_ID)'), 'LCNCommand muss alle LCNLight-Instanzen automatisch ermitteln');
check(str_contains($commandForm, 'automatisch alle vorhandenen'), 'LCNCommand Formular muss automatische Statusliste erklären');

check(str_contains($group, "RegisterAttributeInteger('FeedbackSerial', 0)"), 'Lichtgruppe Feedback-Seriennummer fehlt');
check(str_contains($group, 'AdvanceFeedbackSerial'), 'Lichtgruppe muss Sende-Feedback nach Betätigung auslösen');
check(str_contains($groupHtml, 'Befehl gesendet'), 'Lichtgruppe Sende-Feedback fehlt');
check(str_contains($groupHtml, '}, 3000);'), 'Lichtgruppe Sende-Feedback muss nach 3 Sekunden ausblenden');

if ($errors !== []) {
    foreach ($errors as $error) {
        fwrite(STDERR, "FAIL: {$error}\n");
    }
    exit(1);
}

echo "Repository integrity tests OK\n";
