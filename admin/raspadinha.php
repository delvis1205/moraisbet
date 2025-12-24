<?php include 'partials/html.php'; ?>

<?php
#======================================#
ini_set('display_errors', 1);
error_reporting(E_ALL);
#======================================#
session_start();
include_once "services/database.php";
include_once "services/funcao.php";
include_once "services/crud.php";
include_once "services/crud-adm.php";
include_once 'services/checa_login_adm.php';
include_once "services/CSRF_Protect.php";
#======================================#

// Gera um token CSRF se ainda não existir
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

checa_login_adm();
#======================================#

// Função para buscar configurações da raspadinha
function getRaspadinhaConfig() {
    global $mysqli;
    $config = [];
    
    // Primeiro tentar buscar da nova tabela raspadinha_config
    $qry = "SELECT config_key, config_value FROM raspadinha_config";
    if ($result = $mysqli->query($qry)) {
        while ($row = $result->fetch_assoc()) {
            $config[$row['config_key']] = $row['config_value'];
        }
        $result->free();
        error_log("Configurações carregadas da raspadinha_config: " . json_encode($config));
    } else {
        error_log("Erro ao buscar da raspadinha_config: " . $mysqli->error);
    }
    
    // Se não encontrou os campos específicos na nova tabela, buscar da tabela config antiga
    if (!isset($config['preco_cartela']) || !isset($config['scratch_card_slug'])) {
        error_log("Campos específicos não encontrados na raspadinha_config, tentando buscar da tabela config antiga");
        $qry = "SELECT * FROM config WHERE id = 1";
        if ($result = $mysqli->query($qry)) {
            $row = $result->fetch_assoc();
            if ($row) {
                if (!isset($config['preco_cartela'])) {
                    $config['preco_cartela'] = isset($row['raspadinha_preco_cartela']) ? $row['raspadinha_preco_cartela'] : '0.50';
                }
                if (!isset($config['scratch_card_slug'])) {
                    $config['scratch_card_slug'] = isset($row['raspadinha_scratch_card_slug']) ? $row['raspadinha_scratch_card_slug'] : 'centavo-da-sorte';
                }
                error_log("Configurações carregadas da config: " . json_encode($config));
            } else {
                error_log("Nenhum registro encontrado na tabela config");
            }
            $result->free();
        } else {
            error_log("Erro ao buscar da tabela config: " . $mysqli->error);
        }
    }
    
    // Buscar status da tabela games com código scratch_1
    $qry = "SELECT status FROM games WHERE game_code = 'scratch_1' LIMIT 1";
    if ($result = $mysqli->query($qry)) {
        $row = $result->fetch_assoc();
        if ($row) {
            $config['raspadinha_ativo'] = $row['status'];
            error_log("Status lido da tabela games: " . $row['status']);
        }
        $result->free();
    } else {
        error_log("Erro ao buscar status da tabela games: " . $mysqli->error);
    }
    
    // Valores padrão se não existirem
    if (!isset($config['preco_cartela'])) $config['preco_cartela'] = '0.50';
    if (!isset($config['scratch_card_slug'])) $config['scratch_card_slug'] = 'centavo-da-sorte';
    if (!isset($config['raspadinha_ativo'])) $config['raspadinha_ativo'] = '1';
    
    error_log("Configuração final retornada: " . json_encode($config));
    
    return $config;
}

