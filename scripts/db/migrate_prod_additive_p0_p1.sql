-- =============================================================================
-- Migrations additives PROD (P0 + P1) — compatible MySQL 8.0
-- =============================================================================
-- Usage :
--   mysql -u <user> -p rakieta < scripts/db/migrate_prod_additive_p0_p1.sql
--   # ou via scripts/deploy_prod.sh
--
-- Règles :
--   - CREATE TABLE IF NOT EXISTS (natif MySQL)
--   - ADD COLUMN / CREATE INDEX via information_schema + PREPARE (idempotent)
--   - Pas de DELETE / DROP / seed
-- =============================================================================

SET @db := DATABASE();

-- -----------------------------------------------------------------------------
-- Helper-style ADD COLUMN (répété par colonne)
-- -----------------------------------------------------------------------------

-- P0.1 programme.idsousgare_prog
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme' AND COLUMN_NAME = 'idsousgare_prog'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE programme ADD COLUMN idsousgare_prog INT NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme' AND INDEX_NAME = 'idx_programme_idsousgare_prog'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_programme_idsousgare_prog ON programme (idsousgare_prog)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS programme_sousgare (
  code_progr VARCHAR(80) NOT NULL,
  idsousgare INT NOT NULL,
  PRIMARY KEY (code_progr, idsousgare),
  KEY idx_psg_sg (idsousgare)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Sous-gares autorisees sur un depart; aucune ligne = legacy idsousgare_prog';

-- -----------------------------------------------------------------------------
-- P0.2 Correspondances
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS programme_correspondance (
  id_lien INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr_principal VARCHAR(128) NOT NULL,
  code_progr_suite VARCHAR(128) NOT NULL,
  code_progr_derive VARCHAR(128) DEFAULT NULL,
  ekey VARCHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_lien),
  UNIQUE KEY uq_principal_suite (code_progr_principal, code_progr_suite),
  UNIQUE KEY uq_principal (code_progr_principal),
  KEY idx_suite (code_progr_suite),
  KEY idx_derive (code_progr_derive)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------------------------------------
-- P0.3 Reconduction / sortie
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS programme_sortie (
  id_sortie INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr_source VARCHAR(128) NOT NULL,
  ekey VARCHAR(64) NOT NULL DEFAULT '',
  gareidentif VARCHAR(64) NOT NULL DEFAULT '',
  gadest_lg VARCHAR(64) DEFAULT NULL,
  ligne_id VARCHAR(128) DEFAULT NULL,
  date_progr DATE DEFAULT NULL,
  categori VARCHAR(64) DEFAULT NULL,
  intervalle1 INT NOT NULL DEFAULT 0,
  intervalle2 INT NOT NULL DEFAULT 0,
  declared_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  declared_by VARCHAR(128) DEFAULT NULL,
  source_ferme TINYINT(1) NOT NULL DEFAULT 0,
  ferme_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id_sortie),
  UNIQUE KEY uq_source (code_progr_source),
  KEY idx_gadest (gadest_lg),
  KEY idx_ekey_gare (ekey, gareidentif),
  KEY idx_date (date_progr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_reconduction (
  id_reconduction INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr_source VARCHAR(128) NOT NULL,
  code_progr_cible VARCHAR(128) NOT NULL,
  gare_cible VARCHAR(64) NOT NULL DEFAULT '',
  ekey VARCHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  created_by VARCHAR(128) DEFAULT NULL,
  PRIMARY KEY (id_reconduction),
  UNIQUE KEY uq_cible (code_progr_cible),
  KEY idx_source (code_progr_source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_reconduction_siege (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr_source VARCHAR(128) NOT NULL,
  code_progr_cible VARCHAR(128) NOT NULL,
  siege_num INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_source_siege (code_progr_source, siege_num),
  KEY idx_cible (code_progr_cible)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_sortie_siege (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr_source VARCHAR(128) NOT NULL,
  siege_num INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sortie_siege (code_progr_source, siege_num),
  KEY idx_sortie_source (code_progr_source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_sortie_alerte (
  id_alerte INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey VARCHAR(64) NOT NULL DEFAULT '',
  type_alerte VARCHAR(32) NOT NULL DEFAULT '',
  gareidentif VARCHAR(64) NOT NULL DEFAULT '',
  code_progr_source VARCHAR(128) NOT NULL DEFAULT '',
  code_progr_cible VARCHAR(128) DEFAULT NULL,
  gare_emetteur VARCHAR(64) DEFAULT NULL,
  gare_cible VARCHAR(64) DEFAULT NULL,
  message VARCHAR(512) NOT NULL DEFAULT '',
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  created_by VARCHAR(128) DEFAULT NULL,
  lu_at TIMESTAMP NULL DEFAULT NULL,
  lu_by VARCHAR(128) DEFAULT NULL,
  PRIMARY KEY (id_alerte),
  KEY idx_alerte_gare_lu (ekey, gareidentif, lu_at),
  KEY idx_alerte_source (code_progr_source)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cycle de vie complément (ouverte / traitée / annulée / non_traitee)
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme_sortie' AND COLUMN_NAME = 'statut'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE programme_sortie ADD COLUMN statut VARCHAR(20) NOT NULL DEFAULT ''ouverte'' AFTER source_ferme',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme_sortie' AND COLUMN_NAME = 'closed_at'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE programme_sortie ADD COLUMN closed_at TIMESTAMP NULL DEFAULT NULL AFTER statut',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme_sortie' AND COLUMN_NAME = 'closed_by'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE programme_sortie ADD COLUMN closed_by VARCHAR(128) DEFAULT NULL AFTER closed_at',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'programme_sortie' AND COLUMN_NAME = 'closed_reason'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE programme_sortie ADD COLUMN closed_reason VARCHAR(32) DEFAULT NULL AFTER closed_by',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- P1.1 OD final passager
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND COLUMN_NAME = 'itinecode_vendu'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE passager ADD COLUMN itinecode_vendu VARCHAR(128) NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND COLUMN_NAME = 'lignetineraire_vendu'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE passager ADD COLUMN lignetineraire_vendu VARCHAR(255) NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- P1.2 Vente escale
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND COLUMN_NAME = 'id_escale_vente'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE passager ADD COLUMN id_escale_vente INT UNSIGNED NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS itineraire_escales (
  id_escale INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_lignes VARCHAR(64) NOT NULL COMMENT 'Itineraire / ligne parent',
  code_gadest VARCHAR(32) NOT NULL COMMENT 'Gare destination de l escale',
  nom_escale VARCHAR(128) NOT NULL DEFAULT '',
  prix_escale DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  ordre_escale TINYINT UNSIGNED NOT NULL DEFAULT 1,
  actif_escale TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_escale),
  UNIQUE KEY uq_parent_dest (id_lignes, code_gadest),
  KEY idx_parent (id_lignes, actif_escale, ordre_escale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------------------------------------
-- P1.3 Étapes déclaratives (coquille vide)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS itineraire_etapes (
  id_etape INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_lignes VARCHAR(64) NOT NULL,
  ident_ligne_etape VARCHAR(64) NOT NULL,
  ordre_etape TINYINT UNSIGNED NOT NULL DEFAULT 1,
  actif_etape TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_etape),
  KEY idx_parent_ordre (id_lignes, ordre_etape)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------------------------------------
-- P1.4 Lignes : activer / désactiver (masque vente / confirm / réserve / reprog)
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'lignes' AND COLUMN_NAME = 'actif_lg'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE lignes ADD COLUMN actif_lg TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1=visible guichet, 0=masquee''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'lignes' AND INDEX_NAME = 'idx_lignes_actif_lg'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_lignes_actif_lg ON lignes (actif_lg)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- P1.5 Gares d'arrivée : activer / désactiver (masque vente / confirm / réserve)
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'gare_dest' AND COLUMN_NAME = 'actif_ga'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE gare_dest ADD COLUMN actif_ga TINYINT(1) NOT NULL DEFAULT 1 COMMENT ''1=visible guichet, 0=masquee''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'gare_dest' AND INDEX_NAME = 'idx_gare_dest_actif_ga'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_gare_dest_actif_ga ON gare_dest (actif_ga)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- P1.6 Sièges bloqués à l'édition programme (décochés = hors vente)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS programme_siege_bloque (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code_progr VARCHAR(128) NOT NULL,
  siege_num INT NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_prog_siege (code_progr, siege_num),
  KEY idx_code_progr (code_progr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------------------------------------
-- P1.7 Lieu de vente (sous-gare guichet) — distinct du départ segment
-- Arrêt compte multi-SG : filtrer sur idsousgare_vente (toutes jambes corr.).
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND COLUMN_NAME = 'idsousgare_vente'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE passager ADD COLUMN idsousgare_vente INT NULL DEFAULT NULL COMMENT ''Sous-gare du guichet vendeur (POST sousgareconnect)''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND INDEX_NAME = 'idx_passager_idsousgare_vente'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_passager_idsousgare_vente ON passager (idsousgare_vente, statutvente, idcptuser)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'non_passager' AND COLUMN_NAME = 'idsousgare_vente'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE non_passager ADD COLUMN idsousgare_vente INT NULL DEFAULT NULL COMMENT ''Sous-gare du guichet vendeur''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'non_passager' AND INDEX_NAME = 'idx_non_passager_idsousgare_vente'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_non_passager_idsousgare_vente ON non_passager (idsousgare_vente, statvente, cptus)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- P1.8 Rattrapage arrêt compte (tickets oubliés multi-SG / corr.)
-- Restent ouverts pour le prochain arrêt ; section distincte au rapport.
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND COLUMN_NAME = 'flag_rattrapage_arret'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE passager ADD COLUMN flag_rattrapage_arret TINYINT(1) NOT NULL DEFAULT 0 COMMENT ''1=a reporter au prochain arret / section rapport''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'passager' AND INDEX_NAME = 'idx_passager_flag_rattrapage'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_passager_flag_rattrapage ON passager (flag_rattrapage_arret, statutvente, idcptuser)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;


-- -----------------------------------------------------------------------------
-- P1.9 Escale TPE : prix_escale_origine + prix_escale_tpe + liaisons escale→escale
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'itineraire_escales' AND COLUMN_NAME = 'prix_escale_origine'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE itineraire_escales ADD COLUMN prix_escale_origine DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''Segment escale vers origine du parent'' AFTER prix_escale',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'itineraire_escales' AND COLUMN_NAME = 'prix_escale_tpe'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE itineraire_escales ADD COLUMN prix_escale_tpe DECIMAL(12,2) NULL DEFAULT NULL COMMENT ''TPE exclusif: escale vers destination parent (venteescale)'' AFTER prix_escale_origine',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS itineraire_escales_tpe_liaisons (
  id_liaison INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_lignes VARCHAR(64) NOT NULL,
  id_escale_depart INT UNSIGNED NOT NULL,
  id_escale_arrivee INT UNSIGNED NOT NULL,
  prix_liaison DECIMAL(12,2) NOT NULL DEFAULT 0,
  actif_liaison TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id_liaison),
  UNIQUE KEY uq_tpe_liaison (id_lignes, id_escale_depart, id_escale_arrivee),
  KEY idx_tpe_liaison_depart (id_escale_depart),
  KEY idx_tpe_liaison_arrivee (id_escale_arrivee)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
  COMMENT='Prix escale→escale exclusifs profil vente escale (TPE)';

-- -----------------------------------------------------------------------------
-- P1.10 Rôle 17 : affectation ligne + escale de vente
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'attributions_role' AND COLUMN_NAME = 'vente_escale_id_lignes'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE attributions_role ADD COLUMN vente_escale_id_lignes VARCHAR(64) NULL DEFAULT NULL COMMENT ''Rôle 17: ligne affectée pour vente escale''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'attributions_role' AND COLUMN_NAME = 'vente_escale_value'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE attributions_role ADD COLUMN vente_escale_value VARCHAR(160) NULL DEFAULT NULL COMMENT ''Rôle 17: valeur départ (escale~id / origin~…)''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'attributions_role' AND COLUMN_NAME = 'vente_escale_label'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE attributions_role ADD COLUMN vente_escale_label VARCHAR(255) NULL DEFAULT NULL COMMENT ''Rôle 17: libellé escale de départ''',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'attributions_role' AND INDEX_NAME = 'idx_ar_vente_escale_value'
);
SET @sql := IF(@exists = 0,
  'CREATE INDEX idx_ar_vente_escale_value ON attributions_role (vente_escale_value)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- Identifiant du chef qui valide, sans remplacer l'auteur
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'recette' AND COLUMN_NAME = 'operavalidchef'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE recette ADD COLUMN operavalidchef INT(11) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'depense' AND COLUMN_NAME = 'opevalidchef'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE depense ADD COLUMN opevalidchef INT(11) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'depot' AND COLUMN_NAME = 'opvalidchef'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE depot ADD COLUMN opvalidchef INT(11) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- Sous-caisse d'escale : enfant de la caisse d'affiliation, même code gare
-- -----------------------------------------------------------------------------
SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'caisse' AND COLUMN_NAME = 'parent_caiss'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE caisse ADD COLUMN parent_caiss INT(10) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'caisse' AND COLUMN_NAME = 'escale_cle'
);
SET @sql := IF(@exists = 0,
  'ALTER TABLE caisse ADD COLUMN escale_cle VARCHAR(160) NULL DEFAULT NULL',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @exists := (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = @db AND TABLE_NAME = 'caisse' AND INDEX_NAME = 'idx_caisse_parent_escale'
);
SET @sql := IF(@exists = 0,
  'CREATE UNIQUE INDEX idx_caisse_parent_escale ON caisse (parent_caiss, escale_cle)',
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- >>> CONVOYEUR LOT 1 (début)
-- -----------------------------------------------------------------------------
-- Profil convoyeur (22) : vente mobile hors ligne, arrêt, validation chef guichet.
-- Le profil 22 lui-même est inséré par l'application (pas de DML ici).
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS convoyeur_identifiants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  cpuser_id INT NOT NULL,
  ekey INT NOT NULL,
  telephone VARCHAR(20) NOT NULL,
  mdp_a_changer TINYINT(1) NOT NULL DEFAULT 1,
  echecs INT NOT NULL DEFAULT 0,
  bloque_jusqua DATETIME NULL DEFAULT NULL,
  reinitialise_par INT NULL DEFAULT NULL,
  reinitialise_le DATETIME NULL DEFAULT NULL,
  derniere_connexion DATETIME NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_convid_cpuser (cpuser_id),
  UNIQUE KEY uq_convid_tel (telephone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mobile_terminaux (
  id_terminal INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  code_terminal VARCHAR(8) NOT NULL,
  device_id VARCHAR(80) NOT NULL,
  libelle VARCHAR(100) NULL DEFAULT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 0,
  derniere_synchro DATETIME NULL DEFAULT NULL,
  dernier_numero VARCHAR(32) NULL DEFAULT NULL,
  dernier_cpuser INT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id_terminal),
  UNIQUE KEY uq_mterm_code (code_terminal),
  UNIQUE KEY uq_mterm_device (ekey, device_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mobile_jetons (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expire_le DATETIME NOT NULL,
  revoque TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mjet_hash (token_hash),
  KEY idx_mjet_user (cpuser_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_lignes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  cpuser_id INT NOT NULL,
  id_ligne VARCHAR(30) NOT NULL,
  validation ENUM('depart','arrivee','les_deux') NOT NULL DEFAULT 'depart',
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_convlg (cpuser_id, id_ligne)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_chargement (
  id_chargement INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  code_progr VARCHAR(128) NOT NULL,
  id_ligne VARCHAR(30) NOT NULL,
  gare_depart VARCHAR(50) NOT NULL,
  id_compagnie INT NULL DEFAULT NULL,
  date_depart DATE NOT NULL,
  paquet_json MEDIUMTEXT NULL,
  places_restantes INT NULL DEFAULT NULL,
  plafond_tickets INT NOT NULL,
  plafond_heures INT NOT NULL,
  charge_le DATETIME NOT NULL,
  statut ENUM('ouvert','arrete') NOT NULL DEFAULT 'ouvert',
  PRIMARY KEY (id_chargement),
  KEY idx_convch_user (cpuser_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_tickets (
  id_ticket BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  numero_ticket VARCHAR(32) NOT NULL,
  uuid_mobile CHAR(36) NOT NULL,
  ekey INT NOT NULL,
  id_compagnie INT NULL DEFAULT NULL,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  id_chargement INT UNSIGNED NOT NULL,
  code_progr VARCHAR(128) NOT NULL,
  id_lgeheur INT NULL DEFAULT NULL,
  gare_depart VARCHAR(50) NOT NULL,
  type_destination ENUM('escale','terminus') NOT NULL,
  id_destination VARCHAR(64) NOT NULL,
  libelle_destination VARCHAR(160) NOT NULL,
  nom_client VARCHAR(60) NOT NULL DEFAULT 'PARTICULIER',
  prix DECIMAL(12,2) NOT NULL,
  typetarif INT NULL DEFAULT NULL,
  date_depart DATE NOT NULL,
  vendu_le DATETIME NOT NULL,
  synchronise_le DATETIME NOT NULL,
  reimpressions INT NOT NULL DEFAULT 0,
  statut ENUM('vendu','annule') NOT NULL DEFAULT 'vendu',
  annule_par INT NULL DEFAULT NULL,
  annule_le DATETIME NULL DEFAULT NULL,
  motif_annulation VARCHAR(255) NULL DEFAULT NULL,
  id_arret INT UNSIGNED NULL DEFAULT NULL,
  PRIMARY KEY (id_ticket),
  UNIQUE KEY uq_convtk_numero (numero_ticket),
  UNIQUE KEY uq_convtk_uuid (uuid_mobile),
  KEY idx_convtk_user_arret (cpuser_id, id_arret),
  KEY idx_convtk_chargement (id_chargement),
  KEY idx_convtk_date (ekey, date_depart)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_arrets (
  id_arret INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  id_compagnie INT NULL DEFAULT NULL,
  id_ligne VARCHAR(30) NOT NULL,
  gares_autorisees VARCHAR(255) NOT NULL,
  cpuser_id INT NOT NULL,
  roleattribut INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  id_chargement INT UNSIGNED NOT NULL,
  code_progr VARCHAR(128) NOT NULL,
  nb_tickets INT NOT NULL DEFAULT 0,
  montant_du DECIMAL(12,2) NOT NULL DEFAULT 0,
  montant_remis DECIMAL(12,2) NOT NULL DEFAULT 0,
  reste_du DECIMAL(12,2) NOT NULL DEFAULT 0,
  surplus DECIMAL(12,2) NOT NULL DEFAULT 0,
  arrete_le DATETIME NOT NULL,
  statut ENUM('en_attente','manquant','solde','cloture','rejete') NOT NULL DEFAULT 'en_attente',
  rejete_par INT NULL DEFAULT NULL,
  rejete_le DATETIME NULL DEFAULT NULL,
  motif_rejet VARCHAR(255) NULL DEFAULT NULL,
  montant_cloture DECIMAL(12,2) NULL DEFAULT NULL,
  cloture_par INT NULL DEFAULT NULL,
  cloture_le DATETIME NULL DEFAULT NULL,
  motif_cloture VARCHAR(255) NULL DEFAULT NULL,
  solde_le DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id_arret),
  KEY idx_convar_statut (ekey, statut),
  KEY idx_convar_user (cpuser_id, statut)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_arret_remises (
  id_remise INT UNSIGNED NOT NULL AUTO_INCREMENT,
  id_arret INT UNSIGNED NOT NULL,
  montant DECIMAL(12,2) NOT NULL,
  type ENUM('initiale','solde_manquant') NOT NULL,
  manquant_coche TINYINT(1) NOT NULL DEFAULT 0,
  gare VARCHAR(50) NOT NULL,
  sousgare INT NULL DEFAULT NULL,
  chef_roleattribut INT NOT NULL,
  remis_le DATETIME NOT NULL,
  id_recette INT NULL DEFAULT NULL,
  PRIMARY KEY (id_remise),
  KEY idx_convrem_arret (id_arret)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mobile_sync_journal (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  recu_le DATETIME NOT NULL,
  nb_recus INT NOT NULL DEFAULT 0,
  nb_acceptes INT NOT NULL DEFAULT 0,
  nb_doublons INT NOT NULL DEFAULT 0,
  nb_rejetes INT NOT NULL DEFAULT 0,
  details TEXT NULL,
  PRIMARY KEY (id),
  KEY idx_msync_user (cpuser_id, recu_le)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_journal (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  action VARCHAR(40) NOT NULL,
  cpuser_cible INT NULL DEFAULT NULL,
  objet VARCHAR(40) NULL DEFAULT NULL,
  objet_id VARCHAR(64) NULL DEFAULT NULL,
  montant DECIMAL(12,2) NULL DEFAULT NULL,
  motif VARCHAR(255) NULL DEFAULT NULL,
  details TEXT NULL,
  auteur_cpuser INT NULL DEFAULT NULL,
  auteur_ra INT NULL DEFAULT NULL,
  ip VARCHAR(45) NULL DEFAULT NULL,
  cree_le DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_convj_ekey (ekey, cree_le),
  KEY idx_convj_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_parametres (
  ekey INT NOT NULL,
  plafond_tickets INT NOT NULL DEFAULT 300,
  plafond_heures INT NOT NULL DEFAULT 24,
  alerte_arret_heures INT NOT NULL DEFAULT 24,
  updated_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (ekey)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS convoyeur_cloture_autorises (
  ekey INT NOT NULL,
  cpuser_id INT NOT NULL,
  ajoute_par INT NULL DEFAULT NULL,
  ajoute_le DATETIME NOT NULL,
  PRIMARY KEY (ekey, cpuser_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- <<< CONVOYEUR LOT 1 (fin)

-- >>> BAGAGE MOBILE (début)
-- Terminaux et jetons de l'application Android agent bagage. DDL seul.
CREATE TABLE IF NOT EXISTS bagage_terminaux (
  id_terminal INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ekey INT NOT NULL,
  device_id VARCHAR(80) NOT NULL,
  code_terminal VARCHAR(12) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  dernier_cpuser INT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id_terminal),
  UNIQUE KEY uq_bagterm_device (ekey, device_id),
  UNIQUE KEY uq_bagterm_code (code_terminal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bagage_jetons (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  cpuser_id INT NOT NULL,
  id_terminal INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expire_le DATETIME NOT NULL,
  revoque TINYINT(1) NOT NULL DEFAULT 0,
  idgare VARCHAR(50) NULL DEFAULT NULL,
  idsousgare INT NULL DEFAULT NULL,
  roleattribut INT NULL DEFAULT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bagjet_hash (token_hash),
  KEY idx_bagjet_user (cpuser_id),
  KEY idx_bagjet_terminal (id_terminal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- <<< BAGAGE MOBILE (fin)
