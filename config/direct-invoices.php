<?php

return [
    // Inherit the existing explicit storefront checkout policy unless this
    // module has its own override. An explicit false independently pauses it;
    // an explicit true never bypasses central checkout or Stripe verification.
    'enabled' => filter_var(env('DIRECT_INVOICES_ENABLED', env('STOREFRONT_CHECKOUT_ENABLED', false)), FILTER_VALIDATE_BOOLEAN),
];
