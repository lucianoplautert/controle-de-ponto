-- ============================================================================
-- Controle de Ponto Web (PHP 8.3+ + MariaDB 10.6+)
-- Escala padrão: 5x2 — 42h semanais (504 min/dia útil = 08h24)
-- Modalidades: presencial (geofence), remoto e atendimento externo
-- ============================================================================

CREATE DATABASE IF NOT EXISTS controle_ponto
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE controle_ponto;

-- ----------------------------------------------------------------------------
-- 1. Identidade visual (singleton id = 1)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS configuracao_empresa (
  id INT NOT NULL,
  nome_empresa VARCHAR(100) NOT NULL DEFAULT 'Minha Empresa',
  logo_claro VARCHAR(255) NULL,
  logo_escuro VARCHAR(255) NULL,
  inverter_logo_no_claro TINYINT(1) NOT NULL DEFAULT 0,
  cor_primaria CHAR(7) NOT NULL DEFAULT '#1d4ed8',
  cor_secundaria CHAR(7) NOT NULL DEFAULT '#0f766e',
  cor_destaque CHAR(7) NOT NULL DEFAULT '#d97706',
  modo_noturno_padrao TINYINT(1) NOT NULL DEFAULT 0,
  atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_config_singleton CHECK (id = 1),
  CONSTRAINT chk_config_cor_primaria CHECK (cor_primaria REGEXP '^#[0-9A-Fa-f]{6}$'),
  CONSTRAINT chk_config_cor_secundaria CHECK (cor_secundaria REGEXP '^#[0-9A-Fa-f]{6}$'),
  CONSTRAINT chk_config_cor_destaque CHECK (cor_destaque REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Escalas parametrizadas (padrão 5x2 — 42h semanais)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS escalas (
  id INT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL,
  carga_semanal_minutos INT NOT NULL DEFAULT 2520,
  carga_diaria_minutos INT NOT NULL DEFAULT 504,
  intervalo_minutos INT NOT NULL DEFAULT 60,
  tolerancia_minutos INT NOT NULL DEFAULT 10,
  dias_trabalho VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5',
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_escalas_nome (nome),
  CONSTRAINT chk_escalas_carga_semanal CHECK (carga_semanal_minutos > 0 AND carga_semanal_minutos <= 3600),
  CONSTRAINT chk_escalas_carga_diaria CHECK (carga_diaria_minutos > 0 AND carga_diaria_minutos <= 720),
  CONSTRAINT chk_escalas_intervalo CHECK (intervalo_minutos >= 0 AND intervalo_minutos <= 240),
  CONSTRAINT chk_escalas_tolerancia CHECK (tolerancia_minutos >= 0 AND tolerancia_minutos <= 60)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Locais de trabalho (presencial, remoto e atendimento externo)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS locais_trabalho (
  id INT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(100) NOT NULL,
  modalidade VARCHAR(20) NOT NULL,
  endereco VARCHAR(255) NULL,
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  raio_metros INT NULL,
  ips_autorizados VARCHAR(255) NULL,
  exige_geofence TINYINT(1) NOT NULL DEFAULT 0,
  exige_observacao TINYINT(1) NOT NULL DEFAULT 0,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_locais_modalidade_ativo (modalidade, ativo),
  CONSTRAINT chk_locais_modalidade CHECK (modalidade IN ('presencial', 'remoto', 'atendimento')),
  CONSTRAINT chk_locais_geofence CHECK (
    (exige_geofence = 0)
    OR (latitude IS NOT NULL AND longitude IS NOT NULL AND raio_metros IS NOT NULL AND raio_metros >= 20)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Usuários (colaboradores e administradores)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
  id INT NOT NULL AUTO_INCREMENT,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  papel VARCHAR(20) NOT NULL DEFAULT 'colaborador',
  escala_id INT NOT NULL,
  local_padrao_id INT NOT NULL,
  permite_trocar_modalidade TINYINT(1) NOT NULL DEFAULT 1,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_ativo_papel (ativo, papel),
  CONSTRAINT chk_usuarios_papel CHECK (papel IN ('admin', 'colaborador')),
  CONSTRAINT fk_usuarios_escala FOREIGN KEY (escala_id)
    REFERENCES escalas (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_usuarios_local_padrao FOREIGN KEY (local_padrao_id)
    REFERENCES locais_trabalho (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Registros de ponto (tabela imutável / append-only)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS registros_ponto (
  id BIGINT NOT NULL AUTO_INCREMENT,
  usuario_id INT NOT NULL,
  data_referencia DATE NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  modalidade VARCHAR(20) NOT NULL,
  local_trabalho_id INT NOT NULL,
  observacao_atendimento VARCHAR(255) NULL,
  registrado_em DATETIME NOT NULL,
  latitude DECIMAL(9,6) NULL,
  longitude DECIMAL(9,6) NULL,
  precisao_metros INT NULL,
  distancia_metros INT NULL,
  dentro_do_raio TINYINT(1) NULL,
  validado_por_ip TINYINT(1) NOT NULL DEFAULT 0,
  ip_origem VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ponto_usuario_dia_tipo (usuario_id, data_referencia, tipo),
  KEY idx_ponto_data_raio (data_referencia, dentro_do_raio),
  KEY idx_ponto_modalidade_data (modalidade, data_referencia),
  CONSTRAINT chk_ponto_tipo CHECK (tipo IN ('entrada', 'saida_almoco', 'volta_almoco', 'saida')),
  CONSTRAINT chk_ponto_modalidade CHECK (modalidade IN ('presencial', 'remoto', 'atendimento')),
  CONSTRAINT chk_ponto_distancia CHECK (distancia_metros IS NULL OR distancia_metros >= 0),
  CONSTRAINT chk_ponto_precisao CHECK (precisao_metros IS NULL OR precisao_metros >= 0),
  CONSTRAINT fk_ponto_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ponto_local FOREIGN KEY (local_trabalho_id)
    REFERENCES locais_trabalho (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Ajustes auditados (nunca sobrescrevem registros_ponto)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ajustes_ponto (
  id BIGINT NOT NULL AUTO_INCREMENT,
  usuario_id INT NOT NULL,
  data_referencia DATE NOT NULL,
  tipo_batida VARCHAR(20) NOT NULL,
  horario_ajustado DATETIME NOT NULL,
  motivo VARCHAR(255) NOT NULL,
  aprovado_por INT NOT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ajustes_lookup (usuario_id, data_referencia, tipo_batida, id),
  CONSTRAINT chk_ajustes_tipo CHECK (tipo_batida IN ('entrada', 'saida_almoco', 'volta_almoco', 'saida')),
  CONSTRAINT fk_ajustes_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ajustes_aprovador FOREIGN KEY (aprovado_por)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Ausências (folgas, férias, atestados e licenças)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ausencias (
  id INT NOT NULL AUTO_INCREMENT,
  usuario_id INT NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  data_inicio DATE NOT NULL,
  data_fim DATE NOT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'pendente',
  observacao VARCHAR(255) NULL,
  aprovado_por INT NULL,
  criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ausencias_usuario_periodo (usuario_id, data_inicio, data_fim),
  KEY idx_ausencias_status_periodo (status, data_inicio, data_fim),
  CONSTRAINT chk_ausencias_tipo CHECK (tipo IN ('folga', 'ferias', 'atestado', 'licenca')),
  CONSTRAINT chk_ausencias_status CHECK (status IN ('pendente', 'aprovada', 'recusada')),
  CONSTRAINT chk_ausencias_periodo CHECK (data_fim >= data_inicio),
  CONSTRAINT fk_ausencias_usuario FOREIGN KEY (usuario_id)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_ausencias_aprovador FOREIGN KEY (aprovado_por)
    REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Feriados (nacionais, estaduais e municipais)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS feriados (
  id INT NOT NULL AUTO_INCREMENT,
  data_feriado DATE NOT NULL,
  descricao VARCHAR(120) NOT NULL,
  abrangencia VARCHAR(20) NOT NULL DEFAULT 'nacional',
  PRIMARY KEY (id),
  UNIQUE KEY uq_feriados_data (data_feriado),
  CONSTRAINT chk_feriados_abrangencia CHECK (abrangencia IN ('nacional', 'estadual', 'municipal'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Triggers de imutabilidade em registros_ponto (append-only no próprio banco)
-- ----------------------------------------------------------------------------
DROP TRIGGER IF EXISTS trg_registros_ponto_no_update;
DROP TRIGGER IF EXISTS trg_registros_ponto_no_delete;

DELIMITER $$

CREATE TRIGGER trg_registros_ponto_no_update
BEFORE UPDATE ON registros_ponto
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'registros_ponto é imutável: utilize ajustes_ponto para correções auditadas.';
END$$

CREATE TRIGGER trg_registros_ponto_no_delete
BEFORE DELETE ON registros_ponto
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'registros_ponto é imutável: não é permitido excluir batidas registradas.';
END$$

DELIMITER ;

-- ----------------------------------------------------------------------------
-- View 1: Jornada diária consolidada (batidas originais + ajuste mais recente)
-- Calcula minutos trabalhados e saldo em relação à escala (ex.: 504 min = 8h24)
-- ----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_jornada_diaria AS
WITH ultimos_ajustes AS (
  SELECT
    a.usuario_id,
    a.data_referencia,
    a.tipo_batida,
    a.horario_ajustado,
    ROW_NUMBER() OVER (
      PARTITION BY a.usuario_id, a.data_referencia, a.tipo_batida
      ORDER BY a.id DESC
    ) AS rn
  FROM ajustes_ponto a
),
chaves_dia AS (
  SELECT usuario_id, data_referencia FROM registros_ponto
  UNION
  SELECT usuario_id, data_referencia FROM ajustes_ponto
),
consolidado AS (
  SELECT
    k.usuario_id,
    u.nome AS usuario_nome,
    e.nome AS escala_nome,
    e.carga_diaria_minutos,
    e.tolerancia_minutos,
    k.data_referencia,
    DATE_FORMAT(k.data_referencia, '%Y-%m') AS competencia_ym,
    COALESCE(
      MAX(CASE WHEN ua.tipo_batida = 'entrada' THEN ua.horario_ajustado END),
      MAX(CASE WHEN rp.tipo = 'entrada' THEN rp.registrado_em END)
    ) AS entrada_efetiva,
    COALESCE(
      MAX(CASE WHEN ua.tipo_batida = 'saida_almoco' THEN ua.horario_ajustado END),
      MAX(CASE WHEN rp.tipo = 'saida_almoco' THEN rp.registrado_em END)
    ) AS saida_almoco_efetiva,
    COALESCE(
      MAX(CASE WHEN ua.tipo_batida = 'volta_almoco' THEN ua.horario_ajustado END),
      MAX(CASE WHEN rp.tipo = 'volta_almoco' THEN rp.registrado_em END)
    ) AS volta_almoco_efetiva,
    COALESCE(
      MAX(CASE WHEN ua.tipo_batida = 'saida' THEN ua.horario_ajustado END),
      MAX(CASE WHEN rp.tipo = 'saida' THEN rp.registrado_em END)
    ) AS saida_efetiva,
    COUNT(DISTINCT rp.id) AS qtd_batidas_originais,
    COUNT(DISTINCT ua.tipo_batida) AS qtd_ajustes,
    MAX(CASE WHEN rp.dentro_do_raio = 0 THEN 1 ELSE 0 END) AS teve_fora_do_raio,
    MAX(CASE WHEN rp.modalidade = 'atendimento' THEN 1 ELSE 0 END) AS teve_atendimento
  FROM chaves_dia k
  INNER JOIN usuarios u ON u.id = k.usuario_id
  INNER JOIN escalas e ON e.id = u.escala_id
  LEFT JOIN registros_ponto rp
    ON rp.usuario_id = k.usuario_id AND rp.data_referencia = k.data_referencia
  LEFT JOIN ultimos_ajustes ua
    ON ua.usuario_id = k.usuario_id
   AND ua.data_referencia = k.data_referencia
   AND ua.rn = 1
  GROUP BY
    k.usuario_id,
    u.nome,
    e.nome,
    e.carga_diaria_minutos,
    e.tolerancia_minutos,
    k.data_referencia
),
calculado AS (
  SELECT
    c.*,
    CASE
      WHEN c.entrada_efetiva IS NOT NULL
       AND c.saida_almoco_efetiva IS NOT NULL
       AND c.volta_almoco_efetiva IS NOT NULL
       AND c.saida_efetiva IS NOT NULL
      THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, c.entrada_efetiva, c.saida_almoco_efetiva))
         + GREATEST(0, TIMESTAMPDIFF(MINUTE, c.volta_almoco_efetiva, c.saida_efetiva))
      WHEN c.entrada_efetiva IS NOT NULL
       AND c.saida_efetiva IS NOT NULL
      THEN GREATEST(0, TIMESTAMPDIFF(MINUTE, c.entrada_efetiva, c.saida_efetiva))
      ELSE 0
    END AS minutos_trabalhados
  FROM consolidado c
)
SELECT
  usuario_id,
  usuario_nome,
  escala_nome,
  data_referencia,
  competencia_ym,
  entrada_efetiva,
  saida_almoco_efetiva,
  volta_almoco_efetiva,
  saida_efetiva,
  qtd_batidas_originais,
  qtd_ajustes,
  carga_diaria_minutos,
  tolerancia_minutos,
  minutos_trabalhados,
  (minutos_trabalhados - carga_diaria_minutos) AS saldo_bruto_minutos,
  CASE
    WHEN ABS(minutos_trabalhados - carga_diaria_minutos) <= tolerancia_minutos THEN 0
    ELSE (minutos_trabalhados - carga_diaria_minutos)
  END AS saldo_considerado_minutos,
  teve_fora_do_raio,
  teve_atendimento
FROM calculado;

-- ----------------------------------------------------------------------------
-- View 2: Resumo mensal por colaborador (pronto para fechamento e WhatsApp)
-- ----------------------------------------------------------------------------
CREATE OR REPLACE VIEW vw_resumo_mensal_ponto AS
SELECT
  usuario_id,
  usuario_nome,
  competencia_ym,
  COUNT(*) AS dias_trabalhados,
  SUM(minutos_trabalhados) AS total_minutos_trabalhados,
  SUM(carga_diaria_minutos) AS total_minutos_previstos,
  SUM(saldo_considerado_minutos) AS saldo_minutos_mes,
  SUM(teve_fora_do_raio) AS dias_fora_do_raio,
  SUM(teve_atendimento) AS dias_atendimento_externo,
  SUM(CASE WHEN qtd_ajustes > 0 THEN 1 ELSE 0 END) AS dias_com_ajuste
FROM vw_jornada_diaria
GROUP BY
  usuario_id,
  usuario_nome,
  competencia_ym;
