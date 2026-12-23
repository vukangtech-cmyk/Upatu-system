-- Upatu schema (MariaDB). Pesa zote ni TZS nambari kamili.
-- HAKUNA namba za kadi hapa: tunahifadhi token ya mtoa huduma wa malipo tu.

CREATE TABLE members (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  full_name     VARCHAR(120) NOT NULL,
  phone         VARCHAR(20)  NOT NULL UNIQUE,   -- +2557XXXXXXXX
  email         VARCHAR(160) NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Njia ya malipo iliyounganishwa kupitia mtoa huduma (token pekee)
CREATE TABLE payment_methods (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id      INT UNSIGNED NOT NULL,
  provider       VARCHAR(40)  NOT NULL,         -- mf. selcom, azampay
  provider_token VARCHAR(255) NULL,             -- kwa kadi: token ya mtoa huduma (si namba ya kadi)
  msisdn         VARCHAR(20)  NULL,             -- kwa mobile money: 2557XXXXXXXX
  operator       VARCHAR(20)  NULL,             -- Mpesa | Tigo | Airtel | Halopesa | Azampesa
  kind           ENUM('card','mobile_money','bank') NOT NULL,
  label          VARCHAR(60)  NULL,             -- mf. "Visa **** 4417"
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE cycles (
  id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name                VARCHAR(120) NOT NULL,
  contribution_amount INT UNSIGNED NOT NULL DEFAULT 300000,
  start_date          DATE NOT NULL,
  shuffle_seed        BIGINT NOT NULL,          -- seed ya kura, kwa uthibitisho
  status              ENUM('draft','active','completed','cancelled') NOT NULL DEFAULT 'draft',
  created_at          TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE cycle_members (
  cycle_id  INT UNSIGNED NOT NULL,
  member_id INT UNSIGNED NOT NULL,
  mandate_accepted_at DATETIME NULL,            -- idhini ya makato ya kiotomatiki
  PRIMARY KEY (cycle_id, member_id),
  FOREIGN KEY (cycle_id) REFERENCES cycles(id),
  FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

-- Kila mwezi ni slot moja: nani anapokea na lini
CREATE TABLE slots (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cycle_id          INT UNSIGNED NOT NULL,
  slot_no           TINYINT UNSIGNED NOT NULL,
  due_date          DATE NOT NULL,
  recipient_id      INT UNSIGNED NOT NULL,
  status            ENUM('pending','collecting','collected','paid_out','failed') NOT NULL DEFAULT 'pending',
  UNIQUE (cycle_id, slot_no),
  FOREIGN KEY (cycle_id) REFERENCES cycles(id),
  FOREIGN KEY (recipient_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE contributions (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slot_id      INT UNSIGNED NOT NULL,
  member_id    INT UNSIGNED NOT NULL,
  amount       INT UNSIGNED NOT NULL,
  status       ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending',
  provider_ref VARCHAR(120) NULL,
  external_id  VARCHAR(128) NULL UNIQUE,        -- id yetu ya idempotency kwa AzamPay
  attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE (slot_id, member_id),                  -- hakuna makato mara mbili
  FOREIGN KEY (slot_id) REFERENCES slots(id),
  FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE payouts (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slot_id      INT UNSIGNED NOT NULL UNIQUE,
  member_id    INT UNSIGNED NOT NULL,
  amount       INT UNSIGNED NOT NULL,
  status       ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending',
  provider_ref VARCHAR(120) NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (slot_id) REFERENCES slots(id),
  FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  member_id  INT UNSIGNED NOT NULL,
  channel    ENUM('sms','whatsapp','email') NOT NULL,
  body       TEXT NOT NULL,
  status     ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (member_id) REFERENCES members(id)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor      VARCHAR(60) NOT NULL,
  action     VARCHAR(80) NOT NULL,
  details    JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
