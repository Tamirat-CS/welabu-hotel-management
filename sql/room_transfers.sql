-- =========================================================
-- sql/room_transfers.sql
-- Phase 19 — Room Transfer audit trail
-- =========================================================
-- Records every mid-stay room move for a reservation.
-- One row per transfer event. Original rows are never
-- updated or deleted — this is a permanent history log.
--
-- Related tables:
--   reservations  (parent — cascade delete)
--   rooms         (from_room_id, to_room_id — restrict delete)
--   users         (transferred_by — restrict delete)
-- =========================================================

CREATE TABLE IF NOT EXISTS `room_transfers` (
    `id`             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    `reservation_id` BIGINT(20) UNSIGNED NOT NULL,
    `from_room_id`   BIGINT(20) UNSIGNED NOT NULL,
    `to_room_id`     BIGINT(20) UNSIGNED NOT NULL,
    `from_rate`      DECIMAL(12,2) NOT NULL,
    `to_rate`        DECIMAL(12,2) NOT NULL,
    `price_delta`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `reason`         VARCHAR(255) NOT NULL,
    `transferred_by` BIGINT(20) UNSIGNED NOT NULL,
    `transferred_at` DATETIME NOT NULL,
    `created_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rt_res` (`reservation_id`),
    KEY `idx_rt_from` (`from_room_id`),
    KEY `idx_rt_to` (`to_room_id`),
    KEY `idx_rt_at` (`transferred_at`),
    CONSTRAINT `fk_rt_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rt_from` FOREIGN KEY (`from_room_id`) REFERENCES `rooms`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rt_to` FOREIGN KEY (`to_room_id`) REFERENCES `rooms`(`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_rt_user` FOREIGN KEY (`transferred_by`) REFERENCES `users`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;