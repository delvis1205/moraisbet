<?php include 'partials/html.php' ?>

<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();
include_once "services/database.php";
include_once "services/funcao.php";
include_once "services/afiliadoController.php";
include_once "services/crud.php";
include_once "services/crud-adm.php";
include_once 'services/checa_login_adm.php';
include_once "services/CSRF_Protect.php";
include_once "services/security_helper.php";
$csrf = new CSRF_Protect();

// Verificar se está logado
if (!isset($_SESSION['data_adm']) || $_SESSION['data_adm']['status'] != '1') {
    header("Location: auth-login.php");
    exit();
}

// Verificar 2FA
if (!isset($_SESSION['2fa_verified']) || $_SESSION['2fa_verified'] !== true) {
    header("Location: validar_2fa.php");
    exit();
}

// Adicionar automaticamente IPs importantes à whitelist
addImportantIpsToWhitelist($mysqli);

// Processar formulário de configurações
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_config') {
    $configs = [
        'max_attempts' => (int)$_POST['max_attempts'],
        'ban_duration' => (int)$_POST['ban_duration'],
        'enable_mac_banning' => isset($_POST['enable_mac_banning']) ? 1 : 0,
        'enable_auto_ban' => isset($_POST['enable_auto_ban']) ? 1 : 0,
        'log_level' => $_POST['log_level'],

        'whitelist_ips' => $_POST['whitelist_ips'],
        'blacklist_patterns' => $_POST['blacklist_patterns']
    ];
    
    // Salvar configurações
    foreach ($configs as $key => $value) {
        $qry = "INSERT INTO security_config (config_key, config_value) VALUES (?, ?) 
                ON DUPLICATE KEY UPDATE config_value = ?";
        $stmt = $mysqli->prepare($qry);
        $stmt->bind_param("sss", $key, $value, $value);
        $stmt->execute();
        $stmt->close();
    }
    
    $success_message = "Configurações salvas com sucesso!";
}

// Função para obter configuração
function getSecurityConfig($mysqli, $key, $default = '') {
    $qry = "SELECT config_value FROM security_config WHERE config_key = ?";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("s", $key);
    $stmt->execute();
    $result = $stmt->get_result();
    $stmt->close();
    
    if ($result && $result->num_rows > 0) {
        return $result->fetch_assoc()['config_value'];
    }
    return $default;
}

// Obter configurações atuais
$current_configs = [
    'max_attempts' => getSecurityConfig($mysqli, 'max_attempts', '3'),
    'ban_duration' => getSecurityConfig($mysqli, 'ban_duration', '24'),
    'enable_mac_banning' => getSecurityConfig($mysqli, 'enable_mac_banning', '1'),
    'enable_auto_ban' => getSecurityConfig($mysqli, 'enable_auto_ban', '1'),
    'log_level' => getSecurityConfig($mysqli, 'log_level', 'all'),

    'whitelist_ips' => getSecurityConfig($mysqli, 'whitelist_ips', ''),
    'blacklist_patterns' => getSecurityConfig($mysqli, 'blacklist_patterns', '')
];

// Ações de manutenção
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'clear_logs':
            $days = (int)$_POST['days'];
            $qry = "DELETE FROM security_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)";
            $stmt = $mysqli->prepare($qry);
            $stmt->bind_param("i", $days);
            $stmt->execute();
            $deleted_count = $stmt->affected_rows;
            $stmt->close();
            $success_message = "$deleted_count logs removidos com sucesso!";
            break;
            
        case 'clear_attempts':
            $days = (int)$_POST['days'];
            $qry = "DELETE FROM security_attempts WHERE last_attempt < DATE_SUB(NOW(), INTERVAL ? DAY)";
            $stmt = $mysqli->prepare($qry);
            $stmt->bind_param("i", $days);
            $stmt->execute();
            $deleted_count = $stmt->affected_rows;
            $stmt->close();
            $success_message = "$deleted_count tentativas removidas com sucesso!";
            break;
            
        case 'unban_expired':
            $qry = "UPDATE security_bans SET active = 0 WHERE duration > 0 AND created_at < DATE_SUB(NOW(), INTERVAL duration DAY)";
            $mysqli->query($qry);
            $unbanned_count = $mysqli->affected_rows;
            $success_message = "$unbanned_count banimentos expirados removidos!";
            break;
    }
}
?>

