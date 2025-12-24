<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include_once __DIR__ . '/../admin/services/database.php';
include_once __DIR__ . '/../admin/services/funcao.php';

$logFile = __DIR__ . '/webhook.log';

function log_event($msg) {
    global $logFile;
    file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

// ✅ Log inicial do raw input
$input = file_get_contents('php://input');
log_event("RAW RECEIVED: " . $input);

$reqData = json_decode($input, true);
if (!$reqData) {
    log_event("JSON MALFORMADO: " . json_last_error_msg());
    header("HTTP/1.1 400 Bad Request");
    echo json_encode(['status' => 0, 'msg' => 'Invalid JSON']);
    exit;
}

// ✅ Log do JSON decodificado
log_event("JSON DECODED: " . json_encode($reqData));

// 🔐 Validação de credenciais
$agent_code  = $reqData['agent_code'] ?? '';
$agent_token = $reqData['agent_token'] ?? $reqData['agent_secret'] ?? '';

if (!$agent_code || !$agent_token) {
    log_event("FALHA: Credenciais ausentes.");
    http_response_code(401);
    echo json_encode(['status' => 0, 'msg' => 'INVALID POST']);
    exit;
}

global $mysqli;
$authQry = "SELECT id FROM igamewin WHERE id = 1 AND agent_code = ? AND agent_token = ?";
$stmtAuth = $mysqli->prepare($authQry);
if (!$stmtAuth) {
    log_event("ERRO SQL prepare (auth): " . $mysqli->error);
    http_response_code(500);
    echo json_encode(['status' => 0, 'msg' => 'INTERNAL ERROR']);
    exit;
}

$stmtAuth->bind_param("ss", $agent_code, $agent_token);
$stmtAuth->execute();
$stmtAuth->store_result();

if ($stmtAuth->num_rows === 0) {
    log_event("FALHA: Autenticação inválida para agent_code=$agent_code");
    http_response_code(401);
    echo json_encode(['status' => 0, 'msg' => 'INVALID POST']);
    exit;
}
$stmtAuth->close();

log_event("AUTENTICAÇÃO OK: agent_code=$agent_code");

// ▶️ Processamento por método
if (isset($reqData['method'])) {
    $method = $reqData['method'];
    log_event("PROCESSANDO MÉTODO: $method");

    if ($method === "user_balance") {
        $response = callbackUserBalance($reqData);
        log_event("RESPOSTA USER_BALANCE: " . $response);
        echo $response;
    } elseif ($method === "transaction") {
        $response = callbackTransaction($reqData);
        log_event("RESPOSTA TRANSACTION: " . $response);
        echo $response;
    } else {
        log_event("MÉTODO NÃO SUPORTADO: $method");
        $response = json_encode(['status' => 0, 'msg' => 'Method not supported']);
        log_event("RESPOSTA: " . $response);
        echo $response;
    }
} else {
    log_event("FALHA: method não especificado.");
    $response = json_encode(['status' => 0, 'msg' => 'Method not specified']);
    log_event("RESPOSTA: " . $response);
    echo $response;
}

function callbackUserBalance($request) {
    global $mysqli;

    log_event("INICIANDO callbackUserBalance");

    $user_code = isset($request['user_code']) ? $request['user_code'] : '';
    log_event("USER_CODE: $user_code");

    $qry = "SELECT saldo FROM usuarios WHERE mobile = ?";
    $stmt = $mysqli->prepare($qry);
    if (!$stmt) {
        $error = $mysqli->error;
        log_event("ERRO SQL prepare: $error");
        return json_encode(['status' => 0, 'msg' => 'ERROR_PREPARING_QUERY', 'sql_error' => $error]);
    }

    $stmt->bind_param("s", $user_code);
    if ($stmt->execute()) {
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $saldo = $row['saldo'];
            log_event("SALDO ENCONTRADO: $saldo");
            $response = ['status' => 1, 'user_balance' => floatval($saldo)];
        } else {
            log_event("USUÁRIO NÃO ENCONTRADO: $user_code");
            $response = ['status' => 0, 'msg' => 'INVALID_USER', 'user_code' => $user_code];
        }
        $stmt->close();
    } else {
        $sqlError = $stmt->error;
        log_event("ERRO NA EXECUÇÃO DO SELECT: $sqlError");
        $response = ['status' => 0, 'msg' => 'ERROR_QUERY', 'error' => $sqlError];
    }

    return json_encode($response);
}

