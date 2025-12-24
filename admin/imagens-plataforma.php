<?php include 'partials/html.php' ?>

<?php
#======================================#
ini_set('display_errors', 0);
error_reporting(E_ALL);
#======================================#
session_start();
include_once "services/database.php";
include_once 'logs/registrar_logs.php';
include_once "services/funcao.php";
include_once "services/crud.php";
include_once "services/crud-adm.php";
include_once 'services/checa_login_adm.php';
include_once "services/CSRF_Protect.php";
include_once "validar_2fa.php";
$csrf = new CSRF_Protect();
#======================================#
#expulsa user
checa_login_adm();
#======================================#

// Função para fazer o upload e renomear o arquivo com a extensão original
function upload_and_rename_as_original($file, $target_name) {
    $upload_dir = "../uploads/"; // Diretório de uploads
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)); // Obter a extensão do arquivo

    // Verifica se o arquivo enviado é uma imagem
    $check = getimagesize($file['tmp_name']);
    if ($check === false) {
        return false; // Não é uma imagem válida
    }

    // Definir o caminho final do arquivo com o nome original e a extensão
    $timestamp = time(); // Gera um timestamp único para o arquivo
    $target_file = $upload_dir . $target_name . '_' . $timestamp . '.' . $file_extension;

    // Mover o arquivo para o diretório de uploads com o nome e a extensão originais
    if (move_uploaded_file($file['tmp_name'], $target_file)) {
        return $target_name . '_' . $timestamp . '.' . $file_extension; // Retornar o nome com a extensão original
    }

    return false; // Retorna falso se houver falha
}


# Função para atualizar logo e/ou favicon na tabela config
function update_config_images($logo = null, $favicon = null, $logoapp = null, $loader_image = null, $loader_enabled = null) {
    global $mysqli;

    $qry_string = "UPDATE config SET ";
    $params = [];
    $types = '';

    // Adicionar logo à consulta se estiver presente
    if ($logo !== null) {
        $qry_string .= "logo = ?, ";
        $params[] = $logo;
        $types .= 's';
    }

    // Adicionar favicon à consulta se estiver presente
    if ($favicon !== null) {
        $qry_string .= "favicon = ?, ";
        $params[] = $favicon;
        $types .= 's';
    }
    
    // Adicionar logoapp à consulta se estiver presente
    if ($logoapp !== null) {
        $qry_string .= "logoapp = ?, ";
        $params[] = $logoapp;
        $types .= 's';
    }

    // Adicionar loader_image à consulta se estiver presente
    if ($loader_image !== null) {
        $qry_string .= "loader_image = ?, ";
        $params[] = $loader_image;
        $types .= 's';
    }

    // Adicionar loader_enabled à consulta se estiver presente
    if ($loader_enabled !== null) {
        $qry_string .= "loader_enabled = ?, ";
        $params[] = $loader_enabled;
        $types .= 'i';
    }

    // Remover a última vírgula e espaço
    $qry_string = rtrim($qry_string, ', ') . " WHERE id = 1";

    $qry = $mysqli->prepare($qry_string);
    $qry->bind_param($types, ...$params);

    return $qry->execute();
}

