<?php
declare(strict_types=1);

$temaPadrao = !empty($tema['modo_noturno_padrao']) ? 'dark' : 'light';
$temLogoEscuro = !empty($tema['logo_escuro']);
$inverterNoClaro = !empty($tema['inverter_logo_no_claro']);
$classeLogoClaro = 'logo-claro'
    . ($temLogoEscuro ? ' tem-logo-escuro' : '')
    . ($inverterNoClaro ? ' inverter-no-claro' : '');
?>
<!doctype html>
<html lang="pt-BR" data-theme="<?= e($temaPadrao) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($titulo ?? $tema['nome_empresa']) ?></title>
  <script>
    (function () {
      try {
        var salvo = localStorage.getItem("ponto_tema");
        if (salvo === "dark" || salvo === "light") {
          document.documentElement.setAttribute("data-theme", salvo);
        }
      } catch (_) {}
    })();
  </script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@picocss/pico@2/css/pico.min.css">
  <link rel="stylesheet" href="/app.css?v=3">
  <style><?= renderizar_css_tema($tema) ?></style>
</head>
<body>
  <header class="topo container">
    <nav>
      <ul>
        <li>
          <a href="<?= $usuario ? '/ponto' : '/login' ?>" class="marca">
            <?php if (!empty($tema['logo_claro'])): ?>
              <img
                src="/uploads/<?= e($tema['logo_claro']) ?>"
                alt="<?= e($tema['nome_empresa']) ?>"
                class="<?= e($classeLogoClaro) ?>"
              >
            <?php endif; ?>
            <?php if ($temLogoEscuro): ?>
              <img
                src="/uploads/<?= e($tema['logo_escuro']) ?>"
                alt="<?= e($tema['nome_empresa']) ?>"
                class="logo-escuro"
              >
            <?php endif; ?>
            <span><?= e($tema['nome_empresa']) ?></span>
          </a>
        </li>
      </ul>
      <ul>
        <?php if ($usuario): ?>
          <li><a href="/ponto" <?= $rotaAtual === '/ponto' ? 'aria-current="page"' : '' ?>>Ponto</a></li>
          <li><a href="/espelho" <?= $rotaAtual === '/espelho' ? 'aria-current="page"' : '' ?>>Espelho</a></li>
          <li><a href="/calendario" <?= $rotaAtual === '/calendario' ? 'aria-current="page"' : '' ?>>Calendário</a></li>
          <?php if (($usuario['papel'] ?? '') === 'admin'): ?>
            <li><a href="/admin" <?= $rotaAtual === '/admin' ? 'aria-current="page"' : '' ?>>Gestor</a></li>
          <?php endif; ?>
        <?php endif; ?>
        <li>
          <button type="button" id="btn-alternar-tema" class="btn-tema" title="Alternar modo claro/noturno">
            Noturno
          </button>
        </li>
        <?php if ($usuario): ?>
          <li>
            <form method="post" action="/logout" style="margin:0">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <button type="submit" class="outline secondary" style="padding:0.35rem 0.7rem;margin:0">Sair</button>
            </form>
          </li>
        <?php endif; ?>
      </ul>
    </nav>
  </header>

  <main class="container">
    <?php foreach ($flashes as $f): ?>
      <div class="flash flash-<?= e($f['tipo']) ?>" role="status">
        <?= e($f['mensagem']) ?>
      </div>
    <?php endforeach; ?>

    <?= $conteudo ?>
  </main>

  <footer class="container rodape">
    <?= e($tema['nome_empresa']) ?> · Controle interno de jornada (Escala 5x2 — 42h) · PHP + MariaDB
  </footer>

  <script src="/app.js?v=3"></script>
</body>
</html>
