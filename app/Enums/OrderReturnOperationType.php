<?php

namespace App\Enums;

enum OrderReturnOperationType: string
{
    case Receipt = 'receipt';
    case Inspection = 'inspection';
}