# Verificar se o formulário foi enviado
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $toastType = null;
    $toastMessage = '';

    $logo = null;
    $favicon = null;
    $logoapp = null;
    $loader_image = null;
    $loader_enabled = isset($_POST['loader_enabled']) ? 1 : 0;

    // Verificar se o logo foi enviado
    if (!empty($_FILES['logo']['name'])) {
        $logo = upload_and_rename_as_original($_FILES['logo'], 'logo'); // Agora preserva a extensão original
        if (!$logo) {
            $toastType = 'error';
            $toastMessage = 'Erro ao enviar o logo. Verifique a extensão do arquivo.';
        }
    }

    // Verificar se o favicon foi enviado
    if (!empty($_FILES['favicon']['name'])) {
        $favicon = upload_and_rename_as_original($_FILES['favicon'], 'favicon'); // Agora preserva a extensão original
        if (!$favicon) {
            $toastType = 'error';
            $toastMessage = 'Erro ao enviar o favicon. Verifique a extensão do arquivo.';
        }
    }

    // Verificar se o logoapp foi enviado
    if (!empty($_FILES['logoapp']['name'])) {
        $logoapp = upload_and_rename_as_original($_FILES['logoapp'], 'logoapp'); // Agora preserva a extensão original
        if (!$logoapp) {
            $toastType = 'error';
            $toastMessage = 'Erro ao enviar o Logo do Aplicativo. Verifique a extensão do arquivo.';
        }
    }

    // Verificar se a imagem do loader foi enviada
    if (!empty($_FILES['loader_image']['name'])) {
        $loader_image = upload_and_rename_as_original($_FILES['loader_image'], 'loader'); // Agora preserva a extensão original
        if (!$loader_image) {
            $toastType = 'error';
            $toastMessage = 'Erro ao enviar a imagem do loader. Verifique a extensão do arquivo.';
        }
    }

    // Atualizar as imagens e configurações no banco de dados
    if ($logo || $favicon || $logoapp || $loader_image || isset($_POST['loader_enabled']) || isset($_POST['submit'])) {
        if (update_config_images($logo, $favicon, $logoapp, $loader_image, $loader_enabled)) {
            $toastType = 'success';
            $toastMessage = 'Configurações atualizadas com sucesso!';
        } else {
            $toastType = 'error';
            $toastMessage = 'Erro ao atualizar as configurações.';
        }
    }
}

# Buscar o caminho atual das imagens logo e favicon
$query = "SELECT logo, favicon, logoapp, loader_image, loader_enabled FROM config WHERE id = 1";
$result = mysqli_query($mysqli, $query);
$config = mysqli_fetch_assoc($result);

?>
<head>
    <?php $title = "Gerenciamento de Identidade Visual"; ?>
    <?php include 'partials/title-meta.php' ?>
    <?php include 'partials/head-css.php' ?>
</head>

<style>
    .img-container {
        width: 100%;
        height: 150px;
        display: flex;
        justify-content: center;
        align-items: center;
        overflow: hidden;
    }

    .img-container img {
        width: auto;
        object-fit: cover;
    }
</style>

