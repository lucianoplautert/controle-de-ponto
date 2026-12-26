-- ============================================================================
-- Queries SQL de vitrine e relatórios gerenciais (MariaDB 10.6+)
-- Demonstram modelagem relacional, CTEs recursivas, window functions e
-- auditoria sem alterar batidas originais.
-- ============================================================================

-- ----------------------------------------------------------------------------
-- 1. Fechamento mensal formatado (HH:MM) considerando a escala 5x2 — 42h
-- ----------------------------------------------------------------------------
SELECT
  r.usuario_nome AS colaborador,
  r.competencia_ym AS competencia,
  r.dias_trabalhados,
  CONCAT(
    FLOOR(r.total_minutos_trabalhados / 60), 'h',
    LPAD(MOD(r.total_minutos_trabalhados, 60), 2, '0')
  ) AS horas_trabalhadas,
  CONCAT(
    IF(r.saldo_minutos_mes < 0, '-', '+'),
    FLOOR(ABS(r.saldo_minutos_mes) / 60), 'h',
    LPAD(MOD(ABS(r.saldo_minutos_mes), 60), 2, '0')
  ) AS saldo_mensal,
  r.dias_fora_do_raio,
  r.dias_atendimento_externo,
  r.dias_com_ajuste
FROM vw_resumo_mensal_ponto r
WHERE r.competencia_ym = DATE_FORMAT(CURDATE(), '%Y-%m')
ORDER BY r.usuario_nome;

-- ----------------------------------------------------------------------------
-- 2. Auditoria de batidas presenciais fora do raio (geofence)
-- ----------------------------------------------------------------------------
SELECT
  rp.data_referencia,
  TIME(rp.registrado_em) AS horario,
  u.nome AS colaborador,
  lt.nome AS local_previsto,
  lt.raio_metros,
  rp.distancia_metros,
  (rp.distancia_metros - lt.raio_metros) AS metros_alem_do_limite,
  rp.precisao_metros,
  CONCAT('https://maps.google.com/?q=', rp.latitude, ',', rp.longitude) AS link_mapa
FROM registros_ponto rp
INNER JOIN usuarios u ON u.id = rp.usuario_id
INNER JOIN locais_trabalho lt ON lt.id = rp.local_trabalho_id
WHERE rp.modalidade = 'presencial'
  AND rp.dentro_do_raio = 0
ORDER BY rp.registrado_em DESC
LIMIT 50;

-- ----------------------------------------------------------------------------
-- 3. Relatório de atendimentos externos com cliente e link GPS
-- ----------------------------------------------------------------------------
SELECT
  rp.data_referencia,
  u.nome AS colaborador,
  rp.tipo,
  TIME(rp.registrado_em) AS horario,
  COALESCE(rp.observacao_atendimento, 'Não informado') AS cliente_ou_local,
  rp.precisao_metros,
  CASE
    WHEN rp.latitude IS NOT NULL AND rp.longitude IS NOT NULL
    THEN CONCAT('https://maps.google.com/?q=', rp.latitude, ',', rp.longitude)
    ELSE NULL
  END AS link_mapa
FROM registros_ponto rp
INNER JOIN usuarios u ON u.id = rp.usuario_id
WHERE rp.modalidade = 'atendimento'
  AND rp.data_referencia >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
ORDER BY rp.registrado_em DESC;

-- ----------------------------------------------------------------------------
-- 4. Detecção de conflitos de férias/folgas sobrepostas na equipe
-- ----------------------------------------------------------------------------
SELECT
  a1.tipo,
  u1.nome AS colaborador_1,
  u2.nome AS colaborador_2,
  GREATEST(a1.data_inicio, a2.data_inicio) AS conflito_inicio,
  LEAST(a1.data_fim, a2.data_fim) AS conflito_fim,
  DATEDIFF(
    LEAST(a1.data_fim, a2.data_fim),
    GREATEST(a1.data_inicio, a2.data_inicio)
  ) + 1 AS dias_sobrepostos
FROM ausencias a1
INNER JOIN ausencias a2
  ON a1.id < a2.id
 AND a1.status = 'aprovada'
 AND a2.status = 'aprovada'
 AND a1.data_inicio <= a2.data_fim
 AND a1.data_fim >= a2.data_inicio
INNER JOIN usuarios u1 ON u1.id = a1.usuario_id
INNER JOIN usuarios u2 ON u2.id = a2.usuario_id
ORDER BY conflito_inicio;

-- ----------------------------------------------------------------------------
-- 5. Calendário mensal completo da equipe via CTE recursiva
--    Cruza dias do mês, escala 5x2, feriados e ausências aprovadas
-- ----------------------------------------------------------------------------
WITH RECURSIVE calendario AS (
  SELECT DATE_FORMAT(CURDATE(), '%Y-%m-01') AS dia
  UNION ALL
  SELECT DATE_ADD(dia, INTERVAL 1 DAY)
  FROM calendario
  WHERE dia < LAST_DAY(CURDATE())
)
SELECT
  c.dia,
  u.nome AS colaborador,
  CASE
    WHEN f.id IS NOT NULL THEN CONCAT('Feriado: ', f.descricao)
    WHEN a.id IS NOT NULL THEN CONCAT(UPPER(a.tipo), ' (aprovada)')
    WHEN FIND_IN_SET(WEEKDAY(c.dia) + 1, e.dias_trabalho) = 0 THEN 'Folga da escala 5x2'
    ELSE 'Dia útil (5x2 — 08h24)'
  END AS situacao_dia
FROM calendario c
CROSS JOIN usuarios u
INNER JOIN escalas e ON e.id = u.escala_id
LEFT JOIN feriados f ON f.data_feriado = c.dia
LEFT JOIN ausencias a
  ON a.usuario_id = u.id
 AND a.status = 'aprovada'
 AND c.dia BETWEEN a.data_inicio AND a.data_fim
WHERE u.ativo = 1
ORDER BY c.dia, u.nome;
