<?php

include_once('../admin/services/database.php');
include_once('../admin/services/funcao.php');
include_once('../admin/services/crud.php');
global $mysqli;

// Função de log específica para CodexPay
function codexpayLog($message, $data = null) {
    $logFile = __DIR__ . '/../api/v1/log.log';
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[$timestamp] [CODEXPAY_WEBHOOK] $message";
    
    if ($data !== null) {
        $logMessage .= " | Data: " . json_encode($data);
    }
    
    $logMessage .= PHP_EOL;
    
    file_put_contents($logFile, $logMessage, FILE_APPEND | LOCK_EX);
}

codexpayLog("Webhook CodexPay iniciado", [
    'timestamp' => date('Y-m-d H:i:s'),
    'method' => $_SERVER['REQUEST_METHOD'],
    'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'N/A',
    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'N/A',
    'request_uri' => $_SERVER['REQUEST_URI'] ?? 'N/A',
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? 'N/A',
    'content_length' => $_SERVER['CONTENT_LENGTH'] ?? 'N/A',
    'memory_usage' => memory_get_usage(true)
]);

// Receber dados do webhook via POST
$raw = file_get_contents('php://input');
codexpayLog("Dados brutos do webhook recebidos", [
    'input_length' => strlen($raw),
    'input_preview' => substr($raw, 0, 500),
    'is_json' => json_decode($raw) !== null
]);

// Verificar se há dados
if (empty($raw)) {
    codexpayLog("ERRO: Nenhum dado recebido no webhook");
    http_response_code(400);
    echo json_encode(['error' => 'No data received']);
    exit;
}

// Decodificar JSON
$data = json_decode($raw, true);
$jsonError = json_last_error();

