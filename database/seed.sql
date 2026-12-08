-- ============================================================================
-- AgroLedger - Initial Seed Data (Multi-Business SaaS & Saharsa Rate Master)
-- Default Demo Password for seeded accounts: demo1234
-- ============================================================================

USE `agroledger`;

INSERT INTO `businesses` (`id`, `business_code`, `name`, `owner_name`, `phone`, `district`, `plan_tier`, `status`)
VALUES
  (1, 'SHS-AGRO-01', 'Saharsa Agro & Tractor Services', 'Aman Kumar', '9800000001', 'Saharsa, Bihar', 'pro', 'active'),
  (2, 'KOSI-FARM-02', 'Kosi Kisan Machinery Hub', 'Ramesh Yadav', '9800000002', 'Madhepura, Bihar', 'starter', 'active')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `users` (`id`, `business_id`, `name`, `phone`, `email`, `password_hash`, `role`, `is_active`)
VALUES
  (1, 1, 'Aman Kumar', '9800000001', 'aman@saharsaagro.local', '$2y$10$jd7Sj5eXsgOfCTraQGJB2uM6zvrwuqLCSHXyGf0YT0hB6weXf1m0C', 'owner', 1),
  (2, 2, 'Ramesh Yadav', '9800000002', 'ramesh@kosifarm.local', '$2y$10$jd7Sj5eXsgOfCTraQGJB2uM6zvrwuqLCSHXyGf0YT0hB6weXf1m0C', 'owner', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `work_types` (`id`, `business_id`, `machine_name`, `category`, `description`)
VALUES
  (1, 1, 'Rotavator', 'land', 'Tractor mounted rotavator tillage'),
  (2, 1, 'Cultivator', 'land', 'Cultivator (Fari) & Chowki leveling'),
  (3, 2, 'Rotavator', 'land', 'Tractor mounted rotavator tillage'),
  (4, 2, 'Cultivator', 'land', 'Cultivator (Fari) & Chowki leveling')
ON DUPLICATE KEY UPDATE `machine_name` = VALUES(`machine_name`), `category` = VALUES(`category`);

INSERT INTO `work_rates` (`id`, `business_id`, `work_type_id`, `operation_name`, `unit_label`, `rate_per_katha`)
VALUES
  (1, 1, 1, 'Chas', 'कट्ठा', 80.00),
  (2, 1, 1, 'Samar', 'कट्ठा', 100.00),
  (3, 1, 2, 'Chas', 'कट्ठा', 70.00),
  (4, 1, 2, 'Samar + Chowki', 'कट्ठा', 90.00),
  (5, 2, 3, 'Chas', 'कट्ठा', 80.00),
  (6, 2, 3, 'Samar', 'कट्ठा', 100.00),
  (7, 2, 4, 'Chas', 'कट्ठा', 70.00),
  (8, 2, 4, 'Samar + Chowki', 'कट्ठा', 90.00)
ON DUPLICATE KEY UPDATE `rate_per_katha` = VALUES(`rate_per_katha`), `unit_label` = VALUES(`unit_label`);

INSERT INTO `settings` (`business_id`, `setting_key`, `setting_value`)
VALUES
  (1, 'land_bigha_to_katha', '20'),
  (1, 'land_katha_to_dhur', '20'),
  (1, 'land_katha_to_decimal', '5'),
  (1, 'currency_symbol', 'INR'),
  (1, 'upi_payee_name', 'Saharsa Agro & Tractor Services'),
  (1, 'upi_include_tr', '0'),
  (2, 'land_bigha_to_katha', '20'),
  (2, 'land_katha_to_dhur', '20'),
  (2, 'land_katha_to_decimal', '5'),
  (2, 'currency_symbol', 'INR'),
  (2, 'upi_payee_name', 'Kosi Kisan Machinery Hub'),
  (2, 'upi_include_tr', '0')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);
