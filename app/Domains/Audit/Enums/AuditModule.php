<?php

namespace App\Domains\Audit\Enums;

enum AuditModule: string
{
    case AUTH = 'auth';
    case USERS = 'users';
    case ROLES = 'roles';
    case COMPANIES = 'companies';

    case PRODUCTS = 'products';
    case CATEGORIES = 'categories';
    case UNITS = 'units';
    case WAREHOUSES = 'warehouses';

    case INVENTORY = 'inventory';
    case TRANSFERS = 'transfers';

    case SUPPLIERS = 'suppliers';
    case PURCHASE_ORDERS = 'purchase_orders';
    case PURCHASE_RETURNS = 'purchase_returns';

    case CUSTOMERS = 'customers';
    case SALES_ORDERS = 'sales_orders';
    case SALES_RETURNS = 'sales_returns';
    case SALES_INVOICES = 'sales_invoices';
    case SALES_PAYMENTS = 'sales_payments';

    case REPORTING = 'reporting';
    case AUDIT = 'audit';
}