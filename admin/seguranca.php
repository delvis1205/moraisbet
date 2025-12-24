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

// Funções para obter estatísticas de segurança
function getSecurityStats($mysqli) {
    $stats = [];
    
    // Total de IPs banidos
    $qry = "SELECT COUNT(*) as total FROM security_bans WHERE type = 'ip' AND active = 1";
    $result = $mysqli->query($qry);
    $stats['ips_banidos'] = $result ? $result->fetch_assoc()['total'] : 0;
    
    // Total de MACs banidos
    $qry = "SELECT COUNT(*) as total FROM security_bans WHERE type = 'mac' AND active = 1";
    $result = $mysqli->query($qry);
    $stats['macs_banidos'] = $result ? $result->fetch_assoc()['total'] : 0;
    
    // Tentativas de SQL Injection hoje
    $qry = "SELECT COUNT(*) as total FROM security_attempts WHERE type = 'sql_injection' AND DATE(last_attempt) = CURDATE()";
    $result = $mysqli->query($qry);
    $stats['sql_injection_hoje'] = $result ? $result->fetch_assoc()['total'] : 0;
    
    // Logs de segurança hoje
    $qry = "SELECT COUNT(*) as total FROM security_logs WHERE DATE(created_at) = CURDATE()";
    $result = $mysqli->query($qry);
    $stats['logs_hoje'] = $result ? $result->fetch_assoc()['total'] : 0;
    
    // Últimos 7 dias de tentativas
    $qry = "SELECT DATE(last_attempt) as data, COUNT(*) as total 
            FROM security_attempts 
            WHERE last_attempt >= DATE_SUB(NOW(), INTERVAL 7 DAY)
            GROUP BY DATE(last_attempt)
            ORDER BY data";
    $result = $mysqli->query($qry);
    $stats['tentativas_7_dias'] = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $stats['tentativas_7_dias'][] = $row;
        }
    }
    
    return $stats;
}

$security_stats = getSecurityStats($mysqli);
?>

