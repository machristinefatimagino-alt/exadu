<?php
$names = ['USERSESSID','ADMINSESSID','PHPSESSID'];
foreach ($names as $n) {
	session_name($n);
	session_start();
	$_SESSION = [];
	if (ini_get('session.use_cookies')) {
		$params = session_get_cookie_params();
		setcookie(session_name(), '', time() - 42000,
			$params['path'], $params['domain'], $params['secure'], $params['httponly']
		);
	}
	session_destroy();
}

session_name('USERSESSID');
session_start();
$_SESSION['logout_success'] = true;

header('Location: index.php');
exit();
