-- ============================================================================
-- Dados iniciais de demonstração (MariaDB)
-- Credenciais locais de teste (TROCAR EM PRODUÇÃO):
--   Admin:       admin@empresa.local       / admin123
--   Colaborador: colaborador@empresa.local / colab123
-- ============================================================================

USE controle_ponto;

INSERT INTO configuracao_empresa (
  id, nome_empresa, logo_claro, logo_escuro, inverter_logo_no_claro,
  cor_primaria, cor_secundaria, cor_destaque, modo_noturno_padrao
) VALUES (
  1, 'Ponto Simples', NULL, NULL, 0,
  '#1d4ed8', '#0f766e', '#d97706', 0
)
ON DUPLICATE KEY UPDATE
  nome_empresa = VALUES(nome_empresa);

-- Escalas parametrizadas (5x2 — 42h semanais como padrão)
INSERT INTO escalas (
  nome, carga_semanal_minutos, carga_diaria_minutos,
  intervalo_minutos, tolerancia_minutos, dias_trabalho, ativo
) VALUES
  ('5x2 - 42h semanais', 2520, 504, 60, 10, '1,2,3,4,5', 1),
  ('5x2 - 40h semanais', 2400, 480, 60, 10, '1,2,3,4,5', 1)
ON DUPLICATE KEY UPDATE
  carga_semanal_minutos = VALUES(carga_semanal_minutos),
  carga_diaria_minutos  = VALUES(carga_diaria_minutos);

-- Locais personalizados: Presencial, Remoto e Atendimento externo
INSERT INTO locais_trabalho (
  nome, modalidade, endereco, latitude, longitude,
  raio_metros, ips_autorizados, exige_geofence, exige_observacao, ativo
)
SELECT * FROM (
  SELECT
    'Matriz (Santa Maria)' AS nome,
    'presencial' AS modalidade,
    'Centro, Santa Maria - RS' AS endereco,
    -29.684200 AS latitude,
    -53.806900 AS longitude,
    150 AS raio_metros,
    '127.0.0.1,::1' AS ips_autorizados,
    1 AS exige_geofence,
    0 AS exige_observacao,
    1 AS ativo
  UNION ALL
  SELECT
    'Trabalho Remoto (Home Office)',
    'remoto',
    'Localização informada pelo navegador',
    NULL, NULL, NULL, NULL, 0, 0, 1
  UNION ALL
  SELECT
    'Atendimento Externo (Cliente)',
    'atendimento',
    'GPS + identificação do cliente/visita',
    NULL, NULL, NULL, NULL, 0, 1, 1
) AS tmp
WHERE NOT EXISTS (
  SELECT 1 FROM locais_trabalho lt WHERE lt.nome = tmp.nome
);

-- Usuários iniciais (hashes Bcrypt reais gerados via PHP password_hash)
INSERT INTO usuarios (
  nome, email, senha_hash, papel, escala_id, local_padrao_id, permite_trocar_modalidade, ativo
)
VALUES
  (
    'Gestor Administrador',
    'admin@empresa.local',
    '$2y$12$scq/OJd81lViuVsD1vDfH.qNlJ9Kqp/p8fWVRz1unD2ZZFO8QKkOG',
    'admin',
    (SELECT id FROM escalas WHERE nome = '5x2 - 42h semanais' LIMIT 1),
    (SELECT id FROM locais_trabalho WHERE modalidade = 'presencial' ORDER BY id LIMIT 1),
    1,
    1
  ),
  (
    'Colaborador Demonstração',
    'colaborador@empresa.local',
    '$2y$12$jf6m3Awn0V0jAfsttOJqZunCujkvQfvPp9DsmZQm8QxuqhflIZHP2',
    'colaborador',
    (SELECT id FROM escalas WHERE nome = '5x2 - 42h semanais' LIMIT 1),
    (SELECT id FROM locais_trabalho WHERE modalidade = 'presencial' ORDER BY id LIMIT 1),
    1,
    1
  ),
  (
    'Ana Paula Souza',
    'ana@empresa.local',
    '$2y$12$jf6m3Awn0V0jAfsttOJqZunCujkvQfvPp9DsmZQm8QxuqhflIZHP2',
    'colaborador',
    (SELECT id FROM escalas WHERE nome = '5x2 - 42h semanais' LIMIT 1),
    (SELECT id FROM locais_trabalho WHERE modalidade = 'presencial' ORDER BY id LIMIT 1),
    1,
    1
  ),
  (
    'Carlos Eduardo Lima',
    'carlos@empresa.local',
    '$2y$12$jf6m3Awn0V0jAfsttOJqZunCujkvQfvPp9DsmZQm8QxuqhflIZHP2',
    'colaborador',
    (SELECT id FROM escalas WHERE nome = '5x2 - 42h semanais' LIMIT 1),
    (SELECT id FROM locais_trabalho WHERE modalidade = 'atendimento' ORDER BY id LIMIT 1),
    1,
    1
  )
