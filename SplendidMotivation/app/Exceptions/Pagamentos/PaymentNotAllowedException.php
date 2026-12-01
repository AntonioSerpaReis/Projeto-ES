<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;

/**
 * A reserva não pode ser paga agora (API: 422): já está paga, cancelada, com um pagamento em curso
 * ou o bloqueio de 15 min expirou. A mensagem vai para o cliente (pt-PT).
 */
class PaymentNotAllowedException extends RuntimeException {}
