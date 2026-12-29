-- NovaTrend demo storefront: product detail pages — a description field plus an image gallery per product.
ALTER TABLE apx_products
    ADD COLUMN description TEXT NULL AFTER category;

CREATE TABLE IF NOT EXISTS apx_product_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    product_id INT UNSIGNED NOT NULL,
    image_url VARCHAR(255) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY idx_product (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
