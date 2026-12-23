<?php

return [
    /*
     * Raio padrão (em metros) para validação de geofencing via fórmula de Haversine
     * na liberação/conclusão sequencial de paradas de rota em campo.
     */
    'geofence_radius_meters' => (int) env('GEOFENCE_RADIUS_METERS', 50),

    /*
     * Provedor de dados usado pela camada frontend (`api` ou `firebase`).
     */
    'data_provider' => env('VITE_DATA_PROVIDER', 'api'),
];
