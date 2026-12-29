-- NovaTrend demo storefront: let tutors upload real images for sandbox products, plus a hero/about image,
-- instead of the previous placeholder emoji thumbnails.
ALTER TABLE apx_products
    ADD COLUMN image_url VARCHAR(255) NULL AFTER stock;

CREATE TABLE IF NOT EXISTS demo_storefront_settings (
    id TINYINT UNSIGNED PRIMARY KEY,
    hero_image VARCHAR(255) NULL,
    about_image VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO demo_storefront_settings (id) VALUES (1);
