<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $caminhoPublico = __DIR__ . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if ($caminhoPublico !== __DIR__ . '/' && is_file($caminhoPublico)) {
        return false;
    }
}

$raiz = dirname(__DIR__);

require_once $raiz . '/app/db.php';
carregar_env($raiz . '/.env');
date_default_timezone_set(env('APP_TIMEZONE', 'America/Sao_Paulo'));

require_once $raiz . '/app/auth.php';
require_once $raiz . '/app/tema.php';
require_once $raiz . '/app/ponto.php';

iniciar_sessao();

$rota = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$rota = rtrim($rota, '/') ?: '/';
$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$diretorioUploads = $raiz . '/uploads';

// Entrega segura de logos enviados (uploads/ fica fora de public/).
if (str_starts_with($rota, '/uploads/')) {
    $arquivo = basename($rota);
    $caminho = $diretorioUploads . '/' . $arquivo;
    $ext = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
    $mimes = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
    ];

    if (!isset($mimes[$ext]) || !is_file($caminho)) {
        http_response_code(404);
        exit('Arquivo não encontrado.');
    }

    header('Content-Type: ' . $mimes[$ext]);
    header('Cache-Control: public, max-age=86400');
    readfile($caminho);
    exit;
}

// Renderiza uma view dentro do layout principal.
function renderizar(string $view, array $vars = [], string $titulo = 'Controle de Ponto'): void
{
    $raiz = dirname(__DIR__);
    $pdo = $vars['pdo'] ?? null;
    $tema = obter_tema($pdo instanceof PDO ? $pdo : null);
    $usuario = usuario_atual();
    $flashes = consumir_flashes();
    $rotaAtual = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

    extract($vars, EXTR_SKIP);

    ob_start();
    require $raiz . '/views/' . $view . '.php';
    $conteudo = (string) ob_get_clean();

    require $raiz . '/views/layout.php';
}

// Conexão com o banco (exibe erro amigável se o MariaDB ainda não foi iniciado).
try {
    $pdo = db();
} catch (Throwable $ex) {
    http_response_code(500);
    $detalhe = env('APP_DEBUG', 'false') === 'true' ? $ex->getMessage() : 'Verifique as credenciais no arquivo .env.';
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><title>Erro de conexão</title>';
    echo '<body style="font-family:sans-serif;max-width:640px;margin:3rem auto;padding:1rem">';
    echo '<h1>Banco de dados indisponível</h1>';
    echo '<p>Não foi possível conectar ao MariaDB. ' . e($detalhe) . '</p>';
    echo '</body></html>';
    exit;
}

