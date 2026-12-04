<?php

namespace App\Exceptions\Orcamento;

use RuntimeException;

/** O serviço de IA falhou, demorou demais ou não está configurado (a API responde 503). */
class LlmUnavailableException extends RuntimeException {}
