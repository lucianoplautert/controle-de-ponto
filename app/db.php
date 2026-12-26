<?php
declare(strict_types=1);

/**
 * Carrega variáveis de ambiente de um arquivo .env simples (sem dependências externas).
 */
function carregar_env(string $caminho): void
{
    if (!is_file($caminho) || !is_readable($caminho)) {
        return;
    }

    $linhas = file($caminho, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($linhas === false) {
        return;
    }

    foreach ($linhas as $linha) {
        $linha = trim($linha);
        if ($linha === '' || str_starts_with($linha, '#')) {
            continue;
        }

        $pos = strpos($linha, '=');
        if ($pos === false) {
            continue;
        }

        $chave = trim(substr($linha, 0, $pos));
        $valor = trim(substr($linha, $pos + 1));

        if ($chave === '') {
            continue;
        }

        if (
            (str_starts_with($valor, '"') && str_ends_with($valor, '"'))
            || (str_starts_with($valor, "'") && str_ends_with($valor, "'"))
        ) {
            $valor = substr($valor, 1, -1);
        }

        if (!array_key_exists($chave, $_ENV) && getenv($chave) === false) {
            $_ENV[$chave] = $valor;
            putenv($chave . '=' . $valor);
        }
    }
}

/**
 * Lê uma variável de ambiente com valor padrão.
 */
function env(string $chave, string $padrao = ''): string
{
    $valor = $_ENV[$chave] ?? getenv($chave);
    if ($valor === false || $valor === null || $valor === '') {
        return $padrao;
    }

    return (string) $valor;
}

/**
 * Retorna conexão PDO singleton com o MariaDB (prepared statements reais).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = env('DB_HOST', '127.0.0.1');
    $port = env('DB_PORT', '3306');
    $name = env('DB_NAME', 'controle_ponto');
    $user = env('DB_USER', 'root');
    $pass = env('DB_PASS', '');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

/**
 * Escape seguro para saída HTML.
 */
function e(string|int|float|null $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Armazena ou lê mensagens flash simples em sessão.
 */
function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

/**
 * Consome e devolve todas as mensagens flash pendentes.
 *
 * @return array<int, array{tipo: string, mensagem: string}>
 */
function consumir_flashes(): array
{
    $mensagens = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($mensagens) ? $mensagens : [];
}

/**
 * Redirecionamento seguro e imediato.
 */
function redirecionar(string $caminho): never
{
    header('Location: ' . $caminho);
    exit;
}
