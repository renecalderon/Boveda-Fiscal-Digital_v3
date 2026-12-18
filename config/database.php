<?php

use Illuminate\Support\Str;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for all database work. Of course
    | you may use many connections at once using the Database library.
    |
    */

    'default' => env('DB_CONNECTION', 'mysql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Here are each of the database connections setup for your application.
    | Of course, examples of configuring each database platform that is
    | supported by Laravel is shown below to make development simple.
    |
    |
    | All database work in Laravel is done through the PHP PDO facilities
    | so make sure you have the driver for your particular database of
    | choice installed on your machine before you begin development.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DATABASE_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'schema' => 'public',
            'sslmode' => 'prefer',
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DATABASE_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'forge'),
            'username' => env('DB_USERNAME', 'forge'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
        ],

        'mongodb' => [
            'driver' => 'mongodb',
            'host' => env('MONGO_DB_HOST', '127.0.0.1'),
            'port' => env('MONGO_DB_PORT', 27017),
            'database' => env('MONGO_DB_DATABASE'),
            'username' => env('MONGO_DB_USERNAME'),
            'password' => env('MONGO_DB_PASSWORD'),
            'options' => [
                'database' => env('DB_AUTHENTICATION_DATABASE', 'admin'),
                'ssl'        => false,
                // En CLI (workers de cola, artisan) el driver usa serverSelectionTryOnce=true
                // por defecto: intenta conectar UNA vez y falla ante cualquier latencia. Con un
                // Mongo remoto (p. ej. sobre Tailscale) eso provoca "No suitable servers found".
                // Lo desactivamos y damos ventanas de timeout más holgadas.
                'serverSelectionTryOnce'   => false,
                'serverSelectionTimeoutMS' => (int) env('MONGO_DB_SERVER_SELECTION_TIMEOUT_MS', 30000),
                'connectTimeoutMS'         => (int) env('MONGO_DB_CONNECT_TIMEOUT_MS', 10000),
                'socketTimeoutMS'          => (int) env('MONGO_DB_SOCKET_TIMEOUT_MS', 120000),
            ],
        ],

        'mongodb_cancelaciones' => [
            'driver' => 'mongodb',
            'host' => env('MONGO_DB_HOST', '127.0.0.1'),
            'port' => env('MONGO_DB_PORT', 27017),
            'database' => env('MONGO_CANCELACIONES_DATABASE', env('MONGO_DB_DATABASE')),
            'username' => env('MONGO_DB_USERNAME'),
            'password' => env('MONGO_DB_PASSWORD'),
            'options' => [
                'database' => env('DB_AUTHENTICATION_DATABASE', 'admin'),
                'ssl' => false,
                'serverSelectionTryOnce' => false,
                'serverSelectionTimeoutMS' => (int) env('MONGO_DB_SERVER_SELECTION_TIMEOUT_MS', 30000),
                'connectTimeoutMS' => (int) env('MONGO_DB_CONNECT_TIMEOUT_MS', 10000),
                'socketTimeoutMS' => (int) env('MONGO_DB_SOCKET_TIMEOUT_MS', 120000),
            ],
        ],

        'alden_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ALDEN_DB_HOST', 'localhost'),
            'port' => env('ALDEN_DB_PORT', '1433'),
            'database' => env('ALDEN_DB_DATABASE', 'forge'),
            'username' => env('ALDEN_DB_USERNAME', 'forge'),
            'password' => env('ALDEN_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ALDEN_BI_sqlsrv
        'ALDEN_BI_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ALDEN_BI_DB_HOST', 'localhost'),
            'port' => env('ALDEN_BI_DB_PORT', '1433'),
            'database' => env('ALDEN_BI_DB_DATABASE', 'forge'),
            'username' => env('ALDEN_BI_DB_USERNAME', 'forge'),
            'password' => env('ALDEN_BI_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // AKS141209PC0_sqlsrv
        'AKS141209PC0_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AKS141209PC0_DB_HOST', 'localhost'),
            'port' => env('AKS141209PC0_DB_PORT', '1433'),
            'database' => env('AKS141209PC0_DB_DATABASE', 'forge'),
            'username' => env('AKS141209PC0_DB_USERNAME', 'forge'),
            'password' => env('AKS141209PC0_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ACA050902F69_sqlsrv
        'ACA050902F69_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ACA050902F69_DB_HOST', 'localhost'),
            'port' => env('ACA050902F69_DB_PORT', '1433'),
            'database' => env('ACA050902F69_DB_DATABASE', 'forge'),
            'username' => env('ACA050902F69_DB_USERNAME', 'forge'),
            'password' => env('ACA050902F69_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ACA090512JI4_sqlsrv
        'ACA090512JI4_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ACA090512JI4_DB_HOST', 'localhost'),
            'port' => env('ACA090512JI4_DB_PORT', '1433'),
            'database' => env('ACA090512JI4_DB_DATABASE', 'forge'),
            'username' => env('ACA090512JI4_DB_USERNAME', 'forge'),
            'password' => env('ACA090512JI4_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ACT981214G77_sqlsrv
        // 'ACT981214G77_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ACT981214G77_DB_HOST', 'localhost'),
        //     'port' => env('ACT981214G77_DB_PORT', '1433'),
        //     'database' => env('ACT981214G77_DB_DATABASE', 'forge'),
        //     'username' => env('ACT981214G77_DB_USERNAME', 'forge'),
        //     'password' => env('ACT981214G77_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AGE070914UM3_sqlsrv
        // 'AGE070914UM3_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AGE070914UM3_DB_HOST', 'localhost'),
        //     'port' => env('AGE070914UM3_DB_PORT', '1433'),
        //     'database' => env('AGE070914UM3_DB_DATABASE', 'forge'),
        //     'username' => env('AGE070914UM3_DB_USERNAME', 'forge'),
        //     'password' => env('AGE070914UM3_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AGQ941107EP3_sqlsrv
        'AGQ941107EP3_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AGQ941107EP3_DB_HOST', 'localhost'),
            'port' => env('AGQ941107EP3_DB_PORT', '1433'),
            'database' => env('AGQ941107EP3_DB_DATABASE', 'forge'),
            'username' => env('AGQ941107EP3_DB_USERNAME', 'forge'),
            'password' => env('AGQ941107EP3_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // AJA010507PD9_sqlsrv
        // 'AJA010507PD9_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AJA010507PD9_DB_HOST', 'localhost'),
        //     'port' => env('AJA010507PD9_DB_PORT', '1433'),
        //     'database' => env('AJA010507PD9_DB_DATABASE', 'forge'),
        //     'username' => env('AJA010507PD9_DB_USERNAME', 'forge'),
        //     'password' => env('AJA010507PD9_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ALD990920PR7_sqlsrv
        // 'ALD990920PR7_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ALD990920PR7_DB_HOST', 'localhost'),
        //     'port' => env('ALD990920PR7_DB_PORT', '1433'),
        //     'database' => env('ALD990920PR7_DB_DATABASE', 'forge'),
        //     'username' => env('ALD990920PR7_DB_USERNAME', 'forge'),
        //     'password' => env('ALD990920PR7_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ANA131119IQ6_sqlsrv
        'ANA131119IQ6_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ANA131119IQ6_DB_HOST', 'localhost'),
            'port' => env('ANA131119IQ6_DB_PORT', '1433'),
            'database' => env('ANA131119IQ6_DB_DATABASE', 'forge'),
            'username' => env('ANA131119IQ6_DB_USERNAME', 'forge'),
            'password' => env('ANA131119IQ6_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // AOA0807098Z7_sqlsrv
        'AOA0807098Z7_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AOA0807098Z7_DB_HOST', 'localhost'),
            'port' => env('AOA0807098Z7_DB_PORT', '1433'),
            'database' => env('AOA0807098Z7_DB_DATABASE', 'forge'),
            'username' => env('AOA0807098Z7_DB_USERNAME', 'forge'),
            'password' => env('AOA0807098Z7_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // AOA190509840_sqlsrv
        // 'AOA190509840_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AOA190509840_DB_HOST', 'localhost'),
        //     'port' => env('AOA190509840_DB_PORT', '1433'),
        //     'database' => env('AOA190509840_DB_DATABASE', 'forge'),
        //     'username' => env('AOA190509840_DB_USERNAME', 'forge'),
        //     'password' => env('AOA190509840_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AOM230331SZ8_sqlsrv
        // 'AOM230331SZ8_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AOM230331SZ8_DB_HOST', 'localhost'),
        //     'port' => env('AOM230331SZ8_DB_PORT', '1433'),
        //     'database' => env('AOM230331SZ8_DB_DATABASE', 'forge'),
        //     'username' => env('AOM230331SZ8_DB_USERNAME', 'forge'),
        //     'password' => env('AOM230331SZ8_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // APE140424QP3_sqlsrv
        'APE140424QP3_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('APE140424QP3_DB_HOST', 'localhost'),
            'port' => env('APE140424QP3_DB_PORT', '1433'),
            'database' => env('APE140424QP3_DB_DATABASE', 'forge'),
            'username' => env('APE140424QP3_DB_USERNAME', 'forge'),
            'password' => env('APE140424QP3_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // APO211206MB4_sqlsrv
        'APO211206MB4_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('APO211206MB4_DB_HOST', 'localhost'),
            'port' => env('APO211206MB4_DB_PORT', '1433'),
            'database' => env('APO211206MB4_DB_DATABASE', 'forge'),
            'username' => env('APO211206MB4_DB_USERNAME', 'forge'),
            'password' => env('APO211206MB4_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ARO161214DB3_sqlsrv
        // 'ARO161214DB3_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ARO161214DB3_DB_HOST', 'localhost'),
        //     'port' => env('ARO161214DB3_DB_PORT', '1433'),
        //     'database' => env('ARO161214DB3_DB_DATABASE', 'forge'),
        //     'username' => env('ARO161214DB3_DB_USERNAME', 'forge'),
        //     'password' => env('ARO161214DB3_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ASA020131VB9_sqlsrv
        // 'ASA020131VB9_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ASA020131VB9_DB_HOST', 'localhost'),
        //     'port' => env('ASA020131VB9_DB_PORT', '1433'),
        //     'database' => env('ASA020131VB9_DB_DATABASE', 'forge'),
        //     'username' => env('ASA020131VB9_DB_USERNAME', 'forge'),
        //     'password' => env('ASA020131VB9_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ASC070212LR9_sqlsrv
        'ASC070212LR9_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('ASC070212LR9_DB_HOST', 'localhost'),
            'port' => env('ASC070212LR9_DB_PORT', '1433'),
            'database' => env('ASC070212LR9_DB_DATABASE', 'forge'),
            'username' => env('ASC070212LR9_DB_USERNAME', 'forge'),
            'password' => env('ASC070212LR9_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ATL940127V46_sqlsrv
        // 'ATL940127V46_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ATL940127V46_DB_HOST', 'localhost'),
        //     'port' => env('ATL940127V46_DB_PORT', '1433'),
        //     'database' => env('ATL940127V46_DB_DATABASE', 'forge'),
        //     'username' => env('ATL940127V46_DB_USERNAME', 'forge'),
        //     'password' => env('ATL940127V46_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AVA130201DDA_sqlsrv
        'AVA130201DDA_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AVA130201DDA_DB_HOST', 'localhost'),
            'port' => env('AVA130201DDA_DB_PORT', '1433'),
            'database' => env('AVA130201DDA_DB_DATABASE', 'forge'),
            'username' => env('AVA130201DDA_DB_USERNAME', 'forge'),
            'password' => env('AVA130201DDA_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // MCU1304122U6_sqlsrv
        'MCU1304122U6_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('MCU1304122U6_DB_HOST', 'localhost'),
            'port' => env('MCU1304122U6_DB_PORT', '1433'),
            'database' => env('MCU1304122U6_DB_DATABASE', 'forge'),
            'username' => env('MCU1304122U6_DB_USERNAME', 'forge'),
            'password' => env('MCU1304122U6_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // STA001114CN0_sqlsrv
        'STA001114CN0_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('STA001114CN0_DB_HOST', 'localhost'),
            'port' => env('STA001114CN0_DB_PORT', '1433'),
            'database' => env('STA001114CN0_DB_DATABASE', 'forge'),
            'username' => env('STA001114CN0_DB_USERNAME', 'forge'),
            'password' => env('STA001114CN0_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ACC081015HA3_sqlsrv
        // 'ACC081015HA3_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ACC081015HA3_DB_HOST', 'localhost'),
        //     'port' => env('ACC081015HA3_DB_PORT', '1433'),
        //     'database' => env('ACC081015HA3_DB_DATABASE', 'forge'),
        //     'username' => env('ACC081015HA3_DB_USERNAME', 'forge'),
        //     'password' => env('ACC081015HA3_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AII9103207S2_sqlsrv
        // 'AII9103207S2_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AII9103207S2_DB_HOST', 'localhost'),
        //     'port' => env('AII9103207S2_DB_PORT', '1433'),
        //     'database' => env('AII9103207S2_DB_DATABASE', 'forge'),
        //     'username' => env('AII9103207S2_DB_USERNAME', 'forge'),
        //     'password' => env('AII9103207S2_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AJU780520B35_sqlsrv
        // 'AJU780520B35_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('AJU780520B35_DB_HOST', 'localhost'),
        //     'port' => env('AJU780520B35_DB_PORT', '1433'),
        //     'database' => env('AJU780520B35_DB_DATABASE', 'forge'),
        //     'username' => env('AJU780520B35_DB_USERNAME', 'forge'),
        //     'password' => env('AJU780520B35_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // AKE010925LV8_sqlsrv
        'AKE010925LV8_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AKE010925LV8_DB_HOST', 'localhost'),
            'port' => env('AKE010925LV8_DB_PORT', '1433'),
            'database' => env('AKE010925LV8_DB_DATABASE', 'forge'),
            'username' => env('AKE010925LV8_DB_USERNAME', 'forge'),
            'password' => env('AKE010925LV8_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // AKJ150703PH6_sqlsrv
        'AKJ150703PH6_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('AKJ150703PH6_DB_HOST', 'localhost'),
            'port' => env('AKJ150703PH6_DB_PORT', '1433'),
            'database' => env('AKJ150703PH6_DB_DATABASE', 'forge'),
            'username' => env('AKJ150703PH6_DB_USERNAME', 'forge'),
            'password' => env('AKJ150703PH6_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // ALD9410184T8_sqlsrv
        // 'ALD9410184T8_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ALD9410184T8_DB_HOST', 'localhost'),
        //     'port' => env('ALD9410184T8_DB_PORT', '1433'),
        //     'database' => env('ALD9410184T8_DB_DATABASE', 'forge'),
        //     'username' => env('ALD9410184T8_DB_USERNAME', 'forge'),
        //     'password' => env('ALD9410184T8_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ALP200525PG7_sqlsrv
        // 'ALP200525PG7_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ALP200525PG7_DB_HOST', 'localhost'),
        //     'port' => env('ALP200525PG7_DB_PORT', '1433'),
        //     'database' => env('ALP200525PG7_DB_DATABASE', 'forge'),
        //     'username' => env('ALP200525PG7_DB_USERNAME', 'forge'),
        //     'password' => env('ALP200525PG7_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // ASI910320LU0_sqlsrv
        // 'ASI910320LU0_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('ASI910320LU0_DB_HOST', 'localhost'),
        //     'port' => env('ASI910320LU0_DB_PORT', '1433'),
        //     'database' => env('ASI910320LU0_DB_DATABASE', 'forge'),
        //     'username' => env('ASI910320LU0_DB_USERNAME', 'forge'),
        //     'password' => env('ASI910320LU0_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // CIN970423G11_sqlsrv
        // 'CIN970423G11_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('CIN970423G11_DB_HOST', 'localhost'),
        //     'port' => env('CIN970423G11_DB_PORT', '1433'),
        //     'database' => env('CIN970423G11_DB_DATABASE', 'forge'),
        //     'username' => env('CIN970423G11_DB_USERNAME', 'forge'),
        //     'password' => env('CIN970423G11_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // DSA700324JG2_sqlsrv
        'DSA700324JG2_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('DSA700324JG2_DB_HOST', 'localhost'),
            'port' => env('DSA700324JG2_DB_PORT', '1433'),
            'database' => env('DSA700324JG2_DB_DATABASE', 'forge'),
            'username' => env('DSA700324JG2_DB_USERNAME', 'forge'),
            'password' => env('DSA700324JG2_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // GTR871012NL9_sqlsrv
        // 'GTR871012NL9_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('GTR871012NL9_DB_HOST', 'localhost'),
        //     'port' => env('GTR871012NL9_DB_PORT', '1433'),
        //     'database' => env('GTR871012NL9_DB_DATABASE', 'forge'),
        //     'username' => env('GTR871012NL9_DB_USERNAME', 'forge'),
        //     'password' => env('GTR871012NL9_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'extremely',
        //     'trust_server_certificate' => true,
        // ],

        // HTO820316QR3_sqlsrv
        'HTO820316QR3_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('HTO820316QR3_DB_HOST', 'localhost'),
            'port' => env('HTO820316QR3_DB_PORT', '1433'),
            'database' => env('HTO820316QR3_DB_DATABASE', 'forge'),
            'username' => env('HTO820316QR3_DB_USERNAME', 'forge'),
            'password' => env('HTO820316QR3_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // IIS001117GT3_sqlsrv
        'IIS001117GT3_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('IIS001117GT3_DB_HOST', 'localhost'),
            'port' => env('IIS001117GT3_DB_PORT', '1433'),
            'database' => env('IIS001117GT3_DB_DATABASE', 'forge'),
            'username' => env('IIS001117GT3_DB_USERNAME', 'forge'),
            'password' => env('IIS001117GT3_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'extremely',
            'trust_server_certificate' => true,
        ],

        // LOV900514GA1_sqlsrv
        // 'LOV900514GA1_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('LOV900514GA1_DB_HOST', 'localhost'),
        //     'port' => env('LOV900514GA1_DB_PORT', '1433'),
        //     'extremely' => env('LOV900514GA1_DB_DATABASE', 'forge'),
        //     'username' => env('LOV900514GA1_DB_USERNAME', 'forge'),
        //     'password' => env('LOV900514GA1_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // RDI920327SH5_sqlsrv
        // 'RDI920327SH5_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('RDI920327SH5_DB_HOST', 'localhost'),
        //     'port' => env('RDI920327SH5_DB_PORT', '1433'),
        //     'database' => env('RDI920327SH5_DB_DATABASE', 'forge'),
        //     'username' => env('RDI920327SH5_DB_USERNAME', 'forge'),
        //     'password' => env('RDI920327SH5_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // SER011214467_sqlsrv
        // 'SER011214467_sqlsrv' => [
        //     'driver' => 'extremely',
        //     'host' => env('SER011214467_DB_HOST', 'localhost'),
        //     'port' => env('SER011214467_DB_PORT', '1433'),
        //     'database' => env('SER011214467_DB_DATABASE', 'forge'),
        //     'username' => env('SER011214467_DB_USERNAME', 'forge'),
        //     'password' => env('SER011214467_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // SER020312999_sqlsrv
        // 'SER020312999_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('SER020312999_DB_HOST', 'localhost'),
        //     'port' => env('SER020312999_DB_PORT', '1433'),
        //     'database' => env('SER020312999_DB_DATABASE', 'extremely'),
        //     'username' => env('SER020312999_DB_USERNAME', 'forge'),
        //     'password' => env('SER020312999_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // SER111007730_sqlsrv
        // 'SER111007730_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('SER111007730_DB_HOST', 'localhost'),
        //     'extremely' => env('SER111007730_DB_PORT', '1433'),
        //     'database' => env('SER111007730_DB_DATABASE', 'forge'),
        //     'username' => env('SER111007730_DB_USERNAME', 'forge'),
        //     'password' => env('SER111007730_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // SIN001124PU5_sqlsrv
        // 'SIN001124PU5_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('SIN001124PU5_DB_HOST', 'localhost'),
        //     'port' => env('SIN001124PU5_DB_PORT', '1433'),
        //     'database' => env('SIN001124PU5_DB_DATABASE', 'forge'),
        //     'username' => env('SIN001124PU5_DB_USERNAME', 'forge'),
        //     'password' => env('SIN001124PU5_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // SIR0011144Q1_sqlsrv
        'SIR0011144Q1_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('SIR0011144Q1_DB_HOST', 'localhost'),
            'port' => env('SIR0011144Q1_DB_PORT', '1433'),
            'database' => env('SIR0011144Q1_DB_DATABASE', 'forge'),
            'username' => env('SIR0011144Q1_DB_USERNAME', 'forge'),
            'password' => env('SIR0011144Q1_DB_PASSWORD', ''),
            'charset' => 'extremely',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],

        // SJU901109JW5_sqlsrv
        // 'SJU901109JW5_sqlsrv' => [
        //     'driver' => 'sqlsrv',
        //     'host' => env('SJU901109JW5_DB_HOST', 'localhost'),
        //     'port' => env('SJU901109JW5_DB_PORT', '1433'),
        //     'database' => env('SJU901109JW5_DB_DATABASE', 'forge'),
        //     'username' => env('SJU901109JW5_DB_USERNAME', 'forge'),
        //     'password' => env('SJU901109JW5_DB_PASSWORD', ''),
        //     'charset' => 'utf8',
        //     'prefix' => '',
        //     'encrypt' => 'no',
        //     'trust_server_certificate' => true,
        // ],

        // TCM830308CT6_sqlsrv
        'TCM830308CT6_sqlsrv' => [
            'driver' => 'sqlsrv',
            'host' => env('TCM830308CT6_DB_HOST', 'localhost'),
            'port' => env('TCM830308CT6_DB_PORT', '1433'),
            'database' => env('TCM830308CT6_DB_DATABASE', 'forge'),
            'username' => env('TCM830308CT6_DB_USERNAME', 'forge'),
            'password' => env('TCM830308CT6_DB_PASSWORD', ''),
            'charset' => 'utf8',
            'prefix' => '',
            'encrypt' => 'no',
            'trust_server_certificate' => true,
        ],        

        
    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run in the database.
    |
    */

    'migrations' => 'migrations',

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as APC or Memcached. Laravel makes it easy to dig right in.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug(env('APP_NAME', 'laravel'), '_').'_database_'),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'password' => env('REDIS_PASSWORD', null),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],

    ],

];