if ($jsonError !== JSON_ERROR_NONE) {
    codexpayLog("ERRO ao decodificar JSON do webhook", [
        'json_error' => $jsonError,
        'json_error_message' => json_last_error_msg(),
        'raw_input' => substr($raw, 0, 1000),
        'input_length' => strlen($raw)
    ]);
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

codexpayLog("JSON decodificado com sucesso", [
    'webhook_data' => $data,
    'data_keys' => array_keys($data),
    'data_count' => count($data)
]);

// Verificar campos obrigatórios conforme nova API da CodePay
$requiredFields = ['transaction_id', 'status', 'type'];
$missingFields = array_diff($requiredFields, array_keys($data));

if (!empty($missingFields)) {
    codexpayLog("DADOS INCOMPLETOS no webhook", [
        'received_fields' => array_keys($data),
        'missing_fields' => $missingFields,
        'required_fields' => $requiredFields,
        'webhook_data' => $data
    ]);
    http_response_code(400);
    echo json_encode(['error' => 'Missing required fields']);
    exit;
}

// Responder rapidamente ao webhook
http_response_code(200);
echo json_encode(['status' => 'received']);

// Finalizar resposta se possível
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

// Processar webhook em background
processarWebhook($data);
exit;

function processarWebhook(array $payload): void
{
    global $mysqli;

    $idTransaction = isset($payload['transaction_id']) ? PHP_SEGURO($payload['transaction_id']) : '';
    $statusTransaction = isset($payload['status']) ? strtolower(PHP_SEGURO($payload['status'])) : '';
    $valor = isset($payload['amount']) ? PHP_SEGURO($payload['amount']) : '';
    $type = isset($payload['type']) ? PHP_SEGURO($payload['type']) : '';

    if (empty($idTransaction)) {
        codexpayLog("ERRO: transaction_id ausente no webhook");
        return;
    }

    codexpayLog("Processando webhook", [
        'transaction_id' => $idTransaction,
        'status' => $statusTransaction,
        'type' => $type,
        'amount' => $valor,
        'payload_completo' => $payload
    ]);

    // Buscar transação no banco de dados - Para saques, buscar em solicitacao_saques
    if ($type === 'Withdrawal') {
        $sql = "SELECT * FROM solicitacao_saques WHERE transaction_id_gateway = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("s", $idTransaction);
        $stmt->execute();
        $result = $stmt->get_result();
        
        codexpayLog("Buscando saque no banco", [
            'transaction_id' => $idTransaction,
            'sql_query' => $sql,
            'affected_rows' => $result->num_rows
        ]);
        
        if ($result->num_rows === 0) {
            codexpayLog("SAQUE NÃO ENCONTRADO no banco", [
                'transaction_id' => $idTransaction,
                'type' => $type,
                'status' => $statusTransaction,
                'amount' => $valor
            ]);
            return;
        }
    } else {
        // Para depósitos, buscar em transacoes
        $sql = "SELECT * FROM transacoes WHERE transacao_id = ?";
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param("s", $idTransaction);
        $stmt->execute();
        $result = $stmt->get_result();
        
        codexpayLog("Buscando transação no banco", [
            'transaction_id' => $idTransaction,
            'sql_query' => $sql,
            'affected_rows' => $result->num_rows
        ]);
        
        if ($result->num_rows === 0) {
            codexpayLog("TRANSAÇÃO NÃO ENCONTRADA no banco", [
                'transaction_id' => $idTransaction,
                'type' => $type,
                'status' => $statusTransaction,
                'amount' => $valor
            ]);
            return;
        }
    }
    
    $transaction = $result->fetch_assoc();
    
    // Para saques, usar id_user; para depósitos, usar usuario
    if ($type === 'Withdrawal') {
        $user_id = $transaction['id_user'];
    } else {
        $user_id = $transaction['usuario'];
    }
    
    codexpayLog("Transação encontrada no banco", [
        'transaction_id' => $idTransaction,
        'user_id' => $user_id,
        'current_status' => $transaction['status'],
        'valor' => $transaction['valor'],
        'tipo' => $transaction['tipo'] ?? 'N/A',
        'data_hora' => $transaction['data_hora'] ?? 'N/A',
        'external_id' => $transaction['external_id'] ?? 'N/A',
        'transaction_data' => $transaction
    ]);

    switch ($statusTransaction) {
        case 'completed':
            codexpayLog("Processando transação COMPLETED", [
                'transaction_id' => $idTransaction,
                'type' => $type
            ]);
            
            if ($type === 'Deposit') {
                att_paymentpix($idTransaction);
            } elseif ($type === 'Withdrawal') {
                processarSaqueCompleto($idTransaction);
            }
            break;

        case 'pending':
        case 'processing':
            codexpayLog("Processando transação PENDING/PROCESSING", [
                'transaction_id' => $idTransaction,
                'type' => $type
            ]);
            
            // Para saques, atualizar na tabela solicitacao_saques
            if ($type === 'Withdrawal') {
                $stmt = $mysqli->prepare("UPDATE solicitacao_saques SET status = 0 WHERE transacao_id = ?");
                $stmt->bind_param("s", $idTransaction);
                if ($stmt->execute()) {
                    codexpayLog("Status do saque $idTransaction atualizado para 'pendente'");
                } else {
                    codexpayLog("Erro ao atualizar status do saque $idTransaction");
                }
                $stmt->close();
            } else {
                // Para depósitos, atualizar na tabela transacoes
                $stmt = $mysqli->prepare("UPDATE transacoes SET status='processamento' WHERE transacao_id=?");
                $stmt->bind_param("s", $idTransaction);
                if ($stmt->execute()) {
                    codexpayLog("Status $idTransaction atualizado para 'processamento'");
                } else {
                    codexpayLog("Erro ao atualizar status $idTransaction");
                }
                $stmt->close();
            }
            break;

        case 'failed':
        case 'cancelled':
            codexpayLog("Processando transação FAILED/CANCELLED", [
                'transaction_id' => $idTransaction,
                'type' => $type,
                'status' => $statusTransaction
            ]);
            
            // Para saques, atualizar na tabela solicitacao_saques
            if ($type === 'Withdrawal') {
                $stmt = $mysqli->prepare("UPDATE solicitacao_saques SET status = 2 WHERE transacao_id = ?");
                $stmt->bind_param("s", $idTransaction);
                if ($stmt->execute()) {
                    codexpayLog("Status do saque $idTransaction atualizado para 'cancelado'");
                } else {
                    codexpayLog("Erro ao atualizar status do saque $idTransaction para cancelado");
                }
                $stmt->close();
            } else {
                // Para depósitos, atualizar na tabela transacoes
                $stmt = $mysqli->prepare("UPDATE transacoes SET status='cancelado' WHERE transacao_id=?");
                $stmt->bind_param("s", $idTransaction);
                if ($stmt->execute()) {
                    codexpayLog("Status $idTransaction atualizado para 'cancelado'");
                } else {
                    codexpayLog("Erro ao atualizar status $idTransaction para cancelado");
                }
                $stmt->close();
            }
            break;

        default:
            codexpayLog("Status '$statusTransaction' não tratado para $idTransaction", [
                'transaction_id' => $idTransaction,
                'status' => $statusTransaction,
                'type' => $type
            ]);
            break;
    }
}

function att_paymentpix(string $transacao_id): int
{
    global $mysqli;

    codexpayLog("Iniciando atualização de pagamento PIX", [
        'transaction_id' => $transacao_id
    ]);

    $sql = $mysqli->prepare("UPDATE transacoes SET status='1' WHERE transacao_id=?");
    $sql->bind_param("s", $transacao_id);

    if ($sql->execute()) {
        codexpayLog("Status da transação atualizado para 'concluído'", [
            'transaction_id' => $transacao_id,
            'affected_rows' => $sql->affected_rows
        ]);
    } else {
        codexpayLog("Erro ao atualizar status da transação", [
            'transaction_id' => $transacao_id,
            'error' => $sql->error
        ]);
        return 0;
    }

    busca_valor_ipn($transacao_id);

    $query = "SELECT afiliado_id, comissao FROM transacoes WHERE transacao_id = ?";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("s", $transacao_id);
    $stmt->execute();
    $stmt->bind_result($afiliado_id, $comissao);
    $stmt->fetch();
    $stmt->close();

    if (!empty($afiliado_id) && !empty($comissao) && $comissao > 0) {
        codexpayLog("Processando comissão de afiliado", [
            'transaction_id' => $transacao_id,
            'afiliado_id' => $afiliado_id,
            'comissao' => $comissao
        ]);

        $sql_up = "UPDATE usuarios SET saldo = saldo + ? WHERE id = ?";
        $stmt_up = $mysqli->prepare($sql_up);
        $stmt_up->bind_param("di", $comissao, $afiliado_id);
        if ($stmt_up->execute()) {
            codexpayLog("Comissão adicionada com sucesso", [
                'transaction_id' => $transacao_id,
                'afiliado_id' => $afiliado_id,
                'comissao' => $comissao,
                'affected_rows' => $stmt_up->affected_rows
            ]);
        } else {
            codexpayLog("Erro ao adicionar comissão", [
                'transaction_id' => $transacao_id,
                'afiliado_id' => $afiliado_id,
                'comissao' => $comissao,
                'error' => $stmt_up->error
            ]);
        }
        $stmt_up->close();
    } else {
        codexpayLog("Nenhuma comissão para processar", [
            'transaction_id' => $transacao_id,
            'afiliado_id' => $afiliado_id ?? 'N/A',
            'comissao' => $comissao ?? 'N/A'
        ]);
    }

    return 1;
}

function busca_valor_ipn(string $transacao_id)
{
    global $mysqli;

    codexpayLog("Buscando valor e usuário para IPN", [
        'transaction_id' => $transacao_id
    ]);

    $qry = "SELECT valor, usuario FROM transacoes WHERE transacao_id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("s", $transacao_id);
    $stmt->execute();
    $stmt->bind_result($valor, $usuario);
    $stmt->fetch();
    $stmt->close();

    if (!$valor || !$usuario) {
        codexpayLog("Valor ou usuário não encontrado", [
            'transaction_id' => $transacao_id,
            'valor' => $valor ?? 'N/A',
            'usuario' => $usuario ?? 'N/A'
        ]);
        return false;
    }

    codexpayLog("Valor e usuário encontrados", [
        'transaction_id' => $transacao_id,
        'valor' => $valor,
        'usuario' => $usuario
    ]);

    $retornaUSER = get_user_by_id($usuario);
    $info_user = saldo_user_email($retornaUSER['mobile']);
    $saldo = $info_user['saldo'] ?? 0;
    $user_id = $info_user['user_id'] ?? 0;

    codexpayLog("Informações do usuário obtidas", [
        'transaction_id' => $transacao_id,
        'user_id' => $user_id,
        'mobile' => $retornaUSER['mobile'],
        'saldo_atual' => $saldo,
        'valor_deposito' => $valor
    ]);

    att_saldo_user($saldo + $valor, $user_id);
    codexpayLog("Saldo do usuário atualizado", [
        'transaction_id' => $transacao_id,
        'user_id' => $user_id,
        'saldo_anterior' => $saldo,
        'saldo_novo' => $saldo + $valor,
        'valor_adicionado' => $valor
    ]);

    distribute_commission($user_id, $valor);

    usar_cupom($user_id, $valor);

    enviarSaldo($retornaUSER['mobile'], $valor);
    $urlCurrent = getCurrentUrl();
    WebhookPixPagos($retornaUSER['mobile'], $urlCurrent, $valor);

    codexpayLog("Processamento IPN concluído", [
        'transaction_id' => $transacao_id,
        'user_id' => $user_id,
        'valor' => $valor
    ]);

    return true;
}

function processarSaqueCompleto(string $transacao_id): void
{
    global $mysqli;

    codexpayLog("Processando saque completo", [
        'transaction_id' => $transacao_id
    ]);

    // Buscar dados do saque
    $sql = "SELECT * FROM solicitacao_saques WHERE transacao_id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("s", $transacao_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        codexpayLog("Solicitação de saque não encontrada", [
            'transaction_id' => $transacao_id
        ]);
        return;
    }
    
    $saque = $result->fetch_assoc();
    
    codexpayLog("Solicitação de saque encontrada", [
        'transaction_id' => $transacao_id,
        'user_id' => $saque['usuario'],
        'valor' => $saque['valor'],
        'status_atual' => $saque['status']
    ]);

    // Atualizar status do saque para concluído
    $update_sql = "UPDATE solicitacao_saques SET status = 1 WHERE transacao_id = ?";
    $update_stmt = $mysqli->prepare($update_sql);
    $update_stmt->bind_param("s", $transacao_id);
    
    if ($update_stmt->execute()) {
        codexpayLog("Status do saque atualizado para concluído", [
            'transaction_id' => $transacao_id,
            'affected_rows' => $update_stmt->affected_rows
        ]);
    } else {
        codexpayLog("Erro ao atualizar status do saque", [
            'transaction_id' => $transacao_id,
            'error' => $update_stmt->error
        ]);
    }
    
    $update_stmt->close();
}