ON DUPLICATE KEY UPDATE
  nome = VALUES(nome);

-- Feriados nacionais + RS + Santa Maria/RS (2026)
INSERT INTO feriados (data_feriado, descricao, abrangencia) VALUES
  ('2026-01-01', 'Confraternização Universal', 'nacional'),
  ('2026-04-03', 'Paixão de Cristo', 'nacional'),
  ('2026-04-21', 'Tiradentes', 'nacional'),
  ('2026-05-01', 'Dia do Trabalho', 'nacional'),
  ('2026-05-17', 'Aniversário de Santa Maria', 'municipal'),
  ('2026-09-07', 'Independência do Brasil', 'nacional'),
  ('2026-09-20', 'Revolução Farroupilha', 'estadual'),
  ('2026-10-12', 'Nossa Senhora Aparecida', 'nacional'),
  ('2026-11-02', 'Finados', 'nacional'),
  ('2026-11-15', 'Proclamação da República', 'nacional'),
  ('2026-11-20', 'Consciência Negra', 'nacional'),
  ('2026-12-25', 'Natal', 'nacional')
ON DUPLICATE KEY UPDATE
  descricao = VALUES(descricao),
  abrangencia = VALUES(abrangencia);

-- ----------------------------------------------------------------------------
-- Dados de demonstração para dezembro/2026 (espelho, painel e calendário)
-- Usa INSERT IGNORE pois registros_ponto é imutável via triggers.
-- ----------------------------------------------------------------------------
SET @id_admin  = (SELECT id FROM usuarios WHERE email = 'admin@empresa.local' LIMIT 1);
SET @id_colab  = (SELECT id FROM usuarios WHERE email = 'colaborador@empresa.local' LIMIT 1);
SET @id_ana    = (SELECT id FROM usuarios WHERE email = 'ana@empresa.local' LIMIT 1);
SET @id_carlos = (SELECT id FROM usuarios WHERE email = 'carlos@empresa.local' LIMIT 1);

SET @loc_pres  = (SELECT id FROM locais_trabalho WHERE modalidade = 'presencial' ORDER BY id LIMIT 1);
SET @loc_rem   = (SELECT id FROM locais_trabalho WHERE modalidade = 'remoto' ORDER BY id LIMIT 1);
SET @loc_atend = (SELECT id FROM locais_trabalho WHERE modalidade = 'atendimento' ORDER BY id LIMIT 1);

