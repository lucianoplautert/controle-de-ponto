<?php declare(strict_types=1); ?>
<section style="max-width:440px;margin:2rem auto">
  <article>
    <header>
      <h2 style="margin-bottom:0.25rem">Acessar <?= e($tema['nome_empresa']) ?></h2>
      <small>Registro de ponto pelo navegador (sem app).</small>
    </header>
    <form method="post" action="/login">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

      <label>
        E-mail
        <input type="email" name="email" placeholder="voce@empresa.local" required autofocus>
      </label>

      <label>
        Senha
        <input type="password" name="senha" placeholder="Sua senha" required>
      </label>

      <button type="submit" class="btn-primario" style="width:100%">Entrar</button>
    </form>
    <footer>
      <small>
        Ambiente de demonstração: <code>admin@empresa.local</code> / <code>admin123</code> ou
        <code>colaborador@empresa.local</code> / <code>colab123</code>.
      </small>
    </footer>
  </article>
</section>
