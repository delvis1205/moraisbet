<?php
#======================================#
ini_set('display_errors', 0);
error_reporting(E_ALL);
#======================================#
// session_start(); // Removido pois já foi iniciado no arquivo principal
include_once "services/database.php";
include_once "services/funcao.php";
include_once "services/crud.php";
include_once "services/crud-adm.php";
include_once 'services/checa_login_adm.php';
include_once "services/CSRF_Protect.php";
$csrf = new CSRF_Protect();

#======================================#
#expulsa user
// checa_login_adm(); // Removido pois já foi verificado no arquivo principal
#======================================#
//inicio do scriot expulsa usuario bloqueado
// if ($_SESSION['data_adm']['status'] != '1') {
//     echo "<script>setTimeout(function() { window.location.href = 'bloqueado.php'; }, 0);</script>";
//     exit();
// }
/// final do script --#
?>

<link href="assets/libs/bootstrap/css/bootstrap.min.css" rel="stylesheet">
<script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>

<style>
    .btn.apoiar-btn {
        font-size: 12px;
        padding: 0.5rem 1.5rem;
        border-radius: 30px;
        border: none;
        background-color: #0e161e;
        color: #ffffff;
    }
    @media (max-width: 767.98px) {
        .btn.apoiar-btn {
            padding: 0.5rem 0.5rem; 
        }
    }
</style>

<div class="topbar d-print-none">
    <div class="container-xxl">
        <nav class="topbar-custom d-flex justify-content-between align-items-center" id="topbar-custom">    
        
            <!-- Bloco esquerdo -->
            <ul class="topbar-item list-unstyled d-inline-flex align-items-center mb-0">                        
                <li>
                    <button class="nav-link mobile-menu-btn nav-icon" id="togglemenu">
                        <i class="iconoir-menu-scale"></i>
                    </button>
                </li> 
                <li class="mx-3 welcome-text">
                    <h3 class="mb-0 fw-bold text-truncate">Boas-vindas, <?=$_SESSION['data_adm']['nome'] ?? 'Administrador';?>.</h3>
                    <h6 class="mb-0 fw-normal text-muted text-truncate fs-14" style="margin-top: 4px;">Plataforma: <?=$dataconfig['nome'] ?? 'Sistema';?></h6>
                </li>                   
            </ul>
            
            <div class="d-flex justify-content-center align-items-center flex-fill">
                <a class="btn apoiar-btn" href="https://wa.me/5527997006570/" target="_blank">
                    <i class="fa fa-coffee me-md-2"></i>
                    <span class="d-none d-md-inline">Apoie o Projeto</span>
                </a>
            </div>

            <!-- Bloco direito -->
            <ul class="topbar-item list-unstyled d-inline-flex align-items-center mb-0">
                <li class="dropdown topbar-item">
                    <a class="nav-link dropdown-toggle arrow-none nav-icon" data-bs-toggle="dropdown" href="#" role="button"
                        aria-haspopup="false" aria-expanded="false">
                        <img src="assets/images/users/F.png" alt="" class="thumb-lg rounded-circle">
                    </a>
                    <div class="dropdown-menu dropdown-menu-end py-0">
                        <div class="d-flex align-items-center dropdown-item py-2 bg-secondary-subtle">
                            <div class="flex-shrink-0">
                                <img src="assets/images/users/F.png" alt="" class="thumb-md rounded-circle">
                            </div>
                            <div class="flex-grow-1 ms-2 text-truncate align-self-center">
                                <h6 class="my-0 fw-medium text-dark fs-13"><?=$_SESSION['data_adm']['nome'];?></h6>
                                <small class="text-muted mb-0">Plataforma: <?=$dataconfig['nome'];?></small>
                            </div>
                        </div>
                        <div class="dropdown-divider mt-0"></div>
                        <small class="text-muted px-2 pb-1 d-block">Configurações</small>
                        <a class="dropdown-item" href="administradores"><i class="las la-user fs-18 me-1 align-text-bottom"></i> Operadores</a>
                        <a class="dropdown-item text-danger" href="sair"><i class="las la-power-off fs-18 me-1 align-text-bottom"></i> Sair</a>
                    </div>
                </li>
            </ul><!--end topbar-nav-->
        </nav>
        <!-- end navbar-->
    </div>
</div> 