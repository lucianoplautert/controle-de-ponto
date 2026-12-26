<?php
declare(strict_types=1);

/** Ordem padrão das batidas diárias. */
const SEQUENCIA_BATIDAS = ['entrada', 'saida_almoco', 'volta_almoco', 'saida'];

/**
 * Calcula a distância em metros entre duas coordenadas (fórmula de Haversine).
 */
function calcular_distancia_metros(float $lat1, float $lng1, float $lat2, float $lng2): int
{
    $raioTerra = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);

    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

    return (int) round($raioTerra * $c);
}

/**
 * Determina a próxima batida válida com base nas já registradas no dia.
 *
 * @param array<int, string> $tiposRegistrados
 */
function proxima_batida(array $tiposRegistrados): ?string
{
    foreach (SEQUENCIA_BATIDAS as $tipo) {
        if (!in_array($tipo, $tiposRegistrados, true)) {
            return $tipo;
        }
    }

    return null;
}

/**
 * Rótulo legível para exibição da batida.
 */
function rotulo_batida(string $tipo): string
{
    return match ($tipo) {
        'entrada' => 'Entrada',
        'saida_almoco' => 'Saída para almoço',
        'volta_almoco' => 'Retorno do almoço',
        'saida' => 'Saída',
        default => ucfirst(str_replace('_', ' ', $tipo)),
    };
}

/**
 * Rótulo legível para modalidade de trabalho.
 */
function rotulo_modalidade(string $modalidade): string
{
    return match ($modalidade) {
        'presencial' => 'Presencial',
        'remoto' => 'Remoto',
        'atendimento' => 'Atendimento externo',
        default => ucfirst($modalidade),
    };
}

/**
 * Formata minutos em HHhMM (com sinal opcional para saldo).
 */
function formatar_minutos(int $minutos, bool $comSinal = false): string
{
    $sinal = '';
    if ($comSinal) {
        $sinal = $minutos < 0 ? '-' : '+';
    } elseif ($minutos < 0) {
        $sinal = '-';
    }

    $abs = abs($minutos);
    $horas = intdiv($abs, 60);
    $resto = $abs % 60;

    return sprintf('%s%02dh%02d', $sinal, $horas, $resto);
}

/**
 * Verifica se a data (YYYY-MM-DD) é um dia útil na escala informada.
 */
function dia_e_util_na_escala(string $dataYmd, string $diasTrabalho = '1,2,3,4,5'): bool
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $dataYmd);
    if ($dt === false) {
        return false;
    }

    $diaIso = (int) $dt->format('N'); // 1 = Segunda ... 7 = Domingo
    $dias = array_filter(array_map('intval', explode(',', $diasTrabalho)));

    return in_array($diaIso, $dias, true);
}

/**
 * Gera link público de compartilhamento no WhatsApp (custo zero de API).
 */
function montar_link_whatsapp(string $mensagem): string
{
    return 'https://wa.me/?text=' . rawurlencode($mensagem);
}

/**
 * Obtém o IP do cliente (considerando X-Forwarded-For apenas atrás de proxy local).
 */
function obter_ip_cliente(): ?string
{
    $remoto = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if (($remoto === '127.0.0.1' || $remoto === '::1') && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $primeiro = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($primeiro, FILTER_VALIDATE_IP) !== false) {
            $remoto = $primeiro;
        }
    }

    return $remoto !== '' ? mb_substr($remoto, 0, 45) : null;
}

/**
 * Verifica se o IP atual está na lista de IPs autorizados do local presencial.
 */
function ip_esta_autorizado(?string $ip, ?string $ipsAutorizados): bool
{
    if ($ip === null || $ip === '' || $ipsAutorizados === null || trim($ipsAutorizados) === '') {
        return false;
    }

    $itens = preg_split('/[\s,;]+/', trim($ipsAutorizados)) ?: [];
    foreach ($itens as $item) {
        if ($item !== '' && $item === $ip) {
            return true;
        }
    }

    return false;
}

