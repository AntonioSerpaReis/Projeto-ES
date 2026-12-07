<?php

namespace App\Exceptions\Pagamentos;

use RuntimeException;

/** O cartão não está entre os cartões guardados do utilizador (API: 404). */
class CardNotFoundException extends RuntimeException {}
