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

// Filtros
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 50;
$offset = ($page - 1) * $limit;

$where_conditions = [];
$params = [];
$param_types = "";

// Filtro por IP
if (isset($_GET['ip']) && !empty($_GET['ip'])) {
    $where_conditions[] = "ip LIKE ?";
    $params[] = '%' . $_GET['ip'] . '%';
    $param_types .= "s";
}

// Filtro por tipo de evento
if (isset($_GET['event_type']) && !empty($_GET['event_type'])) {
    $where_conditions[] = "event_type = ?";
    $params[] = $_GET['event_type'];
    $param_types .= "s";
}

// Filtro por data
if (isset($_GET['date_from']) && !empty($_GET['date_from'])) {
    $where_conditions[] = "DATE(created_at) >= ?";
    $params[] = $_GET['date_from'];
    $param_types .= "s";
}

if (isset($_GET['date_to']) && !empty($_GET['date_to'])) {
    $where_conditions[] = "DATE(created_at) <= ?";
    $params[] = $_GET['date_to'];
    $param_types .= "s";
}

// Construir query
$where_clause = "";
if (!empty($where_conditions)) {
    $where_clause = "WHERE " . implode(" AND ", $where_conditions);
}

// Query para total de registros
$count_qry = "SELECT COUNT(*) as total FROM security_logs $where_clause";
$count_stmt = $mysqli->prepare($count_qry);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$count_stmt->close();

$total_pages = ceil($total_records / $limit);

// Query para logs
$qry = "SELECT * FROM security_logs $where_clause ORDER BY created_at DESC LIMIT ? OFFSET ?";
$stmt = $mysqli->prepare($qry);

// Sempre adiciona limit e offset aos parâmetros
$params[] = $limit;
$params[] = $offset;
$param_types .= "ii";

