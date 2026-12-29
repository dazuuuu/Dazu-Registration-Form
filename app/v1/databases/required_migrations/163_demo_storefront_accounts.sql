-- NovaTrend demo storefront: a self-contained multi-role app (admin / seller / customer) that works without
-- any API Playground token — anyone can sign up and test the entire flow.
ALTER TABLE apx_products
    ADD COLUMN seller_id INT UNSIGNED NULL AFTER category;

ALTER TABLE apx_orders
    ADD COLUMN customer_id INT UNSIGNED NULL AFTER customer_name;

INSERT INTO apx_users (name, email, password, role, status, created_at)
SELECT 'Site Admin', 'admin@novatrend.test', 'Passw0rd!', 'admin', 'active', UTC_TIMESTAMP()
WHERE NOT EXISTS (SELECT 1 FROM apx_users WHERE email = 'admin@novatrend.test');
