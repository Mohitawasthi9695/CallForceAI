<?php

return [
    'organization_concurrency' => (int) env('CALLS_ORGANIZATION_CONCURRENCY', 3),
    'campaign_contact_limit' => 5000,
    'campaign_contact_attempts' => 3,
];
