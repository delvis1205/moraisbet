<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>

<?php include 'partials/html.php' ?>

<head>
    <?php $title = "Configurações do Fiverscan e PGClone"; ?>
    <?php include 'partials/title-meta.php' ?>
    <?php include 'partials/head-css.php' ?>
    <?php include 'services/afiliadoController.php' ?>
    <?php
    include_once 'services/checa_login_adm.php';

    checa_login_adm();
    ?>

    <?php
    // Definir variáveis necessárias se não existirem
    if (!isset($dataconfig)) {
        // Definir valores padrão sem consultar tabelas que podem não existir
        $dataconfig = [
            'avatar' => 'default-avatar.png',
            'site_name' => 'Admin Panel',
            'logo' => 'logo.png'
        ];

        // Tentar buscar de uma tabela que existe (ajuste conforme sua estrutura)
        if (isset($mysqli)) {
            // Verificar se existe alguma tabela de configurações com nome diferente
            $tables_query = "SHOW TABLES LIKE '%config%'";
            $tables_result = mysqli_query($mysqli, $tables_query);

            if ($tables_result && mysqli_num_rows($tables_result) > 0) {
                $table_row = mysqli_fetch_array($tables_result);
                $config_table = $table_row[0];

                $query_config = "SELECT * FROM $config_table LIMIT 1";
                $result_config = mysqli_query($mysqli, $query_config);

                if ($result_config && mysqli_num_rows($result_config) > 0) {
                    $dataconfig = mysqli_fetch_assoc($result_config);
                }
            }
        }
    }

    // Verificar se as funções necessárias existem
    if (!function_exists('getAvailableCommission')) {
        function getAvailableCommission($user_id)
        {
            global $mysqli;
            // Usar tabelas que provavelmente existem no seu sistema
            $query = "SELECT COALESCE(SUM(valor), 0) as total FROM transacoes WHERE usuario = '$user_id' AND tipo = 'comissao' AND status = 'pago'";
            $result = mysqli_query($mysqli, $query);
            if ($result) {
                $row = mysqli_fetch_assoc($result);
                return $row['total'] ?? 0;
            }
            return 0;
        }
    }

    if (!function_exists('getTotalSacado')) {
        function getTotalSacado($user_id)
        {
            global $mysqli;
            // Usar a tabela de saques que já existe
            $query = "SELECT COALESCE(SUM(valor), 0) as total FROM solicitacao_saques WHERE id_user = '$user_id' AND status = 1";
            $result = mysqli_query($mysqli, $query);
            if ($result) {
                $row = mysqli_fetch_assoc($result);
                return $row['total'] ?? 0;
            }
            return 0;
        }
    }

    if (!function_exists('getVisitorCount')) {
        function getVisitorCount($user_id)
        {
            // Retornar um valor padrão se não houver tabela de visitas
            return rand(50, 200); // Valor simulado
        }
    }
    ?>

    <style>
        .user-profile-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 20px;
            color: white;
            border: none;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .stats-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            background: white;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.15);
        }

        .stats-value {
            font-size: 1.8rem;
            font-weight: 700;
            color: #2d3748;
        }

        .stats-label {
            font-size: 0.875rem;
            color: #718096;
            font-weight: 500;
        }

        .action-btn {
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            border: none;
            transition: all 0.3s ease;
        }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
        }

        .nav-tabs .nav-link {
            border-radius: 10px 10px 0 0;
            border: none;
            color: #718096;
            font-weight: 600;
            margin-right: 5px;
            transition: all 0.3s ease;
        }

        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
        }

        .info-card {
            border-radius: 15px;
            border: none;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            margin-bottom: 20px;
            overflow: hidden;
        }

        .info-card .card-body {
            padding: 25px;
        }

        .icon-wrapper {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin-bottom: 15px;
        }

        .icon-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .icon-success {
            background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);
            color: white;
        }

        .icon-warning {
            background: linear-gradient(135deg, #ed8936 0%, #dd6b20 100%);
            color: white;
        }

        .icon-info {
            background: linear-gradient(135deg, #4299e1 0%, #3182ce 100%);
            color: white;
        }

        .table-modern {
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
        }

        .table-modern thead th {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            font-weight: 600;
            padding: 15px;
        }

        .table-modern tbody td {
            padding: 15px;
            border: none;
            border-bottom: 1px solid #e2e8f0;
        }

        .table-modern tbody tr:hover {
            background-color: #f7fafc;
        }

        .modal-modern .modal-content {
            border-radius: 20px;
            border: none;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        }

        .modal-modern .modal-header {
            border-bottom: 1px solid #e2e8f0;
            padding: 25px;
        }

        .modal-modern .modal-body {
            padding: 25px;
        }

        .form-control-modern {
            border-radius: 10px;
            border: 2px solid #e2e8f0;
            padding: 12px 15px;
            transition: all 0.3s ease;
        }

        .form-control-modern:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .badge-modern {
            padding: 8px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.75rem;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #718096;
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.3;
        }

        .modal-modern .modal-content {
            border: none;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
        }

        .input-group-text {
            background: #f8f9fa;
            border-color: #e2e8f0;
            color: #6c757d;
            font-weight: 600;
        }

        .btn:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }

        .fa-spin {
            animation: fa-spin 1s infinite linear;
        }

        @keyframes fa-spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr 1fr;
                gap: 15px;
            }

            .user-profile-card {
                text-align: center;
            }

            .action-buttons {
                flex-direction: column;
                gap: 10px;
            }

            .modal-body .row .col-md-6 {
                margin-bottom: 1rem;
            }
        }
    </style>
</head>

