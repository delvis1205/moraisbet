<?php
/**
 * Security Helper - Funções seguras para prevenir SQL Injection
 * Substitui consultas vulneráveis por prepared statements
 */

/**
 * Busca usuário por token de forma segura
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $token - Token do usuário
 * @return array|false - Dados do usuário ou false se não encontrado
 */
function getUserByTokenSecure($mysqli, $token) {
    $qry = "SELECT * FROM usuarios WHERE token = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $token);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
    
    if (mysqli_num_rows($result) > 0) {
        return mysqli_fetch_assoc($result);
    }
    return false;
}

/**
 * Busca número do bau por token de forma segura
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $token - Token do usuário
 * @return array|false - Dados do bau ou false se não encontrado
 */
function getBauByTokenSecure($mysqli, $token) {
    $qry = "SELECT num FROM bau WHERE token = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $token);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    mysqli_stmt_close($stmt);
    
    if (mysqli_num_rows($result) > 0) {
        return mysqli_fetch_assoc($result);
    }
    return false;
}

/**
 * Atualiza número do bau por token de forma segura
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $token - Token do usuário
 * @param string $newNums - Novos números
 * @return bool - True se atualizado com sucesso
 */
function updateBauByTokenSecure($mysqli, $token, $newNums) {
    $qry = "UPDATE bau SET num = ? WHERE token = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "ss", $newNums, $token);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Obtém o endereço MAC do cliente
 * @return string - MAC Address ou string vazia se não conseguir obter
 */
function getClientMacAddress() {
    // Tentar obter MAC Address de diferentes formas
    $mac = '';

    // Método 1: Via JavaScript (se disponível)
    if (isset($_COOKIE['client_mac'])) {
        $mac = $_COOKIE['client_mac'];
        if (preg_match('/^([0-9A-Fa-f]{2}[:-]){5}([0-9A-Fa-f]{2})$/', $mac)) {
            return $mac;
        }
    }

    // Método 2: Gerar MAC baseado no IP (fallback)
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    $mac = '00:00:00:' . sprintf('%02x', crc32($ip) % 256) . ':' .
           sprintf('%02x', (crc32($ip) >> 8) % 256) . ':' .
           sprintf('%02x', (crc32($ip) >> 16) % 256);

    return $mac;
}

/**
 * Verifica se um IP está na whitelist
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP a ser verificado
 * @return bool - True se está na whitelist, False se não
 */
function isIpWhitelisted($mysqli, $ip) {
    // CORREÇÃO: Validar IP antes de usar
    if (empty($ip)) {
        return false;
    }
    
    // Obter configuração de whitelist
    $qry = "SELECT config_value FROM security_config WHERE config_key = 'whitelist_ips'";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$row || empty($row['config_value'])) {
        return false;
    }
    
    // Converter string de whitelist em array
    $whitelist_ips = array_filter(array_map('trim', explode("\n", $row['config_value'])));
    
    // Verificar se o IP está na whitelist
    foreach ($whitelist_ips as $whitelist_ip) {
        if (trim($whitelist_ip) === trim($ip)) {
            return true;
        }
    }
    
    return false;
}

/**
 * Verifica se um IP está banido
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP a ser verificado
 * @return bool - True se banido, False se não
 */
function isIpBanned($mysqli, $ip) {
    $qry = "SELECT COUNT(*) as count FROM ip_bans WHERE ip = ? AND (expires_at IS NULL OR expires_at > NOW())";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $ip);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $row['count'] > 0;
}

/**
 * Verifica se um MAC Address está banido
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $mac - MAC Address a ser verificado
 * @return bool - True se banido, False se não
 */
function isMacBanned($mysqli, $mac) {
    $qry = "SELECT COUNT(*) as count FROM mac_bans WHERE mac_address = ? AND (expires_at IS NULL OR expires_at > NOW())";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $mac);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $row['count'] > 0;
}

