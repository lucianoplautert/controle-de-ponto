# Controle de Ponto Web

Sistema de controle de ponto pelo navegador feito em PHP puro e MariaDB, sem app, sem Docker e sem framework pesado. A ideia nasceu de um cenário comum em pequenas empresas: gente registrando horário em planilha ou mandando mensagem no WhatsApp, com parte da equipe no escritório, parte em home office e parte atendendo cliente fora.

Tudo foi escrito para ficar simples de entender, barato de hospedar e fácil de dar manutenção. São 11 arquivos PHP no total, CSS leve em cima do PicoCSS v2 e o mínimo de JavaScript necessário para relógio, geolocalização e tema.

## Telas do sistema

### Registro de ponto
![Tela de registro de ponto](docs/images/ponto.png)

### Espelho mensal (5x2 — 42h)
![Espelho mensal](docs/images/espelho.png)

### Calendário geral da equipe
![Calendário geral](docs/images/calendario.png)

### Painel do gestor (resumo do dia e alertas)
![Painel do gestor](docs/images/admin-resumo.png)

### Logo, cores e modo noturno
![Customização de logo e cores](docs/images/admin-tema.png)

### Tela de login
![Tela de login](docs/images/login.png)

## O que o sistema faz na prática

- Registra entrada, saída para almoço, retorno e saída direto do navegador (celular ou computador).
- Separa três modalidades de trabalho na hora da batida:
  - **Presencial:** compara a distância (Haversine) com o raio da sede. Como computador de escritório no cabo costuma ficar sem GPS/Wi-Fi, também dá para autorizar o IP fixo da rede da empresa (`ips_autorizados`), e o gestor tem um botão para puxar o próprio IP atual.
  - **Remoto:** salva as coordenadas informadas pelo navegador sem gerar alerta de fora do raio.
  - **Atendimento externo:** obriga informar o cliente ou local visitado e guarda o GPS com link para abrir no mapa.
- Tenta pegar a localização de forma menos chata: primeiro consulta `navigator.permissions` para não ficar abrindo popup a cada recarregamento, guarda um cache de 3 minutos em `sessionStorage`, faz fallback automático de alta precisão (12 s) para Wi-Fi/rede (20 s) e identifica sistema operacional e navegador (iOS, Android, macOS, Windows, Linux × Safari, Chrome, Edge, Firefox, Opera, Brave) para mostrar o passo a passo de como liberar a localização quando dá erro.
- Calcula a jornada usando escala configurável no banco. O padrão já vem em 5x2 de 42h semanais (8h24 por dia útil), com intervalo e tolerância ajustáveis.
- Controla folgas, férias, atestados e feriados, com tudo aparecendo no calendário geral mensal da equipe.
- Gera link de WhatsApp (`wa.me`) para compartilhar comprovante do dia, resumo do mês e escala do calendário, sem precisar pagar API.
- Permite modo noturno e troca de nome, logo clara/escura (com opção de inverter a logo no tema claro) e cores primária, secundária e de destaque pelo painel do gestor.

## Modelagem e regras no MariaDB

O banco carrega a maior parte da responsabilidade de integridade. Os arquivos ficam em `docs/` e `database/`:

- [`docs/schema.dbml`](docs/schema.dbml): diagrama ER (8 tabelas).
- [`database/schema.sql`](database/schema.sql): tabelas InnoDB, chaves estrangeiras com `ON DELETE RESTRICT`, `CHECK` constraints, triggers e views.
- [`database/seed.sql`](database/seed.sql): dados iniciais (escala 5x2 42h, os três tipos de local, usuários de teste e feriados de 2026).
- [`database/queries_relatorios.sql`](database/queries_relatorios.sql): consultas prontas para fechamento mensal, batidas fora do raio, atendimentos externos, conflito de férias sobrepostas e calendário completo via `WITH RECURSIVE`.

Dois pontos importantes da modelagem:

1. **Batida original não se altera nem se apaga:** `registros_ponto` tem triggers `BEFORE UPDATE` e `BEFORE DELETE` que bloqueiam qualquer edição direta no banco. Quando precisa corrigir horário, o gestor lança em `ajustes_ponto` com motivo e autoria.
2. **Apuração já resolvida em views:** `vw_jornada_diaria` junta a batida original com o ajuste mais recente e calcula minutos trabalhados e saldo com tolerância; `vw_resumo_mensal_ponto` fecha o total mensal por colaborador.