INSERT IGNORE INTO registros_ponto (
  usuario_id, data_referencia, tipo, modalidade, local_trabalho_id,
  observacao_atendimento, registrado_em, latitude, longitude,
  precisao_metros, distancia_metros, dentro_do_raio, validado_por_ip, ip_origem, user_agent
) VALUES
  -- 14/12: Presencial no raio (08h24 exatas)
  (@id_admin, '2026-12-14', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-14 08:00:00', -29.684210, -53.806910, 18, 2, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-14', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-14 12:00:00', -29.684215, -53.806905, 16, 2, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-14', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-14 13:00:00', -29.684208, -53.806912, 20, 2, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-14', 'saida',        'presencial', @loc_pres, NULL, '2026-12-14 17:24:00', -29.684205, -53.806900, 15, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 15/12: Presencial (+26 min de saldo)
  (@id_admin, '2026-12-15', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-15 07:55:00', -29.684220, -53.806890, 22, 3, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-15', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-15 12:00:00', -29.684220, -53.806890, 20, 3, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-15', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-15 13:00:00', -29.684210, -53.806895, 18, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-15', 'saida',        'presencial', @loc_pres, NULL, '2026-12-15 17:45:00', -29.684210, -53.806900, 18, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 16/12: Validado via IP autorizado (desktop sem GPS) + saída ajustada via ajustes_ponto
  (@id_admin, '2026-12-16', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-16 08:00:00', NULL, NULL, NULL, NULL, 1, 1, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-16', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-16 12:00:00', NULL, NULL, NULL, NULL, 1, 1, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-16', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-16 13:00:00', NULL, NULL, NULL, NULL, 1, 1, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 17/12: Remoto (Home Office)
  (@id_admin, '2026-12-17', 'entrada',      'remoto', @loc_rem, NULL, '2026-12-17 08:00:00', -29.691500, -53.812300, 35, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-17', 'saida_almoco', 'remoto', @loc_rem, NULL, '2026-12-17 12:00:00', -29.691500, -53.812300, 30, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-17', 'volta_almoco', 'remoto', @loc_rem, NULL, '2026-12-17 13:00:00', -29.691510, -53.812310, 28, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-17', 'saida',        'remoto', @loc_rem, NULL, '2026-12-17 17:24:00', -29.691505, -53.812305, 30, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 18/12: Atendimento externo (cliente)
  (@id_admin, '2026-12-18', 'entrada',      'atendimento', @loc_atend, 'Visita técnica — Loja Centro', '2026-12-18 08:05:00', -29.686100, -53.809200, 25, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-18', 'saida_almoco', 'atendimento', @loc_atend, 'Visita técnica — Loja Centro', '2026-12-18 12:05:00', -29.686100, -53.809200, 25, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-18', 'volta_almoco', 'atendimento', @loc_atend, 'Retorno — Loja Centro',        '2026-12-18 13:05:00', -29.686120, -53.809180, 22, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-18', 'saida',        'atendimento', @loc_atend, 'Encerramento — Loja Centro',   '2026-12-18 17:29:00', -29.686110, -53.809190, 20, NULL, NULL, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 21/12: Presencial (-24 min de saldo)
  (@id_admin, '2026-12-21', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-21 08:00:00', -29.684200, -53.806900, 15, 0, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-21', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-21 12:00:00', -29.684200, -53.806900, 15, 0, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-21', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-21 13:00:00', -29.684200, -53.806900, 15, 0, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-21', 'saida',        'presencial', @loc_pres, NULL, '2026-12-21 17:00:00', -29.684200, -53.806900, 15, 0, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 22/12: Presencial no raio (08h24 exatas)
  (@id_admin, '2026-12-22', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-22 08:00:00', -29.684205, -53.806895, 14, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-22', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-22 12:00:00', -29.684205, -53.806895, 14, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-22', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-22 13:00:00', -29.684205, -53.806895, 14, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-22', 'saida',        'presencial', @loc_pres, NULL, '2026-12-22 17:24:00', -29.684205, -53.806895, 14, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 23/12: Presencial no raio (08h24 exatas)
  (@id_admin, '2026-12-23', 'entrada',      'presencial', @loc_pres, NULL, '2026-12-23 08:02:00', -29.684210, -53.806900, 15, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-23', 'saida_almoco', 'presencial', @loc_pres, NULL, '2026-12-23 12:02:00', -29.684210, -53.806900, 15, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-23', 'volta_almoco', 'presencial', @loc_pres, NULL, '2026-12-23 13:02:00', -29.684210, -53.806900, 15, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin, '2026-12-23', 'saida',        'presencial', @loc_pres, NULL, '2026-12-23 17:26:00', -29.684210, -53.806900, 15, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),

  -- 26/12 (hoje): batidas parciais + 1 alerta fora do raio + 1 atendimento externo
  (@id_admin,  '2026-12-26', 'entrada',      'presencial',  @loc_pres,  NULL, '2026-12-26 08:02:00', -29.684210, -53.806905, 16, 1, 1, 0, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_admin,  '2026-12-26', 'saida_almoco', 'presencial',  @loc_pres,  NULL, '2026-12-26 12:05:00', NULL, NULL, NULL, NULL, 1, 1, '127.0.0.1', 'Mozilla/5.0 (Demo)'),
  (@id_ana,    '2026-12-26', 'entrada',      'presencial',  @loc_pres,  NULL, '2026-12-26 08:11:00', -29.687950, -53.806900, 28, 420, 0, 0, '192.168.1.44', 'Mozilla/5.0 (Demo)'),
  (@id_carlos, '2026-12-26', 'entrada',      'atendimento', @loc_atend, 'Suporte presencial — Cliente Camobi', '2026-12-26 08:30:00', -29.706400, -53.724800, 20, NULL, NULL, 0, '192.168.1.52', 'Mozilla/5.0 (Demo)');

-- Ajuste auditado preservando a ausência de alteração em registros_ponto
INSERT INTO ajustes_ponto (
  usuario_id, data_referencia, tipo_batida, horario_ajustado, motivo, aprovado_por
)
SELECT
  @id_admin, '2026-12-16', 'saida', '2026-12-16 17:24:00',
  'Esquecimento ao encerrar expediente', @id_admin
WHERE NOT EXISTS (
  SELECT 1 FROM ajustes_ponto
   WHERE usuario_id = @id_admin
     AND data_referencia = '2026-12-16'
     AND tipo_batida = 'saida'
);

-- Ausências em dezembro/2026 para preencher o calendário geral
INSERT INTO ausencias (usuario_id, tipo, data_inicio, data_fim, status, observacao, aprovado_por)
SELECT @id_ana, 'ferias', '2026-12-07', '2026-12-11', 'aprovada', 'Férias programadas', @id_admin
WHERE NOT EXISTS (
  SELECT 1 FROM ausencias WHERE usuario_id = @id_ana AND data_inicio = '2026-12-07'
);

INSERT INTO ausencias (usuario_id, tipo, data_inicio, data_fim, status, observacao, aprovado_por)
SELECT @id_colab, 'atestado', '2026-12-14', '2026-12-15', 'aprovada', 'Atestado médico (2 dias)', @id_admin
WHERE NOT EXISTS (
  SELECT 1 FROM ausencias WHERE usuario_id = @id_colab AND data_inicio = '2026-12-14'
);

INSERT INTO ausencias (usuario_id, tipo, data_inicio, data_fim, status, observacao, aprovado_por)
SELECT @id_carlos, 'folga', '2026-12-18', '2026-12-18', 'aprovada', 'Folga compensatória', @id_admin
WHERE NOT EXISTS (
  SELECT 1 FROM ausencias WHERE usuario_id = @id_carlos AND data_inicio = '2026-12-18'
);

INSERT INTO ausencias (usuario_id, tipo, data_inicio, data_fim, status, observacao, aprovado_por)
SELECT @id_carlos, 'ferias', '2026-12-28', '2026-12-31', 'pendente', 'Solicitação de fim de ano', NULL
WHERE NOT EXISTS (
  SELECT 1 FROM ausencias WHERE usuario_id = @id_carlos AND data_inicio = '2026-12-28'
);
