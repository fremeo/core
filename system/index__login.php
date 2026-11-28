<?php
// Bestehende SEO-Links koennen den Logout noch ueber D[ACTION] ausloesen.
switch($R['ACTION'] ?? (($D['ACTION'] ?? null) === 'logout' ? 'logout' : null))
{
	case 'login':#1. User Login

		if(($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($R['UserName']) && isset($R['Password'])) {

			$f['USER']['W'][0]['Active'] = 1;
			$f['USER']['W'][0]['Name'] = $R['UserName'];
			$f['USER']['W'][1]['Mail'] = $R['UserName'];
			$C['fremeo/core']['CData']->get_object($d,$f);
			if( isset($d['USER']['D']) && password_verify($R['Password'], $d['USER']['D'][ array_key_first((array)($d['USER']['D']??[])) ]['Password']) ){
				#$_SESSION['UserId'] = 'admin2';
				$_SESSION['UserId'] = array_key_first($d['USER']['D']);
				
				$redirect = $_SESSION['ReturnAfterLogin'] ?? null;
				unset($_SESSION['ReturnAfterLogin']);
				if($redirect) {
					header("Location: ?{$redirect}");
					exit;
				}
				if($R['Return']['Page'] && $R['Return']['ModuleId']) {
					header("Location: ?R[Page]={$R['Return']['Page']}&R[ModuleId]={$R['Return']['ModuleId']}");
					exit;
				}
				else {
					header("Location: ./");
					exit;
				}
			}
		}
		break;
	case 'logout':
		session_destroy(); #Alle Session löschen beim ausloggen.
		header("Location: ./");
		exit;
		break;
	case 'password_forgotten':
		#1. ToDo: user nick und sicherheitscode prüfen
		#2. email mit zurück setzen Link versenden
		break;
	case 'password_reset':
		#3. Passwort zurück setzen auf vor generierte Passwort.
		break;
}