## Telas e organização do código

| Rota | Acesso | Para que serve |
| --- | --- | --- |
| `/login` | Todos | Login com senha em Bcrypt e proteção CSRF |
| `/ponto` | Todos | Relógio, GPS com dicas do aparelho, escolha da modalidade e comprovante no WhatsApp |
| `/espelho` | Todos | Espelho mensal com horas, saldo 5x2 42h e resumo no WhatsApp |
| `/calendario` | Todos | Calendário mensal da equipe com folgas, férias, feriados e envio no WhatsApp |
| `/admin` | Gestor | Batidas do dia e alertas de ponto presencial fora do raio |
| `/admin?aba=ausencias` | Gestor | Folgas, férias, atestados e feriados |
| `/admin?aba=cadastros` | Gestor | Escalas, locais, raio de GPS e IPs autorizados |
| `/admin?aba=usuarios` | Gestor | Cadastro de colaboradores e gestores |
| `/admin?aba=ajustes` | Gestor | Ajustes auditados sem mexer na batida original |
| `/admin?aba=tema` | Gestor | Nome da empresa, logo clara/escura, cores e modo noturno padrão |

A pasta de código é direta:

- `public/`: único diretório exposto na web (`index.php`, `app.css`, `app.js`).
- `app/`: leitura do `.env` e PDO (`db.php`), sessão e CSRF (`auth.php`), regras de ponto/GPS/IP/calendário (`ponto.php`) e upload de logo/cores (`tema.php`).
- `views/`: as 6 telas HTML diretas, sem subpastas.
- `uploads/`: logos enviados pelo painel (fora do Git).

## Como rodar localmente

Precisa de PHP 8.1+ (extensões `pdo_mysql`, `fileinfo` e `mbstring`) e MariaDB 10.6+.

```bash
git clone https://github.com/lucianoplautert/controle-de-ponto.git
cd controle-de-ponto
cp .env.example .env
```

Crie o banco e carregue os dados iniciais:

```bash
mariadb -u root -p < database/schema.sql
mariadb -u root -p < database/seed.sql
```

Configure `DB_USER` e `DB_PASS` no `.env` e suba o servidor embutido do PHP:

```bash
php -S localhost:8080 -t public public/index.php
```

Abra `http://localhost:8080/`. Passar `public/index.php` como router é necessário para o servidor embutido entregar as logos salvas em `/uploads/`, e usar `localhost` em vez de `127.0.0.1` evita dor de cabeça com permissão de localização no macOS.

Usuários de teste (troque antes de colocar em produção):

- Gestor: `admin@empresa.local` / `admin123`
- Colaborador: `colaborador@empresa.local` / `colab123`

## Rodando em VPS de 1 GB (sem Docker)

A pilha foi pensada para caber com folga em uma VPS de 1 GB de RAM (~350 a 400 MB em uso com Linux, Caddy, PHP-FPM e MariaDB):

1. **Caddy (HTTPS obrigatório para o navegador liberar `navigator.geolocation`):**
   ```caddyfile
   ponto.seudominio.com.br {
       root * /srv/controle-de-ponto/public
       php_fastcgi unix//run/php/php8.3-fpm.sock
       file_server
   }
   ```
2. **PHP-FPM** (`/etc/php/8.3/fpm/pool.d/www.conf`): `pm = ondemand`, `pm.max_children = 4`, `pm.process_idle_timeout = 10s`.
3. **MariaDB** (`/etc/mysql/mariadb.conf.d/60-enxuto.cnf`): `innodb_buffer_pool_size = 128M`, `max_connections = 30`, `performance_schema = OFF`.
4. **Backup:** `mariadb-dump --single-transaction controle_ponto > /backups/ponto-$(date +%F).sql`.

## Nota sobre uso legal

Este repositório é um projeto de portfólio / controle interno. Para valer como registrador eletrônico de ponto trabalhista no Brasil (Portaria 671 / REP-P), existem exigências legais próprias como certificação, assinatura ICP-Brasil e geração de arquivos AFD/AEJ.
