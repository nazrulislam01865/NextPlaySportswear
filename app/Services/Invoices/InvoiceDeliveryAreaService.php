<?php

namespace App\Services\Invoices;

use App\Models\CountryCallingCode;
use App\Services\Shipping\RuralAreaSurchargeService;

/** Invoice destination classification only. An agreed invoice fee is a separate financial field. */
final class InvoiceDeliveryAreaService
{
    public function __construct(private readonly RuralAreaSurchargeService $remoteAreas) {}

    public function classify(?string $postalCode,CountryCallingCode $country,?string $state=null,?string $city=null): ?bool
    {
        if (!filled($postalCode)) return null; // legacy invoice: no structured delivery postcode
        return $this->remoteAreas->resolve(
            $postalCode,$country->country_name,$state,$city,$country->iso_code
        )!==null;
    }
}