// Função para atualizar configuração
function updateConfig($campo, $valor) {
    global $mysqli;
    
    try {
        // Se for o campo de status, atualizar na tabela games
        if ($campo === 'raspadinha_ativo') {
            error_log("Atualizando status na tabela games: valor=$valor");
            $qry = "UPDATE games SET status = ? WHERE game_code = 'scratch_1'";
            $stmt = $mysqli->prepare($qry);
            
            if (!$stmt) {
                error_log("Erro ao preparar update na games: " . $mysqli->error);
                return false;
            }
            
            $valorInt = intval($valor); // Converter para inteiro
            $stmt->bind_param("i", $valorInt); // Usar 'i' para inteiro
            $success = $stmt->execute();
            
            if (!$success) {
                error_log("Erro ao executar update na games: " . $stmt->error);
            } else {
                error_log("Status atualizado com sucesso na tabela games: valor=$valorInt");
            }
            
            $stmt->close();
            return $success;
        }
        
        // Para outros campos, usar a lógica original
        // Primeiro tentar atualizar na nova tabela raspadinha_config
        $qry = "INSERT INTO raspadinha_config (config_key, config_value) VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE config_value = VALUES(config_value), updated_at = CURRENT_TIMESTAMP";
        $stmt = $mysqli->prepare($qry);
        
        if (!$stmt) {
            error_log("Erro ao preparar insert/update: " . $mysqli->error);
            return false;
        }
        
        $stmt->bind_param("ss", $campo, $valor);
        $success = $stmt->execute();
        
        if ($success) {
            return true;
        }
        
        // Se falhou na nova tabela, tentar na tabela config antiga
        $checkColumn = "SHOW COLUMNS FROM config LIKE ?";
        $stmt = $mysqli->prepare($checkColumn);
        $stmt->bind_param("s", $campo);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 0) {
            // Adicionar a coluna se não existir
            $addColumn = "ALTER TABLE config ADD COLUMN `$campo` VARCHAR(255) DEFAULT ?";
            $stmt2 = $mysqli->prepare($addColumn);
            $stmt2->bind_param("s", $valor);
            $stmt2->execute();
        }
        
        // Atualizar o valor na tabela config
        $qry = "UPDATE config SET `$campo` = ? WHERE id = 1";
        $stmt = $mysqli->prepare($qry);
        
        if (!$stmt) {
            error_log("Erro ao preparar update: " . $mysqli->error);
            return false;
        }
        
        $stmt->bind_param("s", $valor);
        $success = $stmt->execute();
        
        if (!$success) {
            error_log("Erro ao executar update: " . $stmt->error);
        }
        
        return $success;
        
    } catch (Exception $e) {
        error_log("Erro em updateConfig: " . $e->getMessage());
        return false;
    }
}

// Função para buscar prêmios da raspadinha
function getRaspadinhaPrizes($scratch_card_slug = 'centavo-da-sorte') {
    global $mysqli;
    $prizes = [];
    
    $qry = "SELECT * FROM scratch_prizes WHERE scratch_card_slug = ? ORDER BY amount DESC";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("s", $scratch_card_slug);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $prizes[] = $row;
    }
    
    return $prizes;
}

// Função para atualizar prêmio
function updatePrize($id, $data) {
    global $mysqli;
    
    $qry = "UPDATE scratch_prizes SET name = ?, amount = ?, image = ?, type = ?, probability = ? WHERE id = ?";
    $stmt = $mysqli->prepare($qry);
    
    if (!$stmt) {
        return false;
    }
    
    $stmt->bind_param("sdssdi", $data['name'], $data['amount'], $data['image'], $data['type'], $data['probability'], $id);
    return $stmt->execute();
}

// Função para inserir novo prêmio
function insertPrize($data) {
    global $mysqli;
    
    $qry = "INSERT INTO scratch_prizes (scratch_card_slug, name, amount, image, type, probability) VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $mysqli->prepare($qry);
    
    if (!$stmt) {
        return false;
    }
    
    $stmt->bind_param("ssdssd", $data['scratch_card_slug'], $data['name'], $data['amount'], $data['image'], $data['type'], $data['probability']);
    return $stmt->execute();
}

// Função para zerar todas as probabilidades
function resetAllProbabilities() {
    global $mysqli;
    
    $qry = "UPDATE scratch_prizes SET probability = 0 WHERE scratch_card_slug = 'centavo-da-sorte'";
    $stmt = $mysqli->prepare($qry);
    
    if (!$stmt) {
        return false;
    }
    
    return $stmt->execute();
}