/**
 * Bane um IP por um período específico
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP a ser banido
 * @param string $reason - Motivo do banimento
 * @param int $duration_hours - Duração em horas (0 = permanente)
 * @return bool - True se banido com sucesso
 */
function banIp($mysqli, $ip, $reason = 'SQL Injection attempt', $duration_hours = 24) {
    $expires_at = $duration_hours > 0 ? date('Y-m-d H:i:s', time() + ($duration_hours * 3600)) : null;
    
    $qry = "INSERT INTO ip_bans (ip, reason, banned_at, expires_at) VALUES (?, ?, NOW(), ?) 
            ON DUPLICATE KEY UPDATE reason = ?, expires_at = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "sssss", $ip, $reason, $expires_at, $reason, $expires_at);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Bane um MAC Address por um período específico
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $mac - MAC Address a ser banido
 * @param string $reason - Motivo do banimento
 * @param int $duration_hours - Duração em horas (0 = permanente)
 * @return bool - True se banido com sucesso
 */
function banMac($mysqli, $mac, $reason = 'SQL Injection attempt', $duration_hours = 24) {
    $expires_at = $duration_hours > 0 ? date('Y-m-d H:i:s', time() + ($duration_hours * 3600)) : null;
    
    $qry = "INSERT INTO mac_bans (mac_address, reason, banned_at, expires_at) VALUES (?, ?, NOW(), ?) 
            ON DUPLICATE KEY UPDATE reason = ?, expires_at = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "sssss", $mac, $reason, $expires_at, $reason, $expires_at);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Sistema de proteção contra SQL Injection com banimento
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $input - Input a ser verificado
 * @param string $ip - IP do cliente
 * @param string $url - URL acessada
 * @return bool - True se deve bloquear, False se permitir
 */
function checkAndBlockMaliciousActivity($mysqli, $input, $ip, $url) {
    // CORREÇÃO: Verificar se IP e URL são válidos
    if (empty($ip) || empty($url)) {
        return false; // Não bloquear se não temos informações válidas
    }
    
    // PRIMEIRA VERIFICAÇÃO: Se IP está na whitelist, permitir sempre
    if (isIpWhitelisted($mysqli, $ip)) {
        return false; // Permitir - IP na whitelist nunca é bloqueado
    }
    
    // Verificar se IP já está banido
    if (isIpBanned($mysqli, $ip)) {
        logSecurityEvent($mysqli, $ip, 'BANNED_IP_ACCESS', 'Tentativa de acesso com IP banido', $url);
        return true; // Bloquear
    }
    
    // Verificar se MAC está banido (se disponível)
    $mac = getClientMacAddress();
    if (!empty($mac) && isMacBanned($mysqli, $mac)) {
        logSecurityEvent($mysqli, $ip, 'BANNED_MAC_ACCESS', 'Tentativa de acesso com MAC banido', $url, $mac);
        return true; // Bloquear
    }
    
    // SEGUNDA VERIFICAÇÃO: Detectar SQL Injection
    if (detectSqlInjection($input)) {
        // Log da tentativa de SQL Injection
        logSqlInjectionAttempt($ip, $input, $url);
        logSecurityEvent($mysqli, $ip, 'SQL_INJECTION_ATTEMPT', 'Tentativa de SQL Injection detectada', $url, $mac);
        
        // Incrementar contador de tentativas
        incrementSecurityAttempts($mysqli, $ip, 'sql_injection');
        
        // Verificar se atingiu o limite de tentativas
        $attempts = getSecurityAttempts($mysqli, $ip, 'sql_injection');
        if ($attempts >= 3) { // Banir após 3 tentativas
            // Banir IP por 24 horas
            banIp($mysqli, $ip, 'SQL Injection - Múltiplas tentativas', 24);
            
            // Banir MAC se disponível
            if (!empty($mac)) {
                banMac($mysqli, $mac, 'SQL Injection - Múltiplas tentativas', 24);
            }
            
            logSecurityEvent($mysqli, $ip, 'IP_BANNED', 'IP banido por múltiplas tentativas de SQL Injection', $url, $mac);
            return true; // Bloquear
        }
        
        return false; // Não bloquear ainda, apenas logar
    }
    
    return false; // Permitir
}