/**
 * Lista locais ativos (Presencial, Remoto e Atendimento).
 *
 * @return array<int, array<string, mixed>>
 */
function listar_locais_ativos(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT id, nome, modalidade, endereco, latitude, longitude,
                raio_metros, ips_autorizados, exige_geofence, exige_observacao
           FROM locais_trabalho
          WHERE ativo = 1
          ORDER BY FIELD(modalidade, "presencial", "remoto", "atendimento"), nome'
    );

    return $stmt ? $stmt->fetchAll() : [];
}

/**
 * Busca as batidas do usuário na data informada.
 *
 * @return array<int, array<string, mixed>>
 */
function buscar_batidas_do_dia(PDO $pdo, int $usuarioId, string $dataYmd): array
{
    $stmt = $pdo->prepare(
        'SELECT rp.*, lt.nome AS local_nome
           FROM registros_ponto rp
          INNER JOIN locais_trabalho lt ON lt.id = rp.local_trabalho_id
          WHERE rp.usuario_id = :usuario_id
            AND rp.data_referencia = :data_ref
          ORDER BY FIELD(rp.tipo, "entrada", "saida_almoco", "volta_almoco", "saida")'
    );
    $stmt->execute([
        'usuario_id' => $usuarioId,
        'data_ref' => $dataYmd,
    ]);

    return $stmt->fetchAll();
}

/**
 * Registra uma batida imutável aplicando as regras de modalidade:
 *  - presencial: calcula distância Haversine e marca dentro_do_raio (1/0)
 *  - remoto: registra GPS do navegador sem alerta de geofence (NULL)
 *  - atendimento: exige observação do cliente/local e registra GPS
 *
 * @param array<string, mixed> $usuario
 * @param array<string, mixed> $dados
 * @return array<string, mixed>
 */