// Função para dividir probabilidades baseado no valor
function divideProbabilitiesByValue() {
    global $mysqli;
    
    // Buscar todos os prêmios ordenados por valor (menor para maior)
    $qry = "SELECT id, amount FROM scratch_prizes WHERE scratch_card_slug = 'centavo-da-sorte' ORDER BY amount ASC";
    $result = $mysqli->query($qry);
    
    if (!$result || $result->num_rows === 0) {
        return false;
    }
    
    $prizes = [];
    while ($row = $result->fetch_assoc()) {
        $prizes[] = $row;
    }
    
    $totalPrizes = count($prizes);
    if ($totalPrizes === 0) {
        return false;
    }
    
    // Calcular probabilidades individuais baseadas no valor
    // Maior valor = menor probabilidade
    // Cada produto pode ter de 0% a 95%
    
    $probabilities = [];
    
    foreach ($prizes as $prize) {
        // Calcular probabilidade inversamente proporcional ao valor
        // Valor menor = probabilidade maior (até 95%)
        // Valor maior = probabilidade menor (mínimo 0%)
        
        $amount = floatval($prize['amount']);
        
        if ($amount <= 0) {
            // Se valor for 0 ou negativo, probabilidade máxima
            $probability = 95.0;
        } else {
            // Calcular probabilidade baseada no valor
            // Usar uma função exponencial para distribuição mais realista
            $maxAmount = max(array_column($prizes, 'amount'));
            $minAmount = min(array_column($prizes, 'amount'));
            
            if ($maxAmount == $minAmount) {
                // Se todos os valores forem iguais, distribuir igualmente
                $probability = 50.0;
            } else {
                // Calcular probabilidade inversamente proporcional
                // Valor menor = probabilidade maior
                $normalizedAmount = ($amount - $minAmount) / ($maxAmount - $minAmount);
                $probability = 95.0 - ($normalizedAmount * 90.0); // De 95% a 5%
            }
        }
        
        // Garantir que a probabilidade esteja entre 0% e 95%
        $probabilities[$prize['id']] = max(0.0, min(95.0, $probability));
    }
    
    // Atualizar probabilidades no banco
    $updateQry = "UPDATE scratch_prizes SET probability = ? WHERE id = ?";
    $stmt = $mysqli->prepare($updateQry);
    
    if (!$stmt) {
        return false;
    }
    
    $success = true;
    foreach ($probabilities as $id => $probability) {
        $stmt->bind_param("di", $probability, $id);
        if (!$stmt->execute()) {
            $success = false;
            break;
        }
    }
    
    return $success;
}

// Função para buscar transações da raspadinha
function getRaspadinhaTransactions($limit = 50, $offset = 0) {
    global $mysqli;
    $transactions = [];
    
    $qry = "SELECT t.*, u.mobile as username FROM transacoes_raspadinha t 
            LEFT JOIN usuarios u ON t.user_id = u.id 
            ORDER BY t.created_at DESC LIMIT ? OFFSET ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    
    return $transactions;
}

// Função para contar total de transações
function countRaspadinhaTransactions() {
    global $mysqli;
    
    $qry = "SELECT COUNT(*) as total FROM transacoes_raspadinha";
    $result = $mysqli->query($qry);
    $row = $result->fetch_assoc();
    
    return $row['total'];
}

##############################
# TRATAMENTO DAS AÇÕES POST  #
##############################

