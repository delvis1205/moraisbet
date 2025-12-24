<?php
session_start();

if (!empty($_POST['acao'])) {
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
    
    set_error_handler(function($severity, $message, $file, $line) {
        if (!(error_reporting() & $severity)) {
            return false;
        }
        
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Erro PHP: ' . $message . ' em ' . $file . ' linha ' . $line,
            'data' => null
        ]);
        exit();
    });
}

include_once("../admin/services/database.php");
include_once("../admin/services/funcao.php");

$usuario_logado = null;
$saldo_usuario = 0;

if (isset($_COOKIE['token_user']) && !empty($_COOKIE['token_user'])) {
    $token = mysqli_real_escape_string($mysqli, $_COOKIE['token_user']);
    $qry = "SELECT * FROM usuarios WHERE token = '$token'";
    $resp = mysqli_query($mysqli, $qry);
    
    if ($resp && mysqli_num_rows($resp) > 0) {
        $usuario_logado = mysqli_fetch_assoc($resp);
        $saldo_usuario = floatval($usuario_logado['saldo']);
    }
}

if (!$usuario_logado) {
    if (!empty($_POST['acao'])) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'message' => 'Usuário não logado',
            'data' => null
        ]);
        exit();
    } else {
    header('Location: /');
    exit();
    }
}

function getRaspadinhaConfig() {
    global $mysqli;
    $config = [];
    
    $qry = "SELECT config_key, config_value FROM raspadinha_config";
    if ($result = $mysqli->query($qry)) {
        while ($row = $result->fetch_assoc()) {
            $config[$row['config_key']] = $row['config_value'];
        }
        $result->free();
    }
    
    if (empty($config)) {
        $qry = "SELECT * FROM config WHERE id = 1";
        if ($result = $mysqli->query($qry)) {
            $row = $result->fetch_assoc();
            if ($row) {
                $config['preco_cartela'] = isset($row['raspadinha_preco_cartela']) ? $row['raspadinha_preco_cartela'] : '0.50';
                $config['scratch_card_slug'] = isset($row['raspadinha_scratch_card_slug']) ? $row['raspadinha_scratch_card_slug'] : 'centavo-da-sorte';
                $config['ativo'] = isset($row['raspadinha_ativo']) ? $row['raspadinha_ativo'] : '1';
            }
            $result->free();
        }
    }
    
    if (!isset($config['preco_cartela'])) $config['preco_cartela'] = '0.50';
    if (!isset($config['scratch_card_slug'])) $config['scratch_card_slug'] = 'centavo-da-sorte';
    if (!isset($config['ativo'])) $config['ativo'] = '1';
    
    return $config;
}

$raspadinha_config = getRaspadinhaConfig();

$config = [
    'saldo_inicial' => $saldo_usuario, // Usar saldo real do usuário
    'preco_cartela' => floatval($raspadinha_config['preco_cartela']),
    'taxa_vitoria' => 0.0, // 0% = sempre perde, 1.0 = sempre ganha
    'scratch_card_slug' => $raspadinha_config['scratch_card_slug'] // Slug da raspadinha atual
];

function buscarPremiosPorSlug($slug) {
    global $mysqli;
    
    $slug = mysqli_real_escape_string($mysqli, $slug);
    $query = "SELECT * FROM scratch_prizes WHERE scratch_card_slug = '$slug' ORDER BY probability DESC";
    $result = mysqli_query($mysqli, $query);
    
    $premios = [];
    if ($result && mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_assoc($result)) {
            $premios[] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'amount' => floatval($row['amount']),
                'image' => $row['image'],
                'type' => $row['type'],
                'probability' => floatval($row['probability'])
            ];
        }
    }
    
    return $premios;
}

function obterConfiguracaoPremios($slug) {
    $premios = buscarPremiosPorSlug($slug);
    
    $prizeProbabilities = [];
    foreach ($premios as $premio) {
        if (isset($premio['name']) && isset($premio['probability'])) {
            $prizeProbabilities[$premio['name']] = $premio['probability'] / 100; // Converter de % para decimal
        }
    }
    
    return [
        'premios' => $premios,
        'prizeProbabilities' => $prizeProbabilities
    ];
}

function gerarPremioPorProbabilidade($slug) {
    global $mysqli;
    
    $slug = mysqli_real_escape_string($mysqli, $slug);
    
    $query = "SELECT * FROM scratch_prizes WHERE scratch_card_slug = '$slug' AND probability > 0 ORDER BY probability DESC";
    $result = mysqli_query($mysqli, $query);
    
    if (!$result || mysqli_num_rows($result) == 0) {
        return null;
    }
    
    $premios = [];
    $totalProbability = 0;
    
    while ($row = mysqli_fetch_assoc($result)) {
        $premios[] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'amount' => floatval($row['amount']),
            'value' => 'R$ ' . number_format(floatval($row['amount']), 2, ',', '.'), // Para compatibilidade com frontend
            'image' => $row['image'],
            'type' => $row['type'],
            'probability' => floatval($row['probability'])
        ];
        $totalProbability += floatval($row['probability']);
    }
    
    $randomNumber = mt_rand(0, $totalProbability * 100) / 100;
    
    $currentProbability = 0;
    foreach ($premios as $premio) {
        $currentProbability += $premio['probability'];
        if ($randomNumber <= $currentProbability) {
            return $premio;
        }
    }
    
    return end($premios);
}

function gerarJogoComProbabilidades($slug, $tipo = 'perdedor') {
    global $mysqli;
    
    $slug = mysqli_real_escape_string($mysqli, $slug);
    
    $query = "SELECT * FROM scratch_prizes WHERE scratch_card_slug = '$slug' ORDER BY probability DESC";
    $result = mysqli_query($mysqli, $query);
    
    if (!$result || mysqli_num_rows($result) == 0) {
        return [];
    }
    
    $premiosDisponiveis = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $premiosDisponiveis[] = [
            'id' => $row['id'],
            'name' => $row['name'],
            'amount' => floatval($row['amount']),
            'value' => 'R$ ' . number_format(floatval($row['amount']), 2, ',', '.'), // Para compatibilidade com frontend
            'image' => $row['image'],
            'type' => $row['type'],
            'probability' => floatval($row['probability'])
        ];
    }
    
    $jogo = [];
    
    if ($tipo === 'vencedor') {
        $premioVencedor = gerarPremioPorProbabilidade($slug);
        if ($premioVencedor) {
            for ($i = 0; $i < 3; $i++) {
                $jogo[] = $premioVencedor;
            }
            
            $premiosRestantes = array_filter($premiosDisponiveis, function($p) use ($premioVencedor) {
                return $p['name'] !== $premioVencedor['name'];
            });
            
            $premiosUsados = [];
            for ($i = 0; $i < 6; $i++) {
                if (!empty($premiosRestantes)) {
                    $premioEscolhido = null;
                    $tentativas = 0;
                    
                    do {
                        $randomIndex = array_rand($premiosRestantes);
                        $premioEscolhido = $premiosRestantes[$randomIndex];
                        $tentativas++;
                        
                        $count = 0;
                        if ($premioEscolhido && isset($premioEscolhido['name'])) {
                            foreach ($premiosUsados as $premio) {
                                if (isset($premio['name']) && $premio['name'] === $premioEscolhido['name']) {
                                    $count++;
                                }
                            }
                        }
                        
                        if ($count >= 2) {
                            $premioEscolhido = null;
                        }
                        
                    } while ($premioEscolhido === null && $tentativas < 10);
                    
                    if ($premioEscolhido) {
                        $jogo[] = $premioEscolhido;
                        $premiosUsados[] = $premioEscolhido;
                    } else {
                        $jogo[] = $premiosRestantes[0];
                    }
                }
            }
        }
    } else {
        $premiosUsados = [];
        
        for ($i = 0; $i < 9; $i++) {
            $premioEscolhido = null;
            $tentativas = 0;
            
            do {
                $premioEscolhido = gerarPremioPorProbabilidade($slug);
                $tentativas++;
                
                $count = 0;
                if ($premioEscolhido && isset($premioEscolhido['name'])) {
                    foreach ($premiosUsados as $premio) {
                        if (isset($premio['name']) && $premio['name'] === $premioEscolhido['name']) {
                            $count++;
                        }
                    }
                }
                
                if ($count >= 2) {
                    $premioEscolhido = null;
                }
                
            } while ($premioEscolhido === null && $tentativas < 20);
            
            if ($premioEscolhido) {
                $jogo[] = $premioEscolhido;
                $premiosUsados[] = $premioEscolhido;
            } else {
                foreach ($premiosDisponiveis as $premio) {
                    $count = 0;
                    foreach ($premiosUsados as $usado) {
                        if (isset($usado['name']) && isset($premio['name']) && $usado['name'] === $premio['name']) {
                            $count++;
                        }
                    }
                    if ($count < 2) {
                        $jogo[] = $premio;
                        $premiosUsados[] = $premio;
                        break;
                    }
                }
            }
        }
    }
    
    if (!validarJogo($jogo)) {
        $jogo = corrigirJogo($jogo, $premiosDisponiveis);
    }
    
    return $jogo;
}

function validarJogo($jogo) {
    $contadores = [];
    
    foreach ($jogo as $premio) {
        if (isset($premio['name'])) {
            $nome = $premio['name'];
            $contadores[$nome] = ($contadores[$nome] ?? 0) + 1;
        }
    }
    
    foreach ($contadores as $nome => $count) {
        if ($count > 3) {
            return false;
        }
    }
    
    return true;
}

function corrigirJogo($jogo, $premiosDisponiveis) {
    $contadores = [];
    $jogoCorrigido = [];
    
    foreach ($jogo as $premio) {
        if (isset($premio['name'])) {
            $nome = $premio['name'];
            $contadores[$nome] = ($contadores[$nome] ?? 0) + 1;
        }
    }
    
    foreach ($jogo as $premio) {
        if (isset($premio['name'])) {
            $nome = $premio['name'];
            
            if ($contadores[$nome] <= 3) {
                $jogoCorrigido[] = $premio;
            } else {
                $premioSubstituto = null;
                foreach ($premiosDisponiveis as $p) {
                    if (isset($p['name'])) {
                        $countAtual = 0;
                        foreach ($jogoCorrigido as $j) {
                            if (isset($j['name']) && $j['name'] === $p['name']) {
                                $countAtual++;
                            }
                        }
                        if ($countAtual < 3) {
                            $premioSubstituto = $p;
                            break;
                        }
                    }
                }
                
                if ($premioSubstituto) {
                    $jogoCorrigido[] = $premioSubstituto;
                } else {
                    $jogoCorrigido[] = $premio; // Fallback
                }
            }
        } else {
            $jogoCorrigido[] = $premio; // Manter prêmio sem nome
        }
    }
    
    return $jogoCorrigido;
}

function processarRequisicao() {
    global $config, $mysqli, $usuario_logado;
    
    header('Content-Type: application/json');
    
    $acao = $_POST['acao'] ?? '';
    $resposta = ['success' => false, 'data' => null, 'message' => ''];
    
    try {
    switch($acao) {
        case 'comprar_cartela':
            $resposta = comprarCartela();
            break;
            
        case 'verificar_saldo':
            $resposta = verificarSaldo();
            break;
            
        case 'adicionar_saldo':
            $valor = floatval($_POST['valor'] ?? 0);
            $resposta = adicionarSaldoRaspadinha($valor);
            break;
            
        case 'resetar_jogo':
            $resposta = resetarJogo();
            break;
            
        case 'obter_estatisticas':
            $resposta = obterEstatisticas();
            break;
            
        case 'consultar_transacoes':
            $limit = intval($_POST['limit'] ?? 50);
            $offset = intval($_POST['offset'] ?? 0);
            $resposta = consultarTransacoesRaspadinha($usuario_logado['id'], $limit, $offset);
            break;
            
        case 'gerar_jogo':
            $tipo = $_POST['tipo'] ?? 'perdedor'; // 'perdedor' ou 'vencedor'
            $resposta = gerarJogo($tipo);
            break;
            
            case 'buscar_premios':
                $slug = $_POST['slug'] ?? $config['scratch_card_slug'];
                $resposta = [
                    'success' => true,
                    'data' => obterConfiguracaoPremios($slug)
                ];
                break;
                
            case 'gerar_jogo_probabilidades':
                $tipo = $_POST['tipo'] ?? 'perdedor';
                $slug = $_POST['slug'] ?? $config['scratch_card_slug'];
                $jogo = gerarJogoComProbabilidades($slug, $tipo);
                $resposta = [
                    'success' => true,
                    'data' => ['jogo' => $jogo]
                ];
                break;
                
            case 'processar_vitoria':
                $premio_json = $_POST['premio'] ?? '{}';
                $premio = json_decode($premio_json, true);
                $resposta = processarVitoria($premio);
            break;
            
        default:
            $resposta['message'] = 'Ação não reconhecida';
        }
    } catch (Exception $e) {
        $resposta = [
            'success' => false,
            'message' => 'Erro interno: ' . $e->getMessage(),
            'data' => null
        ];
    }
    
    if (!isset($resposta['success'])) {
        $resposta = [
            'success' => false,
            'message' => 'Resposta inválida do servidor',
            'data' => null
        ];
    }
    
    return $resposta;
}

