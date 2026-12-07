<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;

/** O cartão garante a caução ou o pagamento de uma reserva por terminar (API: 409). */
class CardInUseException extends RuntimeException {}