function registrar_batida(PDO $pdo, array $usuario, array $dados): array
{
    $usuarioId = (int) $usuario['id'];
    $agora = new DateTimeImmutable('now');
    $hoje = $agora->format('Y-m-d');

    $batidasHoje = buscar_batidas_do_dia($pdo, $usuarioId, $hoje);
    $tiposRegistrados = array_map(static fn(array $b): string => (string) $b['tipo'], $batidasHoje);
    $proxima = proxima_batida($tiposRegistrados);

    if ($proxima === null) {
        throw new RuntimeException('As 4 batidas de hoje já foram registradas.');
    }

    $localId = !empty($usuario['permite_trocar_modalidade'])
        ? (int) ($dados['local_trabalho_id'] ?? $usuario['local_padrao_id'])
        : (int) $usuario['local_padrao_id'];

    $stmtLocal = $pdo->prepare(
        'SELECT * FROM locais_trabalho WHERE id = :id AND ativo = 1 LIMIT 1'
    );
    $stmtLocal->execute(['id' => $localId]);
    $local = $stmtLocal->fetch();

    if (!$local) {
        throw new RuntimeException('Local/modalidade selecionado é inválido.');
    }

    $modalidade = (string) $local['modalidade'];
    $observacao = trim((string) ($dados['observacao_atendimento'] ?? ''));

    if (!empty($local['exige_observacao']) && $observacao === '') {
        throw new RuntimeException('Informe o cliente ou local para o atendimento externo.');
    }
    $observacao = $observacao !== '' ? mb_substr($observacao, 0, 255) : null;

    $lat = (isset($dados['latitude']) && $dados['latitude'] !== '') ? (float) $dados['latitude'] : null;
    $lng = (isset($dados['longitude']) && $dados['longitude'] !== '') ? (float) $dados['longitude'] : null;
    $precisao = (isset($dados['precisao_metros']) && $dados['precisao_metros'] !== '')
        ? max(0, (int) round((float) $dados['precisao_metros']))
        : null;

    $distancia = null;
    $dentroDoRaio = null;
    $validadoPorIp = 0;
    $ip = obter_ip_cliente();

    if ($modalidade === 'presencial' && !empty($local['exige_geofence'])) {
        if ($lat !== null && $lng !== null && $local['latitude'] !== null && $local['longitude'] !== null) {
            $distancia = calcular_distancia_metros(
                $lat,
                $lng,
                (float) $local['latitude'],
                (float) $local['longitude']
            );
            $raio = (int) ($local['raio_metros'] ?? 150);
            $dentroDoRaio = $distancia <= $raio ? 1 : 0;
        } else {
            $dentroDoRaio = 0;
        }

        // Fallback complementar: valida pelo IP autorizado da rede da empresa
        if ($dentroDoRaio !== 1 && ip_esta_autorizado($ip, (string) ($local['ips_autorizados'] ?? ''))) {
            $validadoPorIp = 1;
            $dentroDoRaio = 1;
        }
    }

    $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null;

    $stmt = $pdo->prepare(
        'INSERT INTO registros_ponto (
            usuario_id, data_referencia, tipo, modalidade, local_trabalho_id,
            observacao_atendimento, registrado_em, latitude, longitude,
            precisao_metros, distancia_metros, dentro_do_raio, validado_por_ip,
            ip_origem, user_agent
        ) VALUES (
            :usuario_id, :data_referencia, :tipo, :modalidade, :local_trabalho_id,
            :observacao_atendimento, :registrado_em, :latitude, :longitude,
            :precisao_metros, :distancia_metros, :dentro_do_raio, :validado_por_ip,
            :ip_origem, :user_agent
        )'
    );

    $stmt->execute([
        'usuario_id' => $usuarioId,
        'data_referencia' => $hoje,
        'tipo' => $proxima,
        'modalidade' => $modalidade,
        'local_trabalho_id' => $localId,
        'observacao_atendimento' => $observacao,
        'registrado_em' => $agora->format('Y-m-d H:i:s'),
        'latitude' => $lat,
        'longitude' => $lng,
        'precisao_metros' => $precisao,
        'distancia_metros' => $distancia,
        'dentro_do_raio' => $dentroDoRaio,
        'validado_por_ip' => $validadoPorIp,
        'ip_origem' => $ip,
        'user_agent' => $ua,
    ]);

    return [
        'tipo' => $proxima,
        'horario' => $agora->format('H:i:s'),
        'modalidade' => $modalidade,
        'local_nome' => (string) $local['nome'],
        'distancia_metros' => $distancia,
        'dentro_do_raio' => $dentroDoRaio,
        'validado_por_ip' => $validadoPorIp,
    ];
}

/**
 * Busca o espelho mensal e o resumo consolidado a partir das Views SQL.
 *
 * @return array{dias: array<int, array<string, mixed>>, resumo: ?array<string, mixed>}
 */
function buscar_espelho_mensal(PDO $pdo, int $usuarioId, string $competenciaYm): array
{
    $stmtDias = $pdo->prepare(
        'SELECT *
           FROM vw_jornada_diaria
          WHERE usuario_id = :usuario_id
            AND competencia_ym = :competencia
          ORDER BY data_referencia ASC'
    );
    $stmtDias->execute([
        'usuario_id' => $usuarioId,
        'competencia' => $competenciaYm,
    ]);

    $stmtResumo = $pdo->prepare(
        'SELECT *
           FROM vw_resumo_mensal_ponto
          WHERE usuario_id = :usuario_id
            AND competencia_ym = :competencia
          LIMIT 1'
    );
    $stmtResumo->execute([
        'usuario_id' => $usuarioId,
        'competencia' => $competenciaYm,
    ]);
    $resumo = $stmtResumo->fetch();

    return [
        'dias' => $stmtDias->fetchAll(),
        'resumo' => is_array($resumo) ? $resumo : null,
    ];
}

/**
 * Monta os dados estruturados para exibição do calendário geral mensal.
 *
 * @return array{
 *   competencia: string,
 *   primeiro_dia_semana: int,
 *   total_dias: int,
 *   dias: array<int, array{
 *     data: string,
 *     numero: int,
 *     feriado: ?array<string, mixed>,
 *     eventos: array<int, array<string, string>>
 *   }>
 * }
 */