function comprarCartela() {
    global $config, $mysqli, $usuario_logado;
    
    if (!isset($usuario_logado) || !isset($usuario_logado['id'])) {
        return [
            'success' => false,
            'message' => 'Usuário não logado',
            'data' => null
        ];
    }
    
    if (!$mysqli || $mysqli->connect_error) {
        return [
            'success' => false,
            'message' => 'Erro de conexão com banco de dados',
            'data' => null
        ];
    }
    
    try {
    $qry = "SELECT saldo FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
        
        if (!$stmt) {
            return [
                'success' => false,
                'message' => 'Erro ao preparar consulta: ' . $mysqli->error,
                'data' => null
            ];
        }
        
    $stmt->bind_param("i", $usuario_logado['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
        
        if (!$user_data) {
            return [
                'success' => false,
                'message' => 'Usuário não encontrado',
                'data' => null
            ];
        }
        
    $saldo_atual = floatval($user_data['saldo']);
    
    if ($saldo_atual < $config['preco_cartela']) {
        return [
            'success' => false,
            'message' => 'Saldo insuficiente para comprar cartela',
            'data' => ['saldo' => $saldo_atual]
        ];
    }
    
    $novo_saldo = $saldo_atual - $config['preco_cartela'];
    $update_qry = "UPDATE usuarios SET saldo = ? WHERE id = ?";
    $update_stmt = $mysqli->prepare($update_qry);
        
        if (!$update_stmt) {
            return [
                'success' => false,
                'message' => 'Erro ao preparar update: ' . $mysqli->error,
                'data' => null
            ];
        }
        
    $update_stmt->bind_param("di", $novo_saldo, $usuario_logado['id']);
    $update_stmt->execute();
    
    salvarTransacaoRaspadinha(
        $usuario_logado['id'],
        $config['scratch_card_slug'],
        'compra',
        $config['preco_cartela'],
        $saldo_atual,
        $novo_saldo,
        0,
        null,
        null,
        null,
        null
    );
    
    $historico_qry = "INSERT INTO historico_play (id_user, nome_game, bet_money, win_money, txn_id, created_at, status_play) VALUES (?, ?, ?, ?, ?, NOW(), ?)";
    $historico_stmt = $mysqli->prepare($historico_qry);
        
        if (!$historico_stmt) {
            return [
                'success' => false,
                'message' => 'Erro ao preparar histórico: ' . $mysqli->error,
                'data' => null
            ];
        }
        
    $txn_id = 'raspadinha_' . time() . '_' . $usuario_logado['id'];
    $win_money = 0;
    $status_play = 1;
    $historico_stmt->bind_param("isddsi", $usuario_logado['id'], $txn_id, $config['preco_cartela'], $win_money, $txn_id, $status_play);
    $historico_stmt->execute();
    
        $premios_qry = "SELECT name, amount, image, type, probability FROM scratch_prizes WHERE scratch_card_slug = ? ORDER BY amount DESC";
        $premios_stmt = $mysqli->prepare($premios_qry);
        $premios_stmt->bind_param("s", $config['scratch_card_slug']);
        $premios_stmt->execute();
        $premios_result = $premios_stmt->get_result();
        $availablePrizes = [];
        
        while ($row = $premios_result->fetch_assoc()) {
            $availablePrizes[] = [
                'name' => $row['name'],
                'amount' => floatval($row['amount']),
                'image' => $row['image'],
                'type' => $row['type'],
                'probability' => floatval($row['probability'])
            ];
        }
        
        if (empty($availablePrizes)) {
            $availablePrizes = [
                ['name' => '50 Reais', 'amount' => 50.00, 'image' => '', 'type' => 'voucher', 'probability' => 20],
                ['name' => '20 Reais', 'amount' => 20.00, 'image' => '', 'type' => 'voucher', 'probability' => 30],
                ['name' => '10 Reais', 'amount' => 10.00, 'image' => '', 'type' => 'voucher', 'probability' => 50]
            ];
        }
        
        $totalProbability = 0;
        foreach ($availablePrizes as $prize) {
            $totalProbability += (float)$prize['probability'];
        }
        
        $totalProbabilityInt = (int)($totalProbability * 100);
        
        $isWinner = 0;
        $selectedPrize = null;
        $prizeAmount = 0;
        
        $randomNumber = rand(1, 100);
        
        if ($randomNumber <= $totalProbabilityInt && !empty($availablePrizes)) {
            $isWinner = 1;
            
            $cumulativeProbability = 0;
            $randomForPrize = rand(1, $totalProbabilityInt);
            
            foreach ($availablePrizes as $prize) {
                $cumulativeProbability += (int)((float)$prize['probability'] * 100);
                if ($randomForPrize <= $cumulativeProbability) {
                    $selectedPrize = $prize;
                    break;
                }
            }
            
            if (!$selectedPrize) {
                $selectedPrize = $availablePrizes[0];
            }
            
            $prizeAmount = $selectedPrize['amount'];
            
        }
        
        $grid = [];
        $symbolCounts = [];
        
        if ($isWinner && $selectedPrize) {
            $winningPositions = [];
            while (count($winningPositions) < 3) {
                $pos = rand(0, 8);
                if (!in_array($pos, $winningPositions)) {
                    $winningPositions[] = $pos;
                }
            }
            
            for ($i = 0; $i < 9; $i++) {
                if (in_array($i, $winningPositions)) {
                    $grid[] = [
                        'name' => $selectedPrize['name'],
                        'amount' => $selectedPrize['amount'],
                        'image' => $selectedPrize['image'],
                        'type' => $selectedPrize['type'],
                        'value' => 'R$ ' . number_format($selectedPrize['amount'], 2, ',', '.')
                    ];
                    $symbolCounts[$selectedPrize['name']] = ($symbolCounts[$selectedPrize['name']] ?? 0) + 1;
                } else {
                    $randomPrize = $availablePrizes[array_rand($availablePrizes)];
                    
                    while ($randomPrize['name'] === $selectedPrize['name']) {
                        $randomPrize = $availablePrizes[array_rand($availablePrizes)];
                    }
                    
                    $symbolName = $randomPrize['name'];
                    $currentCount = $symbolCounts[$symbolName] ?? 0;
                    
                    if ($currentCount >= 2) {
                        $differentPrizes = array_filter($availablePrizes, function($prize) use ($symbolName, $selectedPrize) {
                            return $prize['name'] !== $symbolName && $prize['name'] !== $selectedPrize['name'];
                        });
                        
                        if (!empty($differentPrizes)) {
                            $randomPrize = $differentPrizes[array_rand($differentPrizes)];
                        }
                    }
                    
                    $symbolCounts[$randomPrize['name']] = ($symbolCounts[$randomPrize['name']] ?? 0) + 1;
                    
                    $grid[] = [
                        'name' => $randomPrize['name'],
                        'amount' => $randomPrize['amount'],
                        'image' => $randomPrize['image'],
                        'type' => $randomPrize['type'],
                        'value' => 'R$ ' . number_format($randomPrize['amount'], 2, ',', '.')
                    ];
                }
            }
        } else {
            for ($i = 0; $i < 9; $i++) {
                $randomPrize = $availablePrizes[array_rand($availablePrizes)];
                
                $symbolName = $randomPrize['name'];
                $currentCount = $symbolCounts[$symbolName] ?? 0;
                
                if ($currentCount >= 2) {
                    $differentPrizes = array_filter($availablePrizes, function($prize) use ($symbolName) {
                        return $prize['name'] !== $symbolName;
                    });
                    
                    if (!empty($differentPrizes)) {
                        $randomPrize = $differentPrizes[array_rand($differentPrizes)];
                    }
                }
                
                $symbolCounts[$randomPrize['name']] = ($symbolCounts[$randomPrize['name']] ?? 0) + 1;
                
                $grid[] = [
                    'name' => $randomPrize['name'],
                    'amount' => $randomPrize['amount'],
                    'image' => $randomPrize['image'],
                    'type' => $randomPrize['type'],
                    'value' => 'R$ ' . number_format($randomPrize['amount'], 2, ',', '.')
                ];
            }
        }
        
        
        $update_transacao_qry = "UPDATE transacoes_raspadinha SET jogo_grid = ? WHERE user_id = ? AND scratch_card_slug = ? AND tipo_transacao = 'compra' ORDER BY created_at DESC LIMIT 1";
        $update_transacao_stmt = $mysqli->prepare($update_transacao_qry);
        $grid_json = json_encode($grid);
        $update_transacao_stmt->bind_param("sis", $grid_json, $usuario_logado['id'], $config['scratch_card_slug']);
        $update_transacao_stmt->execute();
        
    
    return [
        'success' => true,
        'message' => 'Cartela comprada com sucesso',
        'data' => [
                'jogo' => $grid,
            'saldo' => $novo_saldo,
                'preco' => $config['preco_cartela'],
                'is_winner' => (bool)$isWinner,
                'prize_amount' => $prizeAmount,
                'prize' => $isWinner && $selectedPrize ? [
                    'name' => $selectedPrize['name'],
                    'amount' => $selectedPrize['amount'],
                    'image' => $selectedPrize['image'],
                    'type' => $selectedPrize['type']
                ] : null
            ]
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Erro interno: ' . $e->getMessage(),
            'data' => null
        ];
    }
}

function salvarTransacaoRaspadinha($user_id, $scratch_card_slug, $tipo_transacao, $valor, $saldo_antes, $saldo_depois, $is_winner = 0, $premio_nome = null, $premio_amount = null, $premio_tipo = null, $jogo_grid = null) {
    global $mysqli;
    
    try {
        $qry = "INSERT INTO transacoes_raspadinha (user_id, scratch_card_slug, tipo_transacao, valor, saldo_antes, saldo_depois, is_winner, premio_nome, premio_amount, premio_tipo, jogo_grid) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $mysqli->prepare($qry);
        
        if (!$stmt) {
            return false;
        }
        
        $jogo_grid_json = $jogo_grid ? json_encode($jogo_grid) : null;
        
        $stmt->bind_param("issdddissss", 
            $user_id, 
            $scratch_card_slug, 
            $tipo_transacao, 
            $valor, 
            $saldo_antes, 
            $saldo_depois, 
            $is_winner, 
            $premio_nome, 
            $premio_amount, 
            $premio_tipo, 
            $jogo_grid_json
        );
        
        return $stmt->execute();
        
    } catch (Exception $e) {
        return false;
    }
}

function consultarTransacoesRaspadinha($user_id, $limit = 50, $offset = 0) {
    global $mysqli;
    
    try {
        $qry = "SELECT * FROM transacoes_raspadinha WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $stmt = $mysqli->prepare($qry);
        
        if (!$stmt) {
            return [
                'success' => false,
                'message' => 'Erro ao preparar consulta',
                'data' => []
            ];
        }
        
        $stmt->bind_param("iii", $user_id, $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $transacoes = [];
        while ($row = $result->fetch_assoc()) {
            $transacoes[] = [
                'id' => $row['id'],
                'scratch_card_slug' => $row['scratch_card_slug'],
                'tipo_transacao' => $row['tipo_transacao'],
                'valor' => floatval($row['valor']),
                'saldo_antes' => floatval($row['saldo_antes']),
                'saldo_depois' => floatval($row['saldo_depois']),
                'is_winner' => (bool)$row['is_winner'],
                'premio_nome' => $row['premio_nome'],
                'premio_amount' => $row['premio_amount'] ? floatval($row['premio_amount']) : null,
                'premio_tipo' => $row['premio_tipo'],
                'jogo_grid' => $row['jogo_grid'] ? json_decode($row['jogo_grid'], true) : null,
                'created_at' => $row['created_at']
            ];
        }
        
        return [
            'success' => true,
            'message' => 'Transações consultadas com sucesso',
            'data' => $transacoes
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Erro interno: ' . $e->getMessage(),
            'data' => []
        ];
    }
}

function verificarSaldo() {
    global $mysqli, $usuario_logado;
    
    $qry = "SELECT saldo FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $usuario_logado['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $saldo_atual = floatval($user_data['saldo']);
    
    return [
        'success' => true,
        'data' => [
            'saldo' => $saldo_atual
        ]
    ];
}

function adicionarSaldoRaspadinha($valor) {
    global $mysqli, $usuario_logado;
    
    if ($valor <= 0) {
        return [
            'success' => false,
            'message' => 'Valor deve ser maior que zero'
        ];
    }
    
    $qry = "SELECT saldo FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $usuario_logado['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $saldo_atual = floatval($user_data['saldo']);
    
    $novo_saldo = $saldo_atual + $valor;
    $update_qry = "UPDATE usuarios SET saldo = ? WHERE id = ?";
    $update_stmt = $mysqli->prepare($update_qry);
    $update_stmt->bind_param("di", $novo_saldo, $usuario_logado['id']);
    $update_stmt->execute();
    
    return [
        'success' => true,
        'message' => "Saldo de R$ " . number_format($valor, 2, ',', '.') . " adicionado",
        'data' => ['saldo' => $novo_saldo]
    ];
}

function resetarJogo() {
    global $config;
    
    $_SESSION['usuario'] = [
        'id' => uniqid('user_'),
        'saldo' => $config['saldo_inicial'],
        'total_gasto' => 0,
        'total_ganho' => 0,
        'cartelas_compradas' => 0,
        'cartelas_vencidas' => 0,
        'ultima_compra' => null
    ];
    
    return [
        'success' => true,
        'message' => 'Jogo resetado com sucesso',
        'data' => ['saldo' => $_SESSION['usuario']['saldo']]
    ];
}

function obterEstatisticas() {
    return [
        'success' => true,
        'data' => [
            'saldo_atual' => $_SESSION['usuario']['saldo'],
            'total_gasto' => $_SESSION['usuario']['total_gasto'],
            'total_ganho' => $_SESSION['usuario']['total_ganho'],
            'cartelas_compradas' => $_SESSION['usuario']['cartelas_compradas'],
            'cartelas_vencidas' => $_SESSION['usuario']['cartelas_vencidas'],
            'ultima_compra' => $_SESSION['usuario']['ultima_compra'],
            'lucro_prejuizo' => $_SESSION['usuario']['total_ganho'] - $_SESSION['usuario']['total_gasto']
        ]
    ];
}

function gerarJogo($tipo) {
    $jogo = ($tipo === 'vencedor') ? gerarJogoVencedor() : gerarJogoPerdedor();
    
    return [
        'success' => true,
        'data' => ['jogo' => $jogo]
    ];
}

function gerarJogoInterno() {
    global $config;
    
    $chance_vitoria = $config['taxa_vitoria'];
    $vai_ganhar = (mt_rand() / mt_getrandmax()) < $chance_vitoria;
    
    if ($vai_ganhar) {
        return gerarJogoVencedor();
    } else {
        return gerarJogoPerdedor();
    }
}

function gerarJogoVencedor() {
    $premios = [
        ['name' => 'Nota R$ 1', 'image' => '/assets/images/coin/1.png', 'value' => 'R$ 1,00', 'type' => 'money'],
        ['name' => 'Nota R$ 2', 'image' => '/assets/images/coin/2.png', 'value' => 'R$ 2,00', 'type' => 'money'],
        ['name' => 'Nota R$ 3', 'image' => '/assets/images/coin/3.png', 'value' => 'R$ 3,00', 'type' => 'money'],
        ['name' => 'Nota R$ 5', 'image' => '/assets/images/coin/5.png', 'value' => 'R$ 5,00', 'type' => 'money'],
        ['name' => 'Nota R$ 10', 'image' => '/assets/images/coin/10.png', 'value' => 'R$ 10,00', 'type' => 'money'],
        ['name' => 'Nota R$ 20', 'image' => '/assets/images/coin/20.png', 'value' => 'R$ 20,00', 'type' => 'money'],
        ['name' => 'Nota R$ 50', 'image' => '/assets/images/coin/50.png', 'value' => 'R$ 50,00', 'type' => 'money'],
        ['name' => 'Nota R$ 100', 'image' => '/assets/images/coin/100.png', 'value' => 'R$ 100,00', 'type' => 'money'],
        ['name' => 'iPhone 15 Pro', 'image' => 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 8.999', 'type' => 'product'],
        ['name' => 'Samsung Galaxy S24', 'image' => 'https://images.unsplash.com/photo-1610945265064-0e34e5519bbf?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 4.999', 'type' => 'product'],
        ['name' => 'PlayStation 5', 'image' => 'https://images.unsplash.com/photo-1607853202273-797f1c22a38e?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 3.999', 'type' => 'product'],
        ['name' => 'AirPods Pro', 'image' => 'https://images.unsplash.com/photo-1572569511254-d8f925fe2cbb?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 1.999', 'type' => 'product']
    ];
    
    $premio_vencedor = $premios[array_rand($premios)];
    
    $posicoes = array_rand(range(0, 8), 3);
    
    $jogo = [];
    for ($i = 0; $i < 9; $i++) {
        if (in_array($i, $posicoes)) {
            $jogo[] = array_merge($premio_vencedor, ['isWinning' => true]);
        } else {
            $outros_premios = array_filter($premios, function($p) use ($premio_vencedor) {
                return $p['name'] !== $premio_vencedor['name'];
            });
            $jogo[] = array_merge($outros_premios[array_rand($outros_premios)], ['isWinning' => false]);
        }
    }
    
    return $jogo;
}

function gerarJogoPerdedor() {
    $premios = [
        ['name' => 'Nota R$ 1', 'image' => '/assets/images/coin/1.png', 'value' => 'R$ 1,00', 'type' => 'money'],
        ['name' => 'Nota R$ 2', 'image' => '/assets/images/coin/2.png', 'value' => 'R$ 2,00', 'type' => 'money'],
        ['name' => 'Nota R$ 3', 'image' => '/assets/images/coin/3.png', 'value' => 'R$ 3,00', 'type' => 'money'],
        ['name' => 'Nota R$ 5', 'image' => '/assets/images/coin/5.png', 'value' => 'R$ 5,00', 'type' => 'money'],
        ['name' => 'Nota R$ 10', 'image' => '/assets/images/coin/10.png', 'value' => 'R$ 10,00', 'type' => 'money'],
        ['name' => 'Nota R$ 20', 'image' => '/assets/images/coin/20.png', 'value' => 'R$ 20,00', 'type' => 'money'],
        ['name' => 'Nota R$ 50', 'image' => '/assets/images/coin/50.png', 'value' => 'R$ 50,00', 'type' => 'money'],
        ['name' => 'Nota R$ 100', 'image' => '/assets/images/coin/100.png', 'value' => 'R$ 100,00', 'type' => 'money'],
        ['name' => 'iPhone 15 Pro', 'image' => 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 8.999', 'type' => 'product'],
        ['name' => 'Samsung Galaxy S24', 'image' => 'https://images.unsplash.com/photo-1610945265064-0e34e5519bbf?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 4.999', 'type' => 'product'],
        ['name' => 'PlayStation 5', 'image' => 'https://images.unsplash.com/photo-1607853202273-797f1c22a38e?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 3.999', 'type' => 'product'],
        ['name' => 'AirPods Pro', 'image' => 'https://images.unsplash.com/photo-1572569511254-d8f925fe2cbb?w=100&h=100&fit=crop&crop=center', 'value' => 'R$ 1.999', 'type' => 'product']
    ];
    
    $jogo = [];
    $contadores = [];
    
    for ($i = 0; $i < 9; $i++) {
        $premio_valido = false;
        $tentativas = 0;
        
        while (!$premio_valido && $tentativas < 50) {
            $premio = $premios[array_rand($premios)];
            $nome = $premio['name'];
            
            if (!isset($contadores[$nome])) {
                $contadores[$nome] = 0;
            }
            
            if ($contadores[$nome] < 2) {
                $jogo[] = array_merge($premio, ['isWinning' => false]);
                $contadores[$nome]++;
                $premio_valido = true;
            }
            
            $tentativas++;
        }
        
        if (!$premio_valido) {
            $jogo[] = array_merge($premios[0], ['isWinning' => false]);
        }
    }
    
    return $jogo;
}

function processarVitoria($premio) {
    global $mysqli, $usuario_logado;
    
    $valor_premio = 0;
    
    if (isset($premio['amount'])) {
        $valor_premio = floatval($premio['amount']);
    } else {
    if (preg_match('/R\$ ([\d,]+)/', $premio['value'], $matches)) {
        $valor_premio = floatval(str_replace(',', '.', $matches[1]));
        }
    }
    
    $qry = "SELECT saldo FROM usuarios WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $usuario_logado['id']);
    $stmt->execute();
    $result = $stmt->get_result();
    $user_data = $result->fetch_assoc();
    $saldo_atual = floatval($user_data['saldo']);
    
    $novo_saldo = $saldo_atual + $valor_premio;
    $update_qry = "UPDATE usuarios SET saldo = ? WHERE id = ?";
    $update_stmt = $mysqli->prepare($update_qry);
    $update_stmt->bind_param("di", $novo_saldo, $usuario_logado['id']);
    $update_stmt->execute();
    
    salvarTransacaoRaspadinha(
        $usuario_logado['id'],
        'centavo-da-sorte', // Usar slug padrão
        'premio',
        $valor_premio,
        $saldo_atual, // Saldo antes do prêmio
        $novo_saldo, // Saldo depois do prêmio
        1, // is_winner
        $premio['name'] ?? 'Prêmio',
        $valor_premio,
        $premio['type'] ?? 'voucher',
        null // Grid não disponível aqui
    );
    
    $update_historico_qry = "UPDATE historico_play SET win_money = ? WHERE id_user = ? AND nome_game LIKE 'raspadinha_%' ORDER BY created_at DESC LIMIT 1";
    $update_historico_stmt = $mysqli->prepare($update_historico_qry);
    $update_historico_stmt->bind_param("di", $valor_premio, $usuario_logado['id']);
    $update_historico_stmt->execute();
    
    $valor_formatado = 'R$ ' . number_format($valor_premio, 2, ',', '.');
    
    return [
        'success' => true,
        'message' => "Parabéns! Você ganhou {$valor_formatado}!",
        'data' => [
            'premio' => $premio,
            'valor' => $valor_premio,
            'saldo' => $novo_saldo
        ]
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {
    header('Content-Type: application/json');
    echo json_encode(processarRequisicao());
    exit;
}


$saldo = $saldo_usuario; // Usar saldo real do usuário
$preco_cartela = $config['preco_cartela'];
$taxa_vitoria = $config['taxa_vitoria'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Centavo da Sorte - Raspadinha</title>
    
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Swiper CSS -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
    
    <!-- Axios -->
    <script src="https://cdn.jsdelivr.net/npm/axios/dist/axios.min.js"></script>
    
    <!-- Swiper JS -->
    <script src="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.js"></script>
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Rubik', sans-serif;
            background-color: #0a0d0b;
            color: white;
        }
        
        .button-primary {
            background-color: #28e504;
            border: 1px solid #28e504;
            transition: all 0.3s;
        }
        
        .button-primary:hover {
            background-color: #22b803;
        }
        
        .button-primary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        button:disabled {
            cursor: not-allowed;
            opacity: 0.5;
        }
        
        canvas {
            cursor: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='50' height='50' viewport='0 0 50 50' style='fill:gold;font-size:30px;'><circle cx='25' cy='25' r='20' fill='rgba(255,215,0,0.3)' stroke='gold' stroke-width='2'/><text x='25' y='32' text-anchor='middle' style='font-size:20px;'>🪙</text></svg>") 25 25, auto;
            width: 100% !important;
            height: 100% !important;
            display: block;
        }
        
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(100%);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        @keyframes spin {
            from {
                transform: rotate(0deg);
            }
            to {
                transform: rotate(360deg);
            }
        }
        
        .animate-spin {
            animation: spin 2s linear infinite;
        }
        
        .swiper {
            width: 100%;
            overflow: hidden;
        }
        
        .swiper-wrapper {
            transition-timing-function: linear !important;
        }
        
        .hidden {
            display: none;
        }
    </style>
</head>
<body>
    <div id="app" class="w-full bg-container min-h-screen p-[10px] pt-[0px] px-[16px] bg-[#0a0d0b]">
        <!-- Loading Component -->
        <div id="loading" class="hidden fixed inset-0 z-[999999] bg-black/50 backdrop-blur-sm flex items-center justify-center">
            <svg aria-hidden="true" class="w-20 h-20 text-gray-200 animate-spin fill-green-500" viewBox="0 0 100 101" fill="none">
                <path d="M100 50.5908C100 78.2051 77.6142 100.591 50 100.591C22.3858 100.591 0 78.2051 0 50.5908C0 22.9766 22.3858 0.59082 50 0.59082C77.6142 0.59082 100 22.9766 100 50.5908ZM9.08144 50.5908C9.08144 73.1895 27.4013 91.5094 50 91.5094C72.5987 91.5094 90.9186 73.1895 90.9186 50.5908C90.9186 27.9921 72.5987 9.67226 50 9.67226C27.4013 9.67226 9.08144 27.9921 9.08144 50.5908Z" fill="currentColor"/>
                <path d="M93.9676 39.0409C96.393 38.4038 97.8624 35.9116 97.0079 33.5539C95.2932 28.8227 92.871 24.3692 89.8167 20.348C85.8452 15.1192 80.8826 10.7238 75.2124 7.41289C69.5422 4.10194 63.2754 1.94025 56.7698 1.05124C51.7666 0.367541 46.6976 0.446843 41.7345 1.27873C39.2613 1.69328 37.813 4.19778 38.4501 6.62326C39.0873 9.04874 41.5694 10.4717 44.0505 10.1071C47.8511 9.54855 51.7191 9.52689 55.5402 10.0491C60.8642 10.7766 65.9928 12.5457 70.6331 15.2552C75.2735 17.9648 79.3347 21.5619 82.5849 25.841C84.9175 28.9121 86.7997 32.2913 88.1811 35.8758C89.083 38.2158 91.5421 39.6781 93.9676 39.0409Z" fill="currentFill"/>
            </svg>
        </div>
        
        
        <div class="bg-[#171717] rounded-[16px] min-h-[80vh] w-full px-5 pt-6 md:pt-7 md:pb-12">
            <div class="max-w-7xl mx-auto">
                <!-- Campo de Saldo -->
                <div class="w-full py-3">
                    <div class="flex items-center justify-center w-full">
                        <div class="bg-gradient-to-r from-green-600 to-green-500 rounded-lg p-4 w-full max-w-md">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="bg-white/20 rounded-full p-2">
                                        <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1"></path>
                            </svg>
                        </div>
                            <div>
                                        <p class="text-white/80 text-sm font-medium">Saldo Disponível</p>
                                        <p class="text-white text-2xl font-bold" id="saldo-display">R$ <?php echo number_format($saldo_usuario, 2, ',', '.'); ?></p>
                                        </div>
                                    </div>
                                <div class="text-right">
                                    <p class="text-white/80 text-xs">Cartela: R$ <?php echo number_format($config['preco_cartela'], 2, ',', '.'); ?></p>
                                    <p class="text-white/60 text-xs">Taxa vitória: <?php echo ($taxa_vitoria * 100); ?>%</p>
                                        </div>
                                    </div>
                                </div>
                        </div>
                    </div>
                    
                <div class="w-full grid grid-cols-1 md:grid-cols-12 gap-4 py-3 pt-[0px] mt-5">
                    <!-- Game Interface -->
                    <div class="col-span-1 md:col-span-4 w-full" id="game-view">
                        <div class="relative mb-4 w-full">
                            <div class="w-full">
                                <div class="relative w-full bg-secondary border-slate-700/20 rounded-lg border-2 shadow-sm p-1.5 border-surface overflow-hidden" style="min-width: 100%; aspect-ratio: 1 / 1;">
                                    <!-- Overlay quando não comprou ainda -->
                                    <div id="purchase-overlay" class="absolute inset-0 z-30 flex flex-col items-center justify-center bg-black/80 backdrop-blur-sm rounded-lg">
                                        <!-- Imagem de fundo com blur -->
                                        <img src="https://ik.imagekit.io/3kbnnws8u/background-raspadinha.png?updatedAt=1757438996580&cache=1759630668566&v=0.14804078928496278" 
                                             alt="Background raspadinha" 
                                             class="absolute inset-0 w-full h-full object-cover opacity-40 blur-sm">
                                        
                                        <!-- Conteúdo principal -->
                                        <div class="text-center relative z-10">
                                            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-16 w-16 stroke-yellow-400 mb-4 mx-auto">
                                                <path d="M12 2C12.5523 2 13 2.44772 13 3V4.10002C16.9502 4.56329 20 7.90002 20 12C20 16.1 16.9502 19.4367 13 19.9V21C13 21.5523 12.5523 22 12 22C11.4477 22 11 21.5523 11 21V19.9C7.04978 19.4367 4 16.1 4 12C4 7.90002 7.04978 4.56329 11 4.10002V3C11 2.44772 11.4477 2 12 2Z" stroke-width="2"/>
                                                <path d="M12 7V13L15 15" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            <div class="text-white text-lg font-semibold mb-2">Compre sua cartela</div>
                                            <div class="text-white/70 text-sm">Clique em "Comprar" para começar a raspar</div>
                                        </div>
                                    </div>
                                    
                                    <!-- Overlay quando perdeu -->
                                    <div id="lose-overlay" class="absolute inset-0 z-30 flex flex-col items-center justify-center bg-black/80 backdrop-blur-sm rounded-lg hidden">
                                        <div class="text-center">
                                            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-20 w-20 stroke-red-400 mb-4 mx-auto">
                                                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zM7 13h2v-2H7v2zm4 0h2v-2h-2v2zm4 0h2v-2h-2v2z" fill="currentColor"/>
                                                <path d="M8 10h8M8 14h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                                            </svg>
                                            <div class="text-white text-xl font-bold mb-2 text-red-400">Você Perdeu! 😞</div>
                                            <div class="text-white/70 text-sm mb-4">Que pena! Tente novamente na próxima</div>
                                            <button onclick="if(!appState.isLoading) buyNewCard()" class="px-6 py-3 rounded-lg button-primary text-black hover:bg-green-600 hover:text-white transition text-sm font-semibold">
                                                <i class="fa-solid fa-play mr-2"></i>Tentar Novamente
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Overlay quando ganhou -->
                                    <div id="win-overlay" class="absolute inset-0 z-30 flex flex-col items-center justify-center bg-black/80 backdrop-blur-sm rounded-lg hidden">
                                        <div class="text-center">
                                            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-20 w-20 stroke-green-400 mb-4 mx-auto">
                                                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zM9 12l2 2 4-4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                            <div class="text-white text-xl font-bold mb-2 text-green-400">Parabéns! 🎉</div>
                                            <div class="text-white/70 text-sm mb-2">Você ganhou um prêmio!</div>
                                            <div id="prize-value" class="text-green-400 text-3xl font-bold mb-2">R$ 0,00</div>
                                            <div id="win-message" class="text-white/80 text-sm mb-4">Prêmio creditado no seu saldo!</div>
                                            <button onclick="if(!appState.isLoading) buyNewCard()" class="px-6 py-3 rounded-lg button-primary text-black hover:bg-green-600 hover:text-white transition text-sm font-semibold">
                                                <i class="fa-solid fa-play mr-2"></i>Jogar Novamente
                                            </button>
                                        </div>
                                    </div>
                                    
                                    <!-- Game Items Grid 3x3 -->
                                    <div id="game-items-container" class="grid grid-cols-3 gap-3 aspect-square">
                                        <!-- 9 items will be populated dynamically -->
                                    </div>
                                    
                                    <!-- Canvas for scratching -->
                                    <canvas id="scratchCanvas" class="absolute inset-0 z-20 rounded-lg touch-none select-none transition-opacity duration-500" style="display: none;"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 w-full">
                            <button type="button" id="buy-button" onclick="if(!appState.isLoading) buyNewCard()" class="button-primary text-black hover:text-white rounded-lg px-4 py-2 h-[46px] flex gap-2 items-center transition duration-300">
                                <i class="fa-solid fa-coin-vertical"></i><span>Comprar</span>
                                <span class="bg-black/20 rounded-md px-2 py-1 text-xs text-white/90 font-medium">
                                    <span class="text-green-400">R$</span>
                                    <span id="game-price" class="text-white"><?php echo number_format($config['preco_cartela'], 2, ',', '.'); ?></span>
                                </span>
                            </button>
                            
                            <button type="button" id="auto-reveal-btn" onclick="toggleAutoReveal()" class="hidden w-[120px] h-[46px] flex items-center justify-center gap-1 rounded-lg transition-all duration-200 bg-gray-800 hover:bg-gray-700" disabled>
                                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-5 stroke-slate-50">
                                    <path d="M6.08998 13.28H9.17998V20.48C9.17998 22.16 10.09 22.5 11.2 21.24L18.77 12.64C19.7 11.59 19.31 10.72 17.9 10.72H14.81V3.52002C14.81 1.84002 13.9 1.50002 12.79 2.76002L5.21998 11.36C4.29998 12.42 4.68998 13.28 6.08998 13.28Z" stroke-width="1.5" stroke-miterlimit="10" stroke-linecap="round" stroke-linejoin="round"></path>
                                </svg>
                            </button>
                            
                            <button type="button" id="auto-play-btn" onclick="toggleAutoPlay()" class="text-white h-[46px] w-full flex gap-2 items-center justify-center rounded-lg text-sm transition-all duration-200 bg-[#2a2a2a] hover:bg-gray-700" disabled>
                                <i class="fa-solid fa-arrows-retweet"></i>
                                <span class="hidden md:inline">Rodada Automática</span>
                                <span class="md:hidden inline">Auto</span>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Info Section -->
                    <div class="col-span-1 md:col-span-8">
                        <div class="space-y-5">
                            <div class="rounded-lg border border-gray-600/30 hidden md:block">
                                <img alt="" class="rounded-lg" src="https://raspadinha-api.venix.app/storage/raspadinhas/covers/01K1160ZJV1PNVPR9GQXCVWVWV.png">
                            </div>
                            <div class="text-card-foreground flex flex-col gap-[20px] rounded-xl border border-gray-600/30 shadow-sm p-4 flex-1">
                                <span class="flex text-2xl items-center text-white">
                                    <svg width="1em" height="1em" fill="none" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" class="inline size-6 mr-2">
                                        <path fill="currentColor" fill-rule="evenodd" d="M1.5 6.375c0-1.036.84-1.875 1.875-1.875h17.25c1.035 0 1.875.84 1.875 1.875v3.026a.75.75 0 0 1-.375.65 2.249 2.249 0 0 0 0 3.898.75.75 0 0 1 .375.65v3.026c0 1.035-.84 1.875-1.875 1.875H3.375A1.875 1.875 0 0 1 1.5 17.625v-3.026a.75.75 0 0 1 .374-.65 2.249 2.249 0 0 0 0-3.898.75.75 0 0 1-.374-.65zm15-1.125a.75.75 0 0 1 .75.75v.75a.75.75 0 0 1-1.5 0V6a.75.75 0 0 1 .75-.75Zm.75 4.5a.75.75 0 0 0-1.5 0v.75a.75.75 0 0 0 1.5 0zm-.75 3a.75.75 0 0 1 .75.75v.75a.75.75 0 0 1-1.5 0v-.75a.75.75 0 0 1 .75-.75Zm.75 4.5a.75.75 0 0 0-1.5 0V18a.75.75 0 0 0 1.5 0zM6 12a.75.75 0 0 1 .75-.75H12a.75.75 0 0 1 0 1.5H6.75A.75.75 0 0 1 6 12Zm.75 2.25a.75.75 0 0 0 0 1.5h3a.75.75 0 0 0 0-1.5z" clip-rule="evenodd"></path>
                                    </svg>
                                    Centavo da Sorte
                                </span>
                                <p class="text-sm text-[#a1a1a1]">Pressione <kbd class="pointer-events-none inline-flex h-5 select-none items-center gap-1 rounded border border-[#262626] bg-[#262626] px-1.5 font-mono text-[10px] font-medium text-[#a1a1a1] opacity-100"><span class="text-xs">Ctrl</span>R</kbd> para comprar.</p>
                                <p class="text-sm text-[#a1a1a1]">Pressione <kbd class="pointer-events-none inline-flex h-5 select-none items-center gap-1 rounded border border-[#262626] bg-[#262626] px-1.5 font-mono text-[10px] font-medium text-[#a1a1a1] opacity-100"><span class="text-xs">Ctrl</span>B</kbd> para revelar.</p>
                            </div>
                            <div class="w-full flex gap-4 rounded-lg border border-gray-600/30 p-4">
                                <div>
                                    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" class="h-[16px] fill-[#fff]">
                                        <path d="M22.0001 5.36519L22.7501 5.36519V5.36519H22.0001ZM9.4546 13.3029L9.98381 12.7714L9.4546 13.3029ZM9.4546 8.54376L9.98381 9.07521L9.4546 8.54376ZM15.4286 14.4926L14.8994 13.9612L15.4286 14.4926ZM10.6494 14.4926L10.1202 15.0241L10.6494 14.4926ZM20.5154 9.42733L21.0446 9.95878L20.5154 9.42733ZM22.0001 5.85801L21.2501 5.85801V5.85801H22.0001ZM14.5413 3.47846L14.0121 2.94701V2.94701L14.5413 3.47846ZM13.4905 16.0931L13.2315 15.3892L13.4905 16.0931ZM7.8623 10.4352L8.55803 10.7153L7.8623 10.4352ZM19.9862 8.89589L14.8994 13.9612L15.9578 15.0241L21.0446 9.95878L19.9862 8.89589ZM11.1786 13.9612L9.98381 12.7714L8.92539 13.8343L10.1202 15.0241L11.1786 13.9612ZM9.98381 9.07521L15.0705 4.00991L14.0121 2.94701L8.9254 8.01231L9.98381 9.07521ZM18.1257 2.75H18.6207V1.25H18.1257V2.75ZM21.2501 5.36519L21.2501 5.85801L22.7501 5.85802L22.7501 5.36519L21.2501 5.36519ZM18.6207 2.75C19.4383 2.75 19.9764 2.75158 20.3752 2.80497C20.7527 2.85552 20.8912 2.93987 20.976 3.02427L22.0344 1.96137C21.6242 1.55295 21.117 1.3909 20.5743 1.31824C20.0528 1.24842 19.3961 1.25 18.6207 1.25V2.75ZM22.7501 5.36519C22.7501 4.5933 22.7517 3.93861 22.6815 3.41858C22.6083 2.87664 22.445 2.37023 22.0344 1.96137L20.976 3.02427C21.0603 3.10823 21.1444 3.24483 21.195 3.61928C21.2485 4.01563 21.2501 4.55072 21.2501 5.36519H22.7501ZM9.98381 12.7714C9.40553 12.1956 9.02646 11.8158 8.78266 11.4976C8.55202 11.1966 8.51489 11.0409 8.51489 10.9233H7.01489C7.01489 11.5027 7.25938 11.9759 7.59198 12.4099C7.91142 12.8269 8.3772 13.2884 8.92539 13.8343L9.98381 12.7714ZM10.1202 15.0241C10.6684 15.57 11.1319 16.0338 11.5505 16.3518C11.9865 16.683 12.4601 16.9252 13.039 16.9252V15.4252C12.918 15.4252 12.7601 15.387 12.4579 15.1574C12.1382 14.9145 11.7569 14.537 11.1786 13.9612L10.1202 15.0241ZM21.0446 9.95878C21.7336 9.27266 22.2359 8.79124 22.4996 8.15734L21.1147 7.58125C20.9925 7.87498 20.7623 8.12304 19.9862 8.89589L21.0446 9.95878ZM21.2501 5.85801C21.2501 6.95105 21.2367 7.28785 21.1147 7.58125L22.4996 8.15734C22.7634 7.5231 22.7501 6.82826 22.7501 5.85801H21.2501ZM15.0705 4.00991C15.8463 3.23743 16.0958 3.00759 16.3919 2.88546L15.82 1.49878C15.1845 1.76089 14.7015 2.26053 14.0121 2.94701L15.0705 4.00991ZM18.1257 1.25C17.1507 1.25 16.4551 1.23682 15.82 1.49878L16.3919 2.88546C16.6884 2.76318 17.0287 2.75 18.1257 2.75V1.25ZM14.8994 13.9612C14.4537 14.4051 14.1218 14.735 13.8374 14.9802C13.5518 15.2266 13.3678 15.3391 13.2315 15.3892L13.7494 16.797C14.138 16.654 14.4843 16.4032 14.8172 16.1161C15.1513 15.8279 15.526 15.4541 15.9578 15.0241L14.8994 13.9612ZM13.2315 15.3892C13.1613 15.415 13.1008 15.4252 13.039 15.4252V16.9252C13.2865 16.9252 13.522 16.8806 13.7494 16.797L13.2315 15.3892ZM8.9254 8.01231C8.50388 8.43205 8.13652 8.79732 7.85074 9.12306C7.56633 9.44725 7.31657 9.78252 7.16658 10.1551L8.55803 10.7153C8.61357 10.5773 8.73196 10.3931 8.97831 10.1123C9.2233 9.83306 9.54933 9.50786 9.98381 9.07521L8.9254 8.01231ZM7.16658 10.1551C7.06832 10.3991 7.01489 10.6534 7.01489 10.9233H8.51489C8.51489 10.8585 8.52641 10.7938 8.55803 10.7153L7.16658 10.1551Z"></path>
                                        <path opacity="0.5" d="M7.70886 10.2825L8.23887 9.75182L8.23807 9.75103L7.70886 10.2825ZM11.4377 6.79466C11.7861 7.01864 12.2501 6.91776 12.4741 6.56932C12.6981 6.22089 12.5972 5.75686 12.2488 5.53288L11.4377 6.79466ZM11.2958 5.81187L10.8902 6.44276L10.8902 6.44276L11.2958 5.81187ZM9.06024 4.66617L9.16976 3.92421L9.06024 4.66617ZM4.79597 7.23425L5.32517 7.76571H5.32517L4.79597 7.23425ZM7.50536 4.86464L7.79249 5.5575L7.50536 4.86464ZM5.35102 8.45319L5.62702 7.75582L5.62702 7.75582L5.35102 8.45319ZM5.45822 8.49603L5.17282 9.1896L5.45822 8.49603ZM6.87303 9.45016L7.40224 8.91872H7.40224L6.87303 9.45016ZM6.79108 9.3691L6.26913 9.90769L6.79108 9.3691ZM5.0216 8.32282L4.74561 9.02019L4.74561 9.02019L5.0216 8.32282ZM13.735 16.3379L13.205 16.8685C13.2166 16.8801 13.2286 16.8913 13.2409 16.9021L13.735 16.3379ZM18.4484 11.7064C18.223 11.3589 17.7586 11.2598 17.4111 11.4851C17.0635 11.7104 16.9644 12.1748 17.1897 12.5224L18.4484 11.7064ZM18.1724 12.6595L17.5431 13.0675V13.0675L18.1724 12.6595ZM19.323 14.8857L20.0648 14.7752L19.323 14.8857ZM16.744 19.132L17.2732 19.6634L17.2732 19.6634L16.744 19.132ZM19.1237 16.434L19.8157 16.7232L19.1237 16.434ZM15.6917 19.0096L16.3882 18.7315L15.6917 19.0096ZM15.2791 18.0608L14.6217 18.4218L15.2791 18.0608ZM14.1899 16.7362L14.7191 16.2048L14.7021 16.1878L14.684 16.172L14.1899 16.7362ZM14.9015 17.4891L15.4915 17.0262L14.9015 17.4891ZM16.6709 19.2048L16.1417 18.6733L16.1417 18.6733L16.6709 19.2048ZM14.0204 15.5629C13.7273 15.2702 13.2524 15.2704 12.9597 15.5635C12.667 15.8566 12.6673 16.3315 12.9604 16.6242L14.0204 15.5629ZM7.33218 10.9663C7.62525 11.259 8.10013 11.2587 8.39284 10.9656C8.68556 10.6726 8.68527 10.1977 8.3922 9.90496L7.33218 10.9663ZM12.2488 5.53288L11.7014 5.18098L10.8902 6.44276L11.4377 6.79466L12.2488 5.53288ZM11.7014 5.18098C11.162 4.83425 10.722 4.55077 10.3423 4.34645C9.95322 4.13704 9.58257 3.98514 9.16976 3.92421L8.95073 5.40813C9.1263 5.43404 9.32436 5.50204 9.63143 5.6673C9.94793 5.83764 10.3315 6.08359 10.8902 6.44276L11.7014 5.18098ZM5.32517 7.76571C5.81542 7.27754 6.33923 6.75615 6.80949 6.32767C7.04443 6.11361 7.25705 5.931 7.43833 5.79144C7.63121 5.64296 7.74622 5.57667 7.79249 5.5575L7.21823 4.17177C6.98214 4.26961 6.73911 4.43673 6.52332 4.60285C6.29593 4.7779 6.04924 4.99111 5.79924 5.21889C5.29965 5.67409 4.75113 6.22049 4.26677 6.70279L5.32517 7.76571ZM9.16976 3.92421C8.5128 3.82724 7.83793 3.91496 7.21823 4.17177L7.79249 5.5575C8.16883 5.40154 8.56995 5.35192 8.95073 5.40813L9.16976 3.92421ZM4.74561 9.02019L5.07503 9.15056L5.62702 7.75582L5.2976 7.62544L4.74561 9.02019ZM6.34382 9.98161L7.17965 10.8139L8.23807 9.75103L7.40224 8.91872L6.34382 9.98161ZM5.07503 9.15056C5.13063 9.17256 5.15208 9.18107 5.17282 9.1896L5.74363 7.80246C5.71136 7.78918 5.67901 7.77639 5.62702 7.75582L5.07503 9.15056ZM7.40224 8.91872C7.36266 8.8793 7.33806 8.85478 7.31302 8.83052L6.26913 9.90769C6.2852 9.92326 6.30154 9.9395 6.34382 9.98161L7.40224 8.91872ZM5.17282 9.1896C5.58092 9.35754 5.95297 9.6013 6.26913 9.90769L7.31302 8.83052C6.86006 8.39155 6.3274 8.04268 5.74363 7.80246L5.17282 9.1896ZM4.26677 6.70279C3.54282 7.42368 3.79893 8.64553 4.74561 9.02019L5.2976 7.62545C5.35173 7.64687 5.36997 7.7211 5.32517 7.76571L4.26677 6.70279ZM17.1897 12.5224L17.5431 13.0675L18.8017 12.2515L18.4484 11.7064L17.1897 12.5224ZM16.2148 18.6005L16.1417 18.6733L17.2001 19.7362L17.2732 19.6634L16.2148 18.6005ZM17.5431 13.0675C17.9038 13.624 18.1507 14.0057 18.3217 14.3207C18.4875 14.6263 18.5553 14.8227 18.5811 14.9961L20.0648 14.7752C20.0034 14.3628 19.8504 13.9928 19.64 13.6052C19.4347 13.2269 19.1499 12.7886 18.8017 12.2515L17.5431 13.0675ZM17.2732 19.6634C17.7576 19.1811 18.3063 18.6349 18.7634 18.1374C18.9922 17.8884 19.2063 17.6428 19.3822 17.4163C19.5489 17.2014 19.7171 16.959 19.8157 16.7232L18.4317 16.1448C18.4127 16.1901 18.3465 16.3043 18.1973 16.4964C18.0572 16.6768 17.8739 16.8885 17.6589 17.1225C17.2286 17.5908 16.705 18.1123 16.2148 18.6005L17.2732 19.6634ZM18.5811 14.9961C18.6373 15.3735 18.5878 15.7712 18.4317 16.1448L19.8157 16.7232C20.074 16.1049 20.1624 15.4312 20.0648 14.7752L18.5811 14.9961ZM14.684 16.172L14.2291 15.7736L13.2409 16.9021L13.6958 17.3005L14.684 16.172ZM16.3882 18.7315C16.2023 18.2657 16.0876 17.9749 15.9365 17.6998L14.6217 18.4218C14.7185 18.598 14.7962 18.7892 14.9951 19.2876L16.3882 18.7315ZM13.6607 17.2677C14.0415 17.6469 14.1872 17.7938 14.3115 17.9521L15.4915 17.0262C15.2977 16.7792 15.0751 16.5593 14.7191 16.2048L13.6607 17.2677ZM15.9365 17.6998C15.8068 17.4635 15.658 17.2383 15.4915 17.0262L14.3115 17.9521C14.4275 18.1001 14.5313 18.2571 14.6217 18.4218L15.9365 17.6998ZM16.1417 18.6733C16.182 18.6332 16.236 18.6242 16.2733 18.6317C16.311 18.6392 16.3638 18.6704 16.3882 18.7315L14.9951 19.2876C15.3559 20.1916 16.5258 20.4077 17.2001 19.7362L16.1417 18.6733ZM14.265 15.8072L14.0204 15.5629L12.9604 16.6242L13.205 16.8685L14.265 15.8072ZM7.17886 10.8131L7.33218 10.9663L8.3922 9.90496L8.23887 9.75182L7.17886 10.8131Z"></path>
                                        <path d="M5.5482 13L3.85646 14.6897C3.43177 15.1139 2.74321 15.1139 2.31852 14.6897C1.89383 14.2655 1.89383 13.5778 2.31852 13.1536L2.47231 13M11.0757 18.5696L9.38395 20.2593C8.95926 20.6835 8.95926 21.3712 9.38395 21.7954C9.80864 22.2195 10.4972 22.2195 10.9219 21.7954L11.0757 21.6418M6.93603 17.1588L5.22645 18.8308" stroke-width="1.5" stroke-linecap="round"></path>
                                        <path opacity="0.5" d="M10.6329 17.1855C10.9258 16.8926 10.9258 16.4177 10.6329 16.1248C10.34 15.8319 9.86514 15.8319 9.57224 16.1248L10.6329 17.1855ZM7.46982 18.2272C7.17692 18.5201 7.17692 18.995 7.46982 19.2879C7.76271 19.5808 8.23758 19.5808 8.53048 19.2879L7.46982 18.2272ZM7.85719 14.4131C8.15009 14.1202 8.15009 13.6454 7.85719 13.3525C7.5643 13.0596 7.08943 13.0596 6.79653 13.3525L7.85719 14.4131ZM4.67963 15.4694C4.38674 15.7623 4.38674 16.2372 4.67963 16.53C4.97252 16.8229 5.4474 16.8229 5.74029 16.53L4.67963 15.4694ZM9.57224 16.1248L7.46982 18.2272L8.53048 19.2879L10.6329 17.1855L9.57224 16.1248ZM6.79653 13.3525L4.67963 15.4694L5.74029 16.53L7.85719 14.4131L6.79653 13.3525Z"></path>
                                        <path opacity="0.5" d="M12.3732 12.645C12.6667 12.3527 12.6677 11.8779 12.3754 11.5844C12.0831 11.2908 11.6083 11.2898 11.3148 11.5821L12.3732 12.645ZM10.581 14.4297L12.3732 12.645L11.3148 11.5821L9.52255 13.3668L10.581 14.4297ZM17.2888 8.0128C16.9216 8.37849 16.3248 8.37849 15.9576 8.01279L14.8992 9.07569C15.8517 10.0242 17.3947 10.0242 18.3472 9.07569L17.2888 8.0128ZM15.9576 8.01279C15.5921 7.64885 15.5921 7.06009 15.9576 6.69614L14.8992 5.63325C13.9449 6.58349 13.9449 8.12545 14.8992 9.07569L15.9576 8.01279ZM15.9576 6.69614C16.3248 6.33045 16.9216 6.33045 17.2888 6.69614L18.3472 5.63325C17.3947 4.68475 15.8517 4.68475 14.8992 5.63325L15.9576 6.69614ZM17.2888 6.69614C17.6543 7.06009 17.6543 7.64885 17.2888 8.0128L18.3472 9.07569C19.3015 8.12545 19.3015 6.58349 18.3472 5.63325L17.2888 6.69614Z"></path>
                                    </svg>
                                </div>
                                <div class="w-ful">
                                    <p class="text-primary text-sm">Reúna 3 imagens iguais e conquiste seu prêmio!</p>
                                    <p class="text-sm text-[#a1a1a1]">O valor correspondente será creditado automaticamente na sua conta.</p>
                                    <p class="text-sm text-[#a1a1a1]">Se preferir receber o produto físico, basta entrar em contato com o nosso suporte.</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Prêmios Section -->
                <div class="mt-8">
                    <h1 class="text-[20px] text-white mb-5">Prêmios da Raspadinha:</h1>
                    <div id="prizes-container" class="grid grid-cols-2 md:grid-cols-7 gap-[10px] w-full">
                        <!-- Prizes will be loaded dynamically -->
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        const gameConfig = {
            winChance: 0.0,        // Chance to win (float 0.0 to 1.0)
            maxSameItems: 2,        // Maximum identical items to prevent accidental wins
            allowGuaranteedLoss: true, // If true, ensures losing games can't accidentally win
            
            prizeProbabilities: {
                'R$ 1': 0.25,      // 25% chance to appear
                'R$ 2': 0.25,      // 25% chance to appear
                'R$ 3': 0.2,       // 20% chance to appear
                'R$ 5': 0.15,      // 15% chance to appear
                'R$ 10': 0.1,      // 10% chance to appear
                'R$ 20': 0.03,     // 3% chance to appear
                'R$ 50': 0.015,    // 1.5% chance to appear
                'R$ 100': 0.005,   // 0.5% chance to appear
                'iPhone': 0.001,  // 0.1% chance to appear
                'Samsung Galaxy': 0.001,  // 0.1% chance to appear
                'PlayStation': 0.001,     // 0.1% chance to appear
                'AirPods': 0.0005  // 0.05% chance to appear
            }
        };

        const appState = {
            isLoading: false,
            hasPurchased: false,
            isGameComplete: false,
            autoRevealEnabled: false,
            autoPlayEnabled: false,
            autoPlayInterval: null,
            gameItems: [],
            gamePrice: <?php echo $config['preco_cartela']; ?>,
            gameId: 1,
            canvas: null,
            ctx: null,
            isDrawing: false,
            scratchedPercentage: 0,
            hasWon: false,
            winningPrize: null,
            userBalance: <?php echo $saldo_usuario; ?>
        };

        function generatePrizeByProbability() {
            const random = Math.random();
            let cumulativeProbability = 0;
            
            for (const [prizeName, probability] of Object.entries(gameConfig.prizeProbabilities)) {
                cumulativeProbability += probability;
                if (random <= cumulativeProbability) {
                    return findPrizeByName(prizeName);
                }
            }
            
            return findPrizeByName('R$ 1');
        }

        function findPrizeByName(name) {
            const fullPrizeList = [
                { name: 'R$ 1', image: '/assets/images/coin/1.png', value: 'R$ 1,00', type: 'money' },
                { name: 'R$ 2', image: '/assets/images/coin/2.png', value: 'R$ 2,00', type: 'money' },
                { name: 'R$ 3', image: '/assets/images/coin/3.png', value: 'R$ 3,00', type: 'money' },
                { name: 'R$ 5', image: '/assets/images/coin/5.png', value: 'R$ 5,00', type: 'money' },
                { name: 'R$ 10', image: '/assets/images/coin/10.png', value: 'R$ 10,00', type: 'money' },
                { name: 'R$ 20', image: '/assets/images/coin/20.png', value: 'R$ 20,00', type: 'money' },
                { name: 'R$ 50', image: '/assets/images/coin/50.png', value: 'R$ 50,00', type: 'money' },
                { name: 'R$ 100', image: '/assets/images/coin/100.png', value: 'R$ 100,00', type: 'money' },
                { name: 'iPhone', image: 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?w=100&h=100&fit=crop', value: 'R$ 8.999', type: 'product' },
                { name: 'Samsung Galaxy', image: 'https://images.unsplash.com/photo-1610945265064-0e34e5519bbf?w=100&h=100&fit=crop&crop=center', value: 'R$ 4.999', type: 'product' },
                { name: 'PlayStation', image: 'https://images.unsplash.com/photo-1607853202273-797f1c22a38e?w=100&h=100&fit=crop&crop=center', value: 'R$ 3.999', type: 'product' },
                { name: 'AirPods', image: 'https://images.unsplash.com/photo-1572569511254-d8f925fe2cbb?w=100&h=100&fit=crop&crop=center', value: 'R$ 1.999', type: 'product' }
            ];
            
            return fullPrizeList.find(prize => prize.name === name) || fullPrizeList[0];
        }

        function setPrizeProbability(prizeName, probability) {
            if (probability >= 0 && probability <= 1) {
                gameConfig.prizeProbabilities[prizeName] = probability;
                
                normalizeProbabilities();
            } else {
            }
        }

        function normalizeProbabilities() {
            const totalProbability = Object.values(gameConfig.prizeProbabilities).reduce((sum, prob) => sum + prob, 0);
            
            if (totalProbability !== 1.0) {
                const factor = 1.0 / totalProbability;
                for (const prizeName in gameConfig.prizeProbabilities) {
                    gameConfig.prizeProbabilities[prizeName] *= factor;
                }
            }
        }

        function showPrizeProbabilities() {
            Object.entries(gameConfig.prizeProbabilities)
                .sort(([,a], [,b]) => b - a) // Sort by probability descending
                .forEach(([name, probability]) => {
                });
            
            const totalProbability = Object.values(gameConfig.prizeProbabilities).reduce((sum, prob) => sum + prob, 0);
        }

        function setWinChance(chance) {
            if (chance >= 0 && chance <= 1) {
                gameConfig.winChance = chance;
            } else {
            }
        }

        function setMaxSameItems(maxItems) {
            if (maxItems >= 1 && maxItems <= 3) {
                gameConfig.maxSameItems = maxItems;
            } else {
            }
        }

        function createSecureLosingGame() {
            
            const availablePrizes = [
                { name: 'R$ 1', image: '/assets/images/coin/1.png', value: 'R$ 1,00', type: 'money' },
                { name: 'R$ 2', image: '/assets/images/coin/2.png', value: 'R$ 2,00', type: 'money' },
                { name: 'R$ 3', image: '/assets/images/coin/3.png', value: 'R$ 3,00', type: 'money' },
                { name: 'R$ 5', image: '/assets/images/coin/5.png', value: 'R$ 5,00', type: 'money' }
            ];
            const safePrizes = availablePrizes.slice(0, 4);
            const gameItems = [];
            
            const prizeCounts = {};
            
            for (let i = 0; i < 9; i++) {
                let attempts = 0;
                let selectedPrize;
                
                do {
                    selectedPrize = safePrizes[Math.floor(Math.random() * safePrizes.length)];
                    attempts++;
                } while ((prizeCounts[selectedPrize.name] || 0) >= gameConfig.maxSameItems && attempts < 50);
                
                if (attempts >= 50) {
                    selectedPrize = Object.entries(prizeCounts)
                        .filter(([name, count]) => count < gameConfig.maxSameItems)
                        .sort((a, b) => a[1] - b[1])[0];
                    
                    if (selectedPrize) {
                        selectedPrize = safePrizes.find(p => p.name === selectedPrize[0]);
                    } else {
                        selectedPrize = safePrizes[0]; // Fallback
                    }
                }
                
                prizeCounts[selectedPrize.name] = (prizeCounts[selectedPrize.name] || 0) + 1;
                gameItems.push({...selectedPrize, isWinning: false});
            }
            
            const verification = {};
            gameItems.forEach(item => verification[item.name] = (verification[item.name] || 0) + 1);
            
            const hasTriplets = Object.values(verification).some(count => count >= 3);
            
            if (hasTriplets) {
                Object.entries(verification).forEach(([name, count]) => {
                    if (count >= 3) {
                        const targetItem = gameItems.findIndex(item => item.name === name);
                        if (targetItem !== -1) {
                            gameItems[targetItem] = {...safePrizes[0], isWinning: false};
                        }
                    }
                });
            }
            
            return gameItems;
        }

        function replaceSecureLosingGame() {
            return createGuaranteedLosingGame();
        }

        function createWinningGame(winningPrize) {
            
            const gameItems = [];
            const positions = getRandomPositions(3);
            
            for (let i = 0; i < 9; i++) {
                if (positions.includes(i)) {
                    gameItems.push({...winningPrize, isWinning: false});
                } else {
                    let nonWinningPrize;
                    do {
                        nonWinningPrize = generatePrizeByProbability();
                    } while (nonWinningPrize.name === winningPrize.name);
                    
                    gameItems.push({...nonWinningPrize, isWinning: false});
                }
            }
            
            return gameItems;
        }

        function verifyNoWins(gameItems) {
            const productCount = {};
            gameItems.forEach(item => {
                productCount[item.name] = (productCount[item.name] || 0) + 1;
            });
            
            const hasTriplets = Object.values(productCount).some(count => count >= 3);
            
            return {
                hasAccidentalWin: hasTriplets,
                distribution: productCount,
                triplets: Object.entries(productCount).filter(([name, count]) => count >= 3)
            };
        }

        function createGuaranteedLosingGame() {
            
            const gameItems = [];
            const prizeCounts = {};
            
            for (let i = 0; i < 9; i++) {
                const selectedPrize = generatePrizeByProbability();
                gameItems.push({...selectedPrize, isWinning: false});
                prizeCounts[selectedPrize.name] = (prizeCounts[selectedPrize.name] || 0) + 1;
            }
            
            let iterations = 0;
            while (hasAccidentalWin(gameItems) && iterations < 10) {
                iterations++;
                
                const counts = {};
                gameItems.forEach(item => counts[item.name] = (counts[item.name] || 0) + 1);
                
                for (const [prizeName, count] of Object.entries(counts)) {
                    if (count >= 3) {
                        const tripletIndex = gameItems.findIndex(item => item.name === prizeName);
                        const replacementIndex = gameItems.findIndex(item => item.name === prizeName && item !== gameItems[tripletIndex]);
                        
                        if (tripletIndex !== -1) {
                            const newPrize = generateDifferentPrize(gameItems[tripletIndex].name);
                            gameItems[tripletIndex] = {...newPrize, isWinning: false};
                            break;
                        }
                    }
                }
            }
            
            const verification = verifyNoWins(gameItems);
            
            
            return gameItems;
        }

        function hasAccidentalWin(gameItems) {
            const counts = {};
            gameItems.forEach(item => counts[item.name] = (counts[item.name] || 0) + 1);
            return Object.values(counts).some(count => count >= 3);
        }

        function generateDifferentPrize(excludePrizeName) {
            let attempts = 0;
            do {
                const prize = generatePrizeByProbability();
                if (prize.name !== excludePrizeName) {
                    return prize;
                }
                attempts++;
            } while (attempts < 20);
            
            return findPrizeByName('R$ 1');
        }

        function showLoading(show = true) {
            const loading = document.getElementById('loading');
            if (show) {
                loading.classList.remove('hidden');
            } else {
                loading.classList.add('hidden');
            }
            appState.isLoading = show;
            
            const gameContainer = document.getElementById('game-container');
            const buyButton = document.getElementById('buy-button');
            const autoRevealBtn = document.getElementById('auto-reveal-btn');
            const gameItemsContainer = document.getElementById('game-items-container');
            
            if (show) {
                if (gameContainer) {
                    gameContainer.style.pointerEvents = 'none';
                    gameContainer.style.opacity = '0.5';
                }
                if (gameItemsContainer) {
                    gameItemsContainer.style.pointerEvents = 'none';
                    gameItemsContainer.style.opacity = '0.5';
                }
                if (buyButton) {
                    buyButton.disabled = true;
                    buyButton.style.opacity = '0.5';
                    buyButton.style.pointerEvents = 'none';
                }
                if (autoRevealBtn) {
                    autoRevealBtn.disabled = true;
                    autoRevealBtn.style.opacity = '0.5';
                    autoRevealBtn.style.pointerEvents = 'none';
                }
                
                if (appState.canvas) {
                    appState.canvas.style.display = 'none';
                    appState.canvas.style.pointerEvents = 'none';
                    appState.canvas.style.opacity = '0';
                    appState.canvas.style.zIndex = '-1';
                }
                
                removeCanvasEventListeners();
                
                addGlobalBlockOverlay();
            } else {
                if (gameContainer) {
                    gameContainer.style.pointerEvents = 'auto';
                    gameContainer.style.opacity = '1';
                }
                if (gameItemsContainer) {
                    gameItemsContainer.style.pointerEvents = 'auto';
                    gameItemsContainer.style.opacity = '1';
                }
                if (buyButton) {
                    buyButton.disabled = false;
                    buyButton.style.opacity = '1';
                    buyButton.style.pointerEvents = 'auto';
                }
                if (autoRevealBtn) {
                    autoRevealBtn.disabled = false;
                    autoRevealBtn.style.opacity = '1';
                    autoRevealBtn.style.pointerEvents = 'auto';
                }
                
                if (appState.canvas && appState.hasPurchased) {
                    appState.canvas.style.pointerEvents = 'auto';
                    appState.canvas.style.opacity = '1';
                }
                
                addCanvasEventListeners();
                
                removeGlobalBlockOverlay();
            }
        }
        
        function addGlobalBlockOverlay() {
            let overlay = document.getElementById('global-block-overlay');
            if (!overlay) {
                overlay = document.createElement('div');
                overlay.id = 'global-block-overlay';
                overlay.style.cssText = `
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100%;
                    background: rgba(0, 0, 0, 0.1);
                    z-index: 9999;
                    pointer-events: auto;
                `;
                document.body.appendChild(overlay);
            }
        }
        
        function removeGlobalBlockOverlay() {
            const overlay = document.getElementById('global-block-overlay');
            if (overlay) {
                overlay.remove();
            }
        }
        
        function removeCanvasEventListeners() {
            if (!appState.canvas) return;
            
            appState.canvas.removeEventListener('mousedown', startScratch);
            appState.canvas.removeEventListener('mousemove', scratch);
            appState.canvas.removeEventListener('mouseup', stopScratch);
            appState.canvas.removeEventListener('mouseleave', stopScratch);
            appState.canvas.removeEventListener('touchstart', startScratch);
            appState.canvas.removeEventListener('touchmove', scratch);
            appState.canvas.removeEventListener('touchend', stopScratch);
        }
        
        function addCanvasEventListeners() {
            if (!appState.canvas) return;
            
            if (!appState.isLoading) {
                appState.canvas.addEventListener('mousedown', startScratch);
                appState.canvas.addEventListener('mousemove', scratch);
                appState.canvas.addEventListener('mouseup', stopScratch);
                appState.canvas.addEventListener('mouseleave', stopScratch);
                appState.canvas.addEventListener('touchstart', startScratch);
                appState.canvas.addEventListener('touchmove', scratch);
                appState.canvas.addEventListener('touchend', stopScratch);
            }
        }



        function atualizarSaldoDisplay() {
            const saldoElement = document.getElementById('saldo-display');
            if (saldoElement) {
                saldoElement.textContent = `R$ ${appState.userBalance.toFixed(2).replace('.', ',')}`;
            }
        }

        async function loadPrizes() {
            try {
                const response = await fetch('', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'acao=buscar_premios&slug=centavo-da-sorte'
                });
                
                const result = await response.json();
                
                if (result.success && result.data.premios) {
                    const prizes = result.data.premios;
                    const container = document.getElementById('prizes-container');
                    
                    container.innerHTML = prizes.map(prize => `
                        <div class="group flex flex-col bg-[#262626] bg-gradient-to-t from-[#29e5041f] from-[0%] to-[#262626] to-[35%] p-[12px] rounded-[10px] cursor-pointer aspect-square transition duration-300">
                            <div class="flex justify-center">
                                <img src="${prize.image}" alt="prêmio" class="w-10 h-10 object-contain" onerror="this.src='/assets/images/coin/BRL.png'" />
                            </div>
                            <div class="mb-2">
                                <p class="text-sm text-white font-semibold line-clamp-1" title="${prize.name}">${prize.name}</p>
                            </div>
                            <div class="py-[4px] px-[6px] w-fit rounded-[6px] bg-[#fff] font-medium text-[#000] text-center text-[14px]">
                                R$ ${prize.amount.toLocaleString('pt-BR', {minimumFractionDigits: 2})}
                            </div>
                        </div>
                    `).join('');
                    
                    gameConfig.prizeProbabilities = result.data.prizeProbabilities;
                    
                } else {
                    loadPrizesFallback();
                }
            } catch (error) {
                loadPrizesFallback();
            }
        }
        
        function loadPrizesFallback() {
            const prizes = [
                { name: 'Nota R$ 1', image: '/assets/images/coin/1.png', value: 'R$ 1,00', type: 'money' },
                { name: 'Nota R$ 2', image: '/assets/images/coin/2.png', value: 'R$ 2,00', type: 'money' },
                { name: 'Nota R$ 3', image: '/assets/images/coin/3.png', value: 'R$ 3,00', type: 'money' },
                { name: 'Nota R$ 5', image: '/assets/images/coin/5.png', value: 'R$ 5,00', type: 'money' },
                { name: 'Nota R$ 10', image: '/assets/images/coin/10.png', value: 'R$ 10,00', type: 'money' },
                { name: 'Nota R$ 20', image: '/assets/images/coin/20.png', value: 'R$ 20,00', type: 'money' },
                { name: 'Nota R$ 50', image: '/assets/images/coin/50.png', value: 'R$ 50,00', type: 'money' },
                { name: 'Nota R$ 100', image: '/assets/images/coin/100.png', value: 'R$ 100,00', type: 'money' },
                { name: 'iPhone 15 Pro', image: 'https://images.unsplash.com/photo-1695048133142-1a20484d2569?w=100&h=100&fit=crop&crop=center', value: 'R$ 8.999', type: 'product' },
                { name: 'Samsung Galaxy S24', image: 'https://images.unsplash.com/photo-1610945265064-0e34e5519bbf?w=100&h=100&fit=crop&crop=center', value: 'R$ 4.999', type: 'product' },
                { name: 'PlayStation 5', image: 'https://images.unsplash.com/photo-1607853202273-797f1c22a38e?w=100&h=100&fit=crop&crop=center', value: 'R$ 3.999', type: 'product' },
                { name: 'AirPods Pro', image: 'https://images.unsplash.com/photo-1572569511254-d8f925fe2cbb?w=100&h=100&fit=crop&crop=center', value: 'R$ 1.999', type: 'product' }
            ];
            
            const container = document.getElementById('prizes-container');
            container.innerHTML = prizes.map(prize => `
                <div class="group flex flex-col bg-[#262626] bg-gradient-to-t from-[#29e5041f] from-[0%] to-[#262626] to-[35%] p-[12px] rounded-[10px] cursor-pointer aspect-square transition duration-300">
                    <div class="flex justify-center">
                        <img src="${prize.image}" alt="prêmio" class="w-10 h-10 object-contain" onerror="this.src='/assets/images/coin/BRL.png'" />
                    </div>
                    <div class="mb-2">
                        <p class="text-sm text-white font-semibold line-clamp-1" title="${prize.name}">${prize.name}</p>
                    </div>
                    <div class="py-[4px] px-[6px] w-fit rounded-[6px] bg-[#fff] font-medium text-[#000] text-center text-[14px]">
                        ${prize.value}
                    </div>
                </div>
            `).join('');
        }

        function initScratchCard() {
            
            appState.canvas = document.getElementById('scratchCanvas');
            if (!appState.canvas) {
                return;
            }
            
            appState.ctx = appState.canvas.getContext('2d', { willReadFrequently: true });
            
            if (appState.hasPurchased && !appState.isGameComplete) {
                setupCanvas();
            }
            
            addEventListeners();
        }

        function setupCanvas() {
            if (!appState.hasPurchased || !appState.canvas) {
                console.log('setupCanvas: Não executado - hasPurchased:', appState.hasPurchased, 'canvas:', !!appState.canvas);
                return;
            }
            
            const parentElement = appState.canvas.parentElement;
            const rect = parentElement.getBoundingClientRect();
            console.log('setupCanvas: Configurando canvas com dimensões:', rect.width, 'x', rect.height);
            
            appState.canvas.width = rect.width;
            appState.canvas.height = rect.height;
            appState.canvas.style.width = rect.width + 'px';
            appState.canvas.style.height = rect.height + 'px';
            appState.canvas.style.display = 'block';
            appState.canvas.style.position = 'absolute';
            appState.canvas.style.top = '0';
            appState.canvas.style.left = '0';
            appState.canvas.style.zIndex = '20';  // Above prizes (aumentado para garantir que fique por cima)
            
            console.log('setupCanvas: Canvas configurado:', {
                width: appState.canvas.width,
                height: appState.canvas.height,
                display: appState.canvas.style.display,
                zIndex: appState.canvas.style.zIndex
            });
            
            if (!appState.ctx) {
                console.error('setupCanvas: Contexto do canvas não encontrado!');
                return;
            }
            
            appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
            
            loadScratchImageImmediate();
        }

        function loadScratchImage() {
            
            const scratchImage = new Image();
            scratchImage.crossOrigin = 'anonymous';
            
            const imageUrl = 'https://ik.imagekit.io/3kbnnws8u/background-raspadinha.png?updatedAt=1757438996580&cache=' + Date.now() + '&v=' + Math.random();
            
            scratchImage.onload = () => {
                
                try {
                    appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
                    
                    appState.ctx.drawImage(
                        scratchImage, 
                        0, 0, scratchImage.naturalWidth, scratchImage.naturalHeight,  // Source rect
                        0, 0, appState.canvas.width, appState.canvas.height            // Destination rect
                    );
                    
                    if (!appState.isLoading) {
                        appState.canvas.style.pointerEvents = 'auto';
                    } else {
                        appState.canvas.style.pointerEvents = 'none';
                    }
                    
                    appState.canvas.style.setProperty('background-color', 'transparent');
                    
                    setTimeout(() => {
                        const imageData = appState.ctx.getImageData(0, 0, appState.canvas.width, appState.canvas.height);
                        
                        let meaningfulPixels = 0;
                        const samplePoints = [
                            {x: appState.canvas.width * 0.2, y: appState.canvas.height * 0.2},
                            {x: appState.canvas.width * 0.5, y: appState.canvas.height * 0.3},
                            {x: appState.canvas.width * 0.8, y: appState.canvas.height * 0.5},
                            {x: appState.canvas.width * 0.3, y: appState.canvas.height * 0.7},
                            {x: appState.canvas.width * 0.7, y: appState.canvas.height * 0.8}
                        ];
                        
                        samplePoints.forEach(point => {
                            const pixelIndex = ((Math.floor(point.y) * appState.canvas.width) + Math.floor(point.x)) * 4;
                            if (pixelIndex < imageData.data.length) {
                                const r = imageData.data[pixelIndex];
                                const g = imageData.data[pixelIndex + 1];
                                const b = imageData.data[pixelIndex + 2];
                                const a = imageData.data[pixelIndex + 3];
                                
                                if (a > 50 && (r > 20 || g > 20 || b > 20)) {
                                    meaningfulPixels++;
                                }
                            }
                        });
                        
                        
                        if (meaningfulPixels >= 3) {
                            
                            setTimeout(() => {
                                renderGameItems();
                                showGameItems();
                            }, 100);
                            
                        } else {
                            drawFallbackCover();
                            
                            setTimeout(() => {
                                renderGameItems();
                                showGameItems();
                            }, 100);
                        }
                    }, 200);
                    
                } catch (err) {
                    drawFallbackCover();
                    
                    setTimeout(() => {
                        renderGameItems();
                        showGameItems();
                    }, 100);
                }
            };
            
            scratchImage.onerror = (error) => {
                drawFallbackCover();
                
                setTimeout(() => {
                    renderGameItems();
                    showGameItems();
                }, 200);
            };
            
            
            scratchImage.src = imageUrl;
            
            setTimeout(() => {
                if (!scratchImage.complete || scratchImage.naturalWidth === 0) {
                    const altUrl = imageUrl.replace('&cache=', '&retry=');
                    scratchImage.src = altUrl;
                }
            }, 1500);
            
            setTimeout(() => {
                if (!scratchImage.complete || scratchImage.naturalWidth === 0) {
                    appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
                    drawFallbackCover();
                    
                    setTimeout(() => {
                        renderGameItems();
                        showGameItems();
                    }, 100);
                }
            }, 5000);
            
        }
        
        function loadScratchImageImmediate() {
            appState.canvas.style.display = 'block';
            appState.canvas.style.opacity = '1';
            appState.canvas.style.zIndex = '20';
            appState.canvas.style.pointerEvents = 'auto';
            
            const scratchImage = new Image();
            
            scratchImage.crossOrigin = 'anonymous';
            
            const imageUrl = 'https://ik.imagekit.io/3kbnnws8u/background-raspadinha.png?updatedAt=1757438996580&cache=1760147799882&v=0.17868009884633373';
            
            scratchImage.onload = () => {
                try {
                    console.log('Imagem carregada com sucesso!', scratchImage.naturalWidth, 'x', scratchImage.naturalHeight);
                    console.log('Canvas dimensions:', appState.canvas.width, 'x', appState.canvas.height);
                    
                    appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
                    
                    appState.ctx.drawImage(
                        scratchImage, 
                        0, 0, scratchImage.naturalWidth, scratchImage.naturalHeight,  // Source rect
                        0, 0, appState.canvas.width, appState.canvas.height            // Destination rect
                    );
                    
                    appState.canvas.style.setProperty('background-color', 'transparent');
                    
                    console.log('Imagem desenhada no canvas com sucesso!');
                    
                } catch (error) {
                    console.error('Erro ao desenhar imagem da raspadinha:', error);
                    drawFallbackCover();
                }
            };
            
            scratchImage.onerror = (error) => {
                console.error('Erro ao carregar imagem da raspadinha:', error);
                console.log('Tentando fallback...');
                
                const fallbackImage = new Image();
                fallbackImage.onload = () => {
                    try {
                        appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
                        appState.ctx.drawImage(
                            fallbackImage, 
                            0, 0, fallbackImage.naturalWidth, fallbackImage.naturalHeight,
                            0, 0, appState.canvas.width, appState.canvas.height
                        );
                        appState.canvas.style.setProperty('background-color', 'transparent');
                    } catch (fallbackError) {
                        console.error('Erro no fallback também:', fallbackError);
                        drawFallbackCover();
                    }
                };
                fallbackImage.onerror = () => {
                    console.error('Fallback também falhou, usando cor sólida');
                    drawFallbackCover();
                };
                fallbackImage.src = imageUrl;
            };
            
            scratchImage.src = imageUrl;
        }

        function hideGameItems() {
            const container = document.getElementById('game-items-container');
            if (container) {
                container.style.display = 'grid';
                container.style.opacity = '1'; // Items are there but will be covered by canvas
            }
        }

        function showGameItems() {
            const container = document.getElementById('game-items-container');
            if (container) {
                container.style.display = 'grid';
                container.style.opacity = '1';
            }
        }

        function drawLoadingBackground() {
            
            try {
                appState.ctx.fillStyle = '#374151';
                appState.ctx.fillRect(0, 0, appState.canvas.width, appState.canvas.height);
                
                appState.ctx.fillStyle = '#ffffff';
                appState.ctx.font = 'bold 24px Arial';
                appState.ctx.textAlign = 'center';
                appState.ctx.textBaseline = 'middle';
                appState.ctx.fillText('CARREGANDO...', appState.canvas.width / 2, appState.canvas.height / 2);
                
                
            } catch (err) {
            }
        }

        function drawFallbackCover() {
            try {
                
                appState.ctx.clearRect(0, 0, appState.canvas.width, appState.canvas.height);
                
                appState.ctx.fillStyle = '#1f2937';
                appState.ctx.fillRect(0, 0, appState.canvas.width, appState.canvas.height);
                
                const gradient = appState.ctx.createLinearGradient(0, 0, appState.canvas.width, appState.canvas.height);
                gradient.addColorStop(0, '#2d3748');
                gradient.addColorStop(0.5, '#4a5568');
                gradient.addColorStop(1, '#1a202c');
                appState.ctx.fillStyle = gradient;
                appState.ctx.fillRect(0, 0, appState.canvas.width, appState.canvas.height);
                
                for (let x = 0; x < appState.canvas.width; x += 20) {
                    for (let y = 0; y < appState.canvas.height; y += 20) {
                        appState.ctx.fillStyle = `rgba(75, 85, 99, ${0.1 + Math.random() * 0.2})`;
                        appState.ctx.fillRect(x, y, 18, 18);
                    }
                }
                
                appState.ctx.fillStyle = '#f7fafc';
                appState.ctx.font = 'bold 28px Arial';
                appState.ctx.textAlign = 'center';
                appState.ctx.textBaseline = 'middle';
                
                appState.ctx.shadowColor = 'rgba(0, 0, 0, 0.8)';
                appState.ctx.shadowBlur = 4;
                appState.ctx.shadowOffsetX = 2;
                appState.ctx.shadowOffsetY = 2;
                
                appState.ctx.fillText('RASPE AQUI', appState.canvas.width / 2, appState.canvas.height / 2 - 20);
                
                appState.ctx.shadowColor = 'transparent';
                appState.ctx.fillStyle = '#a0aec0';
                appState.ctx.font = '16px Arial';
                appState.ctx.fillText('Revele os prêmios!', appState.canvas.width / 2, appState.canvas.height / 2 + 20);
                
                for (let i = 0; i < 15; i++) {
                    const x = Math.random() * appState.canvas.width;
                    const y = Math.random() * appState.canvas.height;
                    const size = 8 + Math.random() * 12;
                    
                    appState.ctx.beginPath();
                    appState.ctx.arc(x, y, size, 0, Math.PI * 2);
                    appState.ctx.fillStyle = 'rgba(251, 191, 36, 0.6)';
                    appState.ctx.fill();
                    appState.ctx.strokeStyle = 'rgba(251, 191, 36, 0.9)';
                    appState.ctx.lineWidth = 2;
                    appState.ctx.stroke();
                }
                
                appState.ctx.strokeStyle = '#4a5568';
                appState.ctx.lineWidth = 10;
                appState.ctx.strokeRect(5, 5, appState.canvas.width - 10, appState.canvas.height - 10);
                
                
                const testImageData = appState.ctx.getImageData(0, 0, appState.canvas.width, appState.canvas.height);
                let hasContent = false;
                for (let i = 3; i < Math.min(testImageData.data.length, 10000); i += 40) {
                    if (testImageData.data[i] > 0) {
                        hasContent = true;
                        break;
                    }
                }
                
            } catch (err) {
                appState.ctx.fillStyle = '#2d3748';
                appState.ctx.fillRect(0, 0, appState.canvas.width, appState.canvas.height);
            }
        }

        function addEventListeners() {
            if (!appState.canvas) return;
            
            addCanvasEventListeners();
            
            document.addEventListener('keydown', (e) => {
                if (!e.ctrlKey) return;
                e.preventDefault();
                
                if (appState.isLoading) {
                    return;
                }
                
                switch(e.key) {
                    case 'b':
                        toggleAutoReveal();
                        break;
                    case 'r':
                        buyNewCard();
                        break;
                }
            });
        }

        function startScratch(e) {
            
            if (appState.isGameComplete || appState.isLoading) {
                return;
            }
            
            if (!appState.hasPurchased) {
                return;
            }
            
            if (appState.autoRevealEnabled) {
                if (appState.scratchedPercentage >= 90) {
                    revealAll();
                }
                return;
            }
            
            appState.isDrawing = true;
            scratch(e);
        }

        function scratch(e) {
            if (!appState.isDrawing || appState.isGameComplete || appState.isLoading) {
                return;
            }
            
            e.preventDefault();
            
            if (!appState.canvas || !appState.ctx) {
                return;
            }
            
            const rect = appState.canvas.getBoundingClientRect();
            let x, y;
            
            if (e.type.startsWith('touch')) {
                x = e.touches[0].clientX - rect.left;
                y = e.touches[0].clientY - rect.top;
            } else {
                x = e.clientX - rect.left;
                y = e.clientY - rect.top;
            }
            
            const scaledX = (x / rect.width) * appState.canvas.width;
            const scaledY = (y / rect.height) * appState.canvas.height;
            
            
            try {
                appState.ctx.globalCompositeOperation = 'destination-out';
                appState.ctx.beginPath();
                appState.ctx.arc(scaledX, scaledY, 25, 0, 2 * Math.PI);
                appState.ctx.fill();
            } catch (scratchError) {
                
                try {
                    appState.ctx.globalCompositeOperation = 'source-over';
                    appState.ctx.clearRect(scaledX - 15, scaledY - 15, 30, 30);
                } catch (altError) {
                }
            }
            
            setTimeout(() => checkScratchedPercentage(), 100);
        }

        function stopScratch() {
            appState.isDrawing = false;
        }

        function updateScratchProgress(percentage) {
            let progressIndicator = document.getElementById('scratch-progress');
            if (!progressIndicator) {
                progressIndicator = document.createElement('div');
                progressIndicator.id = 'scratch-progress';
                progressIndicator.style.cssText = `
                    position: absolute;
                    top: 10px;
                    right: 10px;
                    background: rgba(0, 0, 0, 0.8);
                    color: white;
                    padding: 8px 12px;
                    border-radius: 8px;
                    font-size: 14px;
                    font-weight: bold;
                    z-index: 30;
                    pointer-events: none;
                `;
                document.getElementById('game-view').appendChild(progressIndicator);
            }
            
            if (percentage < 50) {
                progressIndicator.style.color = '#ff6b6b';
                progressIndicator.textContent = `Raspe mais! ${percentage.toFixed(1)}%`;
            } else if (percentage < 90) {
                progressIndicator.style.color = '#ffd93d';
                progressIndicator.textContent = `Continue! ${percentage.toFixed(1)}%`;
            } else if (percentage < 98) {
                progressIndicator.style.color = '#6bcf7f';
                progressIndicator.textContent = `Quase lá! ${percentage.toFixed(1)}%`;
            } else {
                progressIndicator.style.color = '#4ecdc4';
                progressIndicator.textContent = `Complete! ${percentage.toFixed(1)}%`;
            }
            
            setTimeout(() => {
                if (!appState.isDrawing && percentage < 98) {
                    progressIndicator.style.opacity = '0.3';
                }
            }, 3000);
        }

        function checkScratchedPercentage() {
            try {
                if (!appState.ctx || !appState.canvas) {
                    return;
                }
                
                const imageData = appState.ctx.getImageData(0, 0, appState.canvas.width, appState.canvas.height);
                const pixels = imageData.data;
                let transparentPixels = 0;
                let totalPixels = pixels.length / 4;
                
                
                for (let i = 3; i < pixels.length; i += 4) {
                    if (pixels[i] === 0) {
                        transparentPixels++;
                    }
                }
                
                const scratchingPixelThreshold = Math.floor(totalPixels * 0.05); // 5% mínimo
                
                appState.scratchedPercentage = (transparentPixels / totalPixels) * 100;
                
                console.log(`Progresso de raspagem: ${appState.scratchedPercentage.toFixed(2)}%`);
                
                updateScratchProgress(appState.scratchedPercentage);
                
                if (appState.scratchedPercentage > 98 && !appState.isGameComplete) {
                    console.log('98% raspado - revelando jogo!');
                    revealAll();
                }
            } catch (error) {
                if (!appState.isGameComplete) {
                    revealAll();
                }
            }
        }

        function revealAll() {
            
            if (appState.isGameComplete) {
                return;
            }
            
            if (appState.scratchedPercentage < 90) {
                console.log('Ainda não raspou o suficiente:', appState.scratchedPercentage.toFixed(2) + '%');
                return;
            }
            
            appState.isGameComplete = true;
            
            if (appState.canvas) {
                appState.canvas.style.opacity = '0';
                
                setTimeout(() => {
                    appState.canvas.style.display = 'none';
                    appState.canvas.style.zIndex = '-1';
                }, 500);
            }
            
            processScratchResult();
        }

        function toggleAutoReveal() {
            if (!appState.hasPurchased || appState.isGameComplete) return;
            
            appState.autoRevealEnabled = !appState.autoRevealEnabled;
            const btn = document.getElementById('auto-reveal-btn');
            
            if (appState.autoRevealEnabled) {
                btn.classList.remove('bg-gray-800', 'hover:bg-gray-700');
                btn.classList.add('bg-green-600', 'hover:bg-green-700');
                
                if (appState.scratchedPercentage >= 90) {
                    revealAll();
                }
            } else {
                btn.classList.remove('bg-green-600', 'hover:bg-green-700');
                btn.classList.add('bg-gray-800', 'hover:bg-gray-700');
            }
        }

        function toggleAutoPlay() {
            appState.autoPlayEnabled = !appState.autoPlayEnabled;
            const btn = document.getElementById('auto-play-btn');
            const icon = btn.querySelector('i');
            
            if (appState.autoPlayEnabled) {
                btn.classList.remove('bg-[#2a2a2a]', 'hover:bg-gray-700');
                btn.classList.add('bg-green-600', 'hover:bg-green-700');
                icon.classList.add('animate-spin');
                appState.autoRevealEnabled = true;
                
                if (!appState.hasPurchased && appState.isGameComplete) {
                    startAutoPlay();
                } else if (!appState.hasPurchased) {
                    buyNewCard();
                }
            } else {
                btn.classList.remove('bg-green-600', 'hover:bg-green-700');
                btn.classList.add('bg-[#2a2a2a]', 'hover:bg-gray-700');
                icon.classList.remove('animate-spin');
                
                if (appState.autoPlayInterval) {
                    clearTimeout(appState.autoPlayInterval);
                    appState.autoPlayInterval = null;
                }
            }
        }

        function updateUIAfterGameEnd() {
            
            document.getElementById('purchase-overlay').classList.add('hidden');
            document.getElementById('lose-overlay').classList.add('hidden');
            
            document.getElementById('auto-reveal-btn').classList.add('hidden');
            
            appState.autoRevealEnabled = false;
            const autoRevealBtn = document.getElementById('auto-reveal-btn');
            autoRevealBtn.classList.remove('bg-green-600', 'hover:bg-green-700');
            autoRevealBtn.classList.add('bg-gray-800', 'hover:bg-gray-700');
            
            const autoPlayBtn = document.getElementById('auto-play-btn');
            const icon = autoPlayBtn.querySelector('i');
            
            if (!appState.autoPlayEnabled) {
                document.getElementById('buy-button').classList.remove('hidden');
            } else {
                document.getElementById('buy-button').classList.add('hidden');
            }
            
        }

        function prepareForNextGame() {
            
            document.getElementById('purchase-overlay').classList.add('hidden');
            
            document.getElementById('buy-button').classList.remove('hidden');
            
            document.getElementById('auto-reveal-btn').classList.add('hidden');
            
        }

        function startAutoPlay() {
            if (!appState.autoPlayEnabled) return;
            
            if (appState.userBalance < appState.gamePrice) {
                appState.autoPlayEnabled = false;
                const btn = document.getElementById('auto-play-btn');
                btn.classList.remove('bg-green-600', 'hover:bg-green-700');
                btn.classList.add('bg-[#2a2a2a]', 'hover:bg-gray-700');
                return;
            }
            
            buyNewCard();
        }


        async function buyNewCard() {
            if (appState.isLoading) {
                return;
            }
            
            if (appState.isGameComplete) {
                document.getElementById('win-overlay').classList.add('hidden');
                document.getElementById('lose-overlay').classList.add('hidden');
                
                resetGame();
                
                setTimeout(async () => {
                    await purchaseScratchCard();
                }, 100);
                return;
            }
            
            if (appState.hasPurchased && !appState.isGameComplete) {
                return;
            }
            
            if (!appState.hasPurchased) {
                await purchaseScratchCard();
            }
        }

        async function purchaseScratchCard() {
            try {
                const formData = new FormData();
                formData.append('acao', 'comprar_cartela');
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    appState.hasPurchased = true;
                    appState.gameItems = result.data.jogo;
                    appState.userBalance = result.data.saldo;
                    
                    appState.gameData = {
                        is_winner: result.data.is_winner,
                        prize_amount: result.data.prize_amount,
                        prize: result.data.prize
                    };
                    
                    document.getElementById('purchase-overlay').classList.add('hidden');
                    document.getElementById('buy-button').classList.add('hidden');
                    document.getElementById('auto-reveal-btn').classList.remove('hidden');
                    
                    atualizarSaldoDisplay();
                    
                    setupCanvas();
                    
                    renderGameItems();
                    showGameItems();
                    
                } else {
                    alert('Erro ao comprar cartela: ' + (result.message || 'Erro desconhecido'));
                }
            } catch (error) {
                alert('Erro de conexão ao comprar cartela: ' + error.message);
            }
        }

        async function processarVitoriaBackend(winningPrize) {
            try {
                const formData = new FormData();
                formData.append('acao', 'processar_vitoria');
                formData.append('premio', JSON.stringify(winningPrize));
                
                const response = await fetch('', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    appState.userBalance = result.data.saldo;
                    atualizarSaldoDisplay();
                    
                    const winMessage = document.getElementById('win-message');
                    if (winMessage) {
                        winMessage.textContent = result.message;
                    }
                    
                    const prizeValue = document.getElementById('prize-value');
                    if (prizeValue) {
                        prizeValue.textContent = 'R$ ' + result.data.valor.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                    }
                    
                } else {
                    alert('Erro ao processar vitória: ' + result.message);
                }
            } catch (error) {
                alert('Erro de conexão ao processar vitória');
            }
        }


        function getRandomPositions(count) {
            const positions = [];
            while (positions.length < count) {
                const pos = Math.floor(Math.random() * 9);
                if (!positions.includes(pos)) {
                    positions.push(pos);
                }
            }
            return positions;
        }

        function renderGameItems() {
            const container = document.getElementById('game-items-container');
            
   	        const itemsToRender = [...appState.gameItems];
            while (itemsToRender.length < 9) {
                itemsToRender.push({
                    name: 'Vazio',
                    image: '/assets/images/coin/transparent.png',
                    value: '',
                    type: 'empty',
                    isWinning: false
                });
            }
            
            container.innerHTML = itemsToRender.slice(0, 9).map((item, index) => `
                <div class="flex items-center justify-center rounded-lg shadow group border-2 bg-gray-900/70 overflow-hidden relative transition-all duration-300 ${item.isWinning ? 'border-green-500 ring-2 ring-green-400 bg-green-900/30' : 'border-slate-700/20'}" style="aspect-ratio: 1 / 1;">
                    ${item.type !== 'empty' ? `
                        <div class="flex flex-col items-center justify-center p-1 w-full h-full">
                            <img src="${item.image}" alt="${item.name}" class="max-w-[60%] max-h-[50%] object-contain drop-shadow mb-1" loading="lazy" onerror="this.src='/assets/images/coin/BRL.png'">
                            <span class="text-xs ${item.type === 'money' || item.type === 'voucher' ? 'text-green-400' : 'text-white/60'} font-bold text-center">${item.value}</span>
                        </div>
                    ` : `
                        <div class="w-full h-full bg-gray-800/50"></div>
                    `}
                </div>
            `).join('');
        }

        function processScratchResult() {
            if (appState.canvas) {
                appState.canvas.style.display = 'none';
                appState.canvas.style.opacity = '0';
                appState.canvas.style.zIndex = '-1';
            }
            
            if (appState.gameData && appState.gameData.is_winner !== undefined) {
                appState.hasWon = appState.gameData.is_winner;
                appState.winningPrize = appState.gameData.prize;
                appState.isGameComplete = true;
                appState.hasPurchased = false;
                
                renderGameItems();
                
                updateUIAfterGameEnd();
                
                if (appState.hasWon) {
                    processarVitoriaBackend(appState.gameData.prize);
                    
                    setTimeout(() => {
                        document.getElementById('purchase-overlay').classList.add('hidden');
                        document.getElementById('win-overlay').classList.remove('hidden');
                    }, 500);
                } else {
                    setTimeout(() => {
                        document.getElementById('purchase-overlay').classList.add('hidden');
                        document.getElementById('lose-overlay').classList.remove('hidden');
                    }, 500);
                }
            } else {
            const productCount = {};
            appState.gameItems.forEach(item => {
                if (item.name && item.name !== 'Vazio') {
                    productCount[item.name] = (productCount[item.name] || 0) + 1;
                }
            });
            
            let hasWon = false;
            let winningPrize = null;
            
            for (const productName in productCount) {
                if (productCount[productName] >= 3) {
                    hasWon = true;
                    
                    appState.gameItems.forEach(item => {
                        if (item.name === productName) {
                            item.isWinning = true;
                        }
                    });
                    
                    winningPrize = appState.gameItems.find(item => item.name === productName);
                    break;
                }
            }
            
            appState.hasWon = hasWon;
            appState.winningPrize = winningPrize;
            appState.isGameComplete = true;
            appState.hasPurchased = false;
            
            renderGameItems();
            
            updateUIAfterGameEnd();
            
            if (hasWon) {
                    processarVitoriaBackend(winningPrize);
                    
                setTimeout(() => {
                    document.getElementById('purchase-overlay').classList.add('hidden');
                    document.getElementById('win-overlay').classList.remove('hidden');
                }, 500);
            } else {
                setTimeout(() => {
                    document.getElementById('purchase-overlay').classList.add('hidden');
                    document.getElementById('lose-overlay').classList.remove('hidden');
                }, 500);
                }
            }
            
            if (appState.autoPlayEnabled) {
                appState.autoPlayInterval = setTimeout(() => {
                    startAutoPlay();
                }, hasWon ? 5000 : 2000); // Mais tempo se ganhou
            } else {
                setTimeout(() => {
                    prepareForNextGame();
                }, hasWon ? 3000 : 1500);
            }
        }


        function resetGame() {
            appState.isGameComplete = false;
            appState.hasWon = false;
            appState.winningPrize = null;
            appState.hasPurchased = false;
            appState.scratchedPercentage = 0;
            appState.isDrawing = false;
            appState.gameItems = [];
            appState.gameData = null; // Limpar dados do backend
            
            const container = document.getElementById('game-items-container');
            if (container) {
                container.innerHTML = '';
            }
            
            document.getElementById('lose-overlay').classList.add('hidden');
            
            document.getElementById('win-overlay').classList.add('hidden');
            
            if (appState.canvas) {
                appState.canvas.style.opacity = '1';
                appState.canvas.style.display = 'none';
                appState.canvas.style.zIndex = '20';
            }
            
            document.getElementById('purchase-overlay').classList.remove('hidden');
            document.getElementById('buy-button').classList.remove('hidden');
            document.getElementById('auto-reveal-btn').classList.add('hidden');
            
            atualizarSaldoDisplay();
            
            if (appState.autoPlayInterval) {
                clearTimeout(appState.autoPlayInterval);
                appState.autoPlayInterval = null;
            }
            
            const progressIndicator = document.getElementById('scratch-progress');
            if (progressIndicator) {
                progressIndicator.remove();
            }
        }



        document.addEventListener('DOMContentLoaded', async () => {
            await loadPrizes();
            
            atualizarSaldoDisplay();
            
            initScratchCard();
            
            
            window.gameConfig = {
                setWinChance: (chance) => setWinChance(chance),
                setMaxSameItems: (max) => setMaxSameItems(max),
                
                setPrizeProbability: (prizeName, probability) => setPrizeProbability(prizeName, probability),
                showPrizeProbabilities: () => showPrizeProbabilities(),
                
                modeEasy: () => {
                    setWinChance(0.5);
                    setMaxSameItems(2);
                },
                modeNormal: () => {
                    setWinChance(0.25);
                    setMaxSameItems(2);
                },
                modeHard: () => {
                    setWinChance(0.1);
                    setMaxSameItems(2);
                },
                modeImpossible: () => {
                    setWinChance(0.0);
                    setMaxSameItems(2);
                },
                
                enableSecureMode: () => {
                    gameConfig.allowGuaranteedLoss = true;
                },
                disableSecureMode: () => {
                    gameConfig.allowGuaranteedLoss = false;
                },
                
                showConfig: () => {
                    return {
                        'Taxa de Vitória': `${(gameConfig.winChance * 100).toFixed(1)}%`,
                        'Max Itens Iguais': gameConfig.maxSameItems,
                        'Modo Seguro': gameConfig.allowGuaranteedLoss ? 'ATIVO' : 'INATIVO'
                    };
                }
            };
            
        });
    </script>
</body>
</html>

<?php
include_once("../admin/services/crud.php");
?>
