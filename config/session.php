<?php

use Illuminate\Support\Str;

return [

    /*
    |-------------------------------------------------------------------------- 
    | Default Session Driver
    |-------------------------------------------------------------------------- 
    |
    | This option determines the default session driver that is utilized for
    | incoming requests. Laravel supports a variety of storage options to
    | persist session data. Database storage is a great default choice.
    |
    | Supported: "file", "cookie", "database", "memcached",
    |            "redis", "dynamodb", "array"
    |
    */

    'driver' => env('SESSION_DRIVER', 'database'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Lifetime
    |-------------------------------------------------------------------------- 
    |
    | Here you may specify the number of minutes that you wish the session
    | to be allowed to remain idle before it expires. If you want them
    | to expire immediately when the browser is closed then you may
    | indicate that via the expire_on_close configuration option.
    |
    */

    'lifetime' => (int) env('SESSION_LIFETIME', 120),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    /*
    |-------------------------------------------------------------------------- 
    | Session Encryption
    |-------------------------------------------------------------------------- 
    |
    | This option allows you to easily specify that all of your session data
    | should be encrypted before it's stored. All encryption is performed
    | automatically by Laravel and you may use the session like normal.
    |
    */

    'encrypt' => env('SESSION_ENCRYPT', false),

    /*
    |-------------------------------------------------------------------------- 
    | Session File Location
    |-------------------------------------------------------------------------- 
    |
    | When utilizing the "file" session driver, the session files are placed
    | on disk. The default storage location is defined here; however, you
    | are free to provide another location where the files should be stored.
    |
    */

    'files' => storage_path('framework/sessions'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Database Connection
    |-------------------------------------------------------------------------- 
    |
    | When using the "database" or "redis" session drivers, you may specify a
    | connection that should be used to manage these sessions. This should
    | correspond to a connection in your database configuration options.
    |
    */

    'connection' => env('SESSION_CONNECTION'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Database Table
    |-------------------------------------------------------------------------- 
    |
    | When using the "database" session driver, you may specify the table to
    | be used to store sessions. Of course, a sensible default is defined
    | for you; however, you're welcome to change this to another table.
    |
    */

    'table' => env('SESSION_TABLE', 'sessions'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Cache Store
    |-------------------------------------------------------------------------- 
    |
    | When using one of the framework's cache driven session backends, you may
    | define the cache store that should be used to store the session data
    | between requests. This must match one of your defined cache stores.
    |
    | Affects: "dynamodb", "memcached", "redis"
    |
    */

    'store' => env('SESSION_STORE'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Sweeping Lottery
    |-------------------------------------------------------------------------- 
    |
    | Some session drivers must manually sweep their storage location to get
    | rid of old sessions from storage. These are the chances it will happen.
    |
    */

    'lottery' => [2, 100],

    /*
    |-------------------------------------------------------------------------- 
    | Session Cookie Name
    |-------------------------------------------------------------------------- 
    |
    | Here you may change the name of the session cookie that is created for
    | the application.
    |
    */

    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'laravel')).'-session',
    ),

    /*
    |-------------------------------------------------------------------------- 
    | Session Cookie Path
    |-------------------------------------------------------------------------- 
    |
    */

    'path' => env('SESSION_PATH', '/'),

    /*
    |-------------------------------------------------------------------------- 
    | Session Cookie Domain
    |-------------------------------------------------------------------------- 
    |
    */

    'domain' => env('SESSION_DOMAIN'),

    /*
    |-------------------------------------------------------------------------- 
    | HTTPS Only Cookies
    |-------------------------------------------------------------------------- 
    |
    | Always require the Secure attribute in production, even when the
    | deployment environment omits SESSION_SECURE_COOKIE or sets it to false.
    | Non-production environments may opt in explicitly when using HTTPS.
    |
    */

    'secure' => env('APP_ENV', 'production') === 'production'
        || env('SESSION_SECURE_COOKIE', false),

    /*
    |-------------------------------------------------------------------------- 
    | HTTP Access Only
    |-------------------------------------------------------------------------- 
    |
    */

    'http_only' => env('SESSION_HTTP_ONLY', true),

    /*
    |-------------------------------------------------------------------------- 
    | Same-Site Cookies
    |-------------------------------------------------------------------------- 
    |
    */

    'same_site' => env('SESSION_SAME_SITE', 'lax'),

    /*
    |-------------------------------------------------------------------------- 
    | Partitioned Cookies
    |-------------------------------------------------------------------------- 
    |
    */

    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    /*
    |-------------------------------------------------------------------------- 
    | Session Serialization
    |-------------------------------------------------------------------------- 
    |
    */

    'serialization' => 'json',

];
