<?php

declare(strict_types=1);

use Kinetis\Migrations\Migration;
use Kinetis\Persistence\Contract\MysqlLink;
use Kinetis\Persistence\Contract\PostgresLink;

// The company a customer buys for, embedded in the customer's row (all
// NULL for a private customer), and the shop's VAT rates, which are
// created and deleted but never changed.
return new class implements Migration
{
    #[\Override]
    public function up(MysqlLink|PostgresLink $db): void
    {
        $db->execute(<<<'SQL'
            ALTER TABLE customers
                ADD COLUMN company_name VARCHAR(160) NULL AFTER notes,
                ADD COLUMN company_vat_number VARCHAR(16) NULL AFTER company_name,
                ADD COLUMN company_billing_address_street VARCHAR(160) NULL AFTER company_vat_number,
                ADD COLUMN company_billing_address_city VARCHAR(100) NULL AFTER company_billing_address_street,
                ADD COLUMN company_billing_address_postal_code VARCHAR(20) NULL AFTER company_billing_address_city,
                ADD COLUMN company_billing_address_country CHAR(2) NULL AFTER company_billing_address_postal_code
            SQL);
        $db->execute(<<<'SQL'
            CREATE TABLE tax_rates (
                code VARCHAR(16) NOT NULL PRIMARY KEY,
                name VARCHAR(100) NOT NULL,
                rate_basis_points INT NOT NULL
            )
            SQL);
    }

    #[\Override]
    public function down(MysqlLink|PostgresLink $db): void
    {
        $db->execute('DROP TABLE tax_rates');
        $db->execute(<<<'SQL'
            ALTER TABLE customers
                DROP COLUMN company_billing_address_country,
                DROP COLUMN company_billing_address_postal_code,
                DROP COLUMN company_billing_address_city,
                DROP COLUMN company_billing_address_street,
                DROP COLUMN company_vat_number,
                DROP COLUMN company_name
            SQL);
    }
};