function callbackTransaction($request) {
    global $mysqli;

    log_event("INICIANDO callbackTransaction");

    $user_code     = $request['user_code'] ?? '';
    $game_type     = $request['game_type'] ?? '';
    $slotData      = $request['slot'] ?? [];
    $provider_code = $slotData['provider_code'] ?? '';
    $game_code     = $slotData['game_code'] ?? '';
    $bet_money     = $slotData['bet_money'] ?? 0;
    $win_money     = $slotData['win_money'] ?? 0;
    $txn_id        = $slotData['txn_id'] ?? '';
    $txn_type      = $slotData['txn_type'] ?? '';

    log_event("user_code=$user_code | bet=$bet_money | win=$win_money | txn_id=$txn_id");

    // 1. Buscar usuário
    $qry = "SELECT id, saldo FROM usuarios WHERE mobile = ?";
    $stmt = $mysqli->prepare($qry);
    if (!$stmt) {
        log_event("ERRO SQL prepare (user lookup): " . $mysqli->error);
        return json_encode(['status' => 0, 'msg' => 'ERROR_PREPARING_QUERY']);
    }
    $stmt->bind_param("s", $user_code);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows == 0) {
        log_event("USUÁRIO INVÁLIDO: $user_code");
        return json_encode(['status' => 0, 'msg' => 'INVALID_USER', 'user_code' => $user_code]);
    }

    $row = $result->fetch_assoc();
    $id_user = $row['id'];
    $current_balance = $row['saldo'];
    $stmt->close();

    log_event("ID_USER: $id_user | SALDO ATUAL: $current_balance");

    $new_balance = $current_balance - $bet_money + $win_money;
    log_event("NOVO SALDO CALCULADO: $new_balance");

    // 2. Inserir histórico de jogo
    $sqlInsert = "INSERT INTO historico_play (id_user, nome_game, bet_money, win_money, txn_id, created_at, status_play) 
                  VALUES (?, ?, ?, ?, ?, NOW(), ?)";
    $stmtInsert = $mysqli->prepare($sqlInsert);
    if (!$stmtInsert) {
        log_event("ERRO SQL prepare (insert historico): " . $mysqli->error);
        return json_encode(['status' => 0, 'msg' => 'ERROR_PREPARING_INSERT']);
    }
    $status_play = 1;
    $stmtInsert->bind_param("isddsi", $id_user, $game_code, $bet_money, $win_money, $txn_id, $status_play);
    $stmtInsert->execute();
    $stmtInsert->close();
    log_event("HISTÓRICO INSERIDO");

    // 3. Atualizar saldo
    $update_query = "UPDATE usuarios SET saldo = ? WHERE id = ?";
    $stmtUpdate = $mysqli->prepare($update_query);
    if (!$stmtUpdate) {
        log_event("ERRO SQL prepare (update saldo): " . $mysqli->error);
        return json_encode(['status' => 0, 'msg' => 'ERROR_PREPARING_UPDATE']);
    }
    $stmtUpdate->bind_param("di", $new_balance, $id_user);
    if ($stmtUpdate->execute()) {
        $response = ['status' => 1, 'user_balance' => floatval($new_balance)];
        log_event("SALDO ATUALIZADO COM SUCESSO");
    } else {
        log_event("ERRO AO ATUALIZAR SALDO: " . $stmtUpdate->error);
        $response = ['status' => 0, 'msg' => 'FAILED_TO_UPDATE_BALANCE'];
    }
    $stmtUpdate->close();

    return json_encode($response);
}

?>
