-- ============================================================================
--  RBAC · Versión mínima (Super Admin, Promotor, Agente)
--  Promotoría de Seguros
-- ----------------------------------------------------------------------------
--  Equivale a las dos últimas migraciones:
--    2026_12_02_000001_create_roles_and_permissions_tables.php
--    2026_12_02_000002_add_rbac_fields_to_users_table.php
--  más los datos base de `RolePermissionSeeder`, pero SOLO con 3 roles:
--    - super-admin  (todos los permisos, rol de sistema protegido)
--    - promotor     (lectura de su equipo)
--    - agente       (lectura de su propia producción)
--
--  Cómo usarlo en phpMyAdmin:
--    1. Selecciona la base de datos `promotoria-seguros` en el panel izquierdo.
--    2. Pestaña "SQL" → pega todo este archivo → "Continuar".
--  Es idempotente: puede ejecutarse varias veces sin duplicar información.
-- ============================================================================

SET NAMES utf8mb4;

-- ─── 1. Tablas ──────────────────────────────────────────────────────────────

CREATE TABLE IF NOT EXISTS `roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` VARCHAR(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `data_scope` ENUM('all','team','own') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'all',
  `is_system` TINYINT(1) NOT NULL DEFAULT '0',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_slug_unique` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `module` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` VARCHAR(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT '0',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_slug_unique` (`slug`),
  KEY `permissions_module_index` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permission_role` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `role_id` BIGINT UNSIGNED NOT NULL,
  `permission_id` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permission_role_role_id_permission_id_unique` (`role_id`, `permission_id`),
  KEY `permission_role_permission_id_foreign` (`permission_id`),
  CONSTRAINT `permission_role_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `permission_role_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── 2. Columnas de acceso en `users` (idempotente) ─────────────────────────

SET @db_name := DATABASE();

SET @sql := (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role_id') = 0,
  'ALTER TABLE `users` ADD COLUMN `role_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `id`, ADD CONSTRAINT `users_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL',
  'DO 0'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'users' AND COLUMN_NAME = 'promoter_id') = 0,
  'ALTER TABLE `users` ADD COLUMN `promoter_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `role_id`, ADD UNIQUE KEY `users_promoter_id_unique` (`promoter_id`), ADD CONSTRAINT `users_promoter_id_foreign` FOREIGN KEY (`promoter_id`) REFERENCES `promoters` (`id`) ON DELETE SET NULL',
  'DO 0'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'users' AND COLUMN_NAME = 'agent_id') = 0,
  'ALTER TABLE `users` ADD COLUMN `agent_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `promoter_id`, ADD UNIQUE KEY `users_agent_id_unique` (`agent_id`), ADD CONSTRAINT `users_agent_id_foreign` FOREIGN KEY (`agent_id`) REFERENCES `agents` (`id`) ON DELETE SET NULL',
  'DO 0'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @sql := (SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = @db_name AND TABLE_NAME = 'users' AND COLUMN_NAME = 'must_change_password') = 0,
  'ALTER TABLE `users` ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `password`',
  'DO 0'
));
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ─── 3. Roles base (solo 3) ────────────────────────────────────────────────

INSERT INTO `roles` (`name`, `slug`, `description`, `data_scope`, `is_system`, `created_at`, `updated_at`) VALUES
  ('Super Admin', 'super-admin', 'Control total del sistema. No se puede eliminar.', 'all', 1, NOW(), NOW()),
  ('Promotor', 'promotor', 'Consulta su equipo y las pólizas de sus agentes.', 'team', 0, NOW(), NOW()),
  ('Agente', 'agente', 'Consulta únicamente su propia producción.', 'own', 0, NOW(), NOW())
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `data_scope` = VALUES(`data_scope`),
  `is_system` = VALUES(`is_system`),
  `updated_at` = VALUES(`updated_at`);

-- ─── 4. Permisos por módulo (22 en total) ──────────────────────────────────