function montar_calendario_mensal(PDO $pdo, string $competenciaYm, ?int $usuarioFiltro = null): array
{
    if (preg_match('/^\d{4}-\d{2}$/', $competenciaYm) !== 1) {
        $competenciaYm = date('Y-m');
    }

    $inicio = new DateTimeImmutable($competenciaYm . '-01');
    $fim = $inicio->modify('last day of this month');

    $sqlUsuarios = 'SELECT u.id, u.nome, e.dias_trabalho
                      FROM usuarios u
                     INNER JOIN escalas e ON e.id = u.escala_id
                     WHERE u.ativo = 1';
    $paramsUsuarios = [];
    if ($usuarioFiltro !== null && $usuarioFiltro > 0) {
        $sqlUsuarios .= ' AND u.id = :uid';
        $paramsUsuarios['uid'] = $usuarioFiltro;
    }
    $sqlUsuarios .= ' ORDER BY u.nome';

    $stmtU = $pdo->prepare($sqlUsuarios);
    $stmtU->execute($paramsUsuarios);
    $usuarios = $stmtU->fetchAll();

    $stmtF = $pdo->prepare(
        'SELECT data_feriado, descricao, abrangencia
           FROM feriados
          WHERE data_feriado BETWEEN :inicio AND :fim'
    );
    $stmtF->execute([
        'inicio' => $inicio->format('Y-m-d'),
        'fim' => $fim->format('Y-m-d'),
    ]);
    $feriados = [];
    foreach ($stmtF->fetchAll() as $f) {
        $feriados[(string) $f['data_feriado']] = $f;
    }

    $sqlA = 'SELECT a.usuario_id, u.nome AS usuario_nome, a.tipo, a.data_inicio, a.data_fim, a.status
               FROM ausencias a
              INNER JOIN usuarios u ON u.id = a.usuario_id
              WHERE a.status IN ("aprovada", "pendente")
                AND a.data_inicio <= :fim
                AND a.data_fim >= :inicio';
    $paramsA = [
        'inicio' => $inicio->format('Y-m-d'),
        'fim' => $fim->format('Y-m-d'),
    ];
    if ($usuarioFiltro !== null && $usuarioFiltro > 0) {
        $sqlA .= ' AND a.usuario_id = :uid';
        $paramsA['uid'] = $usuarioFiltro;
    }
    $stmtA = $pdo->prepare($sqlA);
    $stmtA->execute($paramsA);
    $ausencias = $stmtA->fetchAll();

    $dias = [];
    $totalDias = (int) $fim->format('j');

    for ($d = 1; $d <= $totalDias; $d++) {
        $dataYmd = sprintf('%s-%02d', $competenciaYm, $d);
        $feriado = $feriados[$dataYmd] ?? null;
        $eventos = [];

        if ($feriado !== null) {
            $eventos[] = [
                'classe' => 'feriado',
                'texto' => 'Feriado: ' . (string) $feriado['descricao'],
            ];
        }

        foreach ($ausencias as $a) {
            if ($dataYmd >= (string) $a['data_inicio'] && $dataYmd <= (string) $a['data_fim']) {
                $prefixo = (string) $a['status'] === 'pendente' ? ' (pend.)' : '';
                $eventos[] = [
                    'classe' => (string) $a['tipo'],
                    'texto' => mb_substr((string) $a['usuario_nome'], 0, 14)
                        . ' · ' . ucfirst((string) $a['tipo']) . $prefixo,
                ];
            }
        }

        if ($feriado === null) {
            $folgasEscala = 0;
            foreach ($usuarios as $u) {
                if (!dia_e_util_na_escala($dataYmd, (string) $u['dias_trabalho'])) {
                    $folgasEscala++;
                }
            }
            if ($folgasEscala > 0 && $folgasEscala === count($usuarios)) {
                $eventos[] = [
                    'classe' => 'folga-escala',
                    'texto' => 'Folga escala 5x2',
                ];
            } elseif ($folgasEscala > 0) {
                $eventos[] = [
                    'classe' => 'folga-escala',
                    'texto' => $folgasEscala . ' em folga 5x2',
                ];
            }
        }

        $dias[] = [
            'data' => $dataYmd,
            'numero' => $d,
            'feriado' => $feriado,
            'eventos' => $eventos,
        ];
    }

    return [
        'competencia' => $competenciaYm,
        'primeiro_dia_semana' => (int) $inicio->format('N'), // 1=Seg ... 7=Dom
        'total_dias' => $totalDias,
        'dias' => $dias,
    ];
}

