<?php
namespace fremeo\core;

use RuntimeException;

/**
 * Kooperative Sperre fuer einen Moduldatenbankzugriff.
 * Die Sperrdateien muessen dauerhaft am selben Ort bleiben.
 */
class ModuleAccessLock {
	private static array $requestLocks = [];
	private $gate;
	private $access;

	private function __construct() {}

	public static function shared(string $directory, string $module): self {
		$lock = self::tryShared($directory, $module);
		if ($lock === null) throw new RuntimeException('Modul wird gerade deaktiviert oder wiederhergestellt.');
		return $lock;
	}

	public static function tryShared(string $directory, string $module): ?self {
		$lock = self::open($directory, $module);
		try {
			if (!$lock->tryAcquireShared($lock->gate) || !$lock->tryAcquireShared($lock->access)) {
				$lock->release();
				return null;
			}
			flock($lock->gate, LOCK_UN);
			fclose($lock->gate);
			$lock->gate = null;
			return $lock;
		} catch (\Throwable $e) {
			$lock->release();
			throw $e;
		}
	}

	public static function exclusive(string $directory, string $module, float $timeout = 60.0): self {
		if ($timeout < 0) throw new RuntimeException('Ungueltige Wartezeit fuer Modulsperre.');
		$lock = self::open($directory, $module);
		$deadline = hrtime(true) + (int)($timeout * 1000000000);
		try {
			$lock->acquireUntil($lock->gate, $deadline);
			$lock->acquireUntil($lock->access, $deadline);
			return $lock;
		} catch (\Throwable $e) {
			$lock->release();
			throw $e;
		}
	}

	/** @return array<string, self> */
	public static function exclusiveMany(string $directory, array $modules, float $timeout = 60.0): array {
		if ($timeout < 0) throw new RuntimeException('Ungueltige Wartezeit fuer Modulsperre.');
		$modules = array_values(array_unique($modules));
		sort($modules, SORT_STRING);
		$deadline = hrtime(true) + (int)($timeout * 1000000000);
		$locks = [];
		try {
			foreach ($modules as $module) {
				$remaining = max(0, ($deadline - hrtime(true)) / 1000000000);
				$locks[$module] = self::exclusive($directory, $module, $remaining);
			}
			return $locks;
		} catch (\Throwable $e) {
			foreach ($locks as $lock) $lock->release();
			throw $e;
		}
	}

	private static function open(string $directory, string $module): self {
		if (!preg_match('#\A[a-z0-9_.-]+/[a-z0-9_.-]+\z#i', $module)) {
			throw new RuntimeException('Ungueltige Modulkennung fuer Modulsperre.');
		}
		if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
			throw new RuntimeException('Verzeichnis fuer Modulsperren konnte nicht erstellt werden.');
		}
		$lock = new self();
		$base = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', '~', $module);
		$lock->gate = @fopen($base . '.gate', 'c+b');
		if ($lock->gate === false) throw new RuntimeException('Modulsperre konnte nicht geoeffnet werden.');
		$lock->access = @fopen($base . '.access', 'c+b');
		if ($lock->access === false) {
			fclose($lock->gate);
			$lock->gate = null;
			throw new RuntimeException('Modulzugriffssperre konnte nicht geoeffnet werden.');
		}
		return $lock;
	}

	private function tryAcquireShared($handle): bool {
		$wouldBlock = 0;
		if (flock($handle, LOCK_SH | LOCK_NB, $wouldBlock)) return true;
		if ($wouldBlock) return false;
		throw new RuntimeException('Modulsperre konnte nicht gesetzt werden.');
	}

	private function acquireUntil($handle, int $deadline): void {
		do {
			$wouldBlock = 0;
			if (flock($handle, LOCK_EX | LOCK_NB, $wouldBlock)) return;
			if (!$wouldBlock) throw new RuntimeException('Modulsperre konnte nicht gesetzt werden.');
			if (hrtime(true) >= $deadline) break;
			usleep(10000);
		} while (true);
		throw new RuntimeException('Zeitlimit beim Warten auf laufende Modulzugriffe erreicht.');
	}

	public function holdUntilRequestEnd(): void {
		if (!is_resource($this->access) || is_resource($this->gate)) {
			throw new RuntimeException('Nur eine aktive gemeinsame Modulsperre kann bis zum Requestende gehalten werden.');
		}
		// Die Ressource darf nicht mit dem Objekt vor anderen Destruktoren freigegeben werden.
		self::$requestLocks[] = $this->access;
		$this->access = null;
	}

	public function release(): void {
		if (is_resource($this->access)) {
			flock($this->access, LOCK_UN);
			fclose($this->access);
			$this->access = null;
		}
		if (is_resource($this->gate)) {
			flock($this->gate, LOCK_UN);
			fclose($this->gate);
			$this->gate = null;
		}
	}

	public function __destruct() {
		$this->release();
	}
}