function get_user_by_id(int $user_id): array
{
    global $mysqli;
    $qry = "SELECT mobile FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($mobile);
    $stmt->fetch();
    $stmt->close();

    return ['mobile' => $mobile];
}

/**
 * Busca as porcentagens de comissão configuradas no banco
 */
function get_commission_percentages($user_id = null)
{
    global $mysqli;

    if ($user_id) {
        $qry = "SELECT lvl1_percentage, lvl2_percentage, lvl3_percentage FROM usuarios WHERE id = ? LIMIT 1";
        $stmt = $mysqli->prepare($qry);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user_percentages = $result->fetch_assoc();
            $stmt->close();

            if (
                $user_percentages['lvl1_percentage'] !== null ||
                $user_percentages['lvl2_percentage'] !== null ||
                $user_percentages['lvl3_percentage'] !== null
            ) {
                return [
                    'lvl1_percentage' => $user_percentages['lvl1_percentage'] ?? 60,
                    'lvl2_percentage' => $user_percentages['lvl2_percentage'] ?? 10,
                    'lvl3_percentage' => $user_percentages['lvl3_percentage'] ?? 5
                ];
            }
        }
        $stmt->close();
    }

    return [
        'lvl1_percentage' => 60,
        'lvl2_percentage' => 10,
        'lvl3_percentage' => 5
    ];
}

