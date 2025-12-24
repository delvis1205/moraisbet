<?php
include '../services/database.php';
include '../services/crud.php';
include_once '../services/checa_login_adm.php';
include_once "../services/CSRF_Protect.php";
$csrf = new CSRF_Protect();
checa_login_adm();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logMessage("update_percentages.php: Recebendo dados via POST.");

    try {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        logMessage("Dados recebidos: " . print_r($data, true));

        if (isset($data['user_id'], $data['active_percentage'], $data['lvl1_percentage'], $data['lvl2_percentage'], $data['lvl3_percentage'])) {
            $user_id = intval($data['user_id']);
            $active_percentage = intval($data['active_percentage']);
            $lvl1_percentage = floatval($data['lvl1_percentage']);
            $lvl2_percentage = floatval($data['lvl2_percentage']);
            $lvl3_percentage = floatval($data['lvl3_percentage']);

            $checkColumns = "SHOW COLUMNS FROM usuarios LIKE 'active_percentage'";
            $result = mysqli_query($mysqli, $checkColumns);

            if (mysqli_num_rows($result) == 0) {
                $alterTable = "ALTER TABLE usuarios 
                              ADD COLUMN active_percentage TINYINT(3) NULL DEFAULT '0',
                              ADD COLUMN lvl1_percentage INT(10) NULL DEFAULT '0',
                              ADD COLUMN lvl2_percentage INT(10) NULL DEFAULT '0',
                              ADD COLUMN lvl3_percentage INT(10) NULL DEFAULT '0'";

                if (!mysqli_query($mysqli, $alterTable)) {
                    throw new Exception('Erro ao adicionar colunas na tabela: ' . mysqli_error($mysqli));
                }
            }

            $query = "UPDATE usuarios SET 
                      active_percentage = ?, 
                      lvl1_percentage = ?, 
                      lvl2_percentage = ?, 
                      lvl3_percentage = ? 
                      WHERE id = ?";

            $stmt = mysqli_prepare($mysqli, $query);
            mysqli_stmt_bind_param($stmt, "idddi", $active_percentage, $lvl1_percentage, $lvl2_percentage, $lvl3_percentage, $user_id);

            if (mysqli_stmt_execute($stmt)) {
                logMessage("update_percentages.php: Porcentagens atualizadas com sucesso para o usuário $user_id.");
                echo json_encode(['success' => true, 'message' => 'Porcentagens atualizadas com sucesso!']);
            } else {
                throw new Exception('Erro ao atualizar porcentagens: ' . mysqli_error($mysqli));
            }

            mysqli_stmt_close($stmt);
        } else {
            logMessage("update_percentages.php: Dados inválidos fornecidos.");
            throw new Exception('Dados incompletos recebidos');
        }
    } catch (Exception $e) {
        logMessage("update_percentages.php: Erro: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    logMessage("update_percentages.php: Método inválido de requisição.");
    echo json_encode(['success' => false, 'message' => 'Método inválido de requisição.']);
}

mysqli_close($mysqli);