/**
 * Incrementa o contador de tentativas de um IP
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP do cliente
 * @param string $type - Tipo de atividade
 * @return bool - True se incrementado com sucesso
 */
function incrementSecurityAttempts($mysqli, $ip, $type) {
    // CORREÇÃO: Validar IP antes de usar
    if (empty($ip)) {
        return false;
    }
    
    $qry = "INSERT INTO security_attempts (ip, type, attempts, last_attempt) VALUES (?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE attempts = attempts + 1, last_attempt = NOW()";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "ss", $ip, $type);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Obtém número de tentativas de um IP
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP do cliente
 * @param string $type - Tipo de atividade
 * @return int - Número de tentativas
 */
function getSecurityAttempts($mysqli, $ip, $type) {
    $qry = "SELECT attempts FROM security_attempts WHERE ip = ? AND type = ?";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return 0;
    }
    mysqli_stmt_bind_param($stmt, "ss", $ip, $type);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $row ? $row['attempts'] : 0;
}

/**
 * Registra eventos de segurança
 * @param mysqli $mysqli - Conexão com o banco
 * @param string $ip - IP do cliente
 * @param string $event_type - Tipo do evento
 * @param string $description - Descrição
 * @param string $url - URL acessada
 * @param string $mac - MAC Address (opcional)
 */
function logSecurityEvent($mysqli, $ip, $event_type, $description, $url, $mac = '') {
    $qry = "INSERT INTO security_logs (ip, mac_address, event_type, description, url, created_at) 
            VALUES (?, ?, ?, ?, ?, NOW())";
    $stmt = mysqli_prepare($mysqli, $qry);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "sssss", $ip, $mac, $event_type, $description, $url);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

/**
 * Valida e sanitiza token do cookie com sistema de banimento
 * @param string $token - Token a ser validado
 * @param mysqli $mysqli - Conexão com o banco (opcional)
 * @return string|false - Token sanitizado ou false se inválido
 */