$toastType = null;
$toastMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
            throw new Exception('Token CSRF inválido. Por favor, recarregue a página e tente novamente.');
        }
        
        $action = $_POST['action'] ?? '';
        
        if ($action === 'update_config') {
            $campo = $_POST['campo'] ?? '';
            $valor = $_POST['valor'] ?? '';
            
            // Mapear campos para as chaves corretas
            $fieldMapping = [
                'preco_cartela' => 'preco_cartela',
                'scratch_card_slug' => 'scratch_card_slug',
                'ativo' => 'raspadinha_ativo'
            ];
            
            $realField = $fieldMapping[$campo] ?? $campo;
            
            // Debug: verificar se os dados estão chegando
            error_log("Tentando atualizar: campo=$campo, valor=$valor, realField=$realField");
            
            if (empty($campo) || $valor === '') {
                $toastType = 'error';
                $toastMessage = 'Dados inválidos para atualização.';
            } else {
                error_log("Chamando updateConfig com: realField=$realField, valor=$valor");
                if (updateConfig($realField, $valor)) {
                    $toastType = 'success';
                    $toastMessage = "Configuração '$campo' atualizada com sucesso!";
                } else {
                    $toastType = 'error';
                    $toastMessage = 'Erro ao atualizar configuração.';
                }
            }
        } elseif ($action === 'edit_prize') {
            $id = intval($_POST['id']);
            $data = [
                'name' => trim($_POST['name']),
                'amount' => floatval($_POST['amount']),
                'image' => trim($_POST['image']),
                'type' => $_POST['type'],
                'probability' => floatval($_POST['probability'])
            ];
            
            if (updatePrize($id, $data)) {
                $toastType = 'success';
                $toastMessage = 'Prêmio atualizado com sucesso!';
            } else {
                $toastType = 'error';
                $toastMessage = 'Erro ao atualizar prêmio.';
            }
        } elseif ($action === 'add_prize') {
            $data = [
                'scratch_card_slug' => 'centavo-da-sorte',
                'name' => trim($_POST['name']),
                'amount' => floatval($_POST['amount']),
                'image' => trim($_POST['image']),
                'type' => $_POST['type'],
                'probability' => floatval($_POST['probability'])
            ];
            
            if (insertPrize($data)) {
                $toastType = 'success';
                $toastMessage = 'Prêmio adicionado com sucesso!';
            } else {
                $toastType = 'error';
                $toastMessage = 'Erro ao adicionar prêmio.';
            }
        } elseif ($action === 'delete_prize') {
            $id = intval($_POST['id']);
            
            if (deletePrize($id)) {
                $toastType = 'success';
                $toastMessage = 'Prêmio removido com sucesso!';
            } else {
                $toastType = 'error';
                $toastMessage = 'Erro ao remover prêmio.';
            }
        } elseif ($action === 'reset_probabilities') {
            if (resetAllProbabilities()) {
                $toastType = 'success';
                $toastMessage = 'Todas as probabilidades foram zeradas com sucesso!';
            } else {
                $toastType = 'error';
                $toastMessage = 'Erro ao zerar probabilidades.';
            }
        } elseif ($action === 'divide_probabilities') {
            if (divideProbabilitiesByValue()) {
                $toastType = 'success';
                $toastMessage = 'Probabilidades divididas automaticamente com sucesso!';
            } else {
                $toastType = 'error';
                $toastMessage = 'Erro ao dividir probabilidades.';
            }
        } else {
            throw new Exception('Ação desconhecida.');
        }
    } catch (Exception $e) {
        $toastType = 'error';
        $toastMessage = $e->getMessage();
    }
    
    header("Location: " . $_SERVER['PHP_SELF'] . "?t=" . time());
    exit;
}

// Carregar dados
$config = getRaspadinhaConfig();
$prizes = getRaspadinhaPrizes();
$transactions = getRaspadinhaTransactions();
$totalTransactions = countRaspadinhaTransactions();

// Configurações padrão se não existirem
$defaultConfig = [
    'raspadinha_preco_cartela' => '0.50',
    'raspadinha_scratch_card_slug' => 'centavo-da-sorte',
    'raspadinha_ativo' => '1'
];

foreach ($defaultConfig as $key => $value) {
    if (!isset($config[$key])) {
        $config[$key] = $value;
    }
}
?>