INSERT INTO `permissions` (`name`, `slug`, `module`, `description`, `is_system`, `created_at`, `updated_at`) VALUES
  -- dashboard (1)
  ('Ver dashboard', 'dashboard.view', 'dashboard', 'Acceso al panel principal con KPIs, alertas y tendencias.', 1, NOW(), NOW()),

  -- directorio (5)
  ('Ver directorio', 'directorio.view', 'directorio', 'Consultar promotores y agentes.', 1, NOW(), NOW()),
  ('Crear registros', 'directorio.create', 'directorio', 'Registrar promotores y agentes.', 1, NOW(), NOW()),
  ('Editar registros', 'directorio.update', 'directorio', 'Modificar promotores y agentes.', 1, NOW(), NOW()),
  ('Eliminar registros', 'directorio.delete', 'directorio', 'Eliminar promotores y agentes del directorio.', 1, NOW(), NOW()),
  ('Gestionar accesos', 'directorio.access', 'directorio', 'Crear cuentas de acceso al sistema desde el directorio.', 1, NOW(), NOW()),

  -- polizas (5)
  ('Ver pólizas', 'polizas.view', 'polizas', 'Consultar el listado y detalle de pólizas.', 1, NOW(), NOW()),
  ('Registrar pólizas', 'polizas.create', 'polizas', 'Capturar nuevas pólizas.', 1, NOW(), NOW()),
  ('Editar pólizas', 'polizas.update', 'polizas', 'Modificar pólizas y su estatus.', 1, NOW(), NOW()),
  ('Eliminar pólizas', 'polizas.delete', 'polizas', 'Eliminar pólizas del sistema.', 1, NOW(), NOW()),
  ('Importar pólizas', 'polizas.import', 'polizas', 'Cargar pólizas desde archivo Excel.', 1, NOW(), NOW()),

  -- esquemas (4)
  ('Ver esquemas', 'esquemas.view', 'esquemas', 'Consultar esquemas de comisiones y bonos.', 1, NOW(), NOW()),
  ('Crear esquemas', 'esquemas.create', 'esquemas', 'Crear esquemas de comisiones y bonos.', 1, NOW(), NOW()),
  ('Editar esquemas', 'esquemas.update', 'esquemas', 'Modificar esquemas y sus versiones.', 1, NOW(), NOW()),
  ('Eliminar esquemas', 'esquemas.delete', 'esquemas', 'Eliminar esquemas de comisiones y bonos.', 1, NOW(), NOW()),

  -- seguridad (7)
  ('Ver roles y permisos', 'seguridad.view', 'seguridad', 'Acceso al módulo de seguridad.', 1, NOW(), NOW()),
  ('Crear roles', 'seguridad.roles.create', 'seguridad', 'Registrar nuevos roles.', 1, NOW(), NOW()),
  ('Editar roles', 'seguridad.roles.update', 'seguridad', 'Modificar roles y asignar permisos.', 1, NOW(), NOW()),
  ('Eliminar roles', 'seguridad.roles.delete', 'seguridad', 'Eliminar roles que no sean de sistema.', 1, NOW(), NOW()),
  ('Crear permisos', 'seguridad.permisos.create', 'seguridad', 'Solo el Super Admin puede crear permisos nuevos.', 1, NOW(), NOW()),
  ('Editar permisos', 'seguridad.permisos.update', 'seguridad', 'Modificar permisos personalizados.', 1, NOW(), NOW()),
  ('Eliminar permisos', 'seguridad.permisos.delete', 'seguridad', 'Eliminar permisos personalizados.', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `module` = VALUES(`module`),
  `description` = VALUES(`description`),
  `updated_at` = VALUES(`updated_at`);

-- ─── 5. Permisos que lleva cada rol ────────────────────────────────────────

-- Super Admin: todos los permisos, incluidos los que se creen después a mano.
INSERT IGNORE INTO `permission_role` (`role_id`, `permission_id`, `created_at`, `updated_at`)
SELECT r.`id`, p.`id`, NOW(), NOW()
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'super-admin';

-- Promotor: dashboard + lectura de directorio, pólizas y esquemas (su equipo).
INSERT IGNORE INTO `permission_role` (`role_id`, `permission_id`, `created_at`, `updated_at`)
SELECT r.`id`, p.`id`, NOW(), NOW()
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'promotor'
  AND p.`slug` IN ('dashboard.view', 'directorio.view', 'polizas.view', 'esquemas.view');

-- Agente: dashboard + lectura de sus propias pólizas.
INSERT IGNORE INTO `permission_role` (`role_id`, `permission_id`, `created_at`, `updated_at`)
SELECT r.`id`, p.`id`, NOW(), NOW()
FROM `roles` r
CROSS JOIN `permissions` p
WHERE r.`slug` = 'agente'
  AND p.`slug` IN ('dashboard.view', 'polizas.view');

-- ─── 6. Usuarios existentes → Super Admin ──────────────────────────────────

UPDATE `users`
SET `role_id` = (SELECT `id` FROM `roles` WHERE `slug` = 'super-admin' LIMIT 1)
WHERE `role_id` IS NULL;

-- ─── 7. Verificación rápida ────────────────────────────────────────────────

-- Permisos agrupados por módulo
SELECT `module` AS modulo, COUNT(*) AS permisos
FROM `permissions`
GROUP BY `module`
ORDER BY `module`;

-- Roles con su alcance y número de permisos
SELECT r.`name` AS rol, r.`slug`, r.`data_scope` AS alcance, COUNT(pr.`permission_id`) AS permisos
FROM `roles` r
LEFT JOIN `permission_role` pr ON pr.`role_id` = r.`id`
GROUP BY r.`id`, r.`name`, r.`slug`, r.`data_scope`
ORDER BY r.`is_system` DESC, r.`name`;

-- Usuarios y su rol
SELECT u.`id`, u.`name`, u.`email`, r.`name` AS rol
FROM `users` u
LEFT JOIN `roles` r ON r.`id` = u.`role_id`
ORDER BY u.`id`;

-- ─── 8. (Opcional) Dejar SOLO los 3 roles ──────────────────────────────────
--  Si tu base ya tenía los roles `administrador` y `consulta` del seeder
--  completo y quieres quedarte únicamente con super-admin, promotor y agente,
--  descomenta este bloque DESPUÉS de reasignar a esos usuarios.
--  OJO: `permission_role` se borra en cascada y `users.role_id` queda NULL.
--
-- UPDATE `users` u
-- JOIN `roles` r ON r.`id` = u.`role_id`
-- SET u.`role_id` = (SELECT `id` FROM (SELECT `id` FROM `roles` WHERE `slug` = 'super-admin') x)
-- WHERE r.`slug` IN ('administrador', 'consulta');
--
-- DELETE FROM `roles` WHERE `slug` IN ('administrador', 'consulta');