/**
 * Busca o usuário que indicou outro usuário
 */
function get_referrer($user_id)
{
    global $mysqli;

    $invitation_code = null;

    $qry = "SELECT invitation_code FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($invitation_code);

    if ($stmt->fetch() && $invitation_code) {
        $stmt->close();

        $qry2 = "SELECT * FROM usuarios WHERE invite_code = ? LIMIT 1";
        $stmt2 = $mysqli->prepare($qry2);
        $stmt2->bind_param("s", $invitation_code);
        $stmt2->execute();
        $result = $stmt2->get_result();

        if ($result->num_rows > 0) {
            $referrer = $result->fetch_assoc();
            $stmt2->close();
            return $referrer;
        } else {
            $stmt2->close();
            return null;
        }
    } else {
        $stmt->close();
        return null;
    }
}

/**
 * Adiciona valor ao saldo de afiliados do usuário
 */
function add_wallet($user_id, $amount)
{
    global $mysqli;

    codexpayLog("Iniciando add_wallet", [
        'user_id' => $user_id,
        'amount' => $amount
    ]);

    $qry_check = "SELECT saldo FROM usuarios WHERE id = ?";
    $stmt_check = $mysqli->prepare($qry_check);
    $stmt_check->bind_param("i", $user_id);
    $stmt_check->execute();
    $stmt_check->bind_result($saldo_atual);
    $stmt_check->fetch();
    $stmt_check->close();

    codexpayLog("Saldo atual do usuário", [
        'user_id' => $user_id,
        'saldo_atual' => $saldo_atual ?? 'NULL'
    ]);

    $qry = "UPDATE usuarios SET saldo = saldo + ? WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("di", $amount, $user_id);

    if ($stmt->execute()) {
        $affected_rows = $stmt->affected_rows;
        codexpayLog("Query executada com sucesso", [
            'user_id' => $user_id,
            'amount' => $amount,
            'affected_rows' => $affected_rows
        ]);

        if ($affected_rows > 0) {
            $qry_after = "SELECT saldo FROM usuarios WHERE id = ?";
            $stmt_after = $mysqli->prepare($qry_after);
            $stmt_after->bind_param("i", $user_id);
            $stmt_after->execute();
            $stmt_after->bind_result($saldo_novo);
            $stmt_after->fetch();
            $stmt_after->close();

            codexpayLog("Saldo atualizado com sucesso", [
                'user_id' => $user_id,
                'saldo_anterior' => $saldo_atual,
                'saldo_novo' => $saldo_novo ?? 'NULL',
                'valor_adicionado' => $amount
            ]);
        } else {
            codexpayLog("ERRO: Nenhuma linha foi afetada", [
                'user_id' => $user_id,
                'amount' => $amount,
                'message' => 'Usuário pode não existir'
            ]);
        }
    } else {
        codexpayLog("ERRO ao executar query", [
            'user_id' => $user_id,
            'amount' => $amount,
            'error' => $stmt->error
        ]);
    }

    $stmt->close();
}

