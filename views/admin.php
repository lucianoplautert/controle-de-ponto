<?php
declare(strict_types=1);

$abasValidas = [
    'resumo' => 'Resumo do dia',
    'ausencias' => 'Folgas e Férias',
    'cadastros' => 'Escalas e Locais',
    'usuarios' => 'Usuários',
    'ajustes' => 'Ajustes Auditados',
    'tema' => 'Logo e Cores',
];
if (!isset($abasValidas[$aba])) {
    $aba = 'resumo';
}

$batidasHoje = $painel['batidas_hoje'] ?? [];
$alertasRaio = $painel['alertas_raio'] ?? [];
$ausencias = $painel['ausencias'] ?? [];
$feriados = $painel['feriados'] ?? [];
$escalas = $painel['escalas'] ?? [];
$locais = $painel['locais'] ?? [];
$usuarios = $painel['usuarios'] ?? [];
$ajustes = $painel['ajustes'] ?? [];
?>

<h2>Painel do Gestor</h2>

<nav class="abas">
  <?php foreach ($abasValidas as $chave => $rotulo): ?>
    <a href="/admin?aba=<?= e($chave) ?>" class="<?= $aba === $chave ? 'ativa' : '' ?>">
      <?= e($rotulo) ?>
    </a>
  <?php endforeach; ?>
</nav>

<?php if ($aba === 'resumo'): ?>
  <div class="resumo-cards">
    <div class="resumo-card">
      <small>Batidas hoje</small>
      <strong><?= count($batidasHoje) ?></strong>
    </div>
    <div class="resumo-card">
      <small>Alertas fora do raio</small>
      <strong><?= count($alertasRaio) ?></strong>
    </div>
    <div class="resumo-card">
      <small>Colaboradores</small>
      <strong><?= count($usuarios) ?></strong>
    </div>
    <div class="resumo-card">
      <small>Escalas ativas</small>
      <strong><?= count($escalas) ?></strong>
    </div>
  </div>

  <article>
    <header><strong>Batidas registradas hoje (<?= e(date('d/m/Y', strtotime((string) $painel['hoje']))) ?>)</strong></header>
    <?php if (empty($batidasHoje)): ?>
      <p><small>Nenhuma batida hoje até o momento.</small></p>
    <?php else: ?>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Horário</th>
              <th>Colaborador</th>
              <th>Tipo</th>
              <th>Modalidade</th>
              <th>Status GPS</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($batidasHoje as $b): ?>
              <tr>
                <td><?= e(date('H:i', strtotime((string) $b['registrado_em']))) ?></td>
                <td><?= e((string) $b['usuario_nome']) ?></td>
                <td><?= e(rotulo_batida((string) $b['tipo'])) ?></td>
                <td>
                  <?= e(rotulo_modalidade((string) $b['modalidade'])) ?>
                  <?php if (!empty($b['observacao_atendimento'])): ?>
                    <br><small><?= e((string) $b['observacao_atendimento']) ?></small>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if (!empty($b['validado_por_ip'])): ?>
                    <span class="badge badge-ok">Rede autorizada (IP)</span>
                  <?php elseif ($b['dentro_do_raio'] === 0 || $b['dentro_do_raio'] === '0'): ?>
                    <span class="badge badge-alerta">Fora do raio</span>
                  <?php elseif ($b['dentro_do_raio'] === 1 || $b['dentro_do_raio'] === '1'): ?>
                    <span class="badge badge-ok">No raio (<?= (int) $b['distancia_metros'] ?> m)</span>
                  <?php elseif ($b['latitude'] !== null && $b['longitude'] !== null): ?>
                    <a href="https://maps.google.com/?q=<?= e($b['latitude']) ?>,<?= e($b['longitude']) ?>" target="_blank" rel="noopener">Mapa</a>
                  <?php else: ?>
                    <small>Sem GPS</small>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </article>

  <article>
    <header><strong>Alertas presenciais fora do raio</strong></header>
    <?php if (empty($alertasRaio)): ?>
      <p><small>Nenhum alerta fora do raio registrado.</small></p>
    <?php else: ?>
      <div class="table-scroll">
        <table>
          <thead>
            <tr>
              <th>Data/Hora</th>
              <th>Colaborador</th>
              <th>Local</th>
              <th>Distância</th>
              <th>Mapa</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($alertasRaio as $a): ?>
              <tr>
                <td><?= e(date('d/m/Y H:i', strtotime((string) $a['registrado_em']))) ?></td>
                <td><?= e((string) $a['usuario_nome']) ?></td>
                <td><?= e((string) $a['local_nome']) ?></td>
                <td><?= $a['distancia_metros'] !== null ? (int) $a['distancia_metros'] . ' m (limite ' . (int) $a['raio_metros'] . ' m)' : 'GPS ausente' ?></td>
                <td>
                  <?php if ($a['latitude'] !== null && $a['longitude'] !== null): ?>
                    <a href="https://maps.google.com/?q=<?= e($a['latitude']) ?>,<?= e($a['longitude']) ?>" target="_blank" rel="noopener">Abrir</a>
                  <?php else: ?>—<?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </article>

