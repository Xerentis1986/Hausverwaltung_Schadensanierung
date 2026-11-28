<?php
/**
 * Trockenlegungsgeräte – Inventar, Einsätze, Messungen
 */
trait TrockenlegungDatabaseUpdates
{
    private function updateTo2870(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            inventory_number VARCHAR(40) NOT NULL,
            name VARCHAR(200) NOT NULL,
            category VARCHAR(40) NOT NULL DEFAULT 'condensation',
            brand VARCHAR(100) NULL,
            type_model VARCHAR(120) NULL,
            serial_number VARCHAR(100) NULL,
            year_of_manufacture SMALLINT NULL,
            power_kw DECIMAL(8,3) NULL,
            consumption_kwh_per_hour DECIMAL(8,3) NULL,
            dehumidification_l_per_day DECIMAL(8,2) NULL,
            air_flow_m3h DECIMAL(8,1) NULL,
            voltage VARCHAR(20) NULL,
            current_a DECIMAL(6,2) NULL,
            noise_db DECIMAL(5,1) NULL,
            weight_kg DECIMAL(6,2) NULL,
            has_condensate_pump TINYINT(1) NOT NULL DEFAULT 0,
            has_hygrostat TINYINT(1) NOT NULL DEFAULT 0,
            has_energy_meter TINYINT(1) NOT NULL DEFAULT 0,
            hour_meter_current DECIMAL(12,2) NOT NULL DEFAULT 0,
            energy_meter_current DECIMAL(12,2) NOT NULL DEFAULT 0,
            purchase_date DATE NULL,
            purchase_price DECIMAL(12,2) NULL,
            supplier_id INT NULL,
            article_id INT NULL,
            daily_rate DECIMAL(10,2) NULL,
            warehouse_location VARCHAR(120) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'available',
            next_maintenance_date DATE NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_drying_inv (inventory_number),
            INDEX idx_drying_dev_status (status),
            INDEX idx_drying_dev_cat (category),
            INDEX idx_drying_dev_serial (serial_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_cases (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_number VARCHAR(40) NOT NULL,
            customer_id INT NOT NULL,
            project_id INT NULL,
            offer_id INT NULL,
            order_id INT NULL,
            invoice_id INT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'planned',
            title VARCHAR(200) NOT NULL,
            object_street VARCHAR(200) NULL,
            object_zip VARCHAR(20) NULL,
            object_city VARCHAR(100) NULL,
            room_description TEXT NULL,
            area_m2 DECIMAL(8,2) NULL,
            damage_date DATE NULL,
            damage_cause VARCHAR(80) NULL,
            damage_type VARCHAR(120) NULL,
            insurance_company VARCHAR(200) NULL,
            insurance_policy_number VARCHAR(80) NULL,
            insurance_claim_number VARCHAR(80) NULL,
            insurance_contact VARCHAR(200) NULL,
            electricity_rate_per_kwh DECIMAL(8,4) NULL,
            planned_start DATE NULL,
            planned_end DATE NULL,
            actual_start DATE NULL,
            actual_end DATE NULL,
            drying_result VARCHAR(30) NOT NULL DEFAULT 'pending',
            result_notes TEXT NULL,
            technician_id INT NULL,
            notes TEXT NULL,
            created_by INT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_drying_case_nr (case_number),
            INDEX idx_drying_case_status (status),
            INDEX idx_drying_case_customer (customer_id),
            INDEX idx_drying_case_project (project_id),
            CONSTRAINT fk_drying_case_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_case_devices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            device_id INT NOT NULL,
            assignment_status VARCHAR(20) NOT NULL DEFAULT 'planned',
            planned_from DATE NULL,
            planned_to DATE NULL,
            deployed_at DATETIME NULL,
            returned_at DATETIME NULL,
            hour_meter_start DECIMAL(12,2) NULL,
            hour_meter_end DECIMAL(12,2) NULL,
            energy_meter_start DECIMAL(12,2) NULL,
            energy_meter_end DECIMAL(12,2) NULL,
            room_location VARCHAR(200) NULL,
            notes TEXT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_dcd_case (case_id),
            INDEX idx_dcd_device (device_id),
            INDEX idx_dcd_status (assignment_status),
            CONSTRAINT fk_dcd_case FOREIGN KEY (case_id) REFERENCES drying_cases(id) ON DELETE CASCADE,
            CONSTRAINT fk_dcd_device FOREIGN KEY (device_id) REFERENCES drying_devices(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_meter_readings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            device_id INT NOT NULL,
            case_id INT NULL,
            case_device_id INT NULL,
            reading_at DATETIME NOT NULL,
            hour_meter DECIMAL(12,2) NULL,
            energy_meter_kwh DECIMAL(12,2) NULL,
            recorded_by INT NULL,
            notes VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dmr_device (device_id, reading_at),
            INDEX idx_dmr_case (case_id),
            CONSTRAINT fk_dmr_device FOREIGN KEY (device_id) REFERENCES drying_devices(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_measurement_points (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            name VARCHAR(150) NOT NULL,
            material VARCHAR(80) NULL,
            is_reference TINYINT(1) NOT NULL DEFAULT 0,
            location_note VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dmp_case (case_id),
            CONSTRAINT fk_dmp_case FOREIGN KEY (case_id) REFERENCES drying_cases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->pdo->exec("CREATE TABLE IF NOT EXISTS drying_measurements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            case_id INT NOT NULL,
            measurement_point_id INT NULL,
            measured_at DATETIME NOT NULL,
            material_moisture DECIMAL(8,2) NULL,
            moisture_unit VARCHAR(20) NOT NULL DEFAULT 'digits',
            air_humidity_rh DECIMAL(5,2) NULL,
            air_temp_c DECIMAL(5,2) NULL,
            technician_id INT NULL,
            notes VARCHAR(255) NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dms_case (case_id, measured_at),
            INDEX idx_dms_point (measurement_point_id),
            CONSTRAINT fk_dms_case FOREIGN KEY (case_id) REFERENCES drying_cases(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        error_log('Update 2.87.0: Trockenlegungsgeräte (Inventar, Einsätze, Messungen).');
    }
}
