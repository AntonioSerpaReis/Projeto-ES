<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Falha ao comunicar com o Auth0 (rede, credenciais ou pedido rejeitado).
 */
class Auth0ManagementException extends RuntimeException {}
