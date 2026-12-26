<?php
declare(strict_types=1);

$dias = $espelho['dias'] ?? [];
$resumo = $espelho['resumo'] ?? null;

$nomeAlvo = (string) $usuario['nome'];
foreach ($listaUsuarios as $u) {
    if ((int) $u['id'] === $usuarioAlvoId) {
        $nomeAlvo = (string) $u['nome'];
        break;
    }
}

$totalTrabalhado = $resumo ? (int) $resumo['total_minutos_trabalhados'] : 0;
$saldoMes = $resumo ? (int) $resumo['saldo_minutos_mes'] : 0;
$diasTrabalhados = $resumo ? (int) $resumo['dias_trabalhados'] : 0;
$diasForaRaio = $resumo ? (int) $resumo['dias_fora_do_raio'] : 0;

$textoResumo = implode("\n", [
    '*Resumo de Ponto (' . $competencia . ') — ' . $tema['nome_empresa'] . '*',
    'Colaborador: ' . $nomeAlvo,
    'Dias registrados: ' . $diasTrabalhados,
    'Horas trabalhadas: ' . formatar_minutos($totalTrabalhado),
    'Saldo acumulado: ' . formatar_minutos($saldoMes, true),
    'Dias fora do raio presencial: ' . $diasForaRaio,
]);
$linkWhats = montar_link_whatsapp($textoResumo);
?>

<article>
  <header>
    <div class="acoes-linha" style="justify-content:space-between">
      <h2 style="margin:0">Espelho Mensal — <?= e($competencia) ?></h2>
      <a href="<?= e($linkWhats) ?>" target="_blank" rel="noopener" role="button" class="btn-whatsapp" style="padding:0.4rem 0.85rem">
        Enviar resumo no WhatsApp
      </a>
    </div>
  </header>

  <form method="get" action="/espelho" class="acoes-linha" style="margin-bottom:1.25rem">
    <label style="margin:0">
      Competência
      <input type="month" name="mes" value="<?= e($competencia) ?>" style="margin-bottom:0">
    </label>
    <?php if (!empty($listaUsuarios)): ?>
      <label style="margin:0">
        Colaborador
        <select name="usuario_id" style="margin-bottom:0">
          <?php foreach ($listaUsuarios as $u): ?>
            <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $usuarioAlvoId ? 'selected' : '' ?>>
              <?= e((string) $u['nome']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php endif; ?>
    <button type="submit" class="btn-primario" style="margin:0;align-self:flex-end">Filtrar</button>
  </form>

  <div class="resumo-cards">
    <div class="resumo-card">
      <small>Dias registrados</small>
      <strong><?= $diasTrabalhados ?></strong>
    </div>
    <div class="resumo-card">
      <small>Total trabalhado</small>
      <strong><?= e(formatar_minutos($totalTrabalhado)) ?></strong>
    </div>
    <div class="resumo-card">
      <small>Saldo do mês (5x2 — 42h)</small>
      <strong><?= e(formatar_minutos($saldoMes, true)) ?></strong>
    </div>
    <div class="resumo-card">
      <small>Dias fora do raio</small>
      <strong><?= $diasForaRaio ?></strong>
    </div>
  </div>

  <?php if (empty($dias)): ?>
    <p><small>Nenhum registro encontrado para <?= e($competencia) ?>.</small></p>
  <?php else: ?>
    <div class="table-scroll">
      <table>
        <thead>
          <tr>
            <th>Data</th>
            <th>Entrada</th>
            <th>Saída Almoço</th>
            <th>Retorno</th>
            <th>Saída</th>
            <th>Trabalhado</th>
            <th>Saldo</th>
            <th>Observações</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($dias as $d): ?>
            <?php
              $hora = static fn(?string $dt): string => $dt ? date('H:i', strtotime($dt)) : '—';
              $saldo = (int) $d['saldo_considerado_minutos'];
            ?>
            <tr>
              <td><strong><?= e(date('d/m/Y', strtotime((string) $d['data_referencia']))) ?></strong></td>
              <td><?= e($hora($d['entrada_efetiva'])) ?></td>
              <td><?= e($hora($d['saida_almoco_efetiva'])) ?></td>
              <td><?= e($hora($d['volta_almoco_efetiva'])) ?></td>
              <td><?= e($hora($d['saida_efetiva'])) ?></td>
              <td><?= e(formatar_minutos((int) $d['minutos_trabalhados'])) ?></td>
              <td>
                <span class="badge <?= $saldo < 0 ? 'badge-erro' : 'badge-ok' ?>">
                  <?= e(formatar_minutos($saldo, true)) ?>
                </span>
              </td>
              <td>
                <?php if (!empty($d['teve_fora_do_raio'])): ?>
                  <span class="badge badge-alerta">Fora do raio</span>
                <?php endif; ?>
                <?php if (!empty($d['teve_atendimento'])): ?>
                  <span class="badge badge-info">Atendimento</span>
                <?php endif; ?>
                <?php if ((int) $d['qtd_ajustes'] > 0): ?>
                  <span class="badge badge-info">Ajustado (<?= (int) $d['qtd_ajustes'] ?>)</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</article>
