<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('America/Sao_Paulo');

global $mysqli;
include_once __DIR__ . '/../admin/services/database.php';
include_once __DIR__ . '/../admin/services/funcao.php';

$logFilePath = __DIR__ . '/pgclone_webhook.log';

/**
 * Registra eventos detalhados em JSON (uma linha/entrada)
 */
function registrarLog($mensagem, $dados = []) {
    global $logFilePath;
    $entrada = [
        'timestamp' => date('Y-m-d H:i:s'),
        'mensagem'  => $mensagem,
        'dados'     => $dados
    ];
    file_put_contents($logFilePath, json_encode($entrada, JSON_UNESCAPED_UNICODE) . PHP_EOL, FILE_APPEND);
}

/**
 * Recupera configuração PGClone do banco
 */
function getConfig() {
    global $mysqli;
    $stmt = $mysqli->prepare("SELECT * FROM pgclone WHERE ativo = 1 LIMIT 1");
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc();
}

/**
 * Gera URL de jogo via API PGClone
 */
function pegarLinkJogo($config, $provider, $game, $email, $balance) {
    $payload = [
        'agentToken'    => $config['agent_token'],
        'secretKey'     => $config['agent_secret'],
        'user_code'     => $email,
        'provider_code' => $provider,
        'game_code'     => $game,
        'user_balance'  => floatval($balance)
    ];
    registrarLog('GameLaunch request', $payload);

    $ch = curl_init(rtrim($config['url'], '/') . '/api/v1/game_launch');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        registrarLog('cURL error', ['error' => $err]);
        return ['status' => false, 'msg' => 'CURL_ERROR', 'error' => $err];
    }
    $resp = json_decode($raw, true);
    registrarLog('GameLaunch response', $resp);

    $url = $resp['data'] ?? $resp['launch_url'] ?? null;
    if ($url) {
        return ['status' => true, 'gameURL' => $url];
    }
    return ['status' => false, 'msg' => 'LAUNCH_FAILED', 'error' => $resp];
}

/**
 * Processa comissão de afiliado
 */
function processAfiliado($mysqli, $usuario, $lucro) {
    if ($lucro <= 0 || $usuario['tipo_pagamento'] != 3 || empty($usuario['invite_code'])) {
        return;
    }
    $stmt = $mysqli->prepare("SELECT id, rev FROM usuarios WHERE invitation_code = ? LIMIT 1");
    $stmt->bind_param('s', $usuario['invite_code']);
    $stmt->execute();
    $af = $stmt->get_result()->fetch_assoc();
    if ($af) {
        $com = ($lucro * $af['rev']) / 100;
        $upd = $mysqli->prepare(
            "UPDATE usuarios SET saldo_afiliados = saldo_afiliados + ?, total_rev = total_rev + ? WHERE id = ?"
        );
        $upd->bind_param('ddi', $com, $com, $af['id']);
        $upd->execute();
        registrarLog('Afiliado creditado', ['id' => $af['id'], 'val' => $com]);
    }
}

/**
 * Handler único para game launch e webhook
 */