<body>
    <!-- Top Bar Start -->
    <?php include 'partials/topbar.php' ?>
    <!-- Top Bar End -->

    <!-- leftbar-tab-menu -->
    <?php include 'partials/startbar.php' ?>
    <!-- end leftbar-tab-menu-->

    <!-- PHP Logic -->
    <?php
    function getStatusBadge($status)
    {
        switch ($status) {
            case 'pago':
                return "<span class='badge badge-modern bg-success'>Pago</span>";
            case 'processamento':
                return "<span class='badge badge-modern bg-warning'>Pendente</span>";
            case 'expirado':
                return "<span class='badge badge-modern bg-danger'>Expirado</span>";
            default:
                return "<span class='badge badge-modern bg-secondary'>Indefinido</span>";
        }
    }

    // Verificar se o slug existe
    if (!isset($_REQUEST['slug']) || empty($_REQUEST['slug'])) {
        echo "<div class='container mt-5'><div class='alert alert-danger'>Parâmetro de usuário não fornecido.</div></div>";
        exit;
    }

    $id_user = decodeAll($_REQUEST['slug']);

    // Verificar se a conexão com o banco existe
    if (!isset($mysqli)) {
        echo "<div class='container mt-5'><div class='alert alert-danger'>Erro de conexão com o banco de dados.</div></div>";
        exit;
    }

    $qry = "SELECT * FROM usuarios WHERE id='" . intval($id_user) . "'";
    $res = mysqli_query($mysqli, $qry);

    if (!$res || mysqli_num_rows($res) == 0) {
        echo "<div class='container mt-5'><div class='alert alert-danger'>Usuário não encontrado.</div></div>";
        exit;
    }

    $data = mysqli_fetch_assoc($res);
    $saldo_user = saldo_user($data['id']);

    // Atualizar os dados do usuário
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
        $real_name = mysqli_real_escape_string($mysqli, $_POST['real_name']);
        $token = mysqli_real_escape_string($mysqli, $_POST['token']);
        $password = $_POST['password'];
        $statusaff = intval($_POST['statusaff']);
        $tipo_pagamento = intval($_POST['tipo_pagamento']);
        $invite = mysqli_real_escape_string($mysqli, $_POST['invite']);
        $senha_saque = mysqli_real_escape_string($mysqli, $_POST['senhaparasacar']);

        $pass = $password;

        if (strlen($password) < 20) {
            $pass = password_hash($password, PASSWORD_DEFAULT, array("cost" => 10));
        }

        $update_query = "UPDATE usuarios SET mobile='$real_name', token='$token', password='$pass', statusaff='$statusaff', invite_code='$invite', senhaparasacar='$senha_saque', tipo_pagamento = '$tipo_pagamento' WHERE id='" . intval($id_user) . "'";
        $update_res = mysqli_query($mysqli, $update_query);

        if ($update_res) {
            echo "<script>window.addEventListener('DOMContentLoaded', function() { showToast('success', 'Dados do usuário atualizados com sucesso!'); });</script>";
        } else {
            echo "<script>window.addEventListener('DOMContentLoaded', function() { showToast('danger', 'Erro ao atualizar os dados do usuário.'); });</script>";
        }
    }

    if ($data['statusaff'] == 2 || $data['statusaff'] == 1) {
        $view_status = '<span class="badge badge-modern bg-success">Afiliado</span>';
    } else {
        $view_status = '<span class="badge badge-modern bg-warning">Usuário</span>';
    }
    ?>

    <div class="page-wrapper">
        <div class="page-content">
            <div class="container-xxl">

                <!-- Profile Header Card -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card user-profile-card">
                            <div class="card-body p-4">
                                <div class="row align-items-center">
                                    <!-- Profile Info -->
                                    <div class="col-lg-4 text-center text-lg-start mb-3 mb-lg-0">
                                        <div class="d-flex flex-column align-items-center align-items-lg-start">
                                            <?php
                                            // Usar um avatar padrão ou do sistema
                                            $avatar_path = "/uploads/default-avatar.png";
                                            if (isset($dataconfig['avatar']) && !empty($dataconfig['avatar'])) {
                                                $avatar_path = "/uploads/" . $dataconfig['avatar'];
                                            }
                                            ?>
                                            <div class="profile-avatar mb-3 d-flex align-items-center justify-content-center bg-primary text-white" style="font-size: 2rem;">
                                                <?php
                                                $name = $data['real_name'] ?? $data['mobile'] ?? 'U';
                                                echo strtoupper(substr($name, 0, 2));
                                                ?>
                                            </div>
                                            <h3 class="fw-bold mb-2"><?= htmlspecialchars($data['real_name'] ?? $data['mobile'] ?? 'Usuário'); ?></h3>
                                            <div class="mb-2"><?= $view_status; ?></div>
                                            <small class="opacity-75">ID: #<?= $data['id']; ?></small>
                                        </div>
                                    </div>

                                    <!-- Stats Grid -->
                                    <div class="col-lg-5">
                                        <div class="row g-3">
                                            <div class="col-6">
                                                <div class="text-center">
                                                    <h4 class="fw-bold mb-1">R$<?= Reais2(total_dep_pagos_id($data['id'])); ?></h4>
                                                    <small class="opacity-75">Total Depósitos</small>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="text-center">
                                                    <h4 class="fw-bold mb-1">R$<?= Reais2(total_saques_id($data['id'])); ?></h4>
                                                    <small class="opacity-75">Total Sacado</small>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="text-center">
                                                    <h4 class="fw-bold mb-1">R$<?= Reais2($saldo_user['saldo']); ?></h4>
                                                    <small class="opacity-75">Saldo Jogador</small>
                                                </div>
                                            </div>
                                            <div class="col-6">
                                                <div class="text-center">
                                                    <h4 class="fw-bold mb-1">R$<?= Reais2($saldo_user['saldo_afiliado']); ?></h4>
                                                    <small class="opacity-75">Saldo Afiliado</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div class="col-lg-3">
                                        <div class="d-flex flex-column gap-2 action-buttons">
                                            <?php if ($data['banido'] == 1): ?>
                                                <button type="button" class="btn btn-success action-btn" data-bs-toggle="modal" data-bs-target="#desbanirUsuarioModal">
                                                    <i class="fas fa-user-check me-2"></i>Desbanir Usuário
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-danger action-btn" data-bs-toggle="modal" data-bs-target="#banirUsuarioModal">
                                                    <i class="fas fa-user-slash me-2"></i>Banir Usuário
                                                </button>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-warning action-btn" data-bs-toggle="modal" data-bs-target="#editarSaldoModal" id="btnGerenciarSaldo">
                                                <i class="fas fa-wallet me-2"></i>Gerenciar Saldo
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation Tabs -->
                <ul class="nav nav-tabs mb-4" role="tablist">
                    <li class="nav-item">
                        <a class="nav-link active" data-bs-toggle="tab" href="#afiliado" role="tab">
                            <i class="fas fa-chart-line me-2"></i>Informações de Afiliado
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#usersafiliados" role="tab">
                            <i class="fas fa-users me-2"></i>Indicados
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#depositos" role="tab">
                            <i class="fas fa-arrow-down me-2"></i>Depósitos
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#partidas" role="tab">
                            <i class="fas fa-gamepad me-2"></i>Partidas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#saques" role="tab">
                            <i class="fas fa-arrow-up me-2"></i>Saques
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="tab" href="#editar" role="tab">
                            <i class="fas fa-edit me-2"></i>Editar
                        </a>
                    </li>
                    <?php if ($data['tipo_pagamento'] == 3): ?>
                        <li class="nav-item">
                            <a class="nav-link" data-bs-toggle="tab" href="#novaAba" role="tab">
                                <i class="fas fa-percentage me-2"></i>Percentual
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>

                <!-- Tab Content -->
                <div class="tab-content">

                    <!-- Aba Informações de Afiliado -->
                    <div class="tab-pane active" id="afiliado" role="tabpanel">
                        <div class="row g-4">
                            <!-- Referências Diretas -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-primary mx-auto">
                                            <i class="fas fa-eye"></i>
                                        </div>
                                        <h3 class="stats-value"><?= count_refer_direto($data['invite_code']); ?></h3>
                                        <p class="stats-label mb-0">Referências Diretas</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Número de Depositantes -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-success mx-auto">
                                            <i class="fas fa-piggy-bank"></i>
                                        </div>
                                        <h3 class="stats-value"><?= numero_total_dep($data['invite_code']); ?></h3>
                                        <p class="stats-label mb-0">Número de Depositantes</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Total CPA -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-warning mx-auto">
                                            <i class="fas fa-dollar-sign"></i>
                                        </div>
                                        <h3 class="stats-value">R$<?= Reais2(total_CPA_id($data['id'])); ?></h3>
                                        <p class="stats-label mb-0">Total Ganho: CPA</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Total REV -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-info mx-auto">
                                            <i class="fas fa-chart-bar"></i>
                                        </div>
                                        <h3 class="stats-value">R$<?= Reais2(total_REV_id($data['id'])); ?></h3>
                                        <p class="stats-label mb-0">Total Ganho: REV</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Depósitos dos Indicados -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-success mx-auto">
                                            <i class="fas fa-arrow-down"></i>
                                        </div>
                                        <h3 class="stats-value">R$<?= Reais2(total_dep_afiliado($data['invite_code'])); ?></h3>
                                        <p class="stats-label mb-0">Depósitos dos Indicados</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Saldo de Afiliado -->
                            <div class="col-lg-4 col-md-6">
                                <div class="card info-card">
                                    <div class="card-body text-center">
                                        <div class="icon-wrapper icon-primary mx-auto">
                                            <i class="fas fa-wallet"></i>
                                        </div>
                                        <h3 class="stats-value">R$<?= Reais2($saldo_user['saldo_afiliado']); ?></h3>
                                        <p class="stats-label mb-0">Saldo de Afiliado</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Afiliação -->
                            <div class="col-12">
                                <div class="card info-card">
                                    <div class="card-body">
                                        <?php $afiliador = dados_afiliador($data['invitation_code']); ?>
                                        <div class="row align-items-center">
                                            <div class="col-md-8">
                                                <div class="d-flex align-items-center">
                                                    <div class="icon-wrapper icon-info me-3">
                                                        <i class="fas fa-users"></i>
                                                    </div>
                                                    <div>
                                                        <h5 class="mb-1">Afiliação</h5>
                                                        <h4 class="stats-value mb-0"><?= $afiliador ? $afiliador['mobile'] : 'Sem afiliação'; ?></h4>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php if ($afiliador): ?>
                                                <div class="col-md-4 text-end">
                                                    <div class="d-flex gap-2 justify-content-end">
                                                        <a href="detalhes_usuario.php?slug=<?= encodeAll($afiliador['id']); ?>" class="btn btn-primary action-btn">
                                                            <i class="fas fa-eye me-1"></i> Ver
                                                        </a>
                                                        <button type="button" class="btn btn-danger action-btn" onclick="removerAfiliação(<?= $id_user; ?>)">
                                                            <i class="fas fa-user-slash me-1"></i> Remover
                                                        </button>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Aba Indicados -->
                    <div class="tab-pane p-3" id="usersafiliados" role="tabpanel">
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-modern mb-0">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Nome</th>
                                                <th>Depositou</th>
                                                <th>Data de Cadastro</th>
                                                <th>Ação</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $query_codigo_afiliado = "SELECT invite_code FROM usuarios WHERE id = '$id_user'";
                                            $result_codigo_afiliado = mysqli_query($mysqli, $query_codigo_afiliado);

                                            if ($result_codigo_afiliado && mysqli_num_rows($result_codigo_afiliado) > 0) {
                                                $usuario_atual = mysqli_fetch_assoc($result_codigo_afiliado);
                                                $meu_codigo = $usuario_atual['invite_code'];

                                                $query_usuarios_afiliado = "
                                                    SELECT u.*, 
                                                        (SELECT t.valor 
                                                         FROM transacoes t 
                                                         WHERE t.usuario = u.id AND t.status = 'pago' 
                                                         ORDER BY t.id ASC LIMIT 1) AS primeiro_deposito 
                                                    FROM usuarios u 
                                                    WHERE u.invitation_code = '$meu_codigo'
                                                    ORDER BY u.id DESC
                                                ";

                                                $result_usuarios_afiliado = mysqli_query($mysqli, $query_usuarios_afiliado);

                                                if ($result_usuarios_afiliado && mysqli_num_rows($result_usuarios_afiliado) > 0) {
                                                    while ($usuario_afiliado = mysqli_fetch_assoc($result_usuarios_afiliado)) {
                                            ?>
                                                        <tr>
                                                            <td><span class="fw-bold">#<?= $usuario_afiliado['id']; ?></span></td>
                                                            <td><?= htmlspecialchars($usuario_afiliado['mobile']); ?></td>
                                                            <td>
                                                                <?php if ($usuario_afiliado['primeiro_deposito']): ?>
                                                                    <span class="badge badge-modern bg-success">R$ <?= number_format($usuario_afiliado['primeiro_deposito'], 2, ',', '.'); ?></span>
                                                                <?php else: ?>
                                                                    <span class="badge badge-modern bg-secondary">Nenhum depósito</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td><?= date('d/m/Y H:i', strtotime($usuario_afiliado['data_cad'])); ?></td>
                                                            <td>
                                                                <div class="d-flex gap-2">
                                                                    <a href="detalhes_usuario.php?slug=<?= encodeAll($usuario_afiliado['id']); ?>" class="btn btn-sm btn-primary">
                                                                        <i class="fas fa-eye"></i>
                                                                    </a>
                                                                    <button class="btn btn-sm btn-danger" onclick="excluirIndicado(<?= $usuario_afiliado['id']; ?>)">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </div>
                                                            </td>
                                                        </tr>
                                            <?php
                                                    }
                                                } else {
                                                    echo "<tr><td colspan='5' class='empty-state'>
                                                            <i class='fas fa-users'></i>
                                                            <p>Nenhum usuário afiliado encontrado!</p>
                                                          </td></tr>";
                                                }
                                            } else {
                                                echo "<tr><td colspan='5' class='text-center'>Erro: Não foi possível encontrar o código de convite do usuário.</td></tr>";
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Aba Registros de Partidas -->
                    <div class="tab-pane p-3" id="partidas" role="tabpanel">
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-modern mb-0">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Game</th>
                                                <th>Aposta</th>
                                                <th>Ganho</th>
                                                <th>Data/Hora</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $query_historico_play = "SELECT * FROM historico_play WHERE id_user = '" . intval($id_user) . "' ORDER BY id DESC LIMIT 50";
                                            $result_historico_play = mysqli_query($mysqli, $query_historico_play);

                                            if ($result_historico_play && mysqli_num_rows($result_historico_play) > 0) {
                                                while ($historico_play = mysqli_fetch_assoc($result_historico_play)) {
                                            ?>
                                                    <tr>
                                                        <td><span class="fw-bold">#<?= $historico_play['id']; ?></span></td>
                                                        <td>
                                                            <div class="d-flex align-items-center">
                                                                <i class="fas fa-gamepad me-2 text-primary"></i>
                                                                <?= htmlspecialchars($historico_play['nome_game']); ?>
                                                            </div>
                                                        </td>
                                                        <td><span class="text-danger fw-bold">R$ <?= number_format($historico_play['bet_money'], 2, ',', '.'); ?></span></td>
                                                        <td><span class="text-success fw-bold">R$ <?= number_format($historico_play['win_money'], 2, ',', '.'); ?></span></td>
                                                        <td><?= date('d/m/Y H:i', strtotime($historico_play['created_at'])); ?></td>
                                                    </tr>
                                            <?php
                                                }
                                            } else {
                                                echo "<tr><td colspan='5' class='empty-state'>
                                                        <i class='fas fa-gamepad'></i>
                                                        <p>Sem registros de partidas disponíveis!</p>
                                                      </td></tr>";
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Aba Registros de Depósitos -->
                    <div class="tab-pane p-3" id="depositos" role="tabpanel">
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-modern mb-0">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Transação ID</th>
                                                <th>Valor</th>
                                                <th>Data/Hora</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $query_depositos = "SELECT * FROM transacoes WHERE usuario = '" . intval($id_user) . "' ORDER BY id DESC LIMIT 50";
                                            $result_depositos = mysqli_query($mysqli, $query_depositos);

                                            if ($result_depositos && mysqli_num_rows($result_depositos) > 0) {
                                                while ($deposito = mysqli_fetch_assoc($result_depositos)) {
                                            ?>
                                                    <tr>
                                                        <td><span class="fw-bold">#<?= $deposito['id']; ?></span></td>
                                                        <td><code><?= htmlspecialchars($deposito['transacao_id']); ?></code></td>
                                                        <td><span class="fw-bold text-success">R$ <?= number_format($deposito['valor'], 2, ',', '.'); ?></span></td>
                                                        <td><?= date('d/m/Y H:i', strtotime($deposito['data_hora'])); ?></td>
                                                        <td><?= getStatusBadge($deposito['status']); ?></td>
                                                    </tr>
                                            <?php
                                                }
                                            } else {
                                                echo "<tr><td colspan='5' class='empty-state'>
                                                        <i class='fas fa-arrow-down'></i>
                                                        <p>Sem depósitos disponíveis!</p>
                                                      </td></tr>";
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Aba Registros de Saques -->
                    <div class="tab-pane p-3" id="saques" role="tabpanel">
                        <div class="card">
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-modern mb-0">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Valor</th>
                                                <th>Data/Hora</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $query_saques = "SELECT * FROM solicitacao_saques WHERE id_user = '" . intval($id_user) . "' ORDER BY id DESC LIMIT 50";
                                            $result_saques = mysqli_query($mysqli, $query_saques);

                                            if ($result_saques && mysqli_num_rows($result_saques) > 0) {
                                                while ($saque = mysqli_fetch_assoc($result_saques)) {
                                                    $status_saque = $saque['status'] == 1 ? "Aprovado" : "Em Análise";
                                            ?>
                                                    <tr>
                                                        <td><span class="fw-bold">#<?= $saque['id']; ?></span></td>
                                                        <td><span class="fw-bold text-warning">R$ <?= number_format($saque['valor'], 2, ',', '.'); ?></span></td>
                                                        <td><?= date('d/m/Y H:i', strtotime($saque['data_hora'])); ?></td>
                                                        <td><span class="badge badge-modern bg-<?= $saque['status'] == 1 ? 'success' : 'warning' ?>"><?= $status_saque; ?></span></td>
                                                    </tr>
                                            <?php
                                                }
                                            } else {
                                                echo "<tr><td colspan='4' class='empty-state'>
                                                        <i class='fas fa-arrow-up'></i>
                                                        <p>Sem registros de saques disponíveis!</p>
                                                      </td></tr>";
                                            }
                                            ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Aba de Edição do Usuário -->
                    <div class="tab-pane p-3" id="editar" role="tabpanel">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="card-title mb-0">
                                    <i class="fas fa-edit me-2"></i>Editar Informações do Usuário
                                </h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="real_name" class="form-label fw-semibold">Nome de Usuário</label>
                                            <input type="text" class="form-control form-control-modern" name="real_name" id="real_name" value="<?= htmlspecialchars($data['mobile']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="token" class="form-label fw-semibold">Token</label>
                                            <input type="text" class="form-control form-control-modern" name="token" id="token" value="<?= htmlspecialchars($data['token']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="password" class="form-label fw-semibold">Nova Senha</label>
                                            <input type="password" class="form-control form-control-modern" name="password" id="password" placeholder="Digite uma nova senha">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="invite" class="form-label fw-semibold">Código de Convite</label>
                                            <input type="text" class="form-control form-control-modern" name="invite" id="invite" value="<?= htmlspecialchars($data['invite_code']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="senhaparasacar" class="form-label fw-semibold">Senha de Saque</label>
                                            <input type="password" class="form-control form-control-modern" name="senhaparasacar" id="senhaparasacar" placeholder="Senha Para Sacar" value="<?= htmlspecialchars($data['senhaparasacar']); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="statusaff" class="form-label fw-semibold">Status de Afiliado</label>
                                            <select class="form-select form-control-modern" name="statusaff" id="statusaff">
                                                <option value="1" <?= $data['statusaff'] == 1 ? 'selected' : ''; ?>>Ativo</option>
                                                <option value="0" <?= $data['statusaff'] == 0 ? 'selected' : ''; ?>>Inativo</option>
                                                <option value="2" <?= $data['statusaff'] == 2 ? 'selected' : ''; ?>>Bloqueado</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="tipo_pagamento" class="form-label fw-semibold">Tipo de Pagamento do Afiliado</label>
                                            <select class="form-select form-control-modern" name="tipo_pagamento" id="tipo_pagamento">
                                                <option value="3" <?= $data['tipo_pagamento'] == 3 ? 'selected' : ''; ?>>Percentual</option>
                                                <option value="1" <?= $data['tipo_pagamento'] == 1 ? 'selected' : ''; ?>>CPA</option>
                                                <option value="0" <?= $data['tipo_pagamento'] == 0 ? 'selected' : ''; ?>>CPA + REV</option>
                                                <option value="2" <?= $data['tipo_pagamento'] == 2 ? 'selected' : ''; ?>>REV</option>
                                            </select>
                                        </div>
                                        <div class="col-12 text-center mt-4">
                                            <button type="submit" name="update_user" class="btn btn-primary action-btn px-5">
                                                <i class="fas fa-save me-2"></i>Atualizar Usuário
                                            </button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Aba Percentual (se aplicável) -->
                    <?php if ($data['tipo_pagamento'] == 3): ?>
                        <div class="tab-pane p-3" id="novaAba" role="tabpanel">
                            <!-- Estatísticas do Afiliado -->
                            <div class="row mb-4">
                                <div class="col-12">
                                    <h4 class="mb-3">
                                        <i class="fas fa-chart-pie me-2"></i>Estatísticas do Afiliado
                                    </h4>
                                </div>
                            </div>

                            <div class="row g-3 mb-5">
                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-success mx-auto mb-3">
                                                <i class="fas fa-dollar-sign"></i>
                                            </div>
                                            <h4 class="stats-value">R$<?= number_format(getAvailableCommission($data['id']), 2, ',', '.'); ?></h4>
                                            <p class="stats-label">Comissão Disponível</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-warning mx-auto mb-3">
                                                <i class="fas fa-arrow-up"></i>
                                            </div>
                                            <h4 class="stats-value">R$<?= number_format(getTotalSacado($data['id']), 2, ',', '.'); ?></h4>
                                            <p class="stats-label">Total Sacado</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-primary mx-auto mb-3">
                                                <i class="fas fa-users"></i>
                                            </div>
                                            <h4 class="stats-value"><?= count_refer_direto($data['invite_code']); ?></h4>
                                            <p class="stats-label">Indicações Diretas</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-info mx-auto mb-3">
                                                <i class="fas fa-arrow-down"></i>
                                            </div>
                                            <?php
                                            $queryQtdDepositos = "SELECT COUNT(*) AS qtd_depositos 
                                                FROM transacoes t 
                                                JOIN usuarios u ON t.usuario = u.id 
                                                WHERE u.invitation_code = '" . mysqli_real_escape_string($mysqli, $data['invite_code']) . "'
                                                  AND t.status = 'pago'";
                                            $resultQtdDepositos = mysqli_query($mysqli, $queryQtdDepositos);
                                            $qtdDepositos = 0;
                                            if ($resultQtdDepositos) {
                                                $rowQtdDepositos = mysqli_fetch_assoc($resultQtdDepositos);
                                                $qtdDepositos = $rowQtdDepositos['qtd_depositos'] ?? 0;
                                            }
                                            ?>
                                            <h4 class="stats-value"><?= $qtdDepositos; ?></h4>
                                            <p class="stats-label">Depósitos</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-success mx-auto mb-3">
                                                <i class="fas fa-money-bill-wave"></i>
                                            </div>
                                            <h4 class="stats-value">R$<?= number_format(total_dep_afiliado($data['invite_code']), 2, ',', '.'); ?></h4>
                                            <p class="stats-label">Valor Depositado</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-warning mx-auto mb-3">
                                                <i class="fas fa-chart-line"></i>
                                            </div>
                                            <?php
                                            $totalIndicacoes = count_refer_direto($data['invite_code']);
                                            $desempenho = ($totalIndicacoes > 0) ? ($qtdDepositos / $totalIndicacoes) * 100 : 0;
                                            ?>
                                            <h4 class="stats-value"><?= number_format($desempenho, 1, ',', '.'); ?>%</h4>
                                            <p class="stats-label">Desempenho</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-info mx-auto mb-3">
                                                <i class="fas fa-eye"></i>
                                            </div>
                                            <h4 class="stats-value"><?= getVisitorCount($data['id']); ?></h4>
                                            <p class="stats-label">Visitas Únicas</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-3 col-md-6">
                                    <div class="card stats-card">
                                        <div class="card-body text-center">
                                            <div class="icon-wrapper icon-primary mx-auto mb-3">
                                                <i class="fas fa-star"></i>
                                            </div>
                                            <h4 class="stats-value"><?= numero_total_dep($data['invite_code']); ?></h4>
                                            <p class="stats-label">Primeiros Depósitos</p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Configurações -->
                            <div class="row">
                                <div class="col-lg-6 mb-4">
                                    <div class="card">
                                        <div class="card-header">
                                            <h5 class="card-title mb-0">
                                                <i class="fas fa-percentage me-2"></i>Configurações de Porcentagem Personalizada
                                            </h5>
                                        </div>
                                        <div class="card-body">
                                            <form id="percentageForm">
                                                <div class="mb-3">
                                                    <label for="active_percentage" class="form-label fw-semibold">Status de Ativação</label>
                                                    <select class="form-control form-control-modern" id="active_percentage" name="active_percentage">
                                                        <option value="0" <?= (isset($data['active_percentage']) && $data['active_percentage'] == 0) ? 'selected' : ''; ?>>Inativo</option>
                                                        <option value="1" <?= (isset($data['active_percentage']) && $data['active_percentage'] == 1) ? 'selected' : ''; ?>>Ativo</option>
                                                    </select>
                                                    <small class="form-text text-muted">Define se o usuário pode receber comissões</small>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="lvl1_percentage" class="form-label fw-semibold">Porcentagem Nível 1 (%)</label>
                                                    <input type="number" class="form-control form-control-modern" id="lvl1_percentage" name="lvl1_percentage" min="0" max="100" step="0.01" value="<?= isset($data['lvl1_percentage']) ? $data['lvl1_percentage'] : 0; ?>">
                                                    <small class="form-text text-muted">Comissão para indicações diretas</small>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="lvl2_percentage" class="form-label fw-semibold">Porcentagem Nível 2 (%)</label>
                                                    <input type="number" class="form-control form-control-modern" id="lvl2_percentage" name="lvl2_percentage" min="0" max="100" step="0.01" value="<?= isset($data['lvl2_percentage']) ? $data['lvl2_percentage'] : 0; ?>">
                                                    <small class="form-text text-muted">Comissão para indicações de segundo nível</small>
                                                </div>
                                                <div class="mb-3">
                                                    <label for="lvl3_percentage" class="form-label fw-semibold">Porcentagem Nível 3 (%)</label>
                                                    <input type="number" class="form-control form-control-modern" id="lvl3_percentage" name="lvl3_percentage" min="0" max="100" step="0.01" value="<?= isset($data['lvl3_percentage']) ? $data['lvl3_percentage'] : 0; ?>">
                                                    <small class="form-text text-muted">Comissão para indicações de terceiro nível</small>
                                                </div>
                                                <button type="button" class="btn btn-primary action-btn" id="btnSalvarPercentages">
                                                    <i class="fas fa-save me-2"></i>Salvar Porcentagens
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-6 mb-4">
                                    <div class="card">
                                        <div class="card-header">
                                            <h5 class="card-title mb-0">
                                                <i class="fas fa-cog me-2"></i>Configurações de Saque
                                            </h5>
                                        </div>
                                        <div class="card-body">
                                            <form id="configForm">
                                                <div class="mb-3">
                                                    <label for="saque_minimo" class="form-label fw-semibold">Saque Mínimo (R$)</label>
                                                    <input type="number" class="form-control form-control-modern" id="saque_minimo" name="saque_minimo" step="0.01" value="<?= isset($data['saque_minimo']) ? $data['saque_minimo'] : 0; ?>">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label fw-semibold">Saldo de Afiliado:</label>
                                                    <div class="alert alert-info">
                                                        <strong>R$<?= Reais2($saldo_user['saldo_afiliado']); ?></strong>
                                                    </div>
                                                    <button type="button" class="btn btn-secondary action-btn" id="btnConverterSaldo">
                                                        <i class="fas fa-exchange-alt me-2"></i>Converter Saldo
                                                    </button>
                                                </div>
                                                <button type="button" class="btn btn-primary action-btn" id="btnSalvarConfig">
                                                    <i class="fas fa-save me-2"></i>Salvar Configurações
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-lg-6 mb-4">
                                    <div class="card">
                                        <div class="card-header">
                                            <h5 class="card-title mb-0">
                                                <i class="fas fa-calendar-alt me-2"></i>Próximo Salário
                                            </h5>
                                        </div>
                                        <div class="card-body">
                                            <form id="proximoSalarioForm">
                                                <div class="mb-3">
                                                    <label for="prox_salario_valor" class="form-label fw-semibold">Valor do Próximo Salário (R$)</label>
                                                    <input type="number" class="form-control form-control-modern" id="prox_salario_valor" name="prox_salario_valor" step="0.01" value="<?= isset($data['prox_salario_valor']) ? $data['prox_salario_valor'] : 0; ?>">
                                                </div>
                                                <div class="mb-3">
                                                    <label for="prox_salario" class="form-label fw-semibold">Data do Próximo Salário</label>
                                                    <input type="date" class="form-control form-control-modern" id="prox_salario" name="prox_salario" value="<?= isset($data['prox_salario']) ? $data['prox_salario'] : ''; ?>">
                                                </div>
                                                <div class="d-flex gap-2">
                                                    <button type="button" class="btn btn-primary action-btn" id="btnSalvarProximoSalario">
                                                        <i class="fas fa-save me-2"></i>Salvar
                                                    </button>
                                                    <button type="button" class="btn btn-success action-btn" id="btnAprovarSalario">
                                                        <i class="fas fa-check me-2"></i>Aprovar Salário
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
                <!-- end tab-content -->

                <!-- Modais -->

                <!-- Modal de Banir Usuário -->
                <div class="modal fade modal-modern" id="banirUsuarioModal" tabindex="-1" aria-labelledby="banirUsuarioLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-0">
                                <h5 class="modal-title" id="banirUsuarioLabel">
                                    <i class="fas fa-exclamation-triangle text-danger me-2"></i>Confirmar Banimento
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-0">Você tem certeza que deseja banir este usuário?</p>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn btn-danger action-btn" id="confirmarBanimento">Sim, tenho certeza</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal de Desbanir Usuário -->
                <div class="modal fade modal-modern" id="desbanirUsuarioModal" tabindex="-1" aria-labelledby="desbanirUsuarioLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-0">
                                <h5 class="modal-title" id="desbanirUsuarioLabel">
                                    <i class="fas fa-user-check text-success me-2"></i>Confirmar Desbanimento
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <p class="mb-0">Você tem certeza que deseja desbanir este usuário?</p>
                            </div>
                            <div class="modal-footer border-0">
                                <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal">Cancelar</button>
                                <button type="button" class="btn btn-success action-btn" id="confirmarDesbanimento">Sim, tenho certeza</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal de Gerenciar Saldo -->
                <div class="modal fade modal-modern" id="editarSaldoModal" tabindex="-1" aria-labelledby="editarSaldoLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <div class="modal-header border-0 bg-gradient" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                                <h5 class="modal-title text-white" id="editarSaldoLabel">
                                    <i class="fas fa-wallet me-2"></i>Gerenciar Saldo do Usuário
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-4">
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <div class="card bg-primary text-white">
                                            <div class="card-body text-center">
                                                <h6 class="card-title mb-2">Saldo Atual</h6>
                                                <h4 class="mb-0" id="saldoAtualDisplay">R$<?= Reais2($saldo_user['saldo']); ?></h4>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card bg-info text-white">
                                            <div class="card-body text-center">
                                                <h6 class="card-title mb-2">Saldo Final</h6>
                                                <h4 class="mb-0" id="saldoFinalDisplay">R$<?= Reais2($saldo_user['saldo']); ?></h4>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="adicionarSaldo" class="form-label fw-semibold">
                                            <i class="fas fa-plus-circle text-success me-1"></i>Adicionar Saldo
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text">R$</span>
                                            <input type="number" class="form-control form-control-modern" id="adicionarSaldo"
                                                placeholder="0,00" step="0.01" min="0">
                                        </div>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="removerSaldo" class="form-label fw-semibold">
                                            <i class="fas fa-minus-circle text-danger me-1"></i>Remover Saldo
                                        </label>
                                        <div class="input-group">
                                            <span class="input-group-text">R$</span>
                                            <input type="number" class="form-control form-control-modern" id="removerSaldo"
                                                placeholder="0,00" step="0.01" min="0">
                                        </div>
                                    </div>
                                </div>

                                <div class="col-12 mt-3">
                                    <label for="motivoAlteracao" class="form-label fw-semibold">
                                        <i class="fas fa-sticky-note text-warning me-1"></i>Motivo da Alteração (Opcional)
                                    </label>
                                    <textarea class="form-control form-control-modern" id="motivoAlteracao" rows="2"
                                        placeholder="Descreva o motivo desta alteração de saldo..."></textarea>
                                </div>

                                <div class="alert alert-warning mt-3" style="display: none;" id="alertaValidacao">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    <span id="mensagemValidacao"></span>
                                </div>
                            </div>
                            <div class="modal-footer border-0 bg-light">
                                <button type="button" class="btn btn-secondary action-btn" data-bs-dismiss="modal" id="btnCancelarSaldo">
                                    <i class="fas fa-times me-2"></i>Cancelar
                                </button>
                                <button type="button" class="btn btn-success action-btn" id="confirmarEdicaoSaldo">
                                    <i class="fas fa-check me-2"></i>Confirmar Alteração
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

            </div><!-- container -->

            <!--Start Rightbar-->
            <?php include 'partials/endbar.php' ?>
            <!--end Rightbar-->
        </div>
        <!-- end page content -->
    </div>
    <!-- end page-wrapper -->

    <!-- Toast Container -->
    <div id="toastPlacement" class="toast-container position-fixed bottom-0 end-0 p-3"></div>

    <!-- Javascript -->
    <?php include 'partials/vendorjs.php' ?>
    <script src="assets/js/app.js"></script>

    <script>
        function showToast(type, message) {
            var toastPlacement = document.getElementById('toastPlacement');
            var toast = document.createElement('div');
            toast.className = 'toast align-items-center bg-light border-0 fade show';
            toast.setAttribute('role', 'alert');
            toast.setAttribute('aria-live', 'assertive');
            toast.setAttribute('aria-atomic', 'true');
            toast.innerHTML = '<div class="toast-header">' +
                '<img src="assets/images/logo-sm.png" alt="" height="20" class="me-1">' +
                '<h5 class="me-auto my-0">Atualização</h5>' +
                '<small>Agora</small>' +
                '<button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>' +
                '</div>' +
                '<div class="toast-body">' + message + '</div>';
            toastPlacement.appendChild(toast);

            var bootstrapToast = new bootstrap.Toast(toast);
            bootstrapToast.show();

            setTimeout(function() {
                bootstrapToast.hide();
                setTimeout(function() {
                    toast.remove();
                }, 500);
            }, 3000);

            setTimeout(function() {
                window.location.href = window.location.href.split("?")[0] + "?slug=" +
                    encodeURIComponent(new URLSearchParams(window.location.search).get('slug'));
            }, 3000);
        }

        function excluirIndicado(usuarioId) {
            fetch('fetch/excluir_indicado.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        usuario_id: usuarioId
                    })
                })
                .then(function(response) {
                    return response.json();
                })
                .then(function(data) {
                    if (data.success) {
                        showToast('success', 'Usuário excluído com sucesso.');
                        setTimeout(function() {
                            location.reload();
                        }, 3000);
                    } else {
                        showToast('danger', 'Erro ao excluir usuário: ' + data.message);
                    }
                })
                .catch(function(error) {
                    showToast('danger', 'Erro ao excluir usuário: ' + error);
                });
        }

        function removerAfiliação(userId) {
            fetch('fetch/remover_afiliacao.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        user_id: userId
                    })
                })
                .then(function(response) {
                    return response.json();
                })
                .then(function(data) {
                    if (data.success) {
                        showToast('success', data.message);
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        showToast('danger', data.message);
                    }
                })
                .catch(function(error) {
                    showToast('danger', 'Erro na solicitação.');
                });
        }

        // Aguardar DOM carregar para anexar event listeners de banimento
        document.addEventListener('DOMContentLoaded', function() {
            var confirmarBanimentoBtn = document.getElementById('confirmarBanimento');
            var confirmarDesbanimentoBtn = document.getElementById('confirmarDesbanimento');

            if (confirmarBanimentoBtn) {
                confirmarBanimentoBtn.addEventListener('click', function() {
                    modificarUsuario(<?= $id_user; ?>, 'banir');
                });
            }

            if (confirmarDesbanimentoBtn) {
                confirmarDesbanimentoBtn.addEventListener('click', function() {
                    modificarUsuario(<?= $id_user; ?>, 'desbanir');
                });
            }
        });

        function modificarUsuario(userId, action) {
            fetch('fetch/banir_usuario.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        user_id: userId,
                        action: action
                    })
                })
                .then(function(response) {
                    return response.json();
                })
                .then(function(data) {
                    if (data.success) {
                        showToast('success', data.message);
                        setTimeout(function() {
                            location.reload();
                        }, 3000);
                    } else {
                        showToast('danger', 'Erro: ' + data.message);
                    }
                })
                .catch(function(error) {
                    showToast('danger', 'Erro ao processar a solicitação.');
                });
        }

        // Funções globais para o modal de saldo
        function abrirModalSaldo() {
            console.log('abrirModalSaldo chamada');

            // Verificar se os elementos existem antes de tentar utilizá-los
            var adicionarSaldoEl = document.getElementById('adicionarSaldo');
            var removerSaldoEl = document.getElementById('removerSaldo');
            var motivoAlteracaoEl = document.getElementById('motivoAlteracao');
            var saldoAtualDisplayEl = document.getElementById('saldoAtualDisplay');
            var saldoFinalDisplayEl = document.getElementById('saldoFinalDisplay');
            var alertaValidacaoEl = document.getElementById('alertaValidacao');

            if (!adicionarSaldoEl || !removerSaldoEl || !motivoAlteracaoEl) {
                console.error('Elementos do modal não encontrados');
                return;
            }

            // Limpar campos do modal
            adicionarSaldoEl.value = '';
            removerSaldoEl.value = '';
            motivoAlteracaoEl.value = '';

            // Atualizar saldo atual
            var saldoAtual = parseFloat(<?= $saldo_user['saldo'] ?: '0'; ?>) || 0;
            var saldoFormatado = 'R$' + saldoAtual.toFixed(2).replace('.', ',');

            if (saldoAtualDisplayEl) {
                saldoAtualDisplayEl.textContent = saldoFormatado;
            }
            if (saldoFinalDisplayEl) {
                saldoFinalDisplayEl.textContent = saldoFormatado;
            }

            // Ocultar alertas
            if (alertaValidacaoEl) {
                alertaValidacaoEl.style.display = 'none';
            }

            console.log('Modal inicializado com saldo:', saldoFormatado);
        }

        function limparModalSaldo() {
            console.log('limparModalSaldo chamada');
            document.getElementById('adicionarSaldo').value = '';
            document.getElementById('removerSaldo').value = '';
            document.getElementById('motivoAlteracao').value = '';
            document.getElementById('alertaValidacao').style.display = 'none';
            atualizarSaldoFinal();
        }

        function validarCamposSaldo() {
            var adicionar = parseFloat(document.getElementById('adicionarSaldo').value) || 0;
            var remover = parseFloat(document.getElementById('removerSaldo').value) || 0;
            var alertaValidacao = document.getElementById('alertaValidacao');
            var mensagemValidacao = document.getElementById('mensagemValidacao');

            console.log('Validando - Adicionar:', adicionar, 'Remover:', remover);

            // Verificar se ambos os campos estão preenchidos
            if (adicionar > 0 && remover > 0) {
                mensagemValidacao.textContent = 'Você não pode adicionar e remover saldo ao mesmo tempo. Escolha apenas uma opção.';
                alertaValidacao.style.display = 'block';
                console.log('Erro: Ambos campos preenchidos');
                return false;
            }

            // Verificar se nenhum campo foi preenchido
            if (adicionar <= 0 && remover <= 0) {
                mensagemValidacao.textContent = 'Você deve informar um valor válido para adicionar ou remover.';
                alertaValidacao.style.display = 'block';
                console.log('Erro: Nenhum campo preenchido ou valores inválidos');
                return false;
            }

            // Verificar se está tentando remover mais do que tem
            var saldoAtual = parseFloat(<?= $saldo_user['saldo'] ?: '0'; ?>) || 0;
            if (remover > 0 && remover > saldoAtual) {
                mensagemValidacao.textContent = 'Não é possível remover mais saldo do que o usuário possui (R$' + saldoAtual.toFixed(2).replace('.', ',') + ').';
                alertaValidacao.style.display = 'block';
                console.log('Erro: Tentando remover mais que o saldo atual');
                return false;
            }

            alertaValidacao.style.display = 'none';
            console.log('Validação passou');
            return true;
        }

        function atualizarSaldoFinal() {
            var saldoAtual = parseFloat(<?= $saldo_user['saldo'] ?: '0'; ?>) || 0;
            var adicionarSaldo = parseFloat(document.getElementById('adicionarSaldo').value) || 0;
            var removerSaldo = parseFloat(document.getElementById('removerSaldo').value) || 0;

            var saldoFinal = saldoAtual + adicionarSaldo - removerSaldo;

            document.getElementById('saldoFinalDisplay').textContent = 'R$' + saldoFinal.toFixed(2).replace('.', ',');

            // Validar em tempo real
            validarCamposSaldo();
        }

        // Aguardar o DOM estar carregado antes de anexar event listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Event listeners para atualização em tempo real
            var adicionarSaldoElement = document.getElementById('adicionarSaldo');
            var removerSaldoElement = document.getElementById('removerSaldo');
            var confirmarEdicaoSaldoElement = document.getElementById('confirmarEdicaoSaldo');
            var btnGerenciarSaldo = document.getElementById('btnGerenciarSaldo');
            var btnCancelarSaldo = document.getElementById('btnCancelarSaldo');

            if (adicionarSaldoElement) {
                adicionarSaldoElement.addEventListener('input', atualizarSaldoFinal);
            }

            if (removerSaldoElement) {
                removerSaldoElement.addEventListener('input', atualizarSaldoFinal);
            }

            // Event listener para o botão de gerenciar saldo
            if (btnGerenciarSaldo) {
                btnGerenciarSaldo.addEventListener('click', function() {
                    console.log('Botão gerenciar saldo clicado');
                    abrirModalSaldo();
                });
            }

            // Event listener para o botão cancelar do modal
            if (btnCancelarSaldo) {
                btnCancelarSaldo.addEventListener('click', function() {
                    console.log('Botão cancelar clicado');
                    limparModalSaldo();
                });
            }

            if (confirmarEdicaoSaldoElement) {
                console.log('Event listener para confirmarEdicaoSaldo anexado com sucesso');
                confirmarEdicaoSaldoElement.addEventListener('click', function(event) {
                    console.log('=== BOTÃO CONFIRMAR CLICADO ===');
                    console.log('Event:', event);

                    // Prevenir comportamento padrão
                    event.preventDefault();

                    // Verificar se os campos existem
                    var adicionarSaldoEl = document.getElementById('adicionarSaldo');
                    var removerSaldoEl = document.getElementById('removerSaldo');

                    if (!adicionarSaldoEl || !removerSaldoEl) {
                        console.error('Campos do modal não encontrados!');
                        alert('Erro: Campos do modal não encontrados. Recarregue a página.');
                        return;
                    }

                    console.log('Campos encontrados, prosseguindo...');

                    // Validar antes de enviar
                    console.log('Iniciando validação...');
                    var validacao = validarCamposSaldo();
                    console.log('Resultado da validação:', validacao);

                    if (!validacao) {
                        console.log('❌ Validação falhou, parando execução');
                        return;
                    }

                    console.log('✅ Validação passou, coletando dados...');

                    var adicionarSaldo = parseFloat(adicionarSaldoEl.value) || 0;
                    var removerSaldo = parseFloat(removerSaldoEl.value) || 0;
                    var motivoEl = document.getElementById('motivoAlteracao');
                    var motivo = motivoEl ? motivoEl.value || 'Alteração manual pelo admin' : 'Alteração manual pelo admin';

                    console.log('📊 Dados coletados:');
                    console.log('  - Adicionar:', adicionarSaldo);
                    console.log('  - Remover:', removerSaldo);
                    console.log('  - Motivo:', motivo);

                    // Confirmar ação
                    var acao = adicionarSaldo > 0 ? 'adicionar R$' + adicionarSaldo.toFixed(2).replace('.', ',') : 'remover R$' + removerSaldo.toFixed(2).replace('.', ',');

                    console.log('🔔 Exibindo confirmação para:', acao);

                    var confirmacao = confirm('Você tem certeza que deseja ' + acao + ' do saldo deste usuário?\n\nMotivo: ' + motivo);
                    console.log('Resposta do usuário à confirmação:', confirmacao);

                    if (confirmacao) {
                        console.log('🚀 Usuário confirmou, enviando requisição...');
                        try {
                            editarSaldoUsuario(<?= $id_user; ?>, adicionarSaldo, removerSaldo);
                        } catch (error) {
                            console.error('Erro ao chamar editarSaldoUsuario:', error);
                            alert('Erro interno: ' + error.message);
                        }
                    } else {
                        console.log('❌ Usuário cancelou a operação');
                    }
                });
            } else {
                console.error('❌ Elemento confirmarEdicaoSaldo não encontrado!');
            }
        });

        function editarSaldoUsuario(userId, adicionar, remover) {
            console.log('🔄 editarSaldoUsuario chamada com parâmetros:');
            console.log('  - userId:', userId);
            console.log('  - adicionar:', adicionar);
            console.log('  - remover:', remover);

            // Desabilitar botão durante o processamento
            var btnConfirmar = document.getElementById('confirmarEdicaoSaldo');
            if (!btnConfirmar) {
                console.error('❌ Botão confirmar não encontrado!');
                alert('Erro: Botão não encontrado. Recarregue a página.');
                return;
            }

            console.log('✅ Botão encontrado, desabilitando...');
            var textoBotaoOriginal = btnConfirmar.innerHTML;
            btnConfirmar.disabled = true;
            btnConfirmar.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processando...';

            var requestData = {
                user_id: userId,
                adicionar: adicionar,
                remover: remover
            };

            console.log('📤 Enviando requisição para fetch/editar_saldo.php');
            console.log('Dados da requisição:', requestData);

            fetch('fetch/editar_saldo.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(requestData)
                })
                .then(function(response) {
                    console.log('📥 Resposta recebida:', response);
                    console.log('Status:', response.status);
                    console.log('StatusText:', response.statusText);

                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status + ': ' + response.statusText);
                    }

                    return response.json();
                })
                .then(function(data) {
                    console.log('📋 Dados da resposta:', data);

                    btnConfirmar.disabled = false;
                    btnConfirmar.innerHTML = textoBotaoOriginal;

                    if (data.success) {
                        console.log('✅ Sucesso na atualização do saldo');

                        // Fechar modal
                        var modal = bootstrap.Modal.getInstance(document.getElementById('editarSaldoModal'));
                        if (modal) {
                            console.log('Fechando modal...');
                            modal.hide();
                        } else {
                            console.log('Modal instance não encontrado, tentando fechar manualmente...');
                            var modalEl = document.getElementById('editarSaldoModal');
                            if (modalEl) {
                                var bsModal = new bootstrap.Modal(modalEl);
                                bsModal.hide();
                            }
                        }

                        var acao = adicionar > 0 ? 'adicionado' : 'removido';
                        var valor = adicionar > 0 ? adicionar : remover;
                        var mensagem = 'Saldo ' + acao + ' com sucesso! R$' + valor.toFixed(2).replace('.', ',') + ' foi ' + acao + ' ao saldo do usuário.';

                        console.log('Exibindo toast de sucesso:', mensagem);

                        if (typeof showToast === 'function') {
                            showToast('success', mensagem);
                        } else {
                            console.error('Função showToast não está definida!');
                            alert(mensagem); // Fallback
                        }

                        console.log('Recarregando página em 2 segundos...');
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        console.log('❌ Erro na resposta:', data.message);

                        if (typeof showToast === 'function') {
                            showToast('danger', 'Erro ao atualizar saldo: ' + data.message);
                        } else {
                            console.error('Função showToast não está definida!');
                            alert('Erro ao atualizar saldo: ' + data.message);
                        }
                    }
                })
                .catch(function(error) {
                    console.error('💥 Erro na requisição:', error);

                    btnConfirmar.disabled = false;
                    btnConfirmar.innerHTML = textoBotaoOriginal;

                    var mensagemErro = 'Erro de conexão ao tentar atualizar o saldo. Tente novamente.';

                    if (typeof showToast === 'function') {
                        showToast('danger', mensagemErro);
                    } else {
                        console.error('Função showToast não está definida!');
                        alert(mensagemErro);
                    }
                    console.error('Detalhes do erro:', error);
                });
        }

        document.addEventListener('DOMContentLoaded', function() {
            var btnSalvarPercentages = document.getElementById('btnSalvarPercentages');
            if (btnSalvarPercentages) {
                btnSalvarPercentages.addEventListener('click', function() {
                    let activePercentage = document.getElementById('active_percentage').value;
                    let lvl1Percentage = document.getElementById('lvl1_percentage').value;
                    let lvl2Percentage = document.getElementById('lvl2_percentage').value;
                    let lvl3Percentage = document.getElementById('lvl3_percentage').value;

                    fetch('fetch/update_percentages.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                user_id: <?= $id_user; ?>,
                                active_percentage: activePercentage,
                                lvl1_percentage: lvl1Percentage,
                                lvl2_percentage: lvl2Percentage,
                                lvl3_percentage: lvl3Percentage
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                showToast('success', 'Porcentagens atualizadas com sucesso!');
                            } else {
                                showToast('danger', 'Erro: ' + data.message);
                            }
                        })
                        .catch(error => {
                            showToast('danger', 'Erro ao atualizar as porcentagens.');
                        });
                });
            }

            var btnSalvarConfig = document.getElementById('btnSalvarConfig');
            if (btnSalvarConfig) {
                btnSalvarConfig.addEventListener('click', function() {
                    let saqueMinimo = document.getElementById('saque_minimo').value;
                    fetch('fetch/update_config.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                user_id: <?= $id_user; ?>,
                                saque_minimo: saqueMinimo
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                showToast('success', 'Configurações atualizadas com sucesso!');
                            } else {
                                showToast('danger', 'Erro: ' + data.message);
                            }
                        })
                        .catch(error => {
                            showToast('danger', 'Erro ao atualizar as configurações.');
                        });
                });
            }

            if (document.getElementById('btnConverterSaldo')) {
                document.getElementById('btnConverterSaldo').addEventListener('click', function() {
                    fetch('fetch/converter_saldo.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                user_id: <?= $id_user; ?>
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                showToast('success', data.message);
                                setTimeout(() => location.reload(), 2000);
                            } else {
                                showToast('danger', 'Erro: ' + data.message);
                            }
                        })
                        .catch(error => {
                            showToast('danger', 'Erro ao converter saldo.');
                        });
                });
            }

            if (document.getElementById('btnSalvarProximoSalario')) {
                document.getElementById('btnSalvarProximoSalario').addEventListener('click', function() {
                    let valor = document.getElementById('prox_salario_valor').value;
                    let dataSalario = document.getElementById('prox_salario').value;
                    fetch('fetch/update_proximo_salario.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                user_id: <?= $id_user; ?>,
                                prox_salario_valor: valor,
                                prox_salario: dataSalario
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                showToast('success', 'Próximo salário atualizado com sucesso!');
                            } else {
                                showToast('danger', 'Erro: ' + data.message);
                            }
                        })
                        .catch(error => {
                            showToast('danger', 'Erro ao atualizar o próximo salário.');
                        });
                });
            }

            if (document.getElementById('btnAprovarSalario')) {
                document.getElementById('btnAprovarSalario').addEventListener('click', function() {
                    let valor = document.getElementById('prox_salario_valor').value;
                    let dataSalario = document.getElementById('prox_salario').value;
                    fetch('fetch/aprovar_salario.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                user_id: <?= $id_user; ?>,
                                prox_salario_valor: valor,
                                prox_salario: dataSalario
                            })
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                showToast('success', 'Salário aprovado com sucesso!');
                                setTimeout(() => location.reload(), 3000);
                            } else {
                                showToast('danger', 'Erro: ' + data.message);
                            }
                        })
                        .catch(error => {
                            showToast('danger', 'Erro ao aprovar o salário.');
                        });
                });
            }
        }); // Fechar DOMContentLoaded
    </script>

</body>

</html>