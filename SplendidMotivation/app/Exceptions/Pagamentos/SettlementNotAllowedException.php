<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;

/** O acerto não está no estado certo para o pedido (prazo terminado, já contestado, já fechado...) (API: 409). */
class SettlementNotAllowedException extends RuntimeException {}
