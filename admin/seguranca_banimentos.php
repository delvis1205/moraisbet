<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Marcar que estamos na página de banimentos para evitar conflitos
$GLOBALS['skip_security_query'] = true;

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

// Incluir HTML apenas após as verificações de autenticação
include 'partials/html.php';

// Processar ações
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'ban_ip':
                if (isset($_POST['ip']) && isset($_POST['reason'])) {
                    $ip = trim($_POST['ip']);
                    $reason = trim($_POST['reason']);
                    $duration = isset($_POST['duration']) ? (int)$_POST['duration'] : 0;
                    
                    if (filter_var($ip, FILTER_VALIDATE_IP)) {
                        banIp($mysqli, $ip, $reason, $duration * 24); // Converter dias para horas
                        $success_message = "IP $ip banido com sucesso!";
                    } else {
                        $error_message = "IP inválido!";
                    }
                }
                break;
                
            case 'ban_mac':
                if (isset($_POST['mac']) && isset($_POST['reason'])) {
                    $mac = trim($_POST['mac']);
                    $reason = trim($_POST['reason']);
                    $duration = isset($_POST['duration']) ? (int)$_POST['duration'] : 0;
                    
                    if (preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', $mac)) {
                        banMac($mysqli, $mac, $reason, $duration * 24); // Converter dias para horas
                        $success_message = "MAC $mac banido com sucesso!";
                    } else {
                        $error_message = "MAC inválido!";
                    }
                }
                break;
                
            case 'unban':
                if (isset($_POST['ban_id']) && isset($_POST['ban_type'])) {
                    $ban_id = (int)$_POST['ban_id'];
                    $ban_type = $_POST['ban_type'];
                    
                    if ($ban_type === 'ip') {
                        $qry = "DELETE FROM ip_bans WHERE id = ?";
                    } else {
                        $qry = "DELETE FROM mac_bans WHERE id = ?";
                    }
                    
                    $stmt = $mysqli->prepare($qry);
                    $stmt->bind_param("i", $ban_id);
                    if ($stmt->execute()) {
                        $success_message = "Banimento removido com sucesso!";
                    } else {
                        $error_message = "Erro ao remover banimento!";
                    }
                    $stmt->close();
                }
                break;
        }
    }
}

// Função para obter banimentos ativos de IP
function getActiveIpBans($mysqli) {
    $qry = "SELECT id, ip as value, reason, banned_at as created_at, expires_at, 
            CASE 
                WHEN expires_at IS NULL THEN 0 
                ELSE TIMESTAMPDIFF(DAY, NOW(), expires_at) 
            END as duration
            FROM ip_bans 
            WHERE expires_at IS NULL OR expires_at > NOW()
            ORDER BY banned_at DESC";
    
    $result = $mysqli->query($qry);
    $bans = [];
    while ($row = $result->fetch_assoc()) {
        $bans[] = $row;
    }
    
    return $bans;
}

// Função para obter banimentos ativos de MAC
function getActiveMacBans($mysqli) {
    $qry = "SELECT id, mac_address as value, reason, banned_at as created_at, expires_at,
            CASE 
                WHEN expires_at IS NULL THEN 0 
                ELSE TIMESTAMPDIFF(DAY, NOW(), expires_at) 
            END as duration
            FROM mac_bans 
            WHERE expires_at IS NULL OR expires_at > NOW()
            ORDER BY banned_at DESC";
    
    $result = $mysqli->query($qry);
    $bans = [];
    while ($row = $result->fetch_assoc()) {
        $bans[] = $row;
    }
    
    return $bans;
}

// Buscar configurações da plataforma
$config_query = "SELECT * FROM config WHERE id = 1";
$config_result = $mysqli->query($config_query);
$dataconfig = $config_result->fetch_assoc();

$ip_bans = getActiveIpBans($mysqli);
$mac_bans = getActiveMacBans($mysqli);
?>

<head>
    <?php $title = "Gerenciar Banimentos"; include 'partials/title-meta.php' ?>
    <?php include 'partials/head-css.php' ?>
</head>

