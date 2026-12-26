<?php
declare(strict_types=1);

/**
 * Inicia sessão HTTP com cookies endurecidos.
 */
function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_name(env('SESSION_NAME', 'ponto_sid'));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Gera ou devolve o token CSRF atual da sessão.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Valida o token CSRF recebido via POST.
 */
function csrf_validar(?string $token): bool
{
    if ($token === null || empty($_SESSION['csrf_token'])) {
        return false;
    }

    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

/**
 * Retorna os dados do usuário autenticado na sessão ou null.
 *
 * @return array<string, mixed>|null
 */
function usuario_atual(): ?array
{
    $usuario = $_SESSION['usuario'] ?? null;
    return is_array($usuario) ? $usuario : null;
}

/**
 * Bloqueia acesso de visitantes não autenticados.
 *
 * @return array<string, mixed>
 */
function exigir_login(): array
{
    $usuario = usuario_atual();
    if ($usuario === null) {
        flash('erro', 'Faça login para acessar o sistema.');
        redirecionar('/login');
    }

    return $usuario;
}

/**
 * Bloqueia acesso de usuários que não são administradores.
 *
 * @return array<string, mixed>
 */
function exigir_admin(): array
{
    $usuario = exigir_login();
    if (($usuario['papel'] ?? '') !== 'admin') {
        http_response_code(403);
        flash('erro', 'Área restrita aos gestores.');
        redirecionar('/ponto');
    }

    return $usuario;
}

/**
 * Autentica o usuário pelo e-mail e senha usando password_verify().
 */
function autenticar(PDO $pdo, string $email, string $senha): bool
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.nome, u.email, u.senha_hash, u.papel,
                u.escala_id, u.local_padrao_id, u.permite_trocar_modalidade,
                e.nome AS escala_nome, e.carga_diaria_minutos,
                e.carga_semanal_minutos, e.tolerancia_minutos, e.dias_trabalho
           FROM usuarios u
          INNER JOIN escalas e ON e.id = u.escala_id
          WHERE u.email = :email AND u.ativo = 1
          LIMIT 1'
    );
    $stmt->execute(['email' => mb_strtolower(trim($email))]);
    $registro = $stmt->fetch();

    if (!$registro || !password_verify($senha, (string) $registro['senha_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    unset($registro['senha_hash']);
    $_SESSION['usuario'] = $registro;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return true;
}

/**
 * Encerra a sessão atual de forma segura.
 */
function encerrar_sessao(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();
}
