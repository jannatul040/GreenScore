-- GreenScore adaptive scoring migration
-- Back up the database before applying this migration.

CREATE TABLE IF NOT EXISTS assessment_category_config (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_key VARCHAR(80) NOT NULL,
    category_name VARCHAR(150) NOT NULL,
    weight DECIMAL(6,2) NOT NULL DEFAULT 1.00,
    red_points DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    amber_points DECIMAL(5,2) NOT NULL DEFAULT 5.00,
    green_points DECIMAL(5,2) NOT NULL DEFAULT 10.00,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_assessment_category_key (category_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO assessment_category_config
    (category_key, category_name, weight, red_points, amber_points, green_points)
VALUES
    ('waste_reduction', 'Waste Reduction', 1.00, 0, 5, 10),
    ('renewable_energy_usage', 'Renewable Energy Usage', 1.00, 0, 5, 10),
    ('water_conservation', 'Water Conservation', 1.00, 0, 5, 10),
    ('sustainable_supply_chain', 'Sustainable Supply Chain', 1.00, 0, 5, 10),
    ('eco_friendly_products_services', 'Eco-friendly Products/Services', 1.00, 0, 5, 10),
    ('energy_efficient_infrastructure', 'Energy-Efficient Infrastructure', 1.00, 0, 5, 10),
    ('transportation_sustainability', 'Transportation Sustainability', 1.00, 0, 5, 10),
    ('community_engagement', 'Community Engagement', 1.00, 0, 5, 10),
    ('carbon_offsetting', 'Carbon Offsetting', 1.00, 0, 5, 10),
    ('transparency_reporting', 'Transparency and Reporting', 1.00, 0, 5, 10)
ON DUPLICATE KEY UPDATE
    category_name = VALUES(category_name);

-- Stores the selected RED/AMBER/GREEN answer for every category and assessment.
CREATE TABLE IF NOT EXISTS assessment_category_answers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    result_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    category_key VARCHAR(80) NOT NULL,
    selected_level ENUM('RED','AMBER','GREEN') NOT NULL,
    points DECIMAL(5,2) NOT NULL,
    weight DECIMAL(6,2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_result_category (result_id, category_key),
    KEY idx_user_category_history (user_id, category_key, created_at),
    CONSTRAINT fk_assessment_answer_result FOREIGN KEY (result_id)
        REFERENCES green_calculator_results (id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_answer_user FOREIGN KEY (user_id)
        REFERENCES new_users (id) ON DELETE CASCADE,
    CONSTRAINT fk_assessment_answer_config FOREIGN KEY (category_key)
        REFERENCES assessment_category_config (category_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Keeps the original result table compatible with certificate/history pages.
CREATE TABLE IF NOT EXISTS assessment_score_details (
    result_id INT UNSIGNED NOT NULL,
    raw_score DECIMAL(6,2) NOT NULL,
    baseline_score DECIMAL(6,2) DEFAULT NULL,
    trend_adjustment DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    scoring_version VARCHAR(30) NOT NULL DEFAULT 'adaptive-v1',
    PRIMARY KEY (result_id),
    CONSTRAINT fk_score_detail_result FOREIGN KEY (result_id)
        REFERENCES green_calculator_results (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