$stmt->bind_param($param_types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// DEBUG: Verificar se houve erro na consulta
if (!$result) {
    echo "<!-- DEBUG: Erro na consulta: " . $stmt->error . " -->";
}

// Obter tipos de eventos únicos para o filtro
$event_types_qry = "SELECT DISTINCT event_type FROM security_logs ORDER BY event_type";
$event_types_result = $mysqli->query($event_types_qry);
$event_types = [];
while ($row = $event_types_result->fetch_assoc()) {
    $event_types[] = $row['event_type'];
}
?>

<head>
    <?php $title = "Logs de Segurança"; include 'partials/title-meta.php' ?>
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
                    window.location.href = 'seguranca_logs.php';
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
                            <h4 class="mb-0">Logs de Segurança</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="seguranca.php">Segurança</a></li>
                                    <li class="breadcrumb-item active">Logs</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Filtros</h4>
                            </div>
                            <div class="card-body">
                                <form method="GET" class="row g-3">
                                    <div class="col-md-3">
                                        <label for="ip" class="form-label">IP</label>
                                        <input type="text" class="form-control" id="ip" name="ip" 
                                               value="<?= htmlspecialchars($_GET['ip'] ?? '') ?>" 
                                               placeholder="Filtrar por IP">
                                    </div>
                                    
                                    <div class="col-md-3">
                                        <label for="event_type" class="form-label">Tipo de Evento</label>
                                        <select class="form-select" id="event_type" name="event_type">
                                            <option value="">Todos os eventos</option>
                                            <?php foreach ($event_types as $type): ?>
                                                <option value="<?= htmlspecialchars($type) ?>" 
                                                        <?= (isset($_GET['event_type']) && $_GET['event_type'] === $type) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($type) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-2">
                                        <label for="date_from" class="form-label">Data Início</label>
                                        <input type="date" class="form-control" id="date_from" name="date_from" 
                                               value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                                    </div>
                                    
                                    <div class="col-md-2">
                                        <label for="date_to" class="form-label">Data Fim</label>
                                        <input type="date" class="form-control" id="date_to" name="date_to" 
                                               value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                                    </div>
                                    
                                    <div class="col-md-2 d-flex align-items-end">
                                        <button type="submit" class="btn btn-primary me-2">
                                            <i class="iconoir-search me-1"></i>Filtrar
                                        </button>
                                        <a href="seguranca_logs.php" class="btn btn-secondary">
                                            <i class="iconoir-refresh me-1"></i>Limpar
                                        </a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Estatísticas -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-primary"><?= number_format($total_records) ?></h4>
                                            <p class="text-muted">Total de Registros</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-danger">
                                                <?php
                                                $sql_injection_count = $mysqli->query("SELECT COUNT(*) as total FROM security_logs WHERE event_type = 'SQL_INJECTION_ATTEMPT'")->fetch_assoc()['total'];
                                                echo number_format($sql_injection_count);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Tentativas SQL Injection</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-warning">
                                                <?php
                                                $banned_count = $mysqli->query("SELECT COUNT(*) as total FROM security_logs WHERE event_type IN ('IP_BANNED', 'MAC_BANNED')")->fetch_assoc()['total'];
                                                echo number_format($banned_count);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Banimentos</p>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="text-center">
                                            <h4 class="text-info">
                                                <?php
                                                $today_count = $mysqli->query("SELECT COUNT(*) as total FROM security_logs WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['total'];
                                                echo number_format($today_count);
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

                <!-- Tabela de Logs -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Logs de Segurança</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Data/Hora</th>
                                                <th>IP</th>
                                                <th>MAC Address</th>
                                                <th>Tipo de Evento</th>
                                                <th>Descrição</th>
                                                <th>URL</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php 
                                            // DEBUG TEMPORÁRIO
                                            echo "<!-- DEBUG: num_rows = " . $result->num_rows . " -->";
                                            echo "<!-- DEBUG: total_records = " . $total_records . " -->";
                                            echo "<!-- DEBUG: result object type = " . get_class($result) . " -->";
                                            echo "<!-- DEBUG: result is null = " . (is_null($result) ? 'true' : 'false') . " -->";
                                            
                                            if ($result->num_rows === 0): ?>
                                                <tr>
                                                    <td colspan="6" class="text-center">Nenhum log encontrado</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php while ($row = $result->fetch_assoc()): ?>
                                                    <tr>
                                                        <td><?= date('d/m/Y H:i:s', strtotime($row['created_at'])) ?></td>
                                                        <td>
                                                            <span class="badge bg-secondary"><?= htmlspecialchars($row['ip']) ?></span>
                                                        </td>
                                                        <td>
                                                            <?php if (!empty($row['mac_address'])): ?>
                                                                <span class="badge bg-info"><?= htmlspecialchars($row['mac_address']) ?></span>
                                                            <?php else: ?>
                                                                <span class="text-muted">-</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td>
                                                            <?php
                                                            $status_class = '';
                                                            $status_text = $row['event_type'];
                                                            
                                                            switch ($row['event_type']) {
                                                                case 'SQL_INJECTION_ATTEMPT':
                                                                    $status_class = 'badge bg-danger';
                                                                    $status_text = 'SQL Injection';
                                                                    break;
                                                                case 'IP_BANNED':
                                                                    $status_class = 'badge bg-warning';
                                                                    $status_text = 'IP Banido';
                                                                    break;
                                                                case 'MAC_BANNED':
                                                                    $status_class = 'badge bg-warning';
                                                                    $status_text = 'MAC Banido';
                                                                    break;
                                                                case 'BANNED_IP_ACCESS':
                                                                    $status_class = 'badge bg-danger';
                                                                    $status_text = 'Acesso Bloqueado';
                                                                    break;
                                                                case 'BANNED_MAC_ACCESS':
                                                                    $status_class = 'badge bg-danger';
                                                                    $status_text = 'MAC Bloqueado';
                                                                    break;
                                                                default:
                                                                    $status_class = 'badge bg-info';
                                                            }
                                                            ?>
                                                            <span class="<?= $status_class ?>"><?= $status_text ?></span>
                                                        </td>
                                                        <td>
                                                            <span title="<?= htmlspecialchars($row['description']) ?>">
                                                                <?= htmlspecialchars(substr($row['description'], 0, 50)) ?>
                                                                <?= strlen($row['description']) > 50 ? '...' : '' ?>
                                                            </span>
                                                        </td>
                                                        <td>
                                                            <?php if (!empty($row['url'])): ?>
                                                                <small class="text-muted"><?= htmlspecialchars($row['url']) ?></small>
                                                            <?php else: ?>
                                                                <span class="text-muted">-</span>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Paginação -->
                                <?php if ($total_pages > 1): ?>
                                    <nav aria-label="Paginação">
                                        <ul class="pagination justify-content-center">
                                            <?php if ($page > 1): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                                        Anterior
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                            
                                            <?php
                                            $start_page = max(1, $page - 2);
                                            $end_page = min($total_pages, $page + 2);
                                            
                                            for ($i = $start_page; $i <= $end_page; $i++):
                                            ?>
                                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                                        <?= $i ?>
                                                    </a>
                                                </li>
                                            <?php endfor; ?>
                                            
                                            <?php if ($page < $total_pages): ?>
                                                <li class="page-item">
                                                    <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                                        Próximo
                                                    </a>
                                                </li>
                                            <?php endif; ?>
                                        </ul>
                                    </nav>
                                <?php endif; ?>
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