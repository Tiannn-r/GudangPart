<?php

namespace App\Enums;

enum ProductSyncMode: string
{
    case FaPull = 'fa_pull';
    case ManualApi = 'manual_api';
}
