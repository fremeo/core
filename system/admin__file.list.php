<?php

// Nur Module mit eigener Datenbank und File-Dienst (keine Bibliotheken, type "library"). Das Zielmodul kommt nie als Pfad in den Dateinamen,
// sondern über seinen File-Dienst, der nur in den eigenen Ordner schreibt und ausführbare Endungen ablehnt.
$modId = $R['activeModuleId'] ?? null;
$valid = $modId && isset($C[$modId]['CData'], $C[$modId]['File']);
$_SESSION['FileListUploadToken'] ??= bin2hex(random_bytes(32));
$R['FileListUploadToken'] = $_SESSION['FileListUploadToken'];
$queue = ($R['UploadQueue'] ?? '') === '1';
$uploadOnly = $queue && ($R['UploadOnly'] ?? '') === '1';
if ($queue && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($R['UploadToken'] ?? null)
	|| !hash_equals($_SESSION['FileListUploadToken'], $R['UploadToken']))) {
	http_response_code(403);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['error' => 'Upload nicht autorisiert oder Serverlimit ueberschritten.'], JSON_THROW_ON_ERROR);
	exit;
}
if ($queue && (($R['ACTION'] ?? null) !== 'upload' || !$valid)) {
	http_response_code(400);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['error' => 'Ungueltige Upload-Aktion oder ungueltiges Modul.'], JSON_THROW_ON_ERROR);
	exit;
}

if($valid && ($D['ACTION']??null) == 'save') {
	$C[$modId]['CData']->set_object($D);
}

// Zu löschende Dateien je Modul: R[delete][<ModulId>][] = Datei-ID. Die Datei und ihr Datenbankeintrag werden über den File-Dienst des Moduls entfernt.
if(($D['ACTION']??null) == 'save') {
	foreach((array)($R['delete'] ?? []) AS $kMOD => $ids) {
		if(!isset($C[$kMOD]['File'])) continue;

		$ids = array_filter((array)$ids, fn($id) => is_string($id) && preg_match('/^[A-Za-z0-9_-]+$/', $id));
		if($ids) $C[$kMOD]['File']->delete(array_values($ids));
	}
}

if (($R['ACTION'] ?? $D['ACTION'] ?? null) === 'upload') {
	$files = $_FILES['file'] ?? null;
	if (isset($_FILES['SD']) && isset($C['Security']) && $C['Security']->SecurityActive) {
		$upload = [];
		foreach (['name', 'tmp_name', 'error', 'size', 'type'] as $key) {
			$resolved = $C['Security']->resolveSecureData($_FILES['SD'][$key] ?? []);
			if (isset($resolved['file'])) $upload[$key] = $resolved['file'];
		}
		if ($upload) $files = $upload;
	}
	$count = count((array)($files['name'] ?? []));
	if ($queue && $count !== ($uploadOnly ? 1 : 0)) {
		http_response_code(400);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Ungueltige Anzahl hochgeladener Dateien.'], JSON_THROW_ON_ERROR);
		exit;
	}
	$saved = $valid && isset($files['name'], $files['tmp_name'])
		? $C[$modId]['File']->add($files, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif']) : [];
	if ($queue) {
		$received = count($saved);
		if (!$valid || $received !== ($uploadOnly ? 1 : 0)) http_response_code(400);
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: private, no-store');
		$result = ['saved' => $valid && $received === ($uploadOnly ? 1 : 0), 'received' => $received];
		if (!$result['saved']) $result['error'] = 'Datei konnte nicht gespeichert werden. Dateityp und Serverlimits pruefen.';
		echo json_encode($result, JSON_THROW_ON_ERROR);
		exit;
	}
}

// $D enthält nur die Datenbankstruktur (je Modul MODULE.D.<Id>.FILE), die Liste der anzuzeigenden Module geht über $R an das Template ($D.R.FileModules).
$f['FILE'] = [];
$R['FileModules'] = [];
foreach((array)($D['MODULE']['D'] ?? []) AS $kMOD => $MOD) {
	if(($MOD['Type'] ?? 'module') === 'library' || !isset($C[$kMOD]['CData'], $C[$kMOD]['File'])) continue;

	$C[$kMOD]['CData']->get_object($D['MODULE']['D'][$kMOD], $f);
	$R['FileModules'][] = $kMOD;
}