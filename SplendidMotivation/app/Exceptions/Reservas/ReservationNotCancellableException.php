<?php

namespace App\Exceptions\Reservas;

use RuntimeException;

/**
 * A reserva não pode ser cancelada (API: 409): falta menos do que o prazo mínimo para o início,
 * já foi levantada, está concluída ou já foi cancelada. A mensagem vai para o cliente (pt-PT).
 */
class ReservationNotCancellableException extends RuntimeException {}
