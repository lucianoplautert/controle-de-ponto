<?php
declare(strict_types=1);

$linhasComprovante = [
    '*Comprovante de Ponto — ' . $tema['nome_empresa'] . '*',
    'Colaborador: ' . (string) $usuario['nome'],
    'Data: ' . date('d/m/Y', strtotime($hoje)),
    'Escala: ' . (string) $usuario['escala_nome'],
    '',
];

foreach ($batidasHoje as $b) {
    $hora = date('H:i', strtotime((string) $b['registrado_em']));
    $extra = (string) $b['modalidade'] === 'atendimento' && !empty($b['observacao_atendimento'])
        ? ' (' . (string) $b['observacao_atendimento'] . ')'
        : '';
    $linhasComprovante[] = sprintf(
        '- %s: %s [%s]%s',
        rotulo_batida((string) $b['tipo']),
        $hora,
        rotulo_modalidade((string) $b['modalidade']),
        $extra
    );
}

$linkWhats = montar_link_whatsapp(implode("\n", $linhasComprovante));
$localPadraoId = (int) ($usuario['local_padrao_id'] ?? 0);
$podeTrocar = !empty($usuario['permite_trocar_modalidade']);
?>

<article>
  <header>
    <div class="acoes-linha" style="justify-content:space-between">
      <div>
        <h2 style="margin-bottom:0.15rem">Olá, <?= e((string) $usuario['nome']) ?></h2>
        <small>
          <?= e(date('d/m/Y')) ?> · Escala: <strong><?= e((string) $usuario['escala_nome']) ?></strong>
          (<?= e(formatar_minutos((int) $usuario['carga_diaria_minutos'])) ?>/dia)
        </small>
      </div>
      <?php if ($proxima !== null): ?>
        <span class="badge badge-info">Próxima: <?= e(rotulo_batida($proxima)) ?></span>
      <?php else: ?>
        <span class="badge badge-ok">Jornada do dia concluída</span>
      <?php endif; ?>
    </div>
  </header>

  <div class="relogio" id="relogio-ao-vivo"><?= e(date('H:i:s')) ?></div>

  <?php if ($proxima !== null): ?>
    <div id="gps-status" class="gps-status">Localização ainda não capturada. Clique em "Capturar / Atualizar GPS" ou em "Registrar".</div>
    <details class="dicas-gps" data-dicas-gps>
      <summary>Como ativar a localização neste aparelho</summary>
      <div data-dicas-gps-conteudo></div>
    </details>

    <form method="post" action="/ponto" id="form-ponto">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="latitude" id="input-lat" value="">
      <input type="hidden" name="longitude" id="input-lng" value="">
      <input type="hidden" name="precisao_metros" id="input-precisao" value="">

      <label>
        Modalidade / Local de trabalho
        <select name="local_trabalho_id" id="select-local-trabalho" <?= $podeTrocar ? '' : 'disabled' ?>>
          <?php foreach ($locais as $local): ?>
            <option
              value="<?= (int) $local['id'] ?>"
              data-exige-obs="<?= !empty($local['exige_observacao']) ? '1' : '0' ?>"
              <?= (int) $local['id'] === $localPadraoId ? 'selected' : '' ?>
            >
              <?= e(rotulo_modalidade((string) $local['modalidade'])) ?> — <?= e((string) $local['nome']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (!$podeTrocar): ?>
          <input type="hidden" name="local_trabalho_id" value="<?= $localPadraoId ?>">
        <?php endif; ?>
      </label>

      <div id="bloco-observacao-atendimento" class="oculto">
        <label>
          Cliente / Local do atendimento
          <input
            type="text"
            name="observacao_atendimento"
            id="input-observacao-atendimento"
            maxlength="255"
            placeholder="Ex.: Visita técnica — Cliente Centro"
          >
        </label>
      </div>

      <div class="acoes-linha">
        <button type="submit" class="btn-primario">
          Registrar <?= e(rotulo_batida($proxima)) ?>
        </button>
        <button type="button" id="btn-recarregar-gps" class="outline secondary">
          Capturar / Atualizar GPS
        </button>
      </div>
    </form>
  <?php else: ?>
    <p>Todas as 4 batidas de hoje já foram registradas.</p>
  <?php endif; ?>
</article>

<article>
  <header>
    <div class="acoes-linha" style="justify-content:space-between">
      <strong>Batidas de hoje (<?= e(date('d/m/Y', strtotime($hoje))) ?>)</strong>
      <?php if (!empty($batidasHoje)): ?>
        <a href="<?= e($linkWhats) ?>" target="_blank" rel="noopener" role="button" class="btn-whatsapp" style="padding:0.4rem 0.8rem">
          Compartilhar no WhatsApp
        </a>
      <?php endif; ?>
    </div>
  </header>

  <?php if (empty($batidasHoje)): ?>
    <p style="margin:0"><small>Nenhuma batida registrada hoje ainda.</small></p>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Tipo</th>
            <th>Horário</th>
            <th>Modalidade</th>
            <th>Local / Cliente</th>
            <th>Localização</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($batidasHoje as $b): ?>
            <tr>
              <td><?= e(rotulo_batida((string) $b['tipo'])) ?></td>
              <td><strong><?= e(date('H:i:s', strtotime((string) $b['registrado_em']))) ?></strong></td>
              <td><span class="badge badge-info"><?= e(rotulo_modalidade((string) $b['modalidade'])) ?></span></td>
              <td>
                <?= e((string) $b['local_nome']) ?>
                <?php if (!empty($b['observacao_atendimento'])): ?>
                  <br><small><?= e((string) $b['observacao_atendimento']) ?></small>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($b['validado_por_ip'])): ?>
                  <span class="badge badge-ok">Rede autorizada (IP)</span>
                <?php elseif ($b['dentro_do_raio'] === 1 || $b['dentro_do_raio'] === '1'): ?>
                  <span class="badge badge-ok">No raio (<?= (int) $b['distancia_metros'] ?> m)</span>
                <?php elseif ($b['dentro_do_raio'] === 0 || $b['dentro_do_raio'] === '0'): ?>
                  <span class="badge badge-alerta">Fora do raio<?= $b['distancia_metros'] !== null ? ' (' . (int) $b['distancia_metros'] . ' m)' : '' ?></span>
                <?php elseif ($b['latitude'] !== null && $b['longitude'] !== null): ?>
                  <a href="https://maps.google.com/?q=<?= e($b['latitude']) ?>,<?= e($b['longitude']) ?>" target="_blank" rel="noopener">
                    Ver mapa
                  </a>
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
