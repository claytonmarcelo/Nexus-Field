<?php

/*
 * Hashing de senhas resistente a GPU (bcrypt custo >= 12 em produção/dev;
 * Argon2id pronto via HASH_DRIVER=argon2id) com rehash transparente no login.
 */
return [
    'driver' => env('HASH_DRIVER', 'bcrypt'),

    'bcrypt' => [
        'rounds' => env('APP_ENV') === 'testing'
            ? (int) env('BCRYPT_ROUNDS', 4)
            : max(12, (int) env('BCRYPT_ROUNDS', 12)),
        'verify' => true,
        'limit' => null,
    ],

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => true,
    ],

    'rehash_on_login' => true,
];
