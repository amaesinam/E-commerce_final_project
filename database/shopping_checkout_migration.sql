ALTER TABLE orders
    ADD COLUMN payment_status VARCHAR(50) NULL DEFAULT NULL,
    ADD COLUMN paystack_reference VARCHAR(100) NULL,
    ADD COLUMN payment_channel VARCHAR(50) NULL,
    ADD COLUMN paid_at DATETIME NULL,
    ADD COLUMN paystack_authorization_url TEXT NULL,
    ADD UNIQUE KEY uq_orders_paystack_reference (paystack_reference);