// Validação CSRF global para requisições POST.
if ($metodo === 'POST' && !csrf_validar($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    flash('erro', 'Sessão expirada ou token inválido. Tente novamente.');
    redirecionar($rota);
}

switch ($rota) {
    case '/':
        redirecionar(usuario_atual() ? '/ponto' : '/login');

    case '/login':
        if (usuario_atual() && $metodo === 'GET') {
            redirecionar('/ponto');
        }
        if ($metodo === 'POST') {
            $email = (string) ($_POST['email'] ?? '');
            $senha = (string) ($_POST['senha'] ?? '');
            if (autenticar($pdo, $email, $senha)) {
                flash('sucesso', 'Bem-vindo(a) ao Controle de Ponto.');
                redirecionar('/ponto');
            }
            flash('erro', 'E-mail ou senha inválidos.');
            redirecionar('/login');
        }
        renderizar('login', ['pdo' => $pdo], 'Entrar — Controle de Ponto');
        break;

    case '/logout':
        if ($metodo === 'POST') {
            encerrar_sessao();
        }
        redirecionar('/login');

    case '/ponto':
        $usuario = exigir_login();
        if ($metodo === 'POST') {
            try {
                $res = registrar_batida($pdo, $usuario, $_POST);
                $msg = sprintf(
                    '%s registrada às %s (%s).',
                    rotulo_batida((string) $res['tipo']),
                    (string) $res['horario'],
                    rotulo_modalidade((string) $res['modalidade'])
                );
                if ($res['dentro_do_raio'] === 0) {
                    $msg .= ' Atenção: marcada como fora do raio presencial para conferência do gestor.';
                    flash('aviso', $msg);
                } elseif (!empty($res['validado_por_ip'])) {
                    $msg .= ' (Validado via IP autorizado da rede.)';
                    flash('sucesso', $msg);
                } else {
                    flash('sucesso', $msg);
                }
            } catch (Throwable $ex) {
                flash('erro', $ex->getMessage());
            }
            redirecionar('/ponto');
        }

        $hoje = date('Y-m-d');
        $batidasHoje = buscar_batidas_do_dia($pdo, (int) $usuario['id'], $hoje);
        $tiposHoje = array_map(static fn(array $b): string => (string) $b['tipo'], $batidasHoje);
        $proxima = proxima_batida($tiposHoje);
        $locais = listar_locais_ativos($pdo);

        renderizar('ponto', [
            'pdo' => $pdo,
            'hoje' => $hoje,
            'batidasHoje' => $batidasHoje,
            'proxima' => $proxima,
            'locais' => $locais,
        ], 'Registrar Ponto');
        break;

    case '/espelho':
        $usuario = exigir_login();
        $competencia = (string) ($_GET['mes'] ?? date('Y-m'));
        if (preg_match('/^\d{4}-\d{2}$/', $competencia) !== 1) {
            $competencia = date('Y-m');
        }

        $usuarioAlvoId = (int) $usuario['id'];
        $listaUsuarios = [];
        if (($usuario['papel'] ?? '') === 'admin') {
            $stmtU = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome');
            $listaUsuarios = $stmtU ? $stmtU->fetchAll() : [];
            if (!empty($_GET['usuario_id'])) {
                $usuarioAlvoId = (int) $_GET['usuario_id'];
            }
        }

        $espelho = buscar_espelho_mensal($pdo, $usuarioAlvoId, $competencia);

        renderizar('espelho', [
            'pdo' => $pdo,
            'competencia' => $competencia,
            'usuarioAlvoId' => $usuarioAlvoId,
            'listaUsuarios' => $listaUsuarios,
            'espelho' => $espelho,
        ], 'Espelho Mensal');
        break;

    case '/calendario':
        $usuario = exigir_login();
        $competencia = (string) ($_GET['mes'] ?? date('Y-m'));
        $usuarioFiltro = !empty($_GET['usuario_id']) ? (int) $_GET['usuario_id'] : null;

        $stmtU = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome');
        $listaUsuarios = $stmtU ? $stmtU->fetchAll() : [];
        $calendario = montar_calendario_mensal($pdo, $competencia, $usuarioFiltro);

        renderizar('calendario', [
            'pdo' => $pdo,
            'calendario' => $calendario,
            'listaUsuarios' => $listaUsuarios,
            'usuarioFiltro' => $usuarioFiltro,
        ], 'Calendário Geral');
        break;

    case '/admin':
        $admin = exigir_admin();
        $aba = (string) ($_GET['aba'] ?? 'resumo');

        if ($metodo === 'POST') {
            $acao = (string) ($_POST['acao'] ?? '');
            try {
                switch ($acao) {
                    case 'salvar_tema':
                        salvar_tema($pdo, $_POST, $_FILES, $diretorioUploads);
                        flash('sucesso', 'Identidade visual e cores atualizadas.');
                        $aba = 'tema';
                        break;

                    case 'criar_ausencia':
                        $stmt = $pdo->prepare(
                            'INSERT INTO ausencias (usuario_id, tipo, data_inicio, data_fim, status, observacao, aprovado_por)
                             VALUES (:uid, :tipo, :ini, :fim, :status, :obs, :aprov)'
                        );
                        $status = in_array($_POST['status'] ?? 'aprovada', ['pendente', 'aprovada', 'recusada'], true)
                            ? (string) $_POST['status']
                            : 'aprovada';
                        $stmt->execute([
                            'uid' => (int) ($_POST['usuario_id'] ?? 0),
                            'tipo' => (string) ($_POST['tipo'] ?? 'folga'),
                            'ini' => (string) ($_POST['data_inicio'] ?? ''),
                            'fim' => (string) ($_POST['data_fim'] ?? ''),
                            'status' => $status,
                            'obs' => trim((string) ($_POST['observacao'] ?? '')) ?: null,
                            'aprov' => $status === 'pendente' ? null : (int) $admin['id'],
                        ]);
                        flash('sucesso', 'Ausência registrada.');
                        $aba = 'ausencias';
                        break;

                    case 'status_ausencia':
                        $novoStatus = (string) ($_POST['status'] ?? 'aprovada');
                        if (!in_array($novoStatus, ['aprovada', 'recusada'], true)) {
                            throw new RuntimeException('Status inválido.');
                        }
                        $stmt = $pdo->prepare(
                            'UPDATE ausencias SET status = :status, aprovado_por = :aprov WHERE id = :id'
                        );
                        $stmt->execute([
                            'status' => $novoStatus,
                            'aprov' => (int) $admin['id'],
                            'id' => (int) ($_POST['id'] ?? 0),
                        ]);
                        flash('sucesso', 'Status da ausência atualizado.');
                        $aba = 'ausencias';
                        break;

                    case 'criar_feriado':
                        $stmt = $pdo->prepare(
                            'INSERT INTO feriados (data_feriado, descricao, abrangencia)
                             VALUES (:data, :desc, :abr)'
                        );
                        $stmt->execute([
                            'data' => (string) ($_POST['data_feriado'] ?? ''),
                            'desc' => trim((string) ($_POST['descricao'] ?? '')),
                            'abr' => (string) ($_POST['abrangencia'] ?? 'municipal'),
                        ]);
                        flash('sucesso', 'Feriado cadastrado.');
                        $aba = 'ausencias';
                        break;

                    case 'criar_escala':
                        $semanalHoras = (float) ($_POST['carga_semanal_horas'] ?? 42);
                        $diasArr = array_filter(array_map('intval', explode(',', (string) ($_POST['dias_trabalho'] ?? '1,2,3,4,5'))));
                        $qtdDias = max(1, count($diasArr));
                        $semanalMin = (int) round($semanalHoras * 60);
                        $diariaMin = (int) round($semanalMin / $qtdDias);

                        $stmt = $pdo->prepare(
                            'INSERT INTO escalas (nome, carga_semanal_minutos, carga_diaria_minutos, intervalo_minutos, tolerancia_minutos, dias_trabalho)
                             VALUES (:nome, :semanal, :diaria, :intervalo, :tolerancia, :dias)'
                        );
                        $stmt->execute([
                            'nome' => trim((string) ($_POST['nome'] ?? '')),
                            'semanal' => $semanalMin,
                            'diaria' => $diariaMin,
                            'intervalo' => max(0, (int) ($_POST['intervalo_minutos'] ?? 60)),
                            'tolerancia' => max(0, (int) ($_POST['tolerancia_minutos'] ?? 10)),
                            'dias' => implode(',', $diasArr),
                        ]);
                        flash('sucesso', 'Escala criada com sucesso.');
                        $aba = 'cadastros';
                        break;

                    case 'criar_local':
                        $modalidade = (string) ($_POST['modalidade'] ?? 'presencial');
                        $exigeGeo = $modalidade === 'presencial' ? 1 : 0;
                        $exigeObs = $modalidade === 'atendimento' ? 1 : 0;
                        $lat = (($_POST['latitude'] ?? '') !== '') ? (float) $_POST['latitude'] : null;
                        $lng = (($_POST['longitude'] ?? '') !== '') ? (float) $_POST['longitude'] : null;
                        $raio = (($_POST['raio_metros'] ?? '') !== '') ? max(20, (int) $_POST['raio_metros']) : null;
                        $ipsBruto = trim((string) ($_POST['ips_autorizados'] ?? ''));
                        $ipsLista = array_values(array_filter(
                            array_map('trim', preg_split('/[\s,;]+/', $ipsBruto) ?: []),
                            static fn(string $v): bool => $v !== ''
                        ));
                        $ipsAutorizados = !empty($ipsLista) ? mb_substr(implode(',', $ipsLista), 0, 255) : null;

                        $stmt = $pdo->prepare(
                            'INSERT INTO locais_trabalho (nome, modalidade, endereco, latitude, longitude, raio_metros, ips_autorizados, exige_geofence, exige_observacao)
                             VALUES (:nome, :mod, :end, :lat, :lng, :raio, :ips, :geo, :obs)'
                        );
                        $stmt->execute([
                            'nome' => trim((string) ($_POST['nome'] ?? '')),
                            'mod' => $modalidade,
                            'end' => trim((string) ($_POST['endereco'] ?? '')) ?: null,
                            'lat' => $lat,
                            'lng' => $lng,
                            'raio' => $exigeGeo ? ($raio ?? 150) : null,
                            'ips' => $exigeGeo ? $ipsAutorizados : null,
                            'geo' => $exigeGeo,
                            'obs' => $exigeObs,
                        ]);
                        flash('sucesso', 'Local de trabalho cadastrado.');
                        $aba = 'cadastros';
                        break;

                    case 'criar_usuario':
                        $senha = (string) ($_POST['senha'] ?? '');
                        if (strlen($senha) < 6) {
                            throw new RuntimeException('A senha deve ter ao menos 6 caracteres.');
                        }
                        $stmt = $pdo->prepare(
                            'INSERT INTO usuarios (nome, email, senha_hash, papel, escala_id, local_padrao_id, permite_trocar_modalidade)
                             VALUES (:nome, :email, :hash, :papel, :escala, :local, :trocar)'
                        );
                        $stmt->execute([
                            'nome' => trim((string) ($_POST['nome'] ?? '')),
                            'email' => mb_strtolower(trim((string) ($_POST['email'] ?? ''))),
                            'hash' => password_hash($senha, PASSWORD_BCRYPT),
                            'papel' => ($_POST['papel'] ?? 'colaborador') === 'admin' ? 'admin' : 'colaborador',
                            'escala' => (int) ($_POST['escala_id'] ?? 1),
                            'local' => (int) ($_POST['local_padrao_id'] ?? 1),
                            'trocar' => !empty($_POST['permite_trocar_modalidade']) ? 1 : 0,
                        ]);
                        flash('sucesso', 'Colaborador cadastrado.');
                        $aba = 'usuarios';
                        break;

                    case 'criar_ajuste':
                        $dataRef = (string) ($_POST['data_referencia'] ?? '');
                        $hora = (string) ($_POST['hora_ajustada'] ?? '');
                        $motivo = trim((string) ($_POST['motivo'] ?? ''));
                        if ($dataRef === '' || $hora === '' || $motivo === '') {
                            throw new RuntimeException('Preencha data, horário e motivo do ajuste.');
                        }
                        $stmt = $pdo->prepare(
                            'INSERT INTO ajustes_ponto (usuario_id, data_referencia, tipo_batida, horario_ajustado, motivo, aprovado_por)
                             VALUES (:uid, :data_ref, :tipo, :horario, :motivo, :aprov)'
                        );
                        $stmt->execute([
                            'uid' => (int) ($_POST['usuario_id'] ?? 0),
                            'data_ref' => $dataRef,
                            'tipo' => (string) ($_POST['tipo_batida'] ?? 'entrada'),
                            'horario' => $dataRef . ' ' . $hora . ':00',
                            'motivo' => mb_substr($motivo, 0, 255),
                            'aprov' => (int) $admin['id'],
                        ]);
                        flash('sucesso', 'Ajuste auditado registrado (batida original preservada).');
                        $aba = 'ajustes';
                        break;

                    default:
                        throw new RuntimeException('Ação administrativa desconhecida.');
                }
            } catch (Throwable $ex) {
                flash('erro', $ex->getMessage());
            }
            redirecionar('/admin?aba=' . urlencode($aba));
        }

        $painel = buscar_painel_admin($pdo);
        renderizar('admin', [
            'pdo' => $pdo,
            'aba' => $aba,
            'painel' => $painel,
            'ipAtual' => obter_ip_cliente(),
        ], 'Painel do Gestor');
        break;

    default:
        http_response_code(404);
        renderizar('login', ['pdo' => $pdo], 'Página não encontrada');
        break;
}
