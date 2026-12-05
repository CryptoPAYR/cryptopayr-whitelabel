-- CryptoPayr White-Label — database schema (MySQL 5.7+ / MariaDB 10.3+).
-- Applied by install.php. Every statement is idempotent.

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  business_name VARCHAR(120) NOT NULL DEFAULT '',
  website VARCHAR(255) NOT NULL DEFAULT '',
  role VARCHAR(16) NOT NULL DEFAULT 'merchant',
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  email_verified TINYINT(1) NOT NULL DEFAULT 0,
  verify_token VARCHAR(64) NULL,
  reset_token VARCHAR(64) NULL,
  reset_expires DATETIME NULL,
  api_key VARCHAR(80) NOT NULL,
  withdrawal_key VARCHAR(80) NULL,
  webhook_url VARCHAR(500) NOT NULL DEFAULT '',
  success_url VARCHAR(500) NOT NULL DEFAULT '',
  cancel_url VARCHAR(500) NOT NULL DEFAULT '',
  fee_percent DECIMAL(6,3) NULL,
  fee_fixed DECIMAL(10,2) NULL,
  payout_fee_percent DECIMAL(6,3) NULL,
  balance DECIMAL(18,2) NOT NULL DEFAULT 0,
  pending DECIMAL(18,2) NOT NULL DEFAULT 0,
  lifetime_credited DECIMAL(18,2) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  last_login_at DATETIME NULL,
  last_ip VARCHAR(45) NOT NULL DEFAULT '',
  totp_secret VARCHAR(255) NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_backup TEXT NULL,
  test_api_key VARCHAR(80) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_public (public_id),
  UNIQUE KEY uq_users_api (api_key),
  KEY ix_users_wk (withdrawal_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  upstream_tid VARCHAR(64) NOT NULL DEFAULT '',
  order_id VARCHAR(120) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  customer_email VARCHAR(190) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  amount_usd DECIMAL(18,2) NOT NULL DEFAULT 0,
  fee_upstream DECIMAL(18,2) NOT NULL DEFAULT 0,
  fee_platform DECIMAL(18,2) NOT NULL DEFAULT 0,
  net_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'CREATED',
  coin VARCHAR(16) NOT NULL DEFAULT '',
  network VARCHAR(32) NOT NULL DEFAULT '',
  address VARCHAR(190) NOT NULL DEFAULT '',
  crypto_amount DECIMAL(28,8) NOT NULL DEFAULT 0,
  received_crypto DECIMAL(28,8) NOT NULL DEFAULT 0,
  qr_string VARCHAR(255) NOT NULL DEFAULT '',
  metadata VARCHAR(255) NOT NULL DEFAULT '',
  success_url VARCHAR(500) NOT NULL DEFAULT '',
  cancel_url VARCHAR(500) NOT NULL DEFAULT '',
  webhook_url VARCHAR(500) NOT NULL DEFAULT '',
  credited TINYINT(1) NOT NULL DEFAULT 0,
  source VARCHAR(16) NOT NULL DEFAULT 'api',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  expires_at DATETIME NULL,
  completed_at DATETIME NULL,
  last_checked_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_pay_public (public_id),
  KEY ix_pay_user (user_id, created_at),
  KEY ix_pay_upstream (upstream_tid),
  KEY ix_pay_status (status, created_at),
  KEY ix_pay_order (user_id, order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payouts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  upstream_poid VARCHAR(32) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL,
  fee_platform DECIMAL(18,2) NOT NULL DEFAULT 0,
  amount_sent DECIMAL(18,2) NOT NULL DEFAULT 0,
  fee_upstream DECIMAL(18,2) NOT NULL DEFAULT 0,
  network_fee DECIMAL(18,2) NOT NULL DEFAULT 0,
  receive_estimate DECIMAL(18,2) NOT NULL DEFAULT 0,
  currency VARCHAR(16) NOT NULL,
  network VARCHAR(32) NOT NULL,
  address VARCHAR(190) NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'PENDING',
  note VARCHAR(500) NOT NULL DEFAULT '',
  tx_hash VARCHAR(190) NOT NULL DEFAULT '',
  source VARCHAR(16) NOT NULL DEFAULT 'portal',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  last_checked_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_po_public (public_id),
  KEY ix_po_user (user_id, created_at),
  KEY ix_po_status (status),
  KEY ix_po_upstream (upstream_poid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ledger (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(24) NOT NULL,
  ref_type VARCHAR(16) NOT NULL DEFAULT '',
  ref_id INT UNSIGNED NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL,
  balance_after DECIMAL(18,2) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_ledger_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  level VARCHAR(8) NOT NULL DEFAULT 'info',
  event VARCHAR(64) NOT NULL,
  message TEXT NULL,
  user_id INT UNSIGNED NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_logs_created (created_at),
  KEY ix_logs_event (event)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_in (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  upstream_tid VARCHAR(64) NOT NULL DEFAULT '',
  status VARCHAR(24) NOT NULL DEFAULT '',
  sig_valid TINYINT(1) NOT NULL DEFAULT 0,
  outcome VARCHAR(64) NOT NULL DEFAULT '',
  payload MEDIUMTEXT NULL,
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_whin_tid (upstream_tid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS webhook_out (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  payment_id INT UNSIGNED NULL,
  payout_id INT UNSIGNED NULL,
  event VARCHAR(32) NOT NULL,
  url VARCHAR(500) NOT NULL,
  payload MEDIUMTEXT NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  last_status INT NOT NULL DEFAULT 0,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  last_response TEXT NULL,
  next_attempt_at DATETIME NULL,
  delivered_at DATETIME NULL,
  is_test TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  KEY ix_whout_next (delivered_at, next_attempt_at),
  KEY ix_whout_payment (payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS idempotency_keys (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  idem_key VARCHAR(128) NOT NULL,
  scope VARCHAR(24) NOT NULL DEFAULT 'payment',
  response MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_idem (user_id, scope, idem_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  bucket VARCHAR(160) NOT NULL PRIMARY KEY,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  reset_at INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 1.2: test mode, payment links, invoices, subscriptions ──────────────────

-- Test-mode payments (wl_test_ key). Never touch upstream, balances or stats.
CREATE TABLE IF NOT EXISTS test_payments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  order_id VARCHAR(120) NOT NULL DEFAULT '',
  description VARCHAR(255) NOT NULL DEFAULT '',
  customer_email VARCHAR(190) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  status VARCHAR(16) NOT NULL DEFAULT 'CREATED',
  metadata VARCHAR(255) NOT NULL DEFAULT '',
  success_url VARCHAR(500) NOT NULL DEFAULT '',
  cancel_url VARCHAR(500) NOT NULL DEFAULT '',
  webhook_url VARCHAR(500) NOT NULL DEFAULT '',
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_tpay_public (public_id),
  KEY ix_tpay_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reusable payment links (kind=link) and donation pages (kind=donation).
CREATE TABLE IF NOT EXISTS payment_links (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'link',
  slug VARCHAR(64) NOT NULL,
  title VARCHAR(120) NOT NULL,
  description VARCHAR(1000) NOT NULL DEFAULT '',
  amount DECIMAL(18,2) NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  min_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  suggested VARCHAR(120) NOT NULL DEFAULT '',
  success_url VARCHAR(500) NOT NULL DEFAULT '',
  collect_email TINYINT(1) NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  uses INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_link_slug (slug),
  UNIQUE KEY uq_link_public (public_id),
  KEY ix_link_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  number VARCHAR(40) NOT NULL,
  token VARCHAR(64) NOT NULL,
  customer_name VARCHAR(120) NOT NULL DEFAULT '',
  customer_email VARCHAR(190) NOT NULL DEFAULT '',
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  total DECIMAL(18,2) NOT NULL DEFAULT 0,
  notes VARCHAR(2000) NOT NULL DEFAULT '',
  due_date DATE NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  payment_id INT UNSIGNED NULL,
  subscription_id INT UNSIGNED NULL,
  sent_at DATETIME NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_inv_public (public_id),
  UNIQUE KEY uq_inv_token (token),
  KEY ix_inv_user (user_id, created_at),
  KEY ix_inv_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(12,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(18,2) NOT NULL DEFAULT 0,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  KEY ix_item_inv (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'USD',
  interval_unit VARCHAR(8) NOT NULL DEFAULT 'month',
  interval_count INT UNSIGNED NOT NULL DEFAULT 1,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_plan_public (public_id),
  KEY ix_plan_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(32) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  customer_name VARCHAR(120) NOT NULL DEFAULT '',
  customer_email VARCHAR(190) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'active',
  next_billing_at DATETIME NOT NULL,
  anchor_day TINYINT UNSIGNED NULL,
  last_invoice_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  cancelled_at DATETIME NULL,
  UNIQUE KEY uq_sub_public (public_id),
  KEY ix_sub_user (user_id),
  KEY ix_sub_due (status, next_billing_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
