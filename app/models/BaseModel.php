<?php
/*
 * AI Contribution: 30%
 * Independent Contribution: 70%
 * Shared Declaration: MVC Models Layer (app/models/*.php)
 *
 * AI-assisted sections:
 * - Object-oriented mysqli model refactoring with prepared statements and transaction boundaries.
 * - Consolidated query methods for storefront, checkout, school fees, and admin reporting.
 *
 * Independently developed:
 * - MySQL relational schema (customers, products, orders, order_items, school_fee_payments).
 * - Business rules for Paystack verification tracking, order fulfilment, and fee records.
 */

class BaseModel
{
    /** @var mysqli */
    protected $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }
}