<head>
    <?php $title = "Segurança"; include 'partials/title-meta.php' ?>
    <link rel="stylesheet" href="assets/libs/jsvectormap/jsvectormap.min.css">
    <?php include 'partials/head-css.php' ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                    window.location.href = 'seguranca.php';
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
                            <h4 class="mb-0">Central de Segurança</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                    <li class="breadcrumb-item active">Segurança</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cards de Estatísticas -->
                <div class="row">
                    <div class="col-md-6 col-lg-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="row d-flex justify-content-center border-dashed-bottom pb-3">
                                    <div class="col-9">
                                        <p class="text-dark mb-0 fw-semibold fs-14">IPs Banidos</p>
                                        <h3 class="mt-2 mb-0 fw-bold text-danger"><?= $security_stats['ips_banidos'] ?></h3>
                                    </div>
                                    <div class="col-3 align-self-center">
                                        <div class="d-flex justify-content-center align-items-center thumb-xl bg-light rounded-circle mx-auto">
                                            <i class="iconoir-shield-check h1 align-self-center mb-0 text-danger"></i>
                                        </div>
                                    </div>
                                </div>
                                <p class="mb-0 text-truncate text-muted mt-3">
                                    <a href="seguranca-banimentos" class="text-primary">Gerenciar Banimentos →</a>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="row d-flex justify-content-center border-dashed-bottom pb-3">
                                    <div class="col-9">
                                        <p class="text-dark mb-0 fw-semibold fs-14">MACs Banidos</p>
                                        <h3 class="mt-2 mb-0 fw-bold text-warning"><?= $security_stats['macs_banidos'] ?></h3>
                                    </div>
                                    <div class="col-3 align-self-center">
                                        <div class="d-flex justify-content-center align-items-center thumb-xl bg-light rounded-circle mx-auto">
                                            <i class="iconoir-laptop h1 align-self-center mb-0 text-warning"></i>
                                        </div>
                                    </div>
                                </div>
                                <p class="mb-0 text-truncate text-muted mt-3">
                                    <a href="seguranca-banimentos" class="text-primary">Ver Detalhes →</a>
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="row d-flex justify-content-center border-dashed-bottom pb-3">
                                    <div class="col-9">
                                        <p class="text-dark mb-0 fw-semibold fs-14">Tentativas SQL Injection</p>
                                        <h3 class="mt-2 mb-0 fw-bold text-info"><?= $security_stats['sql_injection_hoje'] ?></h3>
                                    </div>
                                    <div class="col-3 align-self-center">
                                        <div class="d-flex justify-content-center align-items-center thumb-xl bg-light rounded-circle mx-auto">
                                            <i class="iconoir-database h1 align-self-center mb-0 text-info"></i>
                                        </div>
                                    </div>
                                </div>
                                <p class="mb-0 text-truncate text-muted mt-3">
                                    Tentativas hoje
                                </p>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6 col-lg-3">
                        <div class="card">
                            <div class="card-body">
                                <div class="row d-flex justify-content-center border-dashed-bottom pb-3">
                                    <div class="col-9">
                                        <p class="text-dark mb-0 fw-semibold fs-14">Logs de Segurança</p>
                                        <h3 class="mt-2 mb-0 fw-bold text-success"><?= $security_stats['logs_hoje'] ?></h3>
                                    </div>
                                    <div class="col-3 align-self-center">
                                        <div class="d-flex justify-content-center align-items-center thumb-xl bg-light rounded-circle mx-auto">
                                            <i class="iconoir-database h1 align-self-center mb-0 text-success"></i>
                                        </div>
                                    </div>
                                </div>
                                <p class="mb-0 text-truncate text-muted mt-3">
                                    <a href="seguranca-logs" class="text-primary">Ver Logs →</a>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gráfico de Tentativas -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Tentativas de Ataque - Últimos 7 Dias</h4>
                            </div>
                            <div class="card-body">
                                <canvas id="securityChart" height="100"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Ações Rápidas -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Ações Rápidas</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 mb-3">
                                        <a href="seguranca-banimentos" class="btn btn-outline-primary w-100">
                                            <i class="iconoir-shield-check me-2"></i>
                                            Gerenciar Banimentos
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <a href="seguranca-logs" class="btn btn-outline-info w-100">
                                            <i class="iconoir-file-text me-2"></i>
                                            Visualizar Logs
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <a href="seguranca-configuracoes" class="btn btn-outline-warning w-100">
                                            <i class="iconoir-settings me-2"></i>
                                            Configurações
                                        </a>
                                    </div>
                                    <div class="col-md-3 mb-3">
                                        <a href="seguranca-relatorios" class="btn btn-outline-success w-100">
                                            <i class="iconoir-graph-up me-2"></i>
                                            Relatórios
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Últimas Atividades -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Últimas Atividades de Segurança</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Data/Hora</th>
                                                <th>IP</th>
                                                <th>Evento</th>
                                                <th>Descrição</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $qry = "SELECT * FROM security_logs ORDER BY created_at DESC LIMIT 10";
                                            $result = $mysqli->query($qry);
                                            if ($result && $result->num_rows > 0) {
                                                while ($row = $result->fetch_assoc()) {
                                                    $status_class = '';
                                                    $status_text = '';
                                                    
                                                    switch ($row['event_type']) {
                                                        case 'SQL_INJECTION_ATTEMPT':
                                                            $status_class = 'badge bg-danger';
                                                            $status_text = 'Tentativa SQL';
                                                            break;
                                                        case 'IP_BANNED':
                                                            $status_class = 'badge bg-warning';
                                                            $status_text = 'IP Banido';
                                                            break;
                                                        case 'BANNED_IP_ACCESS':
                                                            $status_class = 'badge bg-danger';
                                                            $status_text = 'Acesso Bloqueado';
                                                            break;
                                                        default:
                                                            $status_class = 'badge bg-info';
                                                            $status_text = 'Evento';
                                                    }
                                                    ?>
                                                    <tr>
                                                        <td><?= date('d/m/Y H:i:s', strtotime($row['created_at'])) ?></td>
                                                        <td><?= htmlspecialchars($row['ip']) ?></td>
                                                        <td><?= htmlspecialchars($row['event_type']) ?></td>
                                                        <td><?= htmlspecialchars($row['description']) ?></td>
                                                        <td><span class="<?= $status_class ?>"><?= $status_text ?></span></td>
                                                    </tr>
                                                    <?php
                                                }
                                            } else {
                                                echo '<tr><td colspan="5" class="text-center">Nenhuma atividade registrada</td></tr>';
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include 'partials/vendor-scripts.php' ?>
    <?php include 'partials/app-scripts.php' ?>

    <script>
    // Gráfico de tentativas
    const ctx = document.getElementById('securityChart').getContext('2d');
    const securityData = <?= json_encode($security_stats['tentativas_7_dias']) ?>;
    
    const labels = securityData.map(item => {
        const date = new Date(item.data);
        return date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
    });
    
    const data = securityData.map(item => parseInt(item.total));
    
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Tentativas de Ataque',
                data: data,
                borderColor: 'rgb(75, 192, 192)',
                backgroundColor: 'rgba(75, 192, 192, 0.2)',
                tension: 0.1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'top',
                },
                title: {
                    display: true,
                    text: 'Tentativas de Ataque por Dia'
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });
    </script>
</body>
</html> 