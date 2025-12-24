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

// Funções para obter dados dos relatórios
function getSecurityReportData($mysqli, $period = '30') {
    $data = [];
    
    // Eventos por dia nos últimos X dias
    $qry = "SELECT DATE(created_at) as data, COUNT(*) as total 
            FROM security_logs 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY DATE(created_at)
            ORDER BY data";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $period);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['events_by_day'] = [];
    while ($row = $result->fetch_assoc()) {
        $data['events_by_day'][] = $row;
    }
    $stmt->close();
    
    // Tipos de eventos
    $qry = "SELECT event_type, COUNT(*) as total 
            FROM security_logs 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY event_type
            ORDER BY total DESC";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $period);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['events_by_type'] = [];
    while ($row = $result->fetch_assoc()) {
        $data['events_by_type'][] = $row;
    }
    $stmt->close();
    
    // IPs mais ativos
    $qry = "SELECT ip, COUNT(*) as total 
            FROM security_logs 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY ip
            ORDER BY total DESC
            LIMIT 10";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $period);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['top_ips'] = [];
    while ($row = $result->fetch_assoc()) {
        $data['top_ips'][] = $row;
    }
    $stmt->close();
    
    // Tentativas por tipo
    $qry = "SELECT type, COUNT(*) as total 
            FROM security_attempts 
            WHERE last_attempt >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY type
            ORDER BY total DESC";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $period);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['attempts_by_type'] = [];
    while ($row = $result->fetch_assoc()) {
        $data['attempts_by_type'][] = $row;
    }
    $stmt->close();
    
    // Banimentos por tipo
    $qry = "SELECT type, COUNT(*) as total 
            FROM security_bans 
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            GROUP BY type
            ORDER BY total DESC";
    $stmt = $mysqli->prepare($qry);
    $stmt->bind_param("i", $period);
    $stmt->execute();
    $result = $stmt->get_result();
    $data['bans_by_type'] = [];
    while ($row = $result->fetch_assoc()) {
        $data['bans_by_type'][] = $row;
    }
    $stmt->close();
    
    return $data;
}

$period = isset($_GET['period']) ? (int)$_GET['period'] : 30;
$report_data = getSecurityReportData($mysqli, $period);
?>