/**
 * Reúne dados de visão geral e cadastros para o painel administrativo.
 *
 * @return array<string, mixed>
 */
function buscar_painel_admin(PDO $pdo): array
{
    $hoje = date('Y-m-d');

    $batidasHoje = $pdo->prepare(
        'SELECT rp.*, u.nome AS usuario_nome, lt.nome AS local_nome
           FROM registros_ponto rp
          INNER JOIN usuarios u ON u.id = rp.usuario_id
          INNER JOIN locais_trabalho lt ON lt.id = rp.local_trabalho_id
          WHERE rp.data_referencia = :hoje
          ORDER BY rp.registrado_em DESC'
    );
    $batidasHoje->execute(['hoje' => $hoje]);

    $alertasRaio = $pdo->query(
        'SELECT rp.*, u.nome AS usuario_nome, lt.nome AS local_nome, lt.raio_metros
           FROM registros_ponto rp
          INNER JOIN usuarios u ON u.id = rp.usuario_id
          INNER JOIN locais_trabalho lt ON lt.id = rp.local_trabalho_id
          WHERE rp.modalidade = "presencial"
            AND rp.dentro_do_raio = 0
          ORDER BY rp.registrado_em DESC
          LIMIT 25'
    );

    $ausencias = $pdo->query(
        'SELECT a.*, u.nome AS usuario_nome
           FROM ausencias a
          INNER JOIN usuarios u ON u.id = a.usuario_id
          ORDER BY a.data_inicio DESC
          LIMIT 50'
    );

    $feriados = $pdo->query(
        'SELECT * FROM feriados ORDER BY data_feriado ASC'
    );

    $escalas = $pdo->query(
        'SELECT * FROM escalas ORDER BY ativo DESC, nome ASC'
    );

    $locais = $pdo->query(
        'SELECT * FROM locais_trabalho ORDER BY ativo DESC, FIELD(modalidade, "presencial", "remoto", "atendimento"), nome ASC'
    );

    $usuarios = $pdo->query(
        'SELECT u.id, u.nome, u.email, u.papel, u.ativo, u.permite_trocar_modalidade,
                e.nome AS escala_nome, lt.nome AS local_nome
           FROM usuarios u
          INNER JOIN escalas e ON e.id = u.escala_id
          INNER JOIN locais_trabalho lt ON lt.id = u.local_padrao_id
          ORDER BY u.ativo DESC, u.nome ASC'
    );

    $ajustes = $pdo->query(
        'SELECT a.*, u.nome AS usuario_nome, ap.nome AS aprovador_nome
           FROM ajustes_ponto a
          INNER JOIN usuarios u ON u.id = a.usuario_id
          INNER JOIN usuarios ap ON ap.id = a.aprovado_por
          ORDER BY a.criado_em DESC
          LIMIT 30'
    );

    return [
        'hoje' => $hoje,
        'batidas_hoje' => $batidasHoje->fetchAll(),
        'alertas_raio' => $alertasRaio ? $alertasRaio->fetchAll() : [],
        'ausencias' => $ausencias ? $ausencias->fetchAll() : [],
        'feriados' => $feriados ? $feriados->fetchAll() : [],
        'escalas' => $escalas ? $escalas->fetchAll() : [],
        'locais' => $locais ? $locais->fetchAll() : [],
        'usuarios' => $usuarios ? $usuarios->fetchAll() : [],
        'ajustes' => $ajustes ? $ajustes->fetchAll() : [],
    ];
}