function handleRequest() {
    global $mysqli;
    $raw = file_get_contents('php://input');
    registrarLog('RAW recebido', ['raw' => $raw]);

    $req = json_decode($raw, true);
    if (!$req) {
        registrarLog('JSON malformado', ['error' => json_last_error_msg()]);
        http_response_code(400);
        echo json_encode(['status' => 0, 'msg' => 'INVALID_JSON']);
        return;
    }
    registrarLog('JSON decodificado', $req);

    $config = getConfig();
    if (!$config) {
        registrarLog('Configuração não encontrada');
        echo json_encode(['status' => 0, 'msg' => 'CONFIG_NOT_FOUND']);
        return;
    }

    if (!isset($req['agent_secret']) || $req['agent_secret'] !== $config['agent_secret']) {
        registrarLog('Falha de validação agent_secret', ['recebido' => $req['agent_secret'], 'esperado' => $config['agent_secret']]);
        echo json_encode(['status' => 0, 'msg' => '=)']);
        return;
    }

    if (isset($req['agentToken'], $req['secretKey'], $req['provider_code'], $req['game_code'], $req['user_code'])) {
        if ($req['agentToken'] === $config['agent_token'] && $req['secretKey'] === $config['agent_secret']) {

            $stmt = $mysqli->prepare("SELECT saldo FROM usuarios WHERE mobile = ? LIMIT 1");
            $stmt->bind_param('s', $req['user_code']);
            $stmt->execute();
            $res = $stmt->get_result();
            $bal = $res->num_rows ? floatval($res->fetch_assoc()['saldo']) : 0;

            $out = pegarLinkJogo($config, $req['provider_code'], $req['game_code'], $req['user_code'], $bal);
            echo json_encode($out);
        } else {
            registrarLog('Auth launch failed', ['received' => $req]);
            echo json_encode(['status' => 0, 'msg' => 'INVALID_CREDENTIALS']);
        }
        return;
    }

    if (isset($req['method'])) {
        $method = $req['method'];
    } elseif (isset($req['slot'])) {
        $method = 'transaction';
    } else {
        $method = 'user_balance';
    }

    if ($method === 'user_balance') {
        $u = $req['user_code'] ?? '';
        $stmt = $mysqli->prepare("SELECT saldo FROM usuarios WHERE mobile = ? LIMIT 1");
        $stmt->bind_param('s', $u);
        $stmt->execute();
        $res = $stmt->get_result();
        $r = $res->num_rows ? ['status' => 1, 'user_balance' => floatval($res->fetch_assoc()['saldo'])]
                               : ['status' => 0, 'msg' => 'INVALID_USER', 'user_code' => $u];
        registrarLog('user_balance', $r);
        echo json_encode($r);
        return;
    }

    if ($method === 'transaction') {
        $s = $req['slot'] ?? [];
        $txn = $s['txn_id'] ?? null;
        $after = isset($s['user_after_balance']) ? floatval($s['user_after_balance']) : null;
        $game = $s['game_code'] ?? null;
        if (!$txn || $after === null || !$game) {
            registrarLog('Dados transação incompletos', $s);
            echo json_encode(['status' => 0, 'msg' => 'MISSING_TRANSACTION_DATA']);
            return;
        }
        $u = $req['user_code'];
        $stmt = $mysqli->prepare("SELECT id, saldo, tipo_pagamento, invite_code FROM usuarios WHERE mobile = ? LIMIT 1");
        $stmt->bind_param('s', $u);
        $stmt->execute();
        $res = $stmt->get_result();
        if (!$res->num_rows) {
            registrarLog('Usuário inválido', ['user' => $u]);
            echo json_encode(['status' => 0, 'msg' => 'INVALID_USER']);
            return;
        }
        $usr = $res->fetch_assoc();

        $chk = $mysqli->prepare("SELECT id FROM historico_play WHERE txn_id = ? LIMIT 1");
        $chk->bind_param('s', $txn);
        $chk->execute();
        if ($chk->get_result()->num_rows) {
            registrarLog('Txn duplicada', ['txn' => $txn]);
            echo json_encode(['status' => 0, 'msg' => 'DUPLICATED_TRANSACTION']);
            return;
        }
        $b = floatval($s['bet'] ?? $s['bet_money'] ?? 0);
        $w = floatval($s['win'] ?? $s['win_money'] ?? 0);
        $ins = $mysqli->prepare(
            "INSERT INTO historico_play (id_user, nome_game, bet_money, win_money, txn_id, created_at, status_play) VALUES (?, ?, ?, ?, ?, NOW(), 1)"
        );
        $ins->bind_param('isdss', $usr['id'], $game, $b, $w, $txn);
        $ins->execute();
        registrarLog('Histórico OK', ['txn' => $txn]);

        $up = $mysqli->prepare("UPDATE usuarios SET saldo = ? WHERE id = ?");
        $up->bind_param('di', $after, $usr['id']);
        $up->execute();
        registrarLog('Saldo OK', ['novo' => $after]);

        processAfiliado($mysqli, $usr, $w - $b);

        echo json_encode(['status' => 1, 'user_balance' => $after]);
        return;
    }

    registrarLog('Método não suportado', ['method' => $method]);
    echo json_encode(['status' => 0, 'msg' => 'UNSUPPORTED_METHOD']);
}

handleRequest();
