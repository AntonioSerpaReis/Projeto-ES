<?php

/*
|--------------------------------------------------------------------------
| Reservas (reservasopenapi_1.yaml)
|--------------------------------------------------------------------------
*/

return [

    // Morada do armazém mostrada em GET /reservas/{id}/levantamento.
    'pickup_location' => env('RESERVAS_PICKUP_LOCATION', 'Armazém Principal - Rua Exemplo 12, 9500 Ponta Delgada'),

    // Só se pode cancelar até este número de horas antes do início da reserva.
    'cancellation_min_hours' => (int) env('RESERVAS_CANCELLATION_MIN_HOURS', 48),

    // Minutos depois de `expires_at` até o job cancelar uma reserva `pending` não paga
    // (margem para um MB WAY ou 3-D Secure que ainda esteja em curso).
    'expiry_grace_minutes' => (int) env('RESERVAS_EXPIRY_GRACE_MINUTES', 15),

];