<head>
    <?php $title = "Relatórios de Segurança"; include 'partials/title-meta.php' ?>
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
                    window.location.href = 'seguranca_relatorios.php';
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
                            <h4 class="mb-0">Relatórios de Segurança</h4>
                            <div class="page-title-right">
                                <ol class="breadcrumb m-0">
                                    <li class="breadcrumb-item"><a href="index.php">Dashboard</a></li>
                                    <li class="breadcrumb-item"><a href="seguranca.php">Segurança</a></li>
                                    <li class="breadcrumb-item active">Relatórios</li>
                                </ol>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filtros -->
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body">
                                <form method="GET" class="row g-3 align-items-end">
                                    <div class="col-md-3">
                                        <label for="period" class="form-label">Período</label>
                                        <select class="form-select" id="period" name="period">
                                            <option value="7" <?= $period === 7 ? 'selected' : '' ?>>Últimos 7 dias</option>
                                            <option value="30" <?= $period === 30 ? 'selected' : '' ?>>Últimos 30 dias</option>
                                            <option value="90" <?= $period === 90 ? 'selected' : '' ?>>Últimos 90 dias</option>
                                            <option value="365" <?= $period === 365 ? 'selected' : '' ?>>Último ano</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="iconoir-refresh me-2"></i>Atualizar
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Gráficos -->
                <div class="row">
                    <!-- Eventos por Dia -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Eventos de Segurança por Dia</h4>
                            </div>
                            <div class="card-body">
                                <canvas id="eventsChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Tipos de Eventos -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Distribuição por Tipo de Evento</h4>
                            </div>
                            <div class="card-body">
                                <canvas id="eventTypesChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Tentativas por Tipo -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Tentativas de Ataque por Tipo</h4>
                            </div>
                            <div class="card-body">
                                <canvas id="attemptsChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <!-- Banimentos por Tipo -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Banimentos por Tipo</h4>
                            </div>
                            <div class="card-body">
                                <canvas id="bansChart" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabelas de Dados -->
                <div class="row">
                    <!-- IPs Mais Ativos -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">IPs Mais Ativos</h4>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>IP</th>
                                                <th>Eventos</th>
                                                <th>Último Evento</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($report_data['top_ips'])): ?>
                                                <tr>
                                                    <td colspan="3" class="text-center">Nenhum dado disponível</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($report_data['top_ips'] as $ip_data): ?>
                                                    <tr>
                                                        <td>
                                                            <span class="badge bg-secondary"><?= htmlspecialchars($ip_data['ip']) ?></span>
                                                        </td>
                                                        <td><?= number_format($ip_data['total']) ?></td>
                                                        <td>
                                                            <?php
                                                            $last_event_qry = "SELECT created_at FROM security_logs WHERE ip = ? ORDER BY created_at DESC LIMIT 1";
                                                            $stmt = $mysqli->prepare($last_event_qry);
                                                            $stmt->bind_param("s", $ip_data['ip']);
                                                            $stmt->execute();
                                                            $last_event = $stmt->get_result()->fetch_assoc();
                                                            $stmt->close();
                                                            echo $last_event ? date('d/m/Y H:i', strtotime($last_event['created_at'])) : '-';
                                                            ?>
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

                    <!-- Resumo Estatístico -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Resumo Estatístico</h4>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-6">
                                        <div class="text-center mb-3">
                                            <h4 class="text-primary">
                                                <?php
                                                $total_events = array_sum(array_column($report_data['events_by_day'], 'total'));
                                                echo number_format($total_events);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Total de Eventos</p>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-center mb-3">
                                            <h4 class="text-danger">
                                                <?php
                                                $sql_events = 0;
                                                foreach ($report_data['events_by_type'] as $event) {
                                                    if ($event['event_type'] === 'SQL_INJECTION_ATTEMPT') {
                                                        $sql_events = $event['total'];
                                                        break;
                                                    }
                                                }
                                                echo number_format($sql_events);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Tentativas SQL</p>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-center mb-3">
                                            <h4 class="text-warning">
                                                <?php
                                                $total_bans = array_sum(array_column($report_data['bans_by_type'], 'total'));
                                                echo number_format($total_bans);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Banimentos</p>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="text-center mb-3">
                                            <h4 class="text-info">
                                                <?php
                                                $total_attempts = array_sum(array_column($report_data['attempts_by_type'], 'total'));
                                                echo number_format($total_attempts);
                                                ?>
                                            </h4>
                                            <p class="text-muted">Tentativas</p>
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

    <script>
    // Gráfico de eventos por dia
    const eventsCtx = document.getElementById('eventsChart').getContext('2d');
    const eventsData = <?= json_encode($report_data['events_by_day']) ?>;
    
    const eventLabels = eventsData.map(item => {
        const date = new Date(item.data);
        return date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });
    });
    
    const eventValues = eventsData.map(item => parseInt(item.total));
    
    new Chart(eventsCtx, {
        type: 'line',
        data: {
            labels: eventLabels,
            datasets: [{
                label: 'Eventos',
                data: eventValues,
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
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    // Gráfico de tipos de eventos
    const eventTypesCtx = document.getElementById('eventTypesChart').getContext('2d');
    const eventTypesData = <?= json_encode($report_data['events_by_type']) ?>;
    
    const eventTypeLabels = eventTypesData.map(item => item.event_type);
    const eventTypeValues = eventTypesData.map(item => parseInt(item.total));
    const eventTypeColors = [
        'rgba(255, 99, 132, 0.8)',
        'rgba(54, 162, 235, 0.8)',
        'rgba(255, 206, 86, 0.8)',
        'rgba(75, 192, 192, 0.8)',
        'rgba(153, 102, 255, 0.8)'
    ];
    
    new Chart(eventTypesCtx, {
        type: 'doughnut',
        data: {
            labels: eventTypeLabels,
            datasets: [{
                data: eventTypeValues,
                backgroundColor: eventTypeColors,
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'bottom',
                }
            }
        }
    });

    // Gráfico de tentativas
    const attemptsCtx = document.getElementById('attemptsChart').getContext('2d');
    const attemptsData = <?= json_encode($report_data['attempts_by_type']) ?>;
    
    const attemptLabels = attemptsData.map(item => item.type);
    const attemptValues = attemptsData.map(item => parseInt(item.total));
    
    new Chart(attemptsCtx, {
        type: 'bar',
        data: {
            labels: attemptLabels,
            datasets: [{
                label: 'Tentativas',
                data: attemptValues,
                backgroundColor: 'rgba(255, 99, 132, 0.8)',
                borderColor: 'rgba(255, 99, 132, 1)',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'top',
                }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

    // Gráfico de banimentos
    const bansCtx = document.getElementById('bansChart').getContext('2d');
    const bansData = <?= json_encode($report_data['bans_by_type']) ?>;
    
    const banLabels = bansData.map(item => item.type);
    const banValues = bansData.map(item => parseInt(item.total));
    
    new Chart(bansCtx, {
        type: 'bar',
        data: {
            labels: banLabels,
            datasets: [{
                label: 'Banimentos',
                data: banValues,
                backgroundColor: 'rgba(255, 159, 64, 0.8)',
                borderColor: 'rgba(255, 159, 64, 1)',
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: 'top',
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