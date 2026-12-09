<?php

namespace App\Enums;

enum InventoryOperationType: string
{
    case Receipt = 'receipt';
    case Reconciliation = 'reconciliation';
}