<head>
    <?php $title = "Configurações de Segurança"; include 'partials/title-meta.php' ?>
    <?php include 'partials/head-css.php' ?>
</head>

<body>
    <?php include 'partials/topbar.php' ?>
    <?php include 'partials/startbar.php' ?>

    <!-- Modal 2FA -->
    <div class="modal fade" id="modal2FA" tabindex="-1" aria-labelledby="modal2FALabel" aria-hidden="true"
        data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal2FALabel">Autenticação de 2 Fatores</h5>
                </div>
                <div class="modal-body">
                    <p>Por favor, insira o código de autenticação 2FA para continuar.</p>
                    <input type="text" id="token2fa" class="form-control" placeholder="Token 2FA" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" id="btn-submit-2fa">Validar Token</button>
                </div>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('btn-submit-2fa').addEventListener('click', function() {
        var token2fa = document.getElementById('token2fa').value.trim();

        if (token2fa === '') {
            alert('Por favor, insira o token 2FA!');
            return;
        }

        fetch('validar_2fa.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'token=' + encodeURIComponent(token2fa)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.href = 'seguranca_configuracoes.php';
                } else {
                    alert('Token inválido. Tente novamente!');
                }
            });
    });
    </script>

    <div class="page-wrapper">
        <div class="page-content">
            <div class="container-xxl">
                <!-- Header -->
                <div class="row">
                    <div class="col-12">
                        <div class="page-title-box d-flex align-items-center justify-content-between">
                            <h4 class="mb-0">Configurações de Segurança</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="seguranca.php">Segurança</a></li>
                                    <li class="breadcrumb-item active">Configurações</li>
                                </ol>

                            </div>
                        </div>
                    </div>
                </div>

                <!-- Mensagens -->
                <?php if (isset($success_message)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($success_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Configurações Gerais -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Configurações Gerais</h4>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="action" value="save_config">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="max_attempts" class="form-label">Máximo de Tentativas</label>
                                                <input type="number" class="form-control" id="max_attempts" name="max_attempts" 
                                                       value="<?= htmlspecialchars($current_configs['max_attempts']) ?>" 
                                                       min="1" max="10" required>
                                                <small class="form-text text-muted">Número de tentativas antes do banimento automático</small>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="ban_duration" class="form-label">Duração do Banimento (horas)</label>
                                                <input type="number" class="form-control" id="ban_duration" name="ban_duration" 
                                                       value="<?= htmlspecialchars($current_configs['ban_duration']) ?>" 
                                                       min="1" max="8760" required>
                                                <small class="form-text text-muted">0 = banimento permanente</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="log_level" class="form-label">Nível de Log</label>
                                                <select class="form-select" id="log_level" name="log_level">
                                                    <option value="all" <?= $current_configs['log_level'] === 'all' ? 'selected' : '' ?>>Todos os eventos</option>
                                                    <option value="critical" <?= $current_configs['log_level'] === 'critical' ? 'selected' : '' ?>>Apenas críticos</option>
                                                    <option value="minimal" <?= $current_configs['log_level'] === 'minimal' ? 'selected' : '' ?>>Mínimo</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="mb-3">
                                                <label for="whitelist_ips" class="form-label">IPs na Whitelist</label>
                                                <textarea class="form-control" id="whitelist_ips" name="whitelist_ips" 
                                                          rows="3" placeholder="192.168.1.1&#10;10.0.0.1"><?= htmlspecialchars($current_configs['whitelist_ips']) ?></textarea>
                                                <small class="form-text text-muted">Um IP por linha. IPs na whitelist nunca serão banidos.</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-12">
                                            <div class="mb-3">
                                                <label for="blacklist_patterns" class="form-label">Padrões de Blacklist</label>
                                                <textarea class="form-control" id="blacklist_patterns" name="blacklist_patterns" 
                                                          rows="3" placeholder="UNION SELECT&#10;DROP TABLE&#10;INSERT INTO"><?= htmlspecialchars($current_configs['blacklist_patterns']) ?></textarea>
                                                <small class="form-text text-muted">Um padrão por linha. Padrões que sempre resultarão em banimento.</small>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="enable_mac_banning" name="enable_mac_banning" 
                                                       <?= $current_configs['enable_mac_banning'] ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="enable_mac_banning">
                                                    Habilitar Banimento por MAC Address
                                                </label>
                                            </div>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="enable_auto_ban" name="enable_auto_ban" 
                                                       <?= $current_configs['enable_auto_ban'] ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="enable_auto_ban">
                                                    Banimento Automático
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="mt-3">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="iconoir-save me-2"></i>Salvar Configurações
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Manutenção -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Manutenção do Sistema</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="card border-warning">
                                            <div class="card-body">
                                                <h5 class="card-title">Limpar Logs Antigos</h5>
                                                <p class="card-text">Remove logs de segurança mais antigos que o período especificado.</p>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="clear_logs">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                                    <div class="input-group mb-3">
                                                        <input type="number" class="form-control" name="days" value="30" min="1" max="365">
                                                        <button type="submit" class="btn btn-warning" 
                                                                onclick="return confirm('Tem certeza que deseja limpar os logs antigos?')">
                                                            Limpar
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <div class="card border-info">
                                            <div class="card-body">
                                                <h5 class="card-title">Limpar Tentativas</h5>
                                                <p class="card-text">Remove registros de tentativas de ataque antigas.</p>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="clear_attempts">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                                    <div class="input-group mb-3">
                                                        <input type="number" class="form-control" name="days" value="7" min="1" max="30">
                                                        <button type="submit" class="btn btn-info" 
                                                                onclick="return confirm('Tem certeza que deseja limpar as tentativas antigas?')">
                                                            Limpar
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="col-md-4">
                                        <div class="card border-success">
                                            <div class="card-body">
                                                <h5 class="card-title">Remover Banimentos Expirados</h5>
                                                <p class="card-text">Remove automaticamente banimentos que já expiraram.</p>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="action" value="unban_expired">
                                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                                    <button type="submit" class="btn btn-success" 
                                                            onclick="return confirm('Tem certeza que deseja remover os banimentos expirados?')">
                                                        Remover
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Estatísticas do Sistema -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Estatísticas do Sistema</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-primary">
                                                <?php
                                                $total_logs = $mysqli->query("SELECT COUNT(*) as total FROM security_logs")->fetch_assoc()['total'];
                                                echo number_format($total_logs);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Total de Logs</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-warning">
                                                <?php
                                                $total_bans = $mysqli->query("SELECT COUNT(*) as total FROM security_bans WHERE active = 1")->fetch_assoc()['total'];
                                                echo number_format($total_bans);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Banimentos Ativos</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-info">
                                                <?php
                                                $total_attempts = $mysqli->query("SELECT COUNT(*) as total FROM security_attempts")->fetch_assoc()['total'];
                                                echo number_format($total_attempts);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Tentativas Registradas</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-success">
                                                <?php
                                                $today_events = $mysqli->query("SELECT COUNT(*) as total FROM security_logs WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['total'];
                                                echo number_format($today_events);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Eventos Hoje</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Voltar -->
                <div class="row">
                    <div class="col-12">
                        <a href="seguranca" class="btn btn-secondary">
                            <i class="iconoir-arrow-left me-2"></i>Voltar para Central de Segurança
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'partials/vendor-scripts.php' ?>
    <?php include 'partials/app-scripts.php' ?>
</body>
</html> 