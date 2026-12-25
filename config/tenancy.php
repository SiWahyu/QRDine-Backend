<?php

return [

    'self_signup' => env('TENANT_SELF_SIGNUP', false),

    'trial_days' => (int) env('TENANT_TRIAL_DAYS', 14),

    'grace_days' => (int) env('TENANT_GRACE_DAYS', 3),

];
