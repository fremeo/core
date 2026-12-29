<?php
unset($D['LOG']);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && in_array($R['ACTION'] ?? '', ['delete_all', 'delete_before'], true)) {
	$cutoff = null;
	if ($R['ACTION'] === 'delete_before') {
		$date = is_string($R['BeforeDate'] ?? null) ? $R['BeforeDate'] : '';
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
		if ($parsed && $parsed->format('Y-m-d') === $date) {
			$cutoff = $parsed->getTimestamp();
		} else {
			$R['LogDateInvalid'] = true;
		}
	}
	if ($R['ACTION'] === 'delete_all' || $cutoff !== null) {
		$filter = ['LOG' => []];
		$C['fremeo/core']['CData']->get_object($logs, $filter);
		$changes = [];
		foreach ($logs['LOG']['D'] ?? [] as $id => $entry) {
			if ($cutoff === null || (isset($entry['Timestamp']) && (int)$entry['Timestamp'] < $cutoff)) {
				$changes['LOG']['D'][$id] = '__DELETE__';
			}
		}
		if ($changes) $C['fremeo/core']['CData']->set_object($changes);
		header('Location: ?R[Page]=admin__log.list&R[ModuleId]=fremeo/core');
		exit;
	}
}
$F['LOG']['O'][0]['Timestamp'] = 'DESC';