function validateToken($token, $mysqli = null) {
    // Remove caracteres perigosos e limita o tamanho
    $token = trim($token);
    if (empty($token) || strlen($token) > 255) {
        return false;
    }
    
    // PRIMEIRA VERIFICAÇÃO: Caracteres perigosos (incluindo ;)
    if (preg_match('/[\'";\\-\-\/\*\/\s]/', $token)) {
        // Se temos conexão com banco, usar sistema de banimento
        if ($mysqli) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? '127.0.0.1';
            $url = $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '/';
            
            // Log e banimento para caracteres perigosos
            logSecurityEvent($mysqli, $ip, 'DANGEROUS_CHARACTERS', 'Token contém caracteres perigosos: ' . substr($token, 0, 50), $url);
            incrementSecurityAttempts($mysqli, $ip, 'dangerous_chars');
            
            $attempts = getSecurityAttempts($mysqli, $ip, 'dangerous_chars');
            if ($attempts >= 3) {
                banIp($mysqli, $ip, 'Caracteres perigosos - Múltiplas tentativas', 24);
                if (!headers_sent()) {
                    http_response_code(403);
                    echo json_encode([
                        'code' => 0,
                        'msg' => 'Acesso negado - IP banido por atividades maliciosas',
                        'banned' => true
                    ]);
                    exit;
                }
            }
        }
        return false;
    }
    
    // SEGUNDA VERIFICAÇÃO: Padrões de SQL Injection
    if (detectSqlInjection($token)) {
        // Se temos conexão com banco, usar sistema de banimento
        if ($mysqli) {
            // CORREÇÃO: Obter IP de forma mais robusta
            $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? '127.0.0.1';
            
            // CORREÇÃO: Obter URL de forma mais robusta
            $url = $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '/';
            
            // Verificar e bloquear atividades maliciosas
            if (checkAndBlockMaliciousActivity($mysqli, $token, $ip, $url)) {
                // Retornar erro específico para IP banido
                if (!headers_sent()) {
                    http_response_code(403);
                    echo json_encode([
                        'code' => 0,
                        'msg' => 'Acesso negado - IP banido por atividades maliciosas',
                        'banned' => true
                    ]);
                    exit;
                }
                return false;
            }
        }
        return false;
    }
    
    // TERCEIRA VERIFICAÇÃO: Palavras-chave SQL
    $sql_keywords = ['union', 'select', 'insert', 'update', 'delete', 'drop', 'create', 'alter', 'exec', 'execute', 'script'];
    foreach ($sql_keywords as $keyword) {
        if (stripos($token, $keyword) !== false) {
            // Log e banimento para palavras-chave SQL
            if ($mysqli) {
                $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? '127.0.0.1';
                $url = $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '/';
                logSecurityEvent($mysqli, $ip, 'SQL_KEYWORD_DETECTED', 'Token contém palavra-chave SQL: ' . $keyword, $url);
                incrementSecurityAttempts($mysqli, $ip, 'sql_keywords');
                
                $attempts = getSecurityAttempts($mysqli, $ip, 'sql_keywords');
                if ($attempts >= 3) {
                    banIp($mysqli, $ip, 'Palavras-chave SQL - Múltiplas tentativas', 24);
                    if (!headers_sent()) {
                        http_response_code(403);
                        echo json_encode([
                            'code' => 0,
                            'msg' => 'Acesso negado - IP banido por atividades maliciosas',
                            'banned' => true
                        ]);
                        exit;
                    }
                }
            }
            return false;
        }
    }
    
    // QUARTA VERIFICAÇÃO: Permitir apenas caracteres alfanuméricos, hífen e underscore
    if (!preg_match('/^[a-zA-Z0-9\-_]+$/', $token)) {
        // Log para caracteres inválidos
        if ($mysqli) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_CLIENT_IP'] ?? '127.0.0.1';
            $url = $_SERVER['REQUEST_URI'] ?? $_SERVER['SCRIPT_NAME'] ?? '/';
            logSecurityEvent($mysqli, $ip, 'INVALID_CHARACTERS', 'Token contém caracteres inválidos: ' . substr($token, 0, 50), $url);
        }
        return false;
    }
    
    return $token;
}

/**
 * Função para log de tentativas de SQL Injection
 * @param string $ip - IP do atacante
 * @param string $payload - Payload suspeito
 * @param string $url - URL acessada
 */
function logSqlInjectionAttempt($ip, $payload, $url) {
    $log_entry = date('Y-m-d H:i:s') . " | IP: $ip | Payload: " . substr($payload, 0, 100) . " | URL: $url\n";
    error_log($log_entry, 3, __DIR__ . '/../logs/sql_injection_attempts.log');
}

/**
 * Detecta tentativas de SQL Injection
 * @param string $input - Input a ser verificado
 * @return bool - True se detectar SQL Injection
 */
