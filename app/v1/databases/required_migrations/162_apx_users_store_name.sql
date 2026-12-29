-- API Playground sandbox: a "store_name" field for seller/store-owner sample accounts (NovaTrend "business owners").
ALTER TABLE apx_users
    ADD COLUMN store_name VARCHAR(150) NULL AFTER role;
