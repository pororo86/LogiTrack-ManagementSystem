<?php

namespace App\Policies;

class CompanyPolicy extends ModulePolicy
{
    protected function module(): string
    {
        return 'companies';
    }
}