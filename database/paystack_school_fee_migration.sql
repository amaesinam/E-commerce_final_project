ALTER TABLE school_fee_payments
    ADD COLUMN paystack_reference VARCHAR(100) NULL,
    ADD COLUMN payment_channel VARCHAR(50) NULL,
    ADD COLUMN paid_at DATETIME NULL,
    ADD UNIQUE KEY uq_school_fee_payments_paystack_reference (paystack_reference);
