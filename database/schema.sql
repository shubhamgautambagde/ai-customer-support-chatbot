-- AI Customer Support Chatbot — MySQL 8 / InnoDB / utf8mb4 (production schema)
-- App also auto-creates these tables on first run (init_db); use this file for controlled installs.
CREATE TABLE IF NOT EXISTS plans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) UNIQUE NOT NULL, name VARCHAR(80) NOT NULL,
  price_monthly DECIMAL(10,2) NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'INR',
  message_quota INT NOT NULL DEFAULT 500, seat_quota INT NOT NULL DEFAULT 2, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL, is_admin TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workspaces (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(160) NOT NULL, owner_id BIGINT UNSIGNED NOT NULL,
  plan_id BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL,
  INDEX idx_ws_owner (owner_id), CONSTRAINT fk_ws_plan FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS workspace_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED NOT NULL, user_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'agent', created_at DATETIME NOT NULL,
  UNIQUE KEY uq_member (workspace_id,user_id),
  CONSTRAINT fk_m_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
  CONSTRAINT fk_m_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bot_configs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED UNIQUE NOT NULL,
  bot_name VARCHAR(80) NOT NULL DEFAULT 'Support Assistant', welcome_message TEXT NOT NULL, fallback_message TEXT NOT NULL,
  brand_color VARCHAR(9) NOT NULL DEFAULT '#2563eb', confidence_threshold DECIMAL(4,3) NOT NULL DEFAULT 0.250,
  allowed_domains TEXT NULL, widget_token VARCHAR(64) UNIQUE NOT NULL,
  llm_enabled TINYINT NOT NULL DEFAULT 0, llm_endpoint VARCHAR(255) NULL, llm_model VARCHAR(120) NULL,
  llm_api_key_enc TEXT NULL, updated_at DATETIME NOT NULL,
  CONSTRAINT fk_bot_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS knowledge_sources (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED NOT NULL, title VARCHAR(200) NOT NULL,
  source_type VARCHAR(20) NOT NULL DEFAULT 'faq', status VARCHAR(20) NOT NULL DEFAULT 'draft',
  created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  INDEX idx_ks_ws_status (workspace_id,status),
  CONSTRAINT fk_ks_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS knowledge_chunks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_id BIGINT UNSIGNED NOT NULL, workspace_id BIGINT UNSIGNED NOT NULL,
  question TEXT NULL, content TEXT NOT NULL, created_at DATETIME NOT NULL,
  INDEX idx_kc_ws (workspace_id), FULLTEXT INDEX ft_kc (question,content),
  CONSTRAINT fk_kc_src FOREIGN KEY (source_id) REFERENCES knowledge_sources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED NOT NULL, visitor_id VARCHAR(64) NOT NULL,
  visitor_name VARCHAR(120) NULL, visitor_email VARCHAR(190) NULL, status VARCHAR(20) NOT NULL DEFAULT 'open',
  channel VARCHAR(20) NOT NULL DEFAULT 'widget', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  INDEX idx_conv_ws_status (workspace_id,status), INDEX idx_conv_visitor (workspace_id,visitor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, conversation_id BIGINT UNSIGNED NOT NULL, workspace_id BIGINT UNSIGNED NOT NULL,
  sender VARCHAR(20) NOT NULL, body TEXT NOT NULL, confidence DECIMAL(4,3) NULL, citations TEXT NULL, created_at DATETIME NOT NULL,
  INDEX idx_msg_conv (conversation_id),
  CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS escalations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, conversation_id BIGINT UNSIGNED NOT NULL, workspace_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(200) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'pending', assigned_to BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL, resolved_at DATETIME NULL, INDEX idx_esc_ws_status (workspace_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS feedback (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_id BIGINT UNSIGNED NOT NULL, workspace_id BIGINT UNSIGNED NOT NULL,
  rating INT NOT NULL, comment TEXT NULL, created_at DATETIME NOT NULL, INDEX idx_fb_ws (workspace_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS usage_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED NOT NULL,
  event_type VARCHAR(40) NOT NULL, created_at DATETIME NOT NULL, INDEX idx_usage (workspace_id,event_type,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id BIGINT UNSIGNED NULL, user_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL, detail TEXT NULL, created_at DATETIME NOT NULL, INDEX idx_audit_ws (workspace_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL, used_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Sample configurable plans (edit before launch; not real pricing)
INSERT IGNORE INTO plans (code,name,price_monthly,message_quota,seat_quota,created_at) VALUES
 ('free','Free',0,200,1,UTC_TIMESTAMP()),('starter','Starter',999,2000,3,UTC_TIMESTAMP()),('growth','Growth',2499,10000,10,UTC_TIMESTAMP());
