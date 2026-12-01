<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;

/**
 * Webhook sem assinatura, com assinatura inválida, expirada ou com o corpo ilegível (resposta 400).
 */
class InvalidWebhookSignatureException extends RuntimeException {}