/**
 * Distribui comissões para os 3 níveis de indicação
 */
function distribute_commission($user_id, $valor)
{
    codexpayLog("Iniciando distribuição de comissões", [
        'user_id' => $user_id,
        'valor' => $valor
    ]);

    $ref1 = get_referrer($user_id);
    codexpayLog("Referenciador nível 1", [
        'user_id' => $user_id,
        'ref1' => $ref1 ? json_encode($ref1) : 'não encontrado'
    ]);

    if ($ref1 && isset($ref1['active_percentage']) && $ref1['active_percentage']) {
        $commissions1 = get_commission_percentages($ref1['id']);
        codexpayLog("Porcentagens Level 1 carregadas", [
            'ref1_id' => $ref1['id'],
            'commissions' => $commissions1
        ]);

        $commission1 = ($commissions1['lvl1_percentage'] / 100) * $valor;
        add_wallet($ref1['id'], $commission1);
        codexpayLog("Comissão Level 1 distribuída", [
            'ref1_id' => $ref1['id'],
            'commission' => $commission1,
            'percentage' => $commissions1['lvl1_percentage'],
            'calculation' => "({$commissions1['lvl1_percentage']}/100) * $valor"
        ]);
    } else {
        codexpayLog("Comissão Level 1 não distribuída", [
            'user_id' => $user_id,
            'reason' => 'referenciador inativo ou não encontrado'
        ]);
    }

    if ($ref1) {
        $ref2 = get_referrer($ref1['id']);
        codexpayLog("Referenciador nível 2", [
            'ref1_id' => $ref1['id'],
            'ref2' => $ref2 ? json_encode($ref2) : 'não encontrado'
        ]);

        if ($ref2 && isset($ref2['active_percentage']) && $ref2['active_percentage']) {
            $commissions2 = get_commission_percentages($ref2['id']);
            codexpayLog("Porcentagens Level 2 carregadas", [
                'ref2_id' => $ref2['id'],
                'commissions' => $commissions2
            ]);

            $commission2 = ($commissions2['lvl2_percentage'] / 100) * $valor;
            add_wallet($ref2['id'], $commission2);
            codexpayLog("Comissão Level 2 distribuída", [
                'ref2_id' => $ref2['id'],
                'commission' => $commission2,
                'percentage' => $commissions2['lvl2_percentage']
            ]);
        } else {
            codexpayLog("Comissão Level 2 não distribuída", [
                'ref1_id' => $ref1['id'],
                'reason' => 'referenciador inativo ou não encontrado'
            ]);
        }

        if ($ref2) {
            $ref3 = get_referrer($ref2['id']);
            codexpayLog("Referenciador nível 3", [
                'ref2_id' => $ref2['id'],
                'ref3' => $ref3 ? json_encode($ref3) : 'não encontrado'
            ]);

            if ($ref3 && isset($ref3['active_percentage']) && $ref3['active_percentage']) {
                $commissions3 = get_commission_percentages($ref3['id']);
                codexpayLog("Porcentagens Level 3 carregadas", [
                    'ref3_id' => $ref3['id'],
                    'commissions' => $commissions3
                ]);

                $commission3 = ($commissions3['lvl3_percentage'] / 100) * $valor;
                add_wallet($ref3['id'], $commission3);
                codexpayLog("Comissão Level 3 distribuída", [
                    'ref3_id' => $ref3['id'],
                    'commission' => $commission3,
                    'percentage' => $commissions3['lvl3_percentage']
                ]);
            } else {
                codexpayLog("Comissão Level 3 não distribuída", [
                    'ref2_id' => $ref2['id'],
                    'reason' => 'referenciador inativo ou não encontrado'
                ]);
            }
        }
    }

    codexpayLog("Distribuição de comissões finalizada", [
        'user_id' => $user_id,
        'valor' => $valor
    ]);
}