<body>
    <!-- Top Bar Start -->
    <?php include 'partials/topbar.php' ?>
    <!-- Top Bar End -->
    <!-- leftbar-tab-menu -->
    <?php include 'partials/startbar.php' ?>
    <!-- end leftbar-tab-menu-->

    <div class="page-wrapper">
        <div class="page-content">
            <div class="container-xxl">
                <div class="row justify-content-center">
                    <div class="col-lg-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Gerenciamento De Identidade Visual</h4>
                            </div>
                            <div class="card-body">
                                <form method="POST" enctype="multipart/form-data">
                                    <div class="row mt-12">
                                        <div class="col-md-4">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <label for="logo" class="form-label">Logo</label>
                                                    <?php if (!empty($config['logo'])): ?>
                                                        <div class="mb-3">
                                                            <img src="/uploads/<?= $config['logo']; ?>" class="img-fluid" alt="Logo" style="max-height: 150px;">
                                                        </div>
                                                    <?php else: ?>
                                                        <p class="text-muted">Nenhuma imagem de logo enviada ainda.</p>
                                                    <?php endif; ?>
                                                    <input type="file" name="logo" id="logo" class="form-control">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <label for="favicon" class="form-label">Favicon</label>
                                                    <?php if (!empty($config['favicon'])): ?>
                                                        <div class="mb-3">
                                                            <img src="/uploads/<?= $config['favicon']; ?>" class="img-fluid" alt="Favicon" style="max-height: 150px;">
                                                        </div>
                                                    <?php else: ?>
                                                        <p class="text-muted">Nenhuma imagem de favicon enviada ainda.</p>
                                                    <?php endif; ?>
                                                    <input type="file" name="favicon" id="favicon" class="form-control">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <label for="logoapp" class="form-label">Logo Aplicativo</label>
                                                    <?php if (!empty($config['logoapp'])): ?>
                                                        <div class="mb-3">
                                                            <img src="/uploads/<?= $config['logoapp']; ?>" class="img-fluid" alt="Logo de Aplicativo" style="max-height: 150px;">
                                                        </div>
                                                    <?php else: ?>
                                                        <p class="text-muted">Nenhuma imagem de Logo de Aplicativo enviada ainda.</p>
                                                    <?php endif; ?>
                                                    <input type="file" name="logoapp" id="logoapp" class="form-control">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="card">
                                                <div class="card-body text-center">
                                                    <label for="loader_image" class="form-label">Imagem do Loader</label>
                                                    <?php if (!empty($config['loader_image'])): ?>
                                                        <div class="mb-3">
                                                            <img src="/uploads/<?= $config['loader_image']; ?>" class="img-fluid" alt="Imagem do Loader" style="max-height: 150px;">
                                                        </div>
                                                    <?php else: ?>
                                                        <p class="text-muted">Nenhuma imagem de loader enviada ainda.</p>
                                                    <?php endif; ?>
                                                    <input type="file" name="loader_image" id="loader_image" class="form-control mb-3">
                                                    <small class="form-text text-muted mt-2">Esta imagem será exibida como tela de carregamento do site.</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Configurações do Loader -->
                                    <div class="row mt-4">
                                        <div class="col-md-12">
                                            <div class="card">
                                                <div class="card-header">
                                                    <h5 class="card-title mb-0">⚙️ Configurações do Loader</h5>
                                                </div>
                                                <div class="card-body">
                                                    <div class="row">
                                                        <div class="col-md-6">
                                                            <div class="form-check form-switch">
                                                                <input class="form-check-input" type="checkbox" name="loader_enabled" id="loader_enabled" <?= ($config['loader_enabled'] == 1) ? 'checked' : ''; ?>>
                                                                <label class="form-check-label" for="loader_enabled">
                                                                    <strong>Habilitar Tela de Carregamento</strong>
                                                                </label>
                                                            </div>
                                                            <small class="form-text text-muted">
                                                                Quando desabilitado, a tela de carregamento não será exibida no site.
                                                            </small>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <div class="alert alert-info mb-0">
                                                                <i class="iconoir-info-circle me-1"></i>
                                                                <strong>Status atual:</strong> 
                                                                <?php if ($config['loader_enabled'] == 1): ?>
                                                                    <span class="badge bg-success">Habilitado</span>
                                                                <?php else: ?>
                                                                    <span class="badge bg-danger">Desabilitado</span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="text-center">
                                        <button type="submit" name="submit" class="btn btn-success mb-4">Salvar Alterações</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div><!-- end row -->
            </div><!-- container -->

            <?php include 'partials/endbar.php' ?>
            <?php include 'partials/footer.php' ?>

        </div><!-- page content -->
    </div><!-- page-wrapper -->

    <!-- Toast container -->
    <div id="toastPlacement" class="toast-container position-fixed bottom-0 end-0 p-3"></div>

    <!-- Javascript -->
    <?php include 'partials/vendorjs.php' ?>
    <script src="assets/js/app.js"></script>

    <!-- Função de Toast -->
    <script>
        function showToast(type, message) {
            var toastPlacement = document.getElementById('toastPlacement');
            var toast = document.createElement('div');
            toast.className = `toast align-items-center bg-light border-0 fade show`;
            toast.setAttribute('role', 'alert');
            toast.setAttribute('aria-live', 'assertive');
            toast.setAttribute('aria-atomic', 'true');
            toast.innerHTML = `
                <div class="toast-header">
                    <img src="assets/images/logo-sm.png" alt="" height="20" class="me-1">
                    <h5 class="me-auto my-0">Atualização</h5>
                    <small>Agora</small>
                    <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
                </div>
                <div class="toast-body">${message}</div>
            `;
            toastPlacement.appendChild(toast);

            var bootstrapToast = new bootstrap.Toast(toast);
            bootstrapToast.show();

            setTimeout(function () {
                bootstrapToast.hide();
                setTimeout(() => toast.remove(), 500);
            }, 3000);
        }
    </script>

    <!-- Exibir o Toast baseado nas ações do formulário -->
    <?php if ($toastType && $toastMessage): ?>
        <script>
            showToast('<?= $toastType ?>', '<?= $toastMessage ?>');
        </script>
    <?php endif; ?>

</body>
</html>
