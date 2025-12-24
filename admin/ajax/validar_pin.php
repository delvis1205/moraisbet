<?php
session_start();
include_once '../services/database.php'; // Certifique-se de que o caminho esteja correto
include_once '../services/checa_login_adm.php';

checa_login_adm();

// Usamos sempre o admin com ID 1
$admin_id = 1;

if (!isset($_POST['pin']) || empty($_POST['pin'])) {
    echo json_encode(['success' => false, 'message' => 'PIN não informado']);
    exit;
}

$pin = $_POST['pin'];

// Consulta para buscar o PIN armazenado na tabela admin_users (coluna "2fa") para o admin ID 1
$query = "SELECT `2fa` FROM admin_users WHERE id = " . (int)$admin_id . " LIMIT 1";
$result = mysqli_query($mysqli, $query);

if (!$result || mysqli_num_rows($result) === 0) {
    echo json_encode(['success' => false, 'message' => 'Admin não encontrado']);
    exit;
}

$data = mysqli_fetch_assoc($result);
$stored_pin = $data['2fa'];

// Verificar se o PIN é válido (suporta tanto hash quanto texto plano)
$is_valid = false;

// Primeiro tenta verificar se é um hash (PHP password_hash)
if (password_get_info($stored_pin)['algo']) {
    // É um hash, usar password_verify
    $is_valid = password_verify($pin, $stored_pin);
} else {
    // É texto plano, comparar diretamente
    $is_valid = ($pin === $stored_pin);
}

if ($is_valid) {
    echo json_encode(['success' => true, 'message' => 'PIN válido']);
} else {
    echo json_encode(['success' => false, 'message' => 'PIN incorreto']);
}
?>
