<?php
declare(strict_types=1);

/**
 * Valida se a cor está no formato hexadecimal #RRGGBB.
 */
function validar_cor_hex(string $cor, string $padrao): string
{
    $cor = trim($cor);
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $cor) === 1) {
        return strtolower($cor);
    }

    return $padrao;
}

/**
 * Carrega identidade visual (nome, logos e cores) com fallback seguro.
 *
 * @return array{
 *   nome_empresa: string,
 *   logo_claro: ?string,
 *   logo_escuro: ?string,
 *   inverter_logo_no_claro: int,
 *   cor_primaria: string,
 *   cor_secundaria: string,
 *   cor_destaque: string,
 *   modo_noturno_padrao: int
 * }
 */
function obter_tema(?PDO $pdo): array
{
    $padrao = [
        'nome_empresa' => 'Ponto Simples',
        'logo_claro' => null,
        'logo_escuro' => null,
        'inverter_logo_no_claro' => 0,
        'cor_primaria' => '#1d4ed8',
        'cor_secundaria' => '#0f766e',
        'cor_destaque' => '#d97706',
        'modo_noturno_padrao' => 0,
    ];

    if (!$pdo instanceof PDO) {
        return $padrao;
    }

    try {
        $stmt = $pdo->query(
            'SELECT nome_empresa, logo_claro, logo_escuro, inverter_logo_no_claro,
                    cor_primaria, cor_secundaria, cor_destaque, modo_noturno_padrao
               FROM configuracao_empresa
              WHERE id = 1
              LIMIT 1'
        );
        $linha = $stmt ? $stmt->fetch() : false;
        if (!is_array($linha)) {
            return $padrao;
        }

        return [
            'nome_empresa' => (string) ($linha['nome_empresa'] ?: $padrao['nome_empresa']),
            'logo_claro' => $linha['logo_claro'] ? (string) $linha['logo_claro'] : null,
            'logo_escuro' => $linha['logo_escuro'] ? (string) $linha['logo_escuro'] : null,
            'inverter_logo_no_claro' => (int) ($linha['inverter_logo_no_claro'] ?? 0),
            'cor_primaria' => validar_cor_hex((string) $linha['cor_primaria'], $padrao['cor_primaria']),
            'cor_secundaria' => validar_cor_hex((string) $linha['cor_secundaria'], $padrao['cor_secundaria']),
            'cor_destaque' => validar_cor_hex((string) $linha['cor_destaque'], $padrao['cor_destaque']),
            'modo_noturno_padrao' => (int) ($linha['modo_noturno_padrao'] ?? 0),
        ];
    } catch (Throwable) {
        return $padrao;
    }
}

/**
 * Processa upload seguro de logo (PNG, JPG ou WebP até 2 MB) para uploads/.
 *
 * @param array<string, mixed>|null $arquivo
 */