<body>
    <?php include 'partials/topbar_logs.php' ?>
    <?php include 'partials/startbar_logs.php' ?>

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
                    window.location.href = 'seguranca_banimentos.php';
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
                            <h4 class="mb-0">Gerenciar Banimentos</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="seguranca.php">Segurança</a></li>
                                    <li class="breadcrumb-item active">Banimentos</li>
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

                <?php if (isset($error_message)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($error_message) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Formulários de Banimento -->
                <div class="row">
                    <!-- Banir IP -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Banir IP</h4>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="action" value="ban_ip">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                    
                                    <div class="mb-3">
                                        <label for="ip" class="form-label">Endereço IP</label>
                                        <input type="text" class="form-control" id="ip" name="ip" 
                                               placeholder="192.168.1.1" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="reason" class="form-label">Motivo</label>
                                        <textarea class="form-control" id="reason" name="reason" 
                                                  rows="3" placeholder="Descreva o motivo do banimento..." required></textarea>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="duration" class="form-label">Duração (dias)</label>
                                        <input type="number" class="form-control" id="duration" name="duration" 
                                               value="0" min="0" placeholder="0 = permanente">
                                        <small class="form-text text-muted">0 = banimento permanente</small>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-danger">
                                        <i class="iconoir-shield-check me-2"></i>Banir IP
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Banir MAC -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Banir MAC Address</h4>
                            </div>
                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="action" value="ban_mac">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                    
                                    <div class="mb-3">
                                        <label for="mac" class="form-label">MAC Address</label>
                                        <input type="text" class="form-control" id="mac" name="mac" 
                                               placeholder="00:11:22:33:44:55" required>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="mac_reason" class="form-label">Motivo</label>
                                        <textarea class="form-control" id="mac_reason" name="reason" 
                                                  rows="3" placeholder="Descreva o motivo do banimento..." required></textarea>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="mac_duration" class="form-label">Duração (dias)</label>
                                        <input type="number" class="form-control" id="mac_duration" name="duration" 
                                               value="0" min="0" placeholder="0 = permanente">
                                        <small class="form-text text-muted">0 = banimento permanente</small>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-warning">
                                        <i class="iconoir-device-tablet me-2"></i>Banir MAC
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- IPs Banidos -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">IPs Banidos (<?= count($ip_bans) ?>)</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>IP</th>
                                                <th>Motivo</th>
                                                <th>Data do Banimento</th>
                                                <th>Expira em</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($ip_bans)): ?>
                                                <tr>
                                                    <td colspan="5" class="text-center">Nenhum IP banido</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($ip_bans as $ban): ?>
                                                    <tr>
                                                        <td>
                                                            <span class="badge bg-danger"><?= htmlspecialchars($ban['value']) ?></span>
                                                        </td>
                                                        <td><?= htmlspecialchars($ban['reason']) ?></td>
                                                        <td><?= date('d/m/Y H:i:s', strtotime($ban['created_at'])) ?></td>
                                                        <td>
                                                            <?php
                                                            if ($ban['expires_at'] === null) {
                                                                echo '<span class="badge bg-danger">Permanente</span>';
                                                            } else {
                                                                echo date('d/m/Y H:i:s', strtotime($ban['expires_at']));
                                                            }
                                                            ?>
                                                        </td>
                                                        <td>
                                                            <form method="POST" style="display: inline;">
                                                                <input type="hidden" name="action" value="unban">
                                                                <input type="hidden" name="ban_id" value="<?= $ban['id'] ?>">
                                                                <input type="hidden" name="ban_type" value="ip">
                                                                <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                                                <button type="submit" class="btn btn-sm btn-success" 
                                                                        onclick="return confirm('Tem certeza que deseja remover este banimento?')">
                                                                    <i class="iconoir-check"></i> Desbanir
                                                                </button>
                                                            </form>
                                                        </td>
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

                <!-- MACs Banidos -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">MAC Addresses Banidos (<?= count($mac_bans) ?>)</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>MAC Address</th>
                                                <th>Motivo</th>
                                                <th>Data do Banimento</th>
                                                <th>Expira em</th>
                                                <th>Ações</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($mac_bans)): ?>
                                                <tr>
                                                    <td colspan="5" class="text-center">Nenhum MAC banido</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($mac_bans as $ban): ?>
                                                    <tr>
                                                        <td>
                                                            <span class="badge bg-warning"><?= htmlspecialchars($ban['value']) ?></span>
                                                        </td>
                                                        <td><?= htmlspecialchars($ban['reason']) ?></td>
                                                        <td><?= date('d/m/Y H:i:s', strtotime($ban['created_at'])) ?></td>
                                                        <td>
                                                            <?php
                                                            if ($ban['expires_at'] === null) {
                                                                echo '<span class="badge bg-danger">Permanente</span>';
                                                            } else {
                                                                echo date('d/m/Y H:i:s', strtotime($ban['expires_at']));
                                                            }
                                                            ?>
                                                        </td>
                                                        <td>
                                                            <form method="POST" style="display: inline;">
                                                                <input type="hidden" name="action" value="unban">
                                                                <input type="hidden" name="ban_id" value="<?= $ban['id'] ?>">
                                                                <input type="hidden" name="ban_type" value="mac">
                                                                <input type="hidden" name="csrf_token" value="<?= $csrf->getToken() ?>">
                                                                <button type="submit" class="btn btn-sm btn-success" 
                                                                        onclick="return confirm('Tem certeza que deseja remover este banimento?')">
                                                                    <i class="iconoir-check"></i> Desbanir
                                                                </button>
                                                            </form>
                                                        </td>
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