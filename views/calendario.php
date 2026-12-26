<?php
declare(strict_types=1);

$competencia = (string) $calendario['competencia'];
$primeiroDiaSemana = (int) $calendario['primeiro_dia_semana']; // 1=Seg ... 7=Dom
$dias = $calendario['dias'];
$hoje = date('Y-m-d');

$dtBase = new DateTimeImmutable($competencia . '-01');
$mesAnterior = $dtBase->modify('-1 month')->format('Y-m');
$mesProximo = $dtBase->modify('+1 month')->format('Y-m');

$resumoWhats = ['*Calendário Geral (' . $competencia . ') — ' . $tema['nome_empresa'] . '*'];
foreach ($dias as $d) {
    $marcacoes = array_filter(
        $d['eventos'],
        static fn(array $ev): bool => $ev['classe'] !== 'folga-escala'
    );
    if (!empty($marcacoes)) {
        $desc = implode('; ', array_map(static fn(array $ev): string => $ev['texto'], $marcacoes));
        $resumoWhats[] = sprintf('%02d/%s: %s', $d['numero'], $dtBase->format('m'), $desc);
    }
}
if (count($resumoWhats) === 1) {
    $resumoWhats[] = 'Sem feriados ou ausências cadastradas neste mês.';
}
$linkWhats = montar_link_whatsapp(implode("\n", $resumoWhats));
$filtroQs = $usuarioFiltro ? '&usuario_id=' . $usuarioFiltro : '';
?>

<article>
  <header>
    <div class="acoes-linha" style="justify-content:space-between">
      <div class="acoes-linha">
        <a href="/calendario?mes=<?= e($mesAnterior . $filtroQs) ?>" role="button" class="outline secondary" style="padding:0.3rem 0.65rem">←</a>
        <h2 style="margin:0"><?= e($competencia) ?></h2>
        <a href="/calendario?mes=<?= e($mesProximo . $filtroQs) ?>" role="button" class="outline secondary" style="padding:0.3rem 0.65rem">→</a>
      </div>
      <a href="<?= e($linkWhats) ?>" target="_blank" rel="noopener" role="button" class="btn-whatsapp" style="padding:0.4rem 0.85rem">
        Compartilhar escala no WhatsApp
      </a>
    </div>
  </header>

  <form method="get" action="/calendario" class="acoes-linha" style="margin-bottom:1rem">
    <input type="hidden" name="mes" value="<?= e($competencia) ?>">
    <label style="margin:0">
      Filtrar colaborador
      <select name="usuario_id" style="margin-bottom:0">
        <option value="">Toda a equipe</option>
        <?php foreach ($listaUsuarios as $u): ?>
          <option value="<?= (int) $u['id'] ?>" <?= $usuarioFiltro === (int) $u['id'] ? 'selected' : '' ?>>
            <?= e((string) $u['nome']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <button type="submit" class="btn-primario" style="margin:0;align-self:flex-end">Aplicar</button>
  </form>

  <div class="calendario-grid">
    <?php foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $cab): ?>
      <div class="calendario-cab"><?= e($cab) ?></div>
    <?php endforeach; ?>

    <?php for ($i = 1; $i < $primeiroDiaSemana; $i++): ?>
      <div class="calendario-dia vazio"></div>
    <?php endfor; ?>

    <?php foreach ($dias as $d): ?>
      <div class="calendario-dia <?= $d['data'] === $hoje ? 'hoje' : '' ?>">
        <span class="num"><?= (int) $d['numero'] ?></span>
        <?php foreach ($d['eventos'] as $ev): ?>
          <span class="ev ev-<?= e($ev['classe']) ?>"><?= e($ev['texto']) ?></span>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="legenda">
    <span class="ev ev-feriado">Feriado</span>
    <span class="ev ev-ferias">Férias</span>
    <span class="ev ev-folga">Folga compensatória</span>
    <span class="ev ev-atestado">Atestado / Licença</span>
    <span class="ev ev-folga-escala">Folga escala 5x2</span>
  </div>
</article>
