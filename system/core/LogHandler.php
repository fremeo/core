<?php
namespace fremeo\core;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\LogRecord;
use phploader\CData;

class LogHandler extends AbstractProcessingHandler {
	public function __construct(private CData $db, private string $lockPath) {
		parent::__construct();
	}

	protected function write(LogRecord $record): void {
		$lock = null;
		try {
			$lock = fopen($this->lockPath, 'c');
			if ($lock === false || !flock($lock, LOCK_EX)) {
				throw new \RuntimeException('Log-Sperre nicht verfuegbar');
			}
			$timestamp = microtime(true);
			do {
				$id = hash('crc32b', sprintf('%.6F', $timestamp));
				$filter = ['LOG' => ['W' => [['ID' => $id]]]];
				$existing = null;
				$this->db->get_object($existing, $filter);
				$timestamp += 0.000001;
			} while (isset($existing['LOG']['D'][$id]));
			$data = ['LOG' => ['D' => [$id => [
				'ModuleId' => $record->channel,
				'Level' => strtolower($record->level->getName()),
				'Message' => $record->message,
				'Timestamp' => $record->datetime->getTimestamp(),
			]]]];
			$this->db->set_object($data);
		} catch (\Throwable $e) {
			error_log('Logeintrag konnte nicht gespeichert werden: ' . $e->getMessage());
		} finally {
			if (is_resource($lock)) {
				flock($lock, LOCK_UN);
				fclose($lock);
			}
		}
	}
}