<?php elseif ($aba === 'ausencias'): ?>
  <div class="grid">
    <article>
      <header><strong>Cadastrar folga, férias ou atestado</strong></header>
      <form method="post" action="/admin?aba=ausencias">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="acao" value="criar_ausencia">
        <label>
          Colaborador
          <select name="usuario_id" required>
            <?php foreach ($usuarios as $u): ?>
              <option value="<?= (int) $u['id'] ?>"><?= e((string) $u['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Tipo
          <select name="tipo">
            <option value="folga">Folga</option>
            <option value="ferias">Férias</option>
            <option value="atestado">Atestado</option>
            <option value="licenca">Licença</option>
          </select>
        </label>
        <div class="grid">
          <label>Início <input type="date" name="data_inicio" required></label>
          <label>Fim <input type="date" name="data_fim" required></label>
        </div>
        <label>
          Status
          <select name="status">
            <option value="aprovada">Aprovada</option>
            <option value="pendente">Pendente</option>
          </select>
        </label>
        <label>Observação <input type="text" name="observacao" maxlength="255"></label>
        <button type="submit" class="btn-primario">Salvar ausência</button>
      </form>
    </article>

    <article>
      <header><strong>Cadastrar feriado</strong></header>
      <form method="post" action="/admin?aba=ausencias">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="acao" value="criar_feriado">
        <label>Data <input type="date" name="data_feriado" required></label>
        <label>Descrição <input type="text" name="descricao" maxlength="120" required></label>
        <label>
          Abrangência
          <select name="abrangencia">
            <option value="municipal">Municipal</option>
            <option value="estadual">Estadual</option>
            <option value="nacional">Nacional</option>
          </select>
        </label>
        <button type="submit" class="btn-primario">Adicionar feriado</button>
      </form>
      <hr>
      <small><strong><?= count($feriados) ?></strong> feriados cadastrados.</small>
    </article>
  </div>

  <article>
    <header><strong>Ausências registradas</strong></header>
    <div class="table-scroll">
      <table>
        <thead>
          <tr><th>Colaborador</th><th>Tipo</th><th>Período</th><th>Status</th><th>Ação</th></tr>
        </thead>
        <tbody>
          <?php foreach ($ausencias as $a): ?>
            <tr>
              <td><?= e((string) $a['usuario_nome']) ?></td>
              <td><?= e(ucfirst((string) $a['tipo'])) ?></td>
              <td><?= e(date('d/m/Y', strtotime((string) $a['data_inicio']))) ?> — <?= e(date('d/m/Y', strtotime((string) $a['data_fim']))) ?></td>
              <td><span class="badge <?= $a['status'] === 'aprovada' ? 'badge-ok' : ($a['status'] === 'recusada' ? 'badge-erro' : 'badge-alerta') ?>"><?= e((string) $a['status']) ?></span></td>
              <td>
                <?php if ($a['status'] === 'pendente'): ?>
                  <form method="post" action="/admin?aba=ausencias" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="acao" value="status_ausencia">
                    <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                    <button type="submit" name="status" value="aprovada" style="padding:0.2rem 0.5rem;margin:0">Aprovar</button>
                    <button type="submit" name="status" value="recusada" class="secondary outline" style="padding:0.2rem 0.5rem;margin:0">Recusar</button>
                  </form>
                <?php else: ?>—<?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($aba === 'cadastros'): ?>
  <div class="grid">
    <article>
      <header><strong>Nova escala (parametrizada)</strong></header>
      <form method="post" action="/admin?aba=cadastros">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="acao" value="criar_escala">
        <label>Nome <input type="text" name="nome" placeholder="Ex.: 5x2 - 42h semanais" required></label>
        <div class="grid">
          <label>Horas semanais <input type="number" step="0.5" name="carga_semanal_horas" value="42" required></label>
          <label>Tolerância (min) <input type="number" name="tolerancia_minutos" value="10" required></label>
        </div>
        <div class="grid">
          <label>Intervalo (min) <input type="number" name="intervalo_minutos" value="60" required></label>
          <label>Dias úteis ISO <input type="text" name="dias_trabalho" value="1,2,3,4,5" required></label>
        </div>
        <button type="submit" class="btn-primario">Criar escala</button>
      </form>
    </article>

    <article>
      <header><strong>Novo local (Presencial / Remoto / Atendimento)</strong></header>
      <form method="post" action="/admin?aba=cadastros">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="acao" value="criar_local">
        <label>Nome <input type="text" name="nome" placeholder="Ex.: Filial Santa Maria" required></label>
        <label>
          Modalidade
          <select name="modalidade">
            <option value="presencial">Presencial (exige geofence)</option>
            <option value="remoto">Remoto (GPS sem bloqueio de raio)</option>
            <option value="atendimento">Atendimento externo (exige cliente)</option>
          </select>
        </label>
        <label>Endereço <input type="text" name="endereco"></label>
        <div class="grid">
          <label>Latitude <input type="number" step="0.000001" name="latitude" id="admin-lat"></label>
          <label>Longitude <input type="number" step="0.000001" name="longitude" id="admin-lng"></label>
          <label>Raio (m) <input type="number" name="raio_metros" value="150"></label>
        </div>
        <label>
          IPs autorizados da rede (opcional, separados por vírgula — fallback Presencial)
          <input type="text" name="ips_autorizados" id="admin-ips" placeholder="Ex.: 200.100.50.10, 127.0.0.1">
        </label>
        <div class="acoes-linha">
          <button type="submit" class="btn-primario">Salvar local</button>
          <button type="button" id="btn-admin-gps" class="outline secondary">Usar minha localização atual</button>
          <button type="button" id="btn-admin-meu-ip" class="outline secondary" data-ip="<?= e($ipAtual ?? '') ?>">Usar meu IP atual<?= !empty($ipAtual) ? ' (' . e($ipAtual) . ')' : '' ?></button>
        </div>
        <small id="admin-gps-msg"></small>
        <details class="dicas-gps" data-dicas-gps style="margin-top:0.5rem">
          <summary>Como ativar a localização neste aparelho</summary>
          <div data-dicas-gps-conteudo></div>
        </details>
      </form>
    </article>
  </div>

  <article>
    <header><strong>Escalas cadastradas</strong></header>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Escala</th><th>Semanal</th><th>Diária</th><th>Tolerância</th><th>Dias ISO</th></tr></thead>
        <tbody>
          <?php foreach ($escalas as $es): ?>
            <tr>
              <td><?= e((string) $es['nome']) ?></td>
              <td><?= e(formatar_minutos((int) $es['carga_semanal_minutos'])) ?></td>
              <td><?= e(formatar_minutos((int) $es['carga_diaria_minutos'])) ?></td>
              <td><?= (int) $es['tolerancia_minutos'] ?> min</td>
              <td><?= e((string) $es['dias_trabalho']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

  <article>
    <header><strong>Locais cadastrados</strong></header>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Nome</th><th>Modalidade</th><th>Geofence</th><th>Raio</th><th>IPs autorizados</th></tr></thead>
        <tbody>
          <?php foreach ($locais as $l): ?>
            <tr>
              <td><?= e((string) $l['nome']) ?></td>
              <td><span class="badge badge-info"><?= e(rotulo_modalidade((string) $l['modalidade'])) ?></span></td>
              <td><?= !empty($l['exige_geofence']) ? 'Sim' : 'Não' ?></td>
              <td><?= $l['raio_metros'] !== null ? (int) $l['raio_metros'] . ' m' : '—' ?></td>
              <td><small><?= !empty($l['ips_autorizados']) ? e((string) $l['ips_autorizados']) : '—' ?></small></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($aba === 'usuarios'): ?>
  <article>
    <header><strong>Novo colaborador</strong></header>
    <form method="post" action="/admin?aba=usuarios">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="acao" value="criar_usuario">
      <div class="grid">
        <label>Nome <input type="text" name="nome" required></label>
        <label>E-mail <input type="email" name="email" required></label>
        <label>Senha inicial <input type="password" name="senha" minlength="6" required></label>
      </div>
      <div class="grid">
        <label>
          Papel
          <select name="papel">
            <option value="colaborador">Colaborador</option>
            <option value="admin">Gestor (Admin)</option>
          </select>
        </label>
        <label>
          Escala
          <select name="escala_id">
            <?php foreach ($escalas as $es): ?>
              <option value="<?= (int) $es['id'] ?>"><?= e((string) $es['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          Local padrão
          <select name="local_padrao_id">
            <?php foreach ($locais as $l): ?>
              <option value="<?= (int) $l['id'] ?>"><?= e((string) $l['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
      <label>
        <input type="checkbox" name="permite_trocar_modalidade" value="1" checked>
        Permitir alternar entre Presencial, Remoto e Atendimento na batida
      </label>
      <button type="submit" class="btn-primario">Cadastrar usuário</button>
    </form>
  </article>

  <article>
    <header><strong>Equipe cadastrada</strong></header>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Nome</th><th>E-mail</th><th>Papel</th><th>Escala</th><th>Local padrão</th></tr></thead>
        <tbody>
          <?php foreach ($usuarios as $u): ?>
            <tr>
              <td><?= e((string) $u['nome']) ?></td>
              <td><?= e((string) $u['email']) ?></td>
              <td><?= e((string) $u['papel']) ?></td>
              <td><?= e((string) $u['escala_nome']) ?></td>
              <td><?= e((string) $u['local_nome']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($aba === 'ajustes'): ?>
  <article>
    <header>
      <strong>Registrar ajuste auditado</strong>
      <br><small>As batidas originais em <code>registros_ponto</code> nunca são alteradas ou excluídas.</small>
    </header>
    <form method="post" action="/admin?aba=ajustes">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="acao" value="criar_ajuste">
      <div class="grid">
        <label>
          Colaborador
          <select name="usuario_id" required>
            <?php foreach ($usuarios as $u): ?>
              <option value="<?= (int) $u['id'] ?>"><?= e((string) $u['nome']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Data <input type="date" name="data_referencia" required></label>
        <label>
          Batida
          <select name="tipo_batida">
            <option value="entrada">Entrada</option>
            <option value="saida_almoco">Saída almoço</option>
            <option value="volta_almoco">Retorno almoço</option>
            <option value="saida">Saída</option>
          </select>
        </label>
        <label>Horário corrigido <input type="time" name="hora_ajustada" required></label>
      </div>
      <label>Motivo / justificativa <input type="text" name="motivo" maxlength="255" required></label>
      <button type="submit" class="btn-primario">Registrar ajuste</button>
    </form>
  </article>

  <article>
    <header><strong>Histórico de ajustes</strong></header>
    <div class="table-scroll">
      <table>
        <thead><tr><th>Data</th><th>Colaborador</th><th>Batida</th><th>Novo horário</th><th>Motivo</th><th>Gestor</th></tr></thead>
        <tbody>
          <?php foreach ($ajustes as $aj): ?>
            <tr>
              <td><?= e(date('d/m/Y', strtotime((string) $aj['data_referencia']))) ?></td>
              <td><?= e((string) $aj['usuario_nome']) ?></td>
              <td><?= e(rotulo_batida((string) $aj['tipo_batida'])) ?></td>
              <td><?= e(date('H:i', strtotime((string) $aj['horario_ajustado']))) ?></td>
              <td><?= e((string) $aj['motivo']) ?></td>
              <td><?= e((string) $aj['aprovador_nome']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </article>

<?php elseif ($aba === 'tema'): ?>
  <article>
    <header><strong>Customização de Logo, Cores e Modo Noturno</strong></header>
    <form method="post" action="/admin?aba=tema" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="acao" value="salvar_tema">

      <label>
        Nome da empresa
        <input type="text" name="nome_empresa" value="<?= e($tema['nome_empresa']) ?>" maxlength="100" required>
      </label>

      <div class="grid">
        <label>
          Cor primária
          <input type="color" name="cor_primaria" value="<?= e($tema['cor_primaria']) ?>">
        </label>
        <label>
          Cor secundária
          <input type="color" name="cor_secundaria" value="<?= e($tema['cor_secundaria']) ?>">
        </label>
        <label>
          Cor de destaque
          <input type="color" name="cor_destaque" value="<?= e($tema['cor_destaque']) ?>">
        </label>
      </div>

      <div class="grid">
        <label>
          Logo principal (PNG, JPG ou WebP — máx. 2 MB)
          <input type="file" name="logo_claro" accept="image/png,image/jpeg,image/webp">
          <?php if (!empty($tema['logo_claro'])): ?>
            <small><input type="checkbox" name="remover_logo_claro" value="1"> Remover logo atual</small>
          <?php endif; ?>
        </label>
        <label>
          Logo para modo noturno (opcional)
          <input type="file" name="logo_escuro" accept="image/png,image/jpeg,image/webp">
          <?php if (!empty($tema['logo_escuro'])): ?>
            <small><input type="checkbox" name="remover_logo_escuro" value="1"> Remover logo noturna atual</small>
          <?php endif; ?>
        </label>
      </div>

      <label>
        <input type="checkbox" name="inverter_logo_no_claro" value="1" <?= !empty($tema['inverter_logo_no_claro']) ? 'checked' : '' ?>>
        Inverter logo principal automaticamente no tema claro
      </label>
      <label>
        <input type="checkbox" name="modo_noturno_padrao" value="1" <?= !empty($tema['modo_noturno_padrao']) ? 'checked' : '' ?>>
        Usar modo noturno como padrão para novos acessos
      </label>

      <button type="submit" class="btn-primario">Salvar identidade visual</button>
    </form>
  </article>
<?php endif; ?>
