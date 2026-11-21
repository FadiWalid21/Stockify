<?php

namespace App\Domains\Audit\Enums;

enum AuditEvent: string
{
    case CREATED = 'created';
    case UPDATED = 'updated';
    case DELETED = 'deleted';

    case LOGIN = 'login';
    case LOGOUT = 'logout';
    case FAILED_LOGIN = 'failed_login';

    case APPROVED = 'approved';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    case STOCK_IN = 'stock_in';
    case STOCK_OUT = 'stock_out';
    case STOCK_ADJUSTED = 'stock_adjusted';
    case STOCK_TRANSFERRED = 'stock_transferred';

    case RECEIVED = 'received';
    case DISPATCHED = 'dispatched';

    case PAYMENT_CREATED = 'payment_created';
    case PAYMENT_ALLOCATED = 'payment_allocated';
    case PAYMENT_CANCELLED = 'payment_cancelled';

    case INVOICE_ISSUED = 'invoice_issued';
    case INVOICE_CANCELLED = 'invoice_cancelled';
}