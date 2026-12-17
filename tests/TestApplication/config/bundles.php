<?php

declare(strict_types=1);

/*
 * Bundles added to the sylius/test-application kernel
 * (loaded through SYLIUS_TEST_APP_BUNDLES_PATH, see tests/TestApplication/.env).
 */

return [
    ACSEO\TypesenseBundle\ACSEOTypesenseBundle::class => ['all' => true],
    ACSEO\SyliusTypesense\ACSEOSyliusTypesense::class => ['all' => true],
];
