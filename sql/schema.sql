-- ============================================================
--  PORTAL CLIENT  ·  Esquema de base de dades
--  MariaDB 10.11+ / MySQL 8+
--
--  A la instal·lació original, usuaris, projectes i fitxatges són
--  taules de l'aplicació de gestió interna; el portal només en llegeix
--  les columnes que hi ha aquí. Si integres el portal amb una altra
--  aplicació, n'hi ha prou que aquestes columnes existeixin.
-- ============================================================

SET NAMES utf8mb4;

-- ------------------------------------------------------------
--  USUARIS  (equip)
--  Poden entrar a admin.html i editar qualsevol portal.
--  Els actius amb rol admin/tecnic són els "responsables" dels temes.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuaris (
  id             VARCHAR(32)  NOT NULL,
  nom            VARCHAR(120) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  rol            ENUM('admin','tecnic') NOT NULL DEFAULT 'tecnic',
  color          VARCHAR(16)  DEFAULT '#3b82f6',   -- color del xip de responsable
  actiu          TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  CLIENTS
--  Cada client entra al seu portal amb id + contrasenya.
--  tasques:     temes de l'acta viva (JSON, el gestiona l'API)
--  enllacos:    botons de recursos [{id, nom, url, tipus, ordre}]
--  logos:       logos propis del client al peu [{url, alt}]
--  hores_bossa: configuració de la bossa d'hores
--               {actiu, projectes:[ids], hores_mensuals, saldo_inicial, reset_data}
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS clients (
  id             VARCHAR(48)  NOT NULL,
  nom            VARCHAR(200) NOT NULL,
  municipi       VARCHAR(120) DEFAULT NULL,
  tasques        LONGTEXT     DEFAULT NULL CHECK (JSON_VALID(tasques)),
  enllacos       LONGTEXT     DEFAULT NULL CHECK (JSON_VALID(enllacos)),
  logos          LONGTEXT     DEFAULT NULL CHECK (JSON_VALID(logos)),
  hores_bossa    LONGTEXT     DEFAULT NULL CHECK (JSON_VALID(hores_bossa)),
  password_hash  VARCHAR(255) NOT NULL DEFAULT '',
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  PROJECTES  (només per a la bossa d'hores)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projectes (
  id         VARCHAR(64)  NOT NULL,
  nom        VARCHAR(255) NOT NULL,
  estat      ENUM('pendent','actiu','acabat') NOT NULL DEFAULT 'pendent',
  client_id  VARCHAR(48)  DEFAULT NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_proj_client FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  FITXATGES  (hores imputades; la bossa d'hores les suma)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS fitxatges (
  id               INT          NOT NULL AUTO_INCREMENT,
  usuari_id        VARCHAR(32)  NOT NULL,
  projecte_id      VARCHAR(64)  DEFAULT NULL,
  data             DATE         NOT NULL,
  h_productives    DECIMAL(4,2) DEFAULT 0.00,
  h_reproductives  DECIMAL(4,2) DEFAULT 0.00,
  comentari        VARCHAR(500) DEFAULT NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_fitx_usuari   FOREIGN KEY (usuari_id)   REFERENCES usuaris(id)   ON DELETE CASCADE,
  CONSTRAINT fk_fitx_projecte FOREIGN KEY (projecte_id) REFERENCES projectes(id) ON DELETE SET NULL,
  INDEX idx_fitx_data     (data),
  INDEX idx_fitx_projecte (projecte_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
--  SESSIONS  (api/session.php)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS sessions (
  id          VARCHAR(128)     NOT NULL,
  data        MEDIUMTEXT       NOT NULL,
  updated_at  INT(10) UNSIGNED NOT NULL,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- ------------------------------------------------------------
--  LOGIN_INTENTS  (api/login_limit.php)
--  Intents fallits de login, per limitar atacs de força bruta.
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_intents (
  id      INT              NOT NULL AUTO_INCREMENT,
  ambit   ENUM('portal','admin') NOT NULL,
  usuari  VARCHAR(64)      NOT NULL,
  ip      VARCHAR(45)      NOT NULL,
  ts      INT(10) UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  INDEX idx_li_usuari (ambit, usuari, ts),
  INDEX idx_li_ip     (ip, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