<head>
    <?php $title = "Configurações da Raspadinha"; include 'partials/title-meta.php'; ?>
    <link rel="stylesheet" href="assets/libs/jsvectormap/jsvectormap.min.css">
    <?php include 'partials/head-css.php'; ?>
    
    <style>
    .custom-bg-color {
        background-color: #202221;
        color: white;
    }
    .config-section {
        background: rgba(255, 255, 255, 0.05);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .stats-card {
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        color: white;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }
    </style>
</head>

<body>
    <?php include 'partials/topbar.php'; ?>
    <?php include 'partials/startbar.php'; ?>

    <div class="page-wrapper">
        <div class="page-content">
            <div class="container-xxl">
                
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-sm-flex align-items-center justify-content-between">
                            <h4 class="mb-sm-0">Configurações da Raspadinha</h4>
                        </div>
                    </div>
                </div>

                <!-- Estatísticas -->
                <div class="row">
                    <div class="col-md-3">
                        <div class="stats-card">
                            <h5>Total de Prêmios</h5>
                            <h2><?= count($prizes) ?></h2>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card">
                            <h5>Total de Transações</h5>
                            <h2><?= $totalTransactions ?></h2>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card">
                            <h5>Preço da Cartela</h5>
                            <h2>R$ <?= number_format($config['preco_cartela'], 2, ',', '.') ?></h2>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card">
                            <h5>Status</h5>
                            <h2><?= $config['raspadinha_ativo'] == '1' ? 'Ativo' : 'Inativo' ?></h2>
                        </div>
                    </div>
                </div>

                <!-- Configurações Gerais -->
                <div class="row">
                    <div class="col-lg-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Configurações Gerais</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <!-- Formulário Preço da Cartela -->
                                        <form method="POST" action="" class="mb-3">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="update_config">
                                            <input type="hidden" name="campo" value="preco_cartela">
                                            
                                            <div class="mb-3">
                                                <label for="preco_cartela" class="form-label">Preço da Cartela (R$)</label>
                                                <div class="input-group">
                                                    <input type="number" step="0.01" name="valor" class="form-control" 
                                                           value="<?= htmlspecialchars($config['preco_cartela']) ?>" required>
                                                    <button type="submit" class="btn btn-primary">Salvar</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <!-- Formulário Slug da Raspadinha -->
                                        <form method="POST" action="" class="mb-3">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="update_config">
                                            <input type="hidden" name="campo" value="scratch_card_slug">
                                            
                                            <div class="mb-3">
                                                <label for="scratch_card_slug" class="form-label">Slug da Raspadinha (NÃO MUDE)</label>
                                                <div class="input-group">
                                                    <input type="text" name="valor" class="form-control" 
                                                           value="<?= htmlspecialchars($config['scratch_card_slug']) ?>" required>
                                                    <button type="submit" class="btn btn-primary">Salvar</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <!-- Formulário Status -->
                                        <form method="POST" action="" class="mb-3">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                            <input type="hidden" name="action" value="update_config">
                                            <input type="hidden" name="campo" value="ativo">
                                            
                                            <div class="mb-3">
                                                <label for="ativo" class="form-label">Status</label>
                                                <div class="input-group">
                                                    <select name="valor" class="form-select" required>
                                                        <option value="1" <?= $config['raspadinha_ativo'] == '1' ? 'selected' : '' ?>>Ativo</option>
                                                        <option value="0" <?= $config['raspadinha_ativo'] == '0' ? 'selected' : '' ?>>Inativo</option>
                                                    </select>
                                                    <button type="submit" class="btn btn-primary">Salvar</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gerenciamento de Prêmios -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="card-title mb-0">Gerenciamento de Prêmios</h5>
                                <div class="btn-group" role="group">
                                    <button class="btn btn-warning btn-sm" onclick="resetProbabilities()">
                                        <i class="iconoir-refresh me-1"></i>Zerar Probabilidades
                                    </button>
                                    <button class="btn btn-success btn-sm" onclick="divideProbabilities()">
                                        <i class="iconoir-calculator me-1"></i>Dividir Probabilidades
                                    </button>
                                    <button class="btn btn-info" data-bs-toggle="modal" data-bs-target="#addPrizeModal">
                                        <i class="iconoir-plus me-2"></i>Adicionar Prêmio
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Nome</th>
                                                <th>Valor (R$)</th>
                                                <th>Tipo</th>
                                                <th>Probabilidade (%)</th>
                                                <th>Imagem</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($prizes)): ?>
                                                <tr>
                                                    <td colspan="7" class="text-center">Nenhum prêmio encontrado.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($prizes as $prize): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($prize['id']) ?></td>
                                                        <td><?= htmlspecialchars($prize['name']) ?></td>
                                                        <td>R$ <?= number_format($prize['amount'], 2, ',', '.') ?></td>
                                                        <td>
                                                            <span class="badge bg-<?= $prize['type'] == 'item' ? 'info' : 'success' ?>">
                                                                <?= ucfirst($prize['type']) ?>
                                                            </span>
                                                        </td>
                                                        <td><?= number_format($prize['probability'], 2) ?>%</td>
                                                        <td>
                                                            <?php if ($prize['image']): ?>
                                                                <img src="<?= htmlspecialchars($prize['image']) ?>" 
                                                                     alt="Prêmio" style="width: 50px; height: 50px; object-fit: cover;" 
                                                                     class="rounded">
                                                            <?php else: ?>
                                                                <span class="text-muted">Sem imagem</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <div class="btn-group" role="group">
                                                                <button class="btn btn-primary btn-sm" 
                                                                        data-bs-toggle="modal" 
                                                                        data-bs-target="#editPrizeModal<?= $prize['id'] ?>">
                                                                    Editar
                                                                </button>
                                                                <form method="POST" action="" style="display: inline;">
                                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                                    <input type="hidden" name="action" value="delete_prize">
                                                                    <input type="hidden" name="id" value="<?= htmlspecialchars($prize['id']) ?>">
                                                                    <button type="submit" class="btn btn-danger btn-sm" 
                                                                            onclick="return confirm('Tem certeza que deseja remover este prêmio?')">
                                                                        Remover
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    
                                                    <!-- Modal Editar Prêmio -->
                                                    <div class="modal fade" id="editPrizeModal<?= $prize['id'] ?>" tabindex="-1">
                                                        <div class="modal-dialog">
                                                            <div class="modal-content">
                                                                <div class="modal-header">
                                                                    <h5 class="modal-title">Editar Prêmio</h5>
                                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                                </div>
                                                                <form method="POST" action="">
                                                                    <div class="modal-body">
                                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                                                        <input type="hidden" name="action" value="edit_prize">
                                                                        <input type="hidden" name="id" value="<?= htmlspecialchars($prize['id']) ?>">
                                                                        
                                                                        <div class="mb-3">
                                                                            <label for="name" class="form-label">Nome do Prêmio</label>
                                                                            <input type="text" name="name" class="form-control" 
                                                                                   value="<?= htmlspecialchars($prize['name']) ?>" required>
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label for="amount" class="form-label">Valor (R$)</label>
                                                                            <input type="number" step="0.01" name="amount" class="form-control" 
                                                                                   value="<?= htmlspecialchars($prize['amount']) ?>" required>
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label for="image" class="form-label">URL da Imagem</label>
                                                                            <input type="url" name="image" class="form-control" 
                                                                                   value="<?= htmlspecialchars($prize['image']) ?>">
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label for="type" class="form-label">Tipo</label>
                                                                            <select name="type" class="form-select" required>
                                                                                <option value="item" <?= $prize['type'] == 'item' ? 'selected' : '' ?>>Item</option>
                                                                                <option value="voucher" <?= $prize['type'] == 'voucher' ? 'selected' : '' ?>>Voucher</option>
                                                                            </select>
                                                                        </div>
                                                                        
                                                                        <div class="mb-3">
                                                                            <label for="probability" class="form-label">Probabilidade (%)</label>
                                                                            <input type="number" step="0.01" name="probability" class="form-control" 
                                                                                   value="<?= htmlspecialchars($prize['probability']) ?>" required>
                                                                        </div>
                                                                    </div>
                                                                    <div class="modal-footer">
                                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                                        <button type="submit" class="btn btn-primary">Salvar</button>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Histórico de Transações -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">Histórico de Transações (Últimas 50)</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Usuário</th>
                                                <th>Tipo</th>
                                                <th>Valor</th>
                                                <th>Saldo Antes</th>
                                                <th>Saldo Depois</th>
                                                <th>Ganhou?</th>
                                                <th>Prêmio</th>
                                                <th>Data</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($transactions)): ?>
                                                <tr>
                                                    <td colspan="9" class="text-center">Nenhuma transação encontrada.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($transactions as $transaction): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($transaction['id']) ?></td>
                                                        <td><?= htmlspecialchars($transaction['username'] ?? 'N/A') ?></td>
                                                        <td>
                                                            <span class="badge bg-<?= $transaction['tipo_transacao'] == 'compra' ? 'warning' : 'success' ?>">
                                                                <?= ucfirst($transaction['tipo_transacao']) ?>
                                                            </span>
                                                        </td>
                                                        <td>R$ <?= number_format($transaction['valor'], 2, ',', '.') ?></td>
                                                        <td>R$ <?= number_format($transaction['saldo_antes'], 2, ',', '.') ?></td>
                                                        <td>R$ <?= number_format($transaction['saldo_depois'], 2, ',', '.') ?></td>
                                                        <td>
                                                            <?php if ($transaction['is_winner']): ?>
                                                                <span class="badge bg-success">Sim</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-danger">Não</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php if ($transaction['premio_nome']): ?>
                                                                <?= htmlspecialchars($transaction['premio_nome']) ?>
                                                                <br><small class="text-muted">R$ <?= number_format($transaction['premio_amount'], 2, ',', '.') ?></small>
                                                            <?php else: ?>
                                                                <span class="text-muted">-</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?= date('d/m/Y H:i', strtotime($transaction['created_at'])) ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Adicionar Prêmio -->
            <div class="modal fade" id="addPrizeModal" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Adicionar Novo Prêmio</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <form method="POST" action="">
                            <div class="modal-body">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action" value="add_prize">
                                
                                <div class="mb-3">
                                    <label for="name" class="form-label">Nome do Prêmio</label>
                                    <input type="text" name="name" class="form-control" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="amount" class="form-label">Valor (R$)</label>
                                    <input type="number" step="0.01" name="amount" class="form-control" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="image" class="form-label">URL da Imagem</label>
                                    <input type="url" name="image" class="form-control">
                                </div>
                                
                                <div class="mb-3">
                                    <label for="type" class="form-label">Tipo</label>
                                    <select name="type" class="form-select" required>
                                        <option value="item">Item</option>
                                        <option value="voucher">Voucher</option>
                                    </select>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="probability" class="form-label">Probabilidade (%)</label>
                                    <input type="number" step="0.01" name="probability" class="form-control" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" class="btn btn-primary">Adicionar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div id="toastPlacement" class="toast-container position-fixed bottom-0 end-0 p-3"></div>

            <?php include 'partials/vendorjs.php'; ?>
            <script src="assets/js/app.js"></script>

            <script>
                function showToast(type, message) {
                    const toastPlacement = document.getElementById('toastPlacement');
                    const toast = document.createElement('div');
                    toast.className = `toast align-items-center bg-${type} text-white border-0 fade show`;
                    toast.setAttribute('role', 'alert');
                    toast.setAttribute('aria-live', 'assertive');
                    toast.setAttribute('aria-atomic', 'true');
                    toast.innerHTML = `
                        <div class="toast-header">
                            <img src="assets/images/logo-sm.png" alt="" height="20" class="me-1">
                            <strong class="me-auto">Morais Bet</strong>
                            <small>Agora</small>
                            <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
                        </div>
                        <div class="toast-body">${message}</div>
                    `;
                    toastPlacement.appendChild(toast);
                    const bootstrapToast = new bootstrap.Toast(toast);
                    bootstrapToast.show();
                    setTimeout(() => {
                        bootstrapToast.hide();
                        setTimeout(() => toast.remove(), 500);
                    }, 3000);
                }

                function resetProbabilities() {
                    if (confirm('Tem certeza que deseja zerar todas as probabilidades dos prêmios?')) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = '';
                        
                        const csrfToken = document.createElement('input');
                        csrfToken.type = 'hidden';
                        csrfToken.name = 'csrf_token';
                        csrfToken.value = '<?= htmlspecialchars($_SESSION['csrf_token']) ?>';
                        
                        const action = document.createElement('input');
                        action.type = 'hidden';
                        action.name = 'action';
                        action.value = 'reset_probabilities';
                        
                        form.appendChild(csrfToken);
                        form.appendChild(action);
                        document.body.appendChild(form);
                        form.submit();
                    }
                }

                function divideProbabilities() {
                    if (confirm('Tem certeza que deseja dividir as probabilidades automaticamente? Isso irá calcular probabilidades individuais de 0% a 95% baseadas no valor dos prêmios (maior valor = menor probabilidade).')) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = '';
                        
                        const csrfToken = document.createElement('input');
                        csrfToken.type = 'hidden';
                        csrfToken.name = 'csrf_token';
                        csrfToken.value = '<?= htmlspecialchars($_SESSION['csrf_token']) ?>';
                        
                        const action = document.createElement('input');
                        action.type = 'hidden';
                        action.name = 'action';
                        action.value = 'divide_probabilities';
                        
                        form.appendChild(csrfToken);
                        form.appendChild(action);
                        document.body.appendChild(form);
                        form.submit();
                    }
                }

                <?php if ($toastType && $toastMessage): ?>
                    showToast('<?= addslashes($toastType) ?>', '<?= addslashes($toastMessage) ?>');
                <?php endif; ?>
            </script>
        </div>
    </div>
</body>
</html>
