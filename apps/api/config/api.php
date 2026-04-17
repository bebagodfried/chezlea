<?php

$apiName            = env('API_NAME', 'Gravel API');
$apiDescription     = env('API_DESCRIPTION', 'Laravel enhanced base API for monorepo applications.');
$apiVersion         = (float) env('API_VERSION', '1.0.0');
$apiAuthor          = env('API_AUTHOR', 'Béba Godfried A.');
$apiMaintainer      = env('API_MAINTAINER', 'Béba Godfried A.');
$apiSupport         = env('API_SUPPORT', 'support@bebagodfried.com');
$apiUrl             = env('API_URL', 'http://127.0.0.1:8000') . "/api/v{$apiVersion}";
$apiLicense         = env('API_LICENSE', 'MIT');
$apiLicenseUrl      = env('API_LICENSE_URL', 'https://creativecommons.org/licenses/by-sa/4.0');

return [
    'name'          => $apiName,
    'description'   => $apiDescription,
    'version'       => $apiVersion,
    'author'        => $apiAuthor,
    'maintainer'    => $apiMaintainer,
    'support'       => $apiSupport,
    'url'           => $apiUrl,
    'license'       => $apiLicense,
    'license_url'   => $apiLicenseUrl,
];