function salvar_upload_logo(?array $arquivo, string $prefixo, string $diretorioUploads): ?string
{
    if (!is_array($arquivo) || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Falha ao enviar o arquivo de logo.');
    }

    if ((int) ($arquivo['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('A logo deve ter no máximo 2 MB.');
    }

    $tmp = (string) ($arquivo['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Upload inválido.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);

    $extensoesPermitidas = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    if (!isset($extensoesPermitidas[$mime])) {
        throw new RuntimeException('Formato não permitido. Envie PNG, JPG ou WebP.');
    }

    if (!is_dir($diretorioUploads) && !mkdir($diretorioUploads, 0755, true) && !is_dir($diretorioUploads)) {
        throw new RuntimeException('Não foi possível criar o diretório de uploads.');
    }

    $nomeArquivo = sprintf('%s-%s.%s', $prefixo, bin2hex(random_bytes(6)), $extensoesPermitidas[$mime]);
    $destino = rtrim($diretorioUploads, '/') . '/' . $nomeArquivo;

    if (!move_uploaded_file($tmp, $destino)) {
        throw new RuntimeException('Não foi possível salvar a logo enviada.');
    }

    return $nomeArquivo;
}

/**
 * Atualiza identidade visual e cores da empresa no banco.
 *
 * @param array<string, mixed> $dados
 * @param array<string, mixed> $arquivos
 */
function salvar_tema(PDO $pdo, array $dados, array $arquivos, string $diretorioUploads): void
{
    $atual = obter_tema($pdo);

    $nomeEmpresa = trim((string) ($dados['nome_empresa'] ?? $atual['nome_empresa']));
    if ($nomeEmpresa === '') {
        throw new RuntimeException('Informe o nome da empresa.');
    }
    $nomeEmpresa = mb_substr($nomeEmpresa, 0, 100);

    $corPrimaria = validar_cor_hex((string) ($dados['cor_primaria'] ?? ''), $atual['cor_primaria']);
    $corSecundaria = validar_cor_hex((string) ($dados['cor_secundaria'] ?? ''), $atual['cor_secundaria']);
    $corDestaque = validar_cor_hex((string) ($dados['cor_destaque'] ?? ''), $atual['cor_destaque']);
    $inverterClaro = !empty($dados['inverter_logo_no_claro']) ? 1 : 0;
    $noturnoPadrao = !empty($dados['modo_noturno_padrao']) ? 1 : 0;

    $novoLogoClaro = salvar_upload_logo($arquivos['logo_claro'] ?? null, 'logo-claro', $diretorioUploads);
    $novoLogoEscuro = salvar_upload_logo($arquivos['logo_escuro'] ?? null, 'logo-escuro', $diretorioUploads);

    $logoClaro = !empty($dados['remover_logo_claro']) ? null : ($novoLogoClaro ?? $atual['logo_claro']);
    $logoEscuro = !empty($dados['remover_logo_escuro']) ? null : ($novoLogoEscuro ?? $atual['logo_escuro']);

    $stmt = $pdo->prepare(
        'INSERT INTO configuracao_empresa (
            id, nome_empresa, logo_claro, logo_escuro, inverter_logo_no_claro,
            cor_primaria, cor_secundaria, cor_destaque, modo_noturno_padrao
        ) VALUES (
            1, :nome, :logo_claro, :logo_escuro, :inverter,
            :cor_primaria, :cor_secundaria, :cor_destaque, :noturno
        )
        ON DUPLICATE KEY UPDATE
            nome_empresa = VALUES(nome_empresa),
            logo_claro = VALUES(logo_claro),
            logo_escuro = VALUES(logo_escuro),
            inverter_logo_no_claro = VALUES(inverter_logo_no_claro),
            cor_primaria = VALUES(cor_primaria),
            cor_secundaria = VALUES(cor_secundaria),
            cor_destaque = VALUES(cor_destaque),
            modo_noturno_padrao = VALUES(modo_noturno_padrao)'
    );

    $stmt->execute([
        'nome' => $nomeEmpresa,
        'logo_claro' => $logoClaro,
        'logo_escuro' => $logoEscuro,
        'inverter' => $inverterClaro,
        'cor_primaria' => $corPrimaria,
        'cor_secundaria' => $corSecundaria,
        'cor_destaque' => $corDestaque,
        'noturno' => $noturnoPadrao,
    ]);
}

/**
 * Gera bloco CSS com as variáveis dinâmicas do tema da empresa.
 *
 * @param array<string, mixed> $tema
 */
function renderizar_css_tema(array $tema): string
{
    $primaria = validar_cor_hex((string) ($tema['cor_primaria'] ?? ''), '#1d4ed8');
    $secundaria = validar_cor_hex((string) ($tema['cor_secundaria'] ?? ''), '#0f766e');
    $destaque = validar_cor_hex((string) ($tema['cor_destaque'] ?? ''), '#d97706');

    return sprintf(
        ":root {\n  --cor-primaria: %s;\n  --cor-secundaria: %s;\n  --cor-destaque: %s;\n  --pico-primary: %s;\n  --pico-primary-background: %s;\n  --pico-primary-hover-background: %s;\n}",
        $primaria,
        $secundaria,
        $destaque,
        $primaria,
        $primaria,
        $secundaria
    );
}
