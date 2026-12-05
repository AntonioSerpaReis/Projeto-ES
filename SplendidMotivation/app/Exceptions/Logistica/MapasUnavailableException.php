<?php

namespace App\Exceptions\Logistica;

use RuntimeException;

/** O serviço de mapas (moradas ou rotas) falhou ou não está configurado: a API responde 503. */
class MapasUnavailableException extends RuntimeException {}
