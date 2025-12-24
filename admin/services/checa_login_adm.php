<?php
// Inclui as funções necessárias
require_once __DIR__ . '/funcao.php';

	function checa_login_adm(){
	//FUNÇÃO CHECA LOGIN
		if(!isset($_SESSION['token_adm_encrypted']) && !isset($_SESSION["crsf_token_adm"]) && !isset($_SESSION["anti_crsf_token_adm"])){
			header('Location: auth-login.php');
			exit();
		}
		// Checa se o admin está logado e busca dados
		if(isset($_SESSION['token_adm_encrypted']) && isset($_SESSION["crsf_token_adm"]) && isset($_SESSION["anti_crsf_token_adm"])){
			global $mysqli;
			$view_id_user_decrypted = CRIPT_AES('decrypt', $_SESSION["token_adm_encrypted"]);
			$query = "SELECT * FROM admin_users WHERE id = '$view_id_user_decrypted'";
			$result = mysqli_query($mysqli , $query) or die (mysqli_error($mysqli));
			if (mysqli_num_rows($result) > 0) {
				$row = mysqli_fetch_assoc($result);
				$_SESSION['data_adm'] = $row;
				// Checa 2FA
				if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
					if (basename($_SERVER['PHP_SELF']) !== 'index.php') {
						header('Location: /admin/');
						exit();
					}
				}
			} else {
				header('Location: auth-login.php');
				exit();
			}
		}
	}