function detectSqlInjection($input) {
    $patterns = [
        // Padrões básicos de SQL Injection
        '/union\s+select/i',
        '/union\s+all\s+select/i',
        '/select\s+.*\s+from/i',
        '/insert\s+into/i',
        '/update\s+.*\s+set/i',
        '/delete\s+from/i',
        '/drop\s+table/i',
        '/create\s+table/i',
        '/alter\s+table/i',
        '/exec\s*\(/i',
        '/xp_cmdshell/i',
        
        // Comentários SQL
        '/--/',
        '/\/\*/',
        '/\*\//',
        
        // Funções de delay/time
        '/waitfor\s+delay/i',
        '/benchmark\s*\(/i',
        '/sleep\s*\(/i',
        
        // Caracteres perigosos isolados ou em sequência
        '/;+/',                    // Ponto e vírgula (múltiplos)
        '/\s*;\s*$/',              // Ponto e vírgula no final
        '/^\s*;\s*/',              // Ponto e vírgula no início
        '/\'\s*;/',                // Aspas simples + ponto e vírgula
        '/"\s*;/',                 // Aspas duplas + ponto e vírgula
        '/;\s*--/',                // Ponto e vírgula + comentário
        '/;\s*\/\*/',              // Ponto e vírgula + comentário /* */
        
        // Tentativas de bypass
        '/union\s*\/\*.*\*\/\s*select/i',
        '/select\s*\/\*.*\*\/\s*from/i',
        '/union\s*--.*\s*select/i',
        '/select\s*--.*\s*from/i',
        
        // Funções perigosas
        '/load_file\s*\(/i',
        '/into\s+outfile/i',
        '/into\s+dumpfile/i',
        '/information_schema/i',
        '/sys\s*\./i',
        
        // Tentativas de encoding
        '/%27/',                   // %27 = aspas simples
        '/%22/',                   // %22 = aspas duplas
        '/%3B/',                   // %3B = ponto e vírgula
        '/%2D%2D/',                // %2D%2D = --
        
        // Hex encoding
        '/0x[0-9a-f]+/i',
        
        // Tentativas de concatenação
        '/concat\s*\(/i',
        '/char\s*\(/i',
        
        // Tentativas de subquery
        '/\(\s*select/i',
        '/select\s*\(/i',
        
        // Tentativas de case insensitive
        '/[Ss][Ee][Ll][Ee][Cc][Tt]/',
        '/[Uu][Nn][Ii][Oo][Nn]/',
        '/[Ii][Nn][Ss][Ee][Rr][Tt]/',
        '/[Uu][Pp][Dd][Aa][Tt][Ee]/',
        '/[Dd][Ee][Ll][Ee][Tt][Ee]/'
    ];
    
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $input)) {
            return true;
        }
    }
    
    return false;
}

/**
 * Adiciona automaticamente IPs importantes à whitelist
 * @param mysqli $mysqli - Conexão com o banco
 * @return bool - True se adicionado com sucesso
 */
function addImportantIpsToWhitelist($mysqli) {
    // IPs importantes que devem estar sempre na whitelist
    $important_ips = [
        '127.0.0.1',      // localhost
        '::1',            // localhost IPv6
        'localhost',      // localhost hostname
        $_SERVER['SERVER_ADDR'] ?? '', // IP do servidor
        $_SERVER['LOCAL_ADDR'] ?? '',  // IP local do servidor
    ];
    
    // Obter whitelist atual
    $qry = "SELECT config_value FROM security_config WHERE config_key = 'whitelist_ips'";
    $stmt = mysqli_prepare($mysqli, $qry);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    $current_whitelist = $row ? $row['config_value'] : '';
    $current_ips = array_filter(array_map('trim', explode("\n", $current_whitelist)));
    
    // Adicionar IPs importantes que não estão na lista
    $updated = false;
    foreach ($important_ips as $ip) {
        if (!empty($ip) && !in_array(trim($ip), $current_ips)) {
            $current_ips[] = trim($ip);
            $updated = true;
        }
    }
    
    // Se houve atualização, salvar no banco
    if ($updated) {
        $new_whitelist = implode("\n", array_unique($current_ips));
        $qry = "INSERT INTO security_config (config_key, config_value) VALUES ('whitelist_ips', ?) 
                ON DUPLICATE KEY UPDATE config_value = ?";
        $stmt = mysqli_prepare($mysqli, $qry);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "ss", $new_whitelist, $new_whitelist);
            $result = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return $result;
        }
    }
    
    return true; // Nenhuma atualização necessária
} 