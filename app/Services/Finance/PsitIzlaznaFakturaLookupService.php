<?php

namespace App\Services\Finance;

class PsitIzlaznaFakturaLookupService extends PsitUlaznaFakturaLookupService
{
    public function __construct()
    {
        parent::__construct('izlazna');
    }
}
