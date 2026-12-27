<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma separated addresses of the reverse proxies in front of this server.
    | Without them every visitor behind a proxy shares one IP address, in rate
    | limits as well as in the audit log. Never trust addresses that visitors
    | can connect from directly.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
