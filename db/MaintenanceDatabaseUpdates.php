<?php
/**
 * Wartungsmodul DB-Updates (Poolbau-Erweiterung)
 */
trait MaintenanceDatabaseUpdates
{
    private function updateTo2330(): void
    {
        if ($this->tableExists('equipment')) {
            if (!$this->columnExists('equipment', 'pool_type')) {
                $this->pdo->exec("ALTER TABLE equipment ADD COLUMN pool_type VARCHAR(40) NULL AFTER location");
            }
            if (!$this->columnExists('equipment', 'pool_volume_m3')) {
                $this->pdo->exec('ALTER TABLE equipment ADD COLUMN pool_volume_m3 DECIMAL(10,2) NULL AFTER pool_type');
            }
            if (!$this->columnExists('equipment', 'water_care_system')) {
                $this->pdo->exec("ALTER TABLE equipment ADD COLUMN water_care_system VARCHAR(40) NULL AFTER pool_volume_m3");
            }
            if (!$this->columnExists('equipment', 'season_mode')) {
                $this->pdo->exec("ALTER TABLE equipment ADD COLUMN season_mode VARCHAR(20) NULL DEFAULT 'year_round' AFTER water_care_system");
            }
        }

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS maintenance_service_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            equipment_id INT NOT NULL,
            customer_id INT NOT NULL,
            reminder_id INT NULL,
            service_type VARCHAR(60) NOT NULL DEFAULT 'routine',
            performed_at DATE NOT NULL,
            performed_by INT NULL,
            ph_value DECIMAL(4,2) NULL,
            free_chlorine DECIMAL(5,2) NULL,
            total_alkalinity INT NULL,
            cyanuric_acid INT NULL,
            water_temp_c DECIMAL(4,1) NULL,
            checklist_json TEXT NULL,
            notes TEXT NULL,
            customer_notified TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_msl_equipment (equipment_id, performed_at DESC),
            INDEX idx_msl_customer (customer_id, performed_at DESC),
            INDEX idx_msl_reminder (reminder_id),
            CONSTRAINT fk_msl_equipment FOREIGN KEY (equipment_id) REFERENCES equipment(id) ON DELETE CASCADE,
            CONSTRAINT fk_msl_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.33.0: Pool-Wartung (Pool-Felder, Wartungsprotokolle).');
    }
}
