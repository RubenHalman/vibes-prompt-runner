DROP TABLE IF EXISTS runs;
DROP TABLE IF EXISTS prompts;
DROP TABLE IF EXISTS prompt_results;

CREATE TABLE runs (
  id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  prompt_text TEXT             NOT NULL,
  group_name  VARCHAR(100)     DEFAULT NULL,
  status      ENUM('success','failure') NOT NULL,
  timestamp   DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  INDEX idx_group  (group_name),